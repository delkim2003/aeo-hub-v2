<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

use Drupal\Core\Entity\Query\QueryInterface;

/**
 * Beschraenkt Node-Abfragen auf die Heimat-Inhalte eines Hubs.
 */
trait HubNodeFilterTrait {

  /**
   * Filters a node query to the active hub's home assignment.
   *
   * Mirrors the canonical-heimat logic (WAITING 302):
   * - field_hub_reference.target_id == aktive Hub-ID, ODER
   * - Feld leer/NULL UND aktive Hub-ID == 'default'.
   *
   * @param \Drupal\Core\Entity\Query\QueryInterface $query
   *   The node query to filter.
   * @param string $hubId
   *   The active hub ID.
   */
  private function applyHubFilter(QueryInterface $query, string $hubId): void {
    if ($hubId === 'default') {
      $or = $query->orConditionGroup()
        ->condition('field_hub_reference', 'default')
        ->condition('field_hub_reference', NULL, 'IS NULL');
      $query->condition($or);
      return;
    }
    $query->condition('field_hub_reference', $hubId);
  }

}
