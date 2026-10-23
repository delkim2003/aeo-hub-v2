<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Service;

/**
 * Interface for live SEO/GEO score analysis.
 */
interface LiveScoreServiceInterface {

  /**
   * Analyzes content and returns an SEO/GEO score.
   *
   * @return array{score?: int, level?: string, strengths?: array, improvements?: array, error?: string}
   *   The analysis result.
   */
  public function analyze(string $title, string $body, string $type): array;

}
