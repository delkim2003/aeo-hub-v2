<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Controller;

use Drupal\aeo_challenges\Service\CreditServiceInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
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
   * Constructs a ChallengeTeamerController.
   */
  public function __construct(
    CreditServiceInterface $creditService,
    RequestStack $requestStack,
    CsrfTokenGenerator $csrfToken,
  ) {
    $this->creditService = $creditService;
    $this->requestStack = $requestStack;
    $this->csrfToken = $csrfToken;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('aeo_challenges.credit_service'),
      $container->get('request_stack'),
      $container->get('csrf_token'),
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
        '#markup' => '<p>' . $this->t('No active challenges at the moment. Check back later!') . '</p>',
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
    ];

    $build['pager'] = ['#type' => 'pager'];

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
            $this->messenger()->addError(t('Der Vorgang ist fehlgeschlagen. Bitte erneut versuchen oder den Administrator kontaktieren.'));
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

    return $build;
  }

}
