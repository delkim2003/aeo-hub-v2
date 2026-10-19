<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Service;

/**
 * Standardized compensation for submissions without a challenge.
 */
final class StandardCompensation {

  /**
   * Standard compensation rates in credits per content type.
   *
   * @var array<string, int>
   */
  public const RATES = ['social' => 50, 'video' => 100, 'blog' => 200];

  /**
   * Returns the standard compensation in credits for a content type.
   *
   * @param string $type
   *   The content type: 'social', 'video' or 'blog'.
   *
   * @return int
   *   The credits for the given type, 0 for unknown types.
   */
  public static function forType(string $type): int {
    return self::RATES[$type] ?? 0;
  }

}
