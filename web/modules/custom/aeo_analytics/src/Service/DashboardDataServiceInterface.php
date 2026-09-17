<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Service;

/**
 * Provides aggregated data for the AEO admin dashboard.
 */
interface DashboardDataServiceInterface {

  /**
   * Builds the complete dashboard dataset.
   *
   * @return array{
   *   stats: array,
   *   scoreDistribution: array,
   *   latestNodes: array,
   *   contentTypes: array,
   *   hubs: array,
   *   }
   */
  public function buildDashboardData(): array;

  /**
   * Node counts per moderation state.
   */
  public function getStats(): array;

  /**
   * Score distribution (green/yellow/red buckets).
   */
  public function getScoreDistribution(): array;

  /**
   * Most recently changed nodes.
   */
  public function getLatestNodes(int $limit = 10): array;

  /**
   * Content types with node counts.
   */
  public function getContentTypes(): array;

  /**
   * Hubs with node counts.
   */
  public function getHubs(): array;

}
