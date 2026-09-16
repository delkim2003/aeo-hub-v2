<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Controller;

use Drupal\Core\Controller\ControllerBase;

/**
 * Controller for teamer-facing challenge views.
 */
final class ChallengeTeamerController extends ControllerBase {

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

}
