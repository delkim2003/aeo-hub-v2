<?php

declare(strict_types=1);

namespace Drupal\aeo_sov\Service;

/**
 * Provides an interface for scoring Share-of-Voice answers.
 */
interface SovScorerInterface {

  /**
   * Scores unscored answers using an AI classifier.
   *
   * @param array $options
   *   Options: run_id (int), limit (int).
   *
   * @return array
   *   Keys: scored, failed.
   */
  public function score(array $options = []): array;

}
