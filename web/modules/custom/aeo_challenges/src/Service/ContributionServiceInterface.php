<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Service;

use Drupal\node\NodeInterface;

/**
 * Interface for the contribution service.
 */
interface ContributionServiceInterface {

  /**
   * Awards challenge credits for a published node assigned to a challenge.
   *
   * Idempotent per node: at most one contribution (ref_type 'node' + ref_id)
   * is ever created, regardless of how often this is called.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node to grant credits for.
   *
   * @return array
   *   Array with keys:
   *   - status: 'granted', 'credited_standard', 'exists', 'skipped' or
   *     'credit_failed'.
   *   - contribution_id: The team_contribution ID, or NULL.
   *   - credits: The awarded credits, 0 if none were awarded.
   */
  public function grantForPublishedNode(NodeInterface $node): array;

}
