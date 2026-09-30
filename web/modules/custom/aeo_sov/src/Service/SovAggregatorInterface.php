<?php

declare(strict_types=1);

namespace Drupal\aeo_sov\Service;

/**
 * Provides an interface for aggregating Share-of-Voice metrics.
 */
interface SovAggregatorInterface {

  /**
   * Aggregates SoV metrics per engine and cluster.
   *
   * @param array $options
   *   Options: run_id (int), weeks (int).
   *
   * @return array
   *   Keys: engines, topn, meta.
   */
  public function aggregate(array $options = []): array;

}
