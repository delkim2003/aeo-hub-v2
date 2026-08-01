<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

interface LlmTrackerInterface {

  public function track(string $model, string $endpoint, float $duration, int $tokens): void;

  /**
   * @return array{total_calls: int, total_tokens: int, avg_duration: float}
   */
  public function getStats(): array;

  /**
   * @return list<array{model: string, endpoint: string, duration: float, tokens: int, created: int}>
   */
  public function getRecords(): array;

}