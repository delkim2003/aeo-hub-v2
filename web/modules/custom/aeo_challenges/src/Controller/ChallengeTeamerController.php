<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Controller;

use Drupal\aeo_challenges\Service\CreditServiceInterface;
use Drupal\aeo_challenges\Service\NotificationServiceInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Drupal\Core\Access\CsrfTokenGenerator;

/**
 * Controller for teamer-facing challenge views.
 */
final class ChallengeTeamerController extends ControllerBase implements ContainerInjectionInterface {

  /**
   * The credit service.
   *
   * @var \Drupal\aeo_challenges\Service\CreditServiceInterface
   */
  private readonly CreditServiceInterface $creditService;

  /**
   * The notification service.
   *
   * @var \Drupal\aeo_challenges\Service\NotificationServiceInterface
   */
  private readonly NotificationServiceInterface $notificationService;

  /**
   * The request stack.
   *
   * @var \Symfony\Component\HttpFoundation\RequestStack
   */
  private readonly RequestStack $requestStack;

  /**
   * The CSRF token generator.
   *
   * @var \Drupal\Core\Access\CsrfTokenGenerator
   */
  private readonly CsrfTokenGenerator $csrfToken;

  /**
   * The time service.
   *
   * @var \Drupal\Component\Datetime\TimeInterface
   */
  private readonly TimeInterface $time;

