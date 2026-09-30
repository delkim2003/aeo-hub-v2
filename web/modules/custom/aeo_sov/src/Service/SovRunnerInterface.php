<?php

declare(strict_types=1);

namespace Drupal\aeo_sov\Service;

/**
 * Provides an interface for running Share-of-Voice measurements.
 */
interface SovRunnerInterface {

  /**
   * Run a Share-of-Voice measurement.
   *
   * @param array $options
   *   Options: engines (string[]), prompts (string[]), n (int), dry_run (bool).
   *
   * @return array
   *   Keys: run_id, planned, saved, failed, dry_run.
   */
  public function run(array $options = []): array;

}
