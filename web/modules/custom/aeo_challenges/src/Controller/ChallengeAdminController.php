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

}
