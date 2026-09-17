<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Service;

/**
 *
 */
interface ChatAnalyticsServiceInterface {

  /**
   *
   */
  public function getStats(int $days = 30): array;

  /**
   *
   */
  public function getStatsForRange(string $from, string $to): array;

  /**
   *
   */
  public function generateBusinessReport(int $days = 30, bool $force = FALSE): array;

  /**
   *
   */
  public function generateBusinessReportForRange(string $from, string $to, bool $force = FALSE): array;

}