  /**
   * Constructs a ChallengeTeamerController.
   */
  public function __construct(
    CreditServiceInterface $creditService,
    RequestStack $requestStack,
    CsrfTokenGenerator $csrfToken,
    NotificationServiceInterface $notificationService,
    TimeInterface $time,
  ) {
    $this->creditService = $creditService;
    $this->requestStack = $requestStack;
    $this->csrfToken = $csrfToken;
    $this->notificationService = $notificationService;
    $this->time = $time;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('aeo_challenges.credit_service'),
      $container->get('request_stack'),
      $container->get('csrf_token'),
      $container->get('aeo_challenges.notification_service'),
      $container->get('datetime.time'),
    );
  }

  /**
   * Displays active challenges for the current teamer.
   *
   * @return array
   *   A render array.
   */
  public function challenges(): array {
    $storage = $this->entityTypeManager()->getStorage('team_challenge');
    $query = $storage->getQuery()
      ->accessCheck(TRUE)
      ->condition('status', 'active')
      ->sort('created', 'DESC')
      ->pager(20);

    $ids = $query->execute();
    if (empty($ids)) {
      return [
        'rules_link' => $this->rulesLink(),
        'content' => ['#markup' => '<p>' . $this->t('No active challenges at the moment. Check back later!') . '</p>'],
      ];
    }

    $entities = $storage->loadMultiple($ids);

    $rows = [];
    /** @var \Drupal\aeo_challenges\Entity\TeamChallenge $challenge */
    foreach ($entities as $challenge) {
      $rows[] = [
        ['data' => $challenge->label()],
        ['data' => $challenge->get('description')->value ?? ''],
        ['data' => $challenge->get('metric')->value ?? '-'],
        ['data' => $challenge->get('target')->value ?? 0],
        ['data' => $challenge->get('credits')->value ?? 0],
        ['data' => $challenge->get('difficulty')->value ?? '-'],
      ];
    }

    $build = [
      'rules_link' => $this->rulesLink(),
      'table' => [
        '#theme' => 'table',
        '#header' => [
          $this->t('Challenge'),
          $this->t('Description'),
          $this->t('Metric'),
          $this->t('Target'),
          $this->t('Credits'),
          $this->t('Difficulty'),
        ],
        '#rows' => $rows,
        '#empty' => $this->t('No active challenges.'),
      ],
      'pager' => ['#type' => 'pager'],
    ];

    return $build;
  }

  /**
   * Displays the redemption page for teamers.
   *
   * @return array
   *   A render array.
   */
  public function redeem(): array {
    $account = $this->currentUser();
    $userId = (int) $account->id();

    $balance = $this->creditService->getBalance($userId);

    // Handle POST submission with CSRF validation.
    $request = $this->requestStack->getCurrentRequest();
    if ($request->isMethod('POST')) {
      $token = $request->request->get('form_token', '');
      if (!$this->csrfToken->validate($token, 'aeo_challenges_redeem')) {
        $this->messenger()->addError(t('Ungültiges Sicherheitstoken. Bitte laden Sie die Seite neu.'));
      }
      else {
        $rewardId = (int) $request->request->get('reward_id');
        $cost = (int) $request->request->get('cost');

        if ($rewardId > 0 && $cost > 0) {
          try {
            $redemption = $this->creditService->redeemCredits($userId, $rewardId, $cost);
            $this->messenger()->addStatus(t('Anfrage gesendet! Deine Einlösung #%id wird vom Admin geprüft.', [
              '%id' => $redemption->id(),
            ]));
            $balance = $this->creditService->getBalance($userId);
          }
          catch (\Throwable $e) {
            $this->getLogger('aeo_challenges')->error('Credit redeem fehlgeschlagen: @msg', ['@msg' => $e->getMessage()]);
            $this->messenger()->addError($e->getMessage());
          }
        }
      }
    }

    $csrfToken = $this->csrfToken->get('aeo_challenges_redeem');

    // Build rewards table.
    $rewardStorage = $this->entityTypeManager()->getStorage('team_reward');
    $rewards = $rewardStorage->loadMultiple();

    $rows = [];
    /** @var \Drupal\aeo_challenges\Entity\TeamReward $reward */
    foreach ($rewards as $reward) {
      $cost = (int) ($reward->get('credits_cost')->value ?? 0);
      $canAfford = $balance >= $cost;
      $button = $canAfford
        ? '<button type="submit" name="reward_id" value="' . $reward->id() . '">' . t('Einlösen') . '</button>'
        : '<span style="color:#999;">' . t('Nicht genug Credits') . '</span>';

      $rows[] = [
        ['data' => $reward->label()],
        ['data' => $reward->get('description')->value ?? ''],
        ['data' => $cost],
        ['data' => ['#markup' => $button]],
        ['data' => ['#markup' => '<input type="hidden" name="cost" value="' . $cost . '"/>']],
      ];
    }

    // Fetch pending redemptions for the current user.
    $redemptionStorage = $this->entityTypeManager()->getStorage('team_redemption');
    $pendingIds = $redemptionStorage->getQuery()
      ->accessCheck(FALSE)
      ->condition('user_id', $userId)
      ->condition('status', 'pending')
      ->sort('created', 'ASC')
      ->execute();
    $pendingSection = [];
    if (!empty($pendingIds)) {
      $pendingRedemptions = $redemptionStorage->loadMultiple($pendingIds);
      $now = $this->time->getRequestTime();
      $pendingRows = [];
      foreach ($pendingRedemptions as $r) {
        /** @var \Drupal\aeo_challenges\Entity\TeamRedemption $r */
        $created = (int) $r->get('created')->value;
        $ageSeconds = max(0, $now - $created);
        $ageDays = (int) floor($ageSeconds / 86400);
        $rewardIdField = $r->get('reward_id')->first();
        $rid = $rewardIdField ? (int) $rewardIdField->get('target_id')->getValue() : 0;
        $reward = $rid ? $rewardStorage->load($rid) : NULL;
        $rewardName = $reward ? $reward->label() : 'Reward #' . $rid;

        $actions = t('Offene Einlösung seit @days Tagen', ['@days' => $ageDays]);
        if ($ageSeconds >= 172800) {
          $csrfReversal = $this->csrfToken->get('aeo_reversal_' . $r->id());
          $actions .= ' <form method="post" action="/teamer/redemption/' . $r->id() . '/reversal-request" style="display:inline">';
          $actions .= '<input type="hidden" name="form_token" value="' . $csrfReversal . '">';
          $actions .= '<button type="submit" class="btn btn-sm btn-warning">Rückbuchung verlangen</button></form>';
        }

        $pendingRows[] = [
          ['data' => $rewardName],
          ['data' => $r->get('credits_cost')->value ?? 0],
          ['data' => $ageDays],
          ['data' => ['#markup' => $actions]],
        ];
      }
      $pendingSection = [
        '#prefix' => '<h3>' . t('Deine offenen Einlösungen') . '</h3>',
        '#theme' => 'table',
        '#header' => [
          $this->t('Belohnung'),
          $this->t('Kosten'),
          $this->t('Tage offen'),
          $this->t('Status'),
        ],
        '#rows' => $pendingRows,
      ];
    }

    $build = [
      'balance' => [
        '#markup' => '<h3>' . t('Dein Guthaben: @credits Credits', ['@credits' => $balance]) . '</h3>',
      ],
      'form_open' => [
        '#markup' => '<form method="post"><input type="hidden" name="form_token" value="' . $csrfToken . '">',
      ],
      'rewards' => [
        '#theme' => 'table',
        '#header' => [
          $this->t('Belohnung'),
          $this->t('Beschreibung'),
          $this->t('Kosten'),
          $this->t('Aktion'),
        ],
        '#rows' => $rows,
        '#empty' => $this->t('Keine Belohnungen verfügbar.'),
      ],
      'form_close' => ['#markup' => '</form>'],
    ];

    if ($pendingSection) {
      $build['pending'] = $pendingSection;
    }

    return $build;
  }

  /**
   * Handles a teamer reversal request for a pending redemption.
   *
   * @param \Drupal\aeo_challenges\Entity\TeamRedemption $team_redemption
   *   The redemption entity.
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The current request.
   *
   * @return \Symfony\Component\HttpFoundation\RedirectResponse
   *   Redirect back to the redeem page.
   */
  public function reversalRequest($team_redemption, Request $request): RedirectResponse {
    /** @var \Drupal\aeo_challenges\Entity\TeamRedemption $team_redemption */
    $redirect = new RedirectResponse('/admin/team-challenges/redeem');

    $token = $request->request->get('form_token', '');
    if (!$this->csrfToken->validate($token, 'aeo_reversal_' . $team_redemption->id())) {
      $this->messenger()->addError(t('Ungültiges Sicherheitstoken.'));
      return $redirect;
    }

    $userId = (int) $this->currentUser()->id();
    $ownerIdField = $team_redemption->get('user_id')->first();
    $ownerId = (int) ($ownerIdField ? $ownerIdField->get('target_id')->getValue() : 0);
    if ($ownerId !== $userId) {
      $this->messenger()->addError(t('Diese Einlösung gehört nicht zu Ihrem Konto.'));
      return $redirect;
    }

    if ($team_redemption->get('status')->value !== 'pending') {
      $this->messenger()->addError(t('Diese Einlösung ist nicht mehr offen.'));
      return $redirect;
    }

    try {
      $this->notificationService->notifyAdmin('redemption_reversal_requested', [
        'user_id' => $userId,
        'redemption_id' => $team_redemption->id(),
      ]);
      $this->messenger()->addStatus(t('Rückbuchung wurde angefordert. Der Admin wurde benachrichtigt.'));
    }
    catch (\Throwable $e) {
      $this->getLogger('aeo_challenges')->error('Reversal request failed: @msg', ['@msg' => $e->getMessage()]);
      $this->messenger()->addError(t('Die Rückbuchungs-Anfrage ist fehlgeschlagen. Bitte erneut versuchen.'));
    }

    return $redirect;
  }

  /**
   * Builds a link to the rulebook page.
   *
   * @return array
   *   A render array for the link.
   */
  private function rulesLink(): array {
    $url = Url::fromRoute('aeo_challenges.teamer_rules');
    return [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => '<a href="' . $url->toString() . '">' . $this->t('Regelblatt') . '</a>',
    ];
  }

}
