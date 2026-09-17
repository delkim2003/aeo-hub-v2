<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Service;

/**
 *
 */
interface LiveScoreServiceInterface {

  /**
   * @return array{score?: int, level?: string, strengths?: array, improvements?: array, error?: string}
   */
  public function analyze(string $title, string $body, string $type): array;

}
