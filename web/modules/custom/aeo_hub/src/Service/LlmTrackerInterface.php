<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

/**
 *
 */
interface LlmTrackerInterface {

  /**
   *
   */
  public function track(string $model, string $endpoint, float $duration, int $tokens): void;

  /**
   * @return array{total_calls: int, total_tokens: int, avg_duration: float}
   */
  public function getStats(): array;

  /**
   * @return list<array{model: string, endpoint: string, duration: float, tokens: int, created: int}>
   */
  public function getRecords(): array;

  /**
   * @return array{name: string, detected: bool, original_ua: string}
   */
  public function detectCrawler(?string $userAgent = NULL): array;

  /**
   *
   */
  public function trackRequest(string $endpoint, ?array $crawlerInfo = NULL): void;

  /**
   * @return array{total_requests: int, total_jsonld: int, total_llmstxt: int, total_sitemap: int, tracked_days: int, daily_average: float, crawler_breakdown: array, last_7_days: array}
   */
  public function getCrawlerStats(): array;

  /**
   * @return list<array{date: string, endpoint: string, crawler: string}>
   */
  public function getLatestCrawls(int $limit = 10): array;

  /**
   * @return array<string, array<string, int>>
   */
  public function getHubCrawlerStats(): array;

}
