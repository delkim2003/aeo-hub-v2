<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

/**
 * Defines the LLM tracker interface.
 */
interface LlmTrackerInterface {

  /**
   * Tracks an LLM API call.
   */
  public function track(string $model, string $endpoint, float $duration, int $tokens): void;

  /**
   * Returns LLM usage statistics.
   *
   * @return array{total_calls: int, total_tokens: int, avg_duration: float}
   *   The usage statistics.
   */
  public function getStats(): array;

  /**
   * Returns LLM call records.
   *
   * @return list<array{model: string, endpoint: string, duration: float, tokens: int, created: int}>
   *   The call records.
   */
  public function getRecords(): array;

  /**
   * Detects the crawler from user agent.
   *
   * @return array{name: string, detected: bool, original_ua: string}
   *   The crawler information.
   */
  public function detectCrawler(?string $userAgent = NULL): array;

  /**
   * Tracks a crawler request.
   *
   * @param string $endpoint
   *   Der abgerufene Pfad. Je Crawler, IP und Pfad zaehlt ein Abruf pro Stunde.
   * @param array{name: string, detected: bool, original_ua: string}|null $crawlerInfo
   *   Ergebnis von detectCrawler(), NULL = aus dem aktuellen Request.
   * @param string|null $bundle
   *   Inhaltstyp bei Inhaltsseiten (blog, product, ...).
   * @param string|null $hubId
   *   Hub des Abrufs, NULL = aus dem aktuellen Request.
   * @param string|null $clientIp
   *   IP des Abrufs, NULL = aus dem aktuellen Request. Bei Treffern aus dem
   *   Page-Cache gibt es keinen aktuellen Request.
   */
  public function trackRequest(string $endpoint, ?array $crawlerInfo = NULL, ?string $bundle = NULL, ?string $hubId = NULL, ?string $clientIp = NULL): void;

  /**
   * Returns crawler statistics.
   *
   * @return array{total_requests: int, total_jsonld: int, total_llmstxt: int, total_sitemap: int, total_content: int, content_breakdown: array<string, int>, tracked_days: int, daily_average: float, crawler_breakdown: array, last_7_days: array}
   *   Crawler statistics.
   */
  public function getCrawlerStats(): array;

  /**
   * Returns the latest crawls.
   *
   * @return list<array{date: string, endpoint: string, crawler: string}>
   *   The latest crawl records.
   */
  public function getLatestCrawls(int $limit = 10): array;

  /**
   * Returns per-hub crawler statistics (30 Tage, wie die uebrigen Zahlen).
   *
   * @return array<string, array<string, int>>
   *   Hub crawler statistics.
   */
  public function getHubCrawlerStats(): array;

}
