<?php

declare(strict_types=1);

namespace Drupal\aeo_sov\Service;

use Drupal\Core\Database\Connection;

/**
 * Provides status information about a SOV run.
 */
final class SovRunState {

  public function __construct(
    private readonly Connection $database,
  ) {}

  /**
   * Returns the status summary for a given run.
   *
   * @param int $runId
   *   The run_id to inspect.
   *
   * @return array
   *   Keys: planned, saved, scored, last_engine, last_prompt, errors.
   */
  public function status(int $runId): array {
    $run = $this->database->select('aeo_sov_run', 'r')
      ->fields('r')
      ->condition('r.run_id', $runId)
      ->execute()
      ->fetchObject();

    $planned = $run ? (int) ($run->notes ?? 0) : 0;
    if ($run && preg_match('/planned:(\d+)/', (string) $run->notes, $m)) {
      $planned = (int) $m[1];
    }

    $saved = (int) $this->database->select('aeo_sov_answer', 'a')
      ->condition('a.run_id', $runId)
      ->countQuery()
      ->execute()
      ->fetchField();

    $scored = (int) $this->database->select('aeo_sov_answer', 'a')
      ->condition('a.run_id', $runId)
      ->isNotNull('a.scorer_version')
      ->countQuery()
      ->execute()
      ->fetchField();

    $lastRow = $this->database->select('aeo_sov_answer', 'a')
      ->fields('a', ['engine', 'prompt_id'])
      ->condition('a.run_id', $runId)
      ->orderBy('a.id', 'DESC')
      ->range(0, 1)
      ->execute()
      ->fetchObject();

    return [
      'planned' => $planned,
      'saved' => $saved,
      'scored' => $scored,
      'last_engine' => $lastRow ? $lastRow->engine : NULL,
      'last_prompt' => $lastRow ? $lastRow->prompt_id : NULL,
      'errors' => [],
    ];
  }

}
