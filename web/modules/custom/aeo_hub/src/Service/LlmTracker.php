<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

final class LlmTracker implements LlmTrackerInterface {

  public function track(string $model, string $endpoint, float $duration, int $tokens): void {
    \Drupal::database()->insert('aeo_llm_tracker')
      ->fields([
        'model' => $model,
        'endpoint' => $endpoint,
        'duration' => $duration,
        'tokens' => $tokens,
        'created' => \Drupal::time()->getRequestTime(),
      ])
      ->execute();
  }

  public function getStats(): array {
    $db = \Drupal::database();

    $row = $db->query(
      'SELECT COUNT(*) AS total_calls, COALESCE(SUM(tokens), 0) AS total_tokens, COALESCE(AVG(duration), 0) AS avg_duration FROM {aeo_llm_tracker}'
    )->fetchAssoc();

    if (!$row) {
      return [
        'total_calls' => 0,
        'total_tokens' => 0,
        'avg_duration' => 0.0,
      ];
    }

    return [
      'total_calls' => (int) $row['total_calls'],
      'total_tokens' => (int) $row['total_tokens'],
      'avg_duration' => (float) $row['avg_duration'],
    ];
  }

  public function getRecords(): array {
    return \Drupal::database()
      ->select('aeo_llm_tracker', 't')
      ->fields('t', ['model', 'endpoint', 'duration', 'tokens', 'created'])
      ->orderBy('created', 'DESC')
      ->range(0, 100)
      ->execute()
      ->fetchAll(\PDO::FETCH_ASSOC);
  }

}