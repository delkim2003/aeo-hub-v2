<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Controller;

use Drupal\Core\Controller\ControllerBase;

/**
 * Admin controller for TeamChallenge overview.
 */
final class ChallengeAdminController extends ControllerBase {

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
    uasort($entities, function ($a, $b) {
      $order = ['pending' => 0, 'approved' => 1, 'rejected' => 2];
      return ($order[$a->get('status')->value] ?? 3) <=> ($order[$b->get('status')->value] ?? 3);
    });

    $rows = [];
    foreach ($entities as $redemption) {
      $status = $redemption->get('status')->value;
      $uid = $redemption->get('uid')->target_id;
      $user = $uid ? \Drupal\user\Entity\User::load($uid) : NULL;
      $userName = $user ? $user->getDisplayName() : "UID {$uid}";

      $rewardId = $redemption->get('reward_id')->value ?? '-';
      $cost = $redemption->get('credits_cost')->value ?? 0;
      $created = $redemption->get('created')->value;
      $date = $created ? date('d.m.Y H:i', (int) $created) : '-';

      $actions = '';
      if ($status === 'pending') {
        $approveUrl = '/admin/team-challenges/redemptions/' . $redemption->id() . '/approve';
        $rejectUrl = '/admin/team-challenges/redemptions/' . $redemption->id() . '/reject';
        $actions = "<a href=\"{$approveUrl}\">" . t('Bestätigen') . '</a> | ';
        $actions .= "<a href=\"{$rejectUrl}\">" . t('Lehnen') . '</a>';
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
  public function redemptionApprove($team_redemption): \Symfony\Component\HttpFoundation\RedirectResponse {
    try {
      \Drupal::service('aeo_challenges.credit_service')
        ->approveRedemption((int) $team_redemption->id());
      \Drupal::messenger()->addStatus(t('Redemption #%id wurde bestätigt.', ['%id' => $team_redemption->id()]));
    }
    catch (\Throwable $e) {
      \Drupal::messenger()->addError(t('Fehler: @msg', ['@msg' => $e->getMessage()]));
    }

    return new \Symfony\Component\HttpFoundation\RedirectResponse('/admin/team-challenges/manage-redemptions');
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
  public function redemptionReject($team_redemption): \Symfony\Component\HttpFoundation\RedirectResponse {
    try {
      \Drupal::service('aeo_challenges.credit_service')
        ->rejectRedemption((int) $team_redemption->id());
      \Drupal::messenger()->addStatus(t('Redemption #%id wurde abgelehnt.', ['%id' => $team_redemption->id()]));
    }
    catch (\Throwable $e) {
      \Drupal::messenger()->addError(t('Fehler: @msg', ['@msg' => $e->getMessage()]));
    }

    return new \Symfony\Component\HttpFoundation\RedirectResponse('/admin/team-challenges/manage-redemptions');
  }

  /**
   * Displays the leaderboard.
   *
   * @return array
   *   A render array.
   */
  public function leaderboard(): array {
    $entries = \Drupal::service('aeo_challenges.leaderboard_service')->getLeaderboard();

    $rows = [];
    foreach ($entries as $entry) {
      $user = \Drupal\user\Entity\User::load($entry['uid']);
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
        'library' => ['aeo_analytics/aeo_dashboard'],
      ],
    ];
  }
}
