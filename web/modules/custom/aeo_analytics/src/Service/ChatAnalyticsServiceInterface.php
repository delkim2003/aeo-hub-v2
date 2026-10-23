<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Service;

/**
 * Interface for chat analytics and business reporting.
 */
interface ChatAnalyticsServiceInterface {

  /**
   * Gets chat statistics for the given number of days.
   */
  public function getStats(int $days = 30): array;

  /**
   * Gets chat statistics for a date range.
   */
  public function getStatsForRange(string $from, string $to): array;

  /**
   * Generates a business report for the given number of days.
   */
  public function generateBusinessReport(int $days = 30, bool $force = FALSE): array;

  /**
   * Generates a business report for a date range.
   */
  public function generateBusinessReportForRange(string $from, string $to, bool $force = FALSE): array;

}
