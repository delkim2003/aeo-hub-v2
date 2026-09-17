<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Service;

/**
 * Interface for the AEO Analytics service.
 *
 * Provides analytics and reporting capabilities for
 * hub operations including metrics, trends, and insights.
 */
interface AeoAnalyticsServiceInterface {

  /**
   * Collects analytics data for a given hub.
   *
   * @param string $hubId
   *   The hub identifier.
   * @param array $options
   *   Optional parameters for data collection.
   *
   * @return array
   *   The collected analytics data.
   */
  public function collect(string $hubId, array $options = []): array;

  /**
   * Generates a report from collected analytics data.
   *
   * @param array $data
   *   The analytics data to report on.
   * @param string $format
   *   The desired report format (e.g., 'json', 'html').
   *
   * @return string
   *   The generated report.
   */
  public function generateReport(array $data, string $format = 'json'): string;

}
