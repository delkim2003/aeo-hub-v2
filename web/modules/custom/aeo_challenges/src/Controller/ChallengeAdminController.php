<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Controller;

use Drupal\aeo_challenges\Entity\TeamRedemption;
use Drupal\aeo_challenges\Service\CreditServiceInterface;
use Drupal\aeo_challenges\Service\LeaderboardService;
use Drupal\Core\Access\CsrfTokenGenerator;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Admin controller for TeamChallenge overview.
 */
final class ChallengeAdminController extends ControllerBase implements ContainerInjectionInterface {

  /**
   * The credit service.
   *
   * @var \Drupal\aeo_challenges\Service\CreditServiceInterface
   */
  private readonly CreditServiceInterface $creditService;

  /**
   * The leaderboard service.
   *
   * @var \Drupal\aeo_challenges\Service\LeaderboardService
   */
  private readonly LeaderboardService $leaderboardService;

  /**
   * The CSRF token generator.
   *
   * @var \Drupal\Core\Access\CsrfTokenGenerator
   */
  private readonly CsrfTokenGenerator $csrfToken;

  /**
   * Constructs a ChallengeAdminController.
   */
  public function __construct(
    CreditServiceInterface $creditService,
    LeaderboardService $leaderboardService,
    CsrfTokenGenerator $csrfToken,
  ) {
    $this->creditService = $creditService;
    $this->leaderboardService = $leaderboardService;
    $this->csrfToken = $csrfToken;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('aeo_challenges.credit_service'),
      $container->get('aeo_challenges.leaderboard_service'),
      $container->get('csrf_token'),
    );
  }

  /**
   * Displays the challenge overview table.
   *
   * @return array
   *   A render array for the admin overview.
   */
  public function overview(): array {
    $storage = $this->entityTypeManager()->getStorage('team_challenge');
    $entities = $storage->loadMultiple();

    $rows = [];
    /** @var \Drupal\aeo_challenges\Entity\TeamChallenge $challenge */
    foreach ($entities as $challenge) {
      $rows[] = [
        ['data' => $challenge->toLink()],
        ['data' => $challenge->get('metric')->value ?? '-'],
        ['data' => $challenge->get('target')->value ?? 0],
        ['data' => $challenge->get('credits')->value ?? 0],
        ['data' => $challenge->get('difficulty')->value ?? '-'],
        ['data' => $challenge->get('status')->value ?? 'draft'],
        ['data' => $challenge->get('month')->value ?? '-'],
      ];
    }

    return [
      '#theme' => 'table',
      '#header' => [
        $this->t('Title'),
        $this->t('Metric'),
        $this->t('Target'),
        $this->t('Credits'),
        $this->t('Difficulty'),
        $this->t('Status'),
        $this->t('Month'),
      ],
      '#rows' => $rows,
      '#empty' => $this->t('No challenges found. Add one now.'),
      '#attached' => [
        'library' => ['aeo_theme/admin-css'],
      ],
    ];
  }

  /**
   * Displays the redemptions management page.
   *
   * @return array
   *   A render array.
   */
  public function redemptions(): array {
    $storage = $this->entityTypeManager()->getStorage('team_redemption');
    $entities = $storage->loadMultiple();

    // Sort: pending first.
    /** @var \Drupal\aeo_challenges\Entity\TeamRedemption[] $entities */
    uasort($entities, function (TeamRedemption $a, TeamRedemption $b) {
      $order = ['pending' => 0, 'approved' => 1, 'rejected' => 2];
      return ($order[$a->get('status')->value] ?? 3) <=> ($order[$b->get('status')->value] ?? 3);
    });

    $rows = [];
    /** @var \Drupal\aeo_challenges\Entity\TeamRedemption $redemption */
    foreach ($entities as $redemption) {
      $status = $redemption->get('status')->value;
      /** @var \Drupal\Core\Field\Plugin\Field\FieldType\EntityReferenceItem $uid_field_item */
      $uid_field_item = $redemption->get('uid')->first();
      $uid = $uid_field_item ? $uid_field_item->get('target_id')->getValue() : NULL;
      /** @var \Drupal\user\Entity\User|null $user */
      $user = $uid ? $this->entityTypeManager()->getStorage('user')->load($uid) : NULL;
      $userName = $user ? $user->getDisplayName() : "UID {$uid}";

      $rewardId = $redemption->get('reward_id')->value ?? '-';
      $cost = $redemption->get('credits_cost')->value ?? 0;
      $created = $redemption->get('created')->value;
      $date = $created ? date('d.m.Y H:i', (int) $created) : '-';

      $actions = '';
      if ($status === 'pending') {
        $approveUrl = '/admin/team-challenges/redemptions/' . $redemption->id() . '/approve';
        $rejectUrl = '/admin/team-challenges/redemptions/' . $redemption->id() . '/reject';
        $csrfApprove = $this->csrfToken->get('aeo_redemption_' . $redemption->id());
        $csrfReject = $this->csrfToken->get('aeo_redemption_' . $redemption->id());
        $actions = '<form method="post" action="' . $approveUrl . '" style="display:inline">';
        $actions .= '<input type="hidden" name="form_token" value="' . $csrfApprove . '">';
        $actions .= '<button type="submit" class="btn btn-sm btn-success">' . t('Bestätigen') . '</button></form> ';
        $actions .= '<form method="post" action="' . $rejectUrl . '" style="display:inline">';
        $actions .= '<input type="hidden" name="form_token" value="' . $csrfReject . '">';
        $actions .= '<button type="submit" class="btn btn-sm btn-danger">' . t('Lehnen') . '</button></form>';
      }

      $rows[] = [
        ['data' => $userName],
        ['data' => $rewardId],
        ['data' => $cost],
        ['data' => $status],
        ['data' => $date],
        ['data' => ['#markup' => $actions ?: '-']],
      ];
    }

    return [
      '#theme' => 'table',
      '#header' => [
        $this->t('Teamer'),
        $this->t('Reward'),
        $this->t('Credits'),
        $this->t('Status'),
        $this->t('Datum'),
        $this->t('Aktion'),
      ],
      '#rows' => $rows,
      '#empty' => $this->t('Keine Redemptions vorhanden.'),
      '#attached' => [
        'library' => ['aeo_theme/admin-css'],
      ],
    ];
  }

  /**
   * Approves a redemption.
   *
   * @param \Drupal\aeo_challenges\Entity\TeamRedemption $team_redemption
   *   The redemption entity.
   *
   * @return \Symfony\Component\HttpFoundation\RedirectResponse
   *   Redirect back to redemptions page.
   */
  public function redemptionApprove($team_redemption, Request $request): RedirectResponse {
    // CSRF validation.
    $token = $request->request->get('form_token', '');
    if (!$this->csrfToken->validate($token, 'aeo_redemption_' . $team_redemption->id())) {
      $this->messenger()->addError(t('Ungültiges Sicherheitstoken.'));
      return new RedirectResponse('/admin/team-challenges/manage-redemptions');
    }
    try {
      $this->creditService
        ->approveRedemption((int) $team_redemption->id());
      $this->messenger()->addStatus(t('Redemption #%id wurde bestätigt.', ['%id' => $team_redemption->id()]));
    }
    catch (\Throwable $e) {
      $this->getLogger('aeo_challenges')->error('Redemption approve fehlgeschlagen: @msg', ['@msg' => $e->getMessage()]);
      $this->messenger()->addError(t('Der Vorgang ist fehlgeschlagen. Bitte erneut versuchen oder den Administrator kontaktieren.'));
    }

    return new RedirectResponse('/admin/team-challenges/manage-redemptions');
  }

  /**
   * Rejects a redemption.
   *
   * @param \Drupal\aeo_challenges\Entity\TeamRedemption $team_redemption
   *   The redemption entity.
   *
   * @return \Symfony\Component\HttpFoundation\RedirectResponse
   *   Redirect back to redemptions page.
   */
  public function redemptionReject($team_redemption, Request $request): RedirectResponse {
    // CSRF validation.
    $token = $request->request->get('form_token', '');
    if (!$this->csrfToken->validate($token, 'aeo_redemption_' . $team_redemption->id())) {
      $this->messenger()->addError(t('Ungültiges Sicherheitstoken.'));
      return new RedirectResponse('/admin/team-challenges/manage-redemptions');
    }
    try {
      $this->creditService
        ->rejectRedemption((int) $team_redemption->id());
      $this->messenger()->addStatus(t('Redemption #%id wurde abgelehnt.', ['%id' => $team_redemption->id()]));
    }
    catch (\Throwable $e) {
      $this->getLogger('aeo_challenges')->error('Redemption reject fehlgeschlagen: @msg', ['@msg' => $e->getMessage()]);
      $this->messenger()->addError(t('Der Vorgang ist fehlgeschlagen. Bitte erneut versuchen oder den Administrator kontaktieren.'));
    }

    return new RedirectResponse('/admin/team-challenges/manage-redemptions');
  }

  /**
   * Displays the leaderboard.
   *
   * @return array
   *   A render array.
   */
  public function leaderboard(): array {
    $entries = $this->leaderboardService->getLeaderboard();

    $rows = [];
    foreach ($entries as $entry) {
      /** @var \Drupal\user\Entity\User|null $user */
      $user = $this->entityTypeManager()->getStorage('user')->load($entry['uid']);
      $name = $user ? $user->getDisplayName() : $entry['name'];

      $medal = '';
      if ($entry['rank'] === 1) {
        $medal = '🥇 ';
      }
      elseif ($entry['rank'] === 2) {
        $medal = '🥈 ';
      }
      elseif ($entry['rank'] === 3) {
        $medal = '🥉 ';
      }

      $rows[] = [
        ['data' => $medal . $entry['rank']],
        ['data' => $name],
        ['data' => $entry['credits']],
      ];
    }

    return [
      '#theme' => 'table',
      '#header' => [
        $this->t('Rang'),
        $this->t('Teamer'),
        $this->t('Credits'),
      ],
      '#rows' => $rows,
      '#empty' => $this->t('Noch keine Credits vergeben.'),
      '#attached' => [
        'library' => ['aeo_analytics/aeo_dashboard', 'aeo_theme/admin-css'],
      ],
    ];
  }

}
