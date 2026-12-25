<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

use Drupal\aeo_multihub\Service\HubResolverInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Statement\FetchAs;
use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\State\StateInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Tracks LLM API calls and crawler requests.
 */
final class LlmTracker implements LlmTrackerInterface {

  /**
   * Anzeigename => Muster im User-Agent (klein geschrieben).
   */
  private const array CRAWLERS = [
    'GPTBot' => 'gptbot',
    'OAI-SearchBot' => 'oai-searchbot',
    'ChatGPT-User' => 'chatgpt-user',
    'ClaudeBot' => 'claudebot',
    'Claude-SearchBot' => 'claude-searchbot',
    'Claude-User' => 'claude-user',
    'Anthropic' => 'anthropic',
    'PerplexityBot' => 'perplexitybot',
    'Perplexity-User' => 'perplexity-user',
    'Google-Extended' => 'google-extended',
    'Gemini' => 'gemini',
    'Cohere' => 'cohere',
    'Applebot' => 'applebot',
    'Bytespider' => 'bytespider',
    'Amazonbot' => 'amazonbot',
  ];

  public function __construct(
    private readonly Connection $database,
    private readonly StateInterface $state,
    private readonly RequestStack $requestStack,
    private readonly FloodInterface $flood,
    private readonly TimeInterface $time,
    private readonly HubResolverInterface $hubResolver,
  ) {}

  /**
   * Tracks an LLM API call.
   */
  public function track(string $model, string $endpoint, float $duration, int $tokens): void {
    $this->database->insert('aeo_llm_tracker')
      ->fields([
        'model' => $model,
        'endpoint' => $endpoint,
        'duration' => $duration,
        'tokens' => $tokens,
        'created' => $this->time->getRequestTime(),
      ])
      ->execute();
  }

  /**
   * Returns LLM usage statistics.
   */
  public function getStats(): array {
    $db = $this->database;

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

  /**
   * Returns recent LLM call records.
   */
  public function getRecords(): array {
    return $this->database
      ->select('aeo_llm_tracker', 't')
      ->fields('t', ['model', 'endpoint', 'duration', 'tokens', 'created'])
      ->orderBy('created', 'DESC')
      ->range(0, 100)
      ->execute()
      ->fetchAll(FetchAs::Associative);
  }

  /**
   * Detects the crawler from the user agent.
   */
  public function detectCrawler(?string $userAgent = NULL): array {
    $ua = $userAgent ?? ($this->requestStack->getCurrentRequest()?->headers->get('User-Agent') ?? '');
    $name = self::matchCrawler($ua);
    if ($name !== NULL) {
      return ['name' => $name, 'detected' => TRUE, 'original_ua' => mb_substr($ua, 0, 200)];
    }
    return ['name' => 'unknown', 'detected' => FALSE, 'original_ua' => mb_substr($ua, 0, 200)];
  }

  /**
   * Erkennt einen KI-Crawler am User-Agent, ohne weitere Dienste zu brauchen.
   */
  public static function matchCrawler(string $userAgent): ?string {
    $userAgent = mb_strtolower($userAgent);
    foreach (self::CRAWLERS as $name => $pattern) {
      if (str_contains($userAgent, $pattern)) {
        return $name;
      }
    }
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function trackRequest(string $endpoint, ?array $crawlerInfo = NULL, ?string $bundle = NULL, ?string $hubId = NULL, ?string $clientIp = NULL): void {
    $crawlerInfo ??= $this->detectCrawler();
    if (!$crawlerInfo['detected']) {
      return;
    }
    $ip = $clientIp ?? $this->requestStack->getCurrentRequest()?->getClientIp() ?? 'unknown';
    if ($this->isPrivateIp($ip)) {
      return;
    }
    // Die IP gehoert in den Identifier: 'event' fasst nur 64 Zeichen.
    $floodKey = 'aeo_hub_crawler_' . $crawlerInfo['name'] . '_' . $endpoint;
    if (!$this->flood->isAllowed($floodKey, 1, 3600, $ip)) {
      return;
    }
    $this->flood->register($floodKey, 3600, $ip);

    $key = 'aeo_hub.llm_stats';
    $stats = $this->state->get($key, []);
    $today = date('Y-m-d');
    if (!isset($stats[$today])) {
      $stats[$today] = ['total' => 0, 'jsonld' => 0, 'llmstxt' => 0, 'sitemap' => 0, 'crawlers' => []];
    }
    $stats[$today]['total']++;
    if (str_contains($endpoint, 'jsonld')) {
      $stats[$today]['jsonld']++;
    }
    if (str_contains($endpoint, 'llms')) {
      $stats[$today]['llmstxt']++;
    }
    if (str_contains($endpoint, 'sitemap')) {
      $stats[$today]['sitemap']++;
    }
    if ($bundle !== NULL) {
      $stats[$today]['content'][$bundle] = ($stats[$today]['content'][$bundle] ?? 0) + 1;
    }
    $crawlerName = $crawlerInfo['name'];
    $hubId ??= $this->hubResolver->getHubId();
    $stats[$today]['hubs'][$hubId][$crawlerName] = ($stats[$today]['hubs'][$hubId][$crawlerName] ?? 0) + 1;
    $stats[$today]['crawlers'][$crawlerName] = ($stats[$today]['crawlers'][$crawlerName] ?? 0) + 1;
    $this->prune($stats);
    $this->state->set($key, $stats);
    Cache::invalidateTags(['aeo_hub_crawler_stats']);
  }

  /**
   * Returns crawler statistics.
   */
  public function getCrawlerStats(): array {
    $stats = $this->state->get('aeo_hub.llm_stats', []);
    $this->prune($stats);
    $this->state->set('aeo_hub.llm_stats', $stats);
    $total = $jsonld = $llmstxt = $sitemap = 0;
    $crawlerTotals = $contentTotals = [];
    foreach ($stats as $day) {
      $total += $day['total'] ?? 0;
      $jsonld += $day['jsonld'] ?? 0;
      $llmstxt += $day['llmstxt'] ?? 0;
      $sitemap += $day['sitemap'] ?? 0;
      foreach (($day['crawlers'] ?? []) as $name => $count) {
        $crawlerTotals[$name] = ($crawlerTotals[$name] ?? 0) + $count;
      }
    }
    foreach ($stats as $day) {
      foreach (($day['content'] ?? []) as $bundle => $count) {
        $contentTotals[$bundle] = ($contentTotals[$bundle] ?? 0) + $count;
      }
    }
    arsort($crawlerTotals);
    arsort($contentTotals);
    $days = count($stats);
    return [
      'total_requests' => $total,
      'total_jsonld' => $jsonld,
      'total_llmstxt' => $llmstxt,
      'total_sitemap' => $sitemap,
      'total_content' => array_sum($contentTotals),
      'content_breakdown' => $contentTotals,
      'tracked_days' => $days,
      'daily_average' => $days > 0 ? round($total / $days, 1) : 0,
      'crawler_breakdown' => $crawlerTotals,
      'last_7_days' => array_slice($stats, -7, 7, TRUE),
    ];
  }

  /**
   * Returns the latest crawl records.
   */
  public function getLatestCrawls(int $limit = 10): array {
    $stats = $this->state->get('aeo_hub.llm_stats', []);
    $this->prune($stats);
    $entries = [];
    krsort($stats);
    foreach ($stats as $date => $day) {
      foreach (($day['crawlers'] ?? []) as $crawlerName => $count) {
        for ($i = 0; $i < $count; $i++) {
          $entries[] = [
            'date' => $date,
            'endpoint' => 'tracked',
            'crawler' => $crawlerName,
          ];
          if (count($entries) >= $limit) {
            return $entries;
          }
        }
      }
    }
    return $entries;
  }

  /**
   * {@inheritdoc}
   */
  public function getHubCrawlerStats(): array {
    $stats = $this->state->get('aeo_hub.llm_stats', []);
    $this->prune($stats);
    $totals = [];
    foreach ($stats as $day) {
      foreach (($day['hubs'] ?? []) as $hubId => $crawlers) {
        foreach ($crawlers as $name => $count) {
          $totals[$hubId][$name] = ($totals[$hubId][$name] ?? 0) + $count;
        }
      }
    }
    ksort($totals);
    return $totals;
  }

  /**
   * Checks if an IP is private.
   */
  private function isPrivateIp(string $ip): bool {
    if ($ip === '127.0.0.1' || $ip === '::1') {
      return TRUE;
    }
    $long = ip2long($ip);
    if ($long === FALSE) {
      return FALSE;
    }
    return ($long >= ip2long('10.0.0.0') && $long <= ip2long('10.255.255.255'))
      || ($long >= ip2long('172.16.0.0') && $long <= ip2long('172.31.255.255'))
      || ($long >= ip2long('192.168.0.0') && $long <= ip2long('192.168.255.255'));
  }

  /**
   * Prunes old stats entries.
   */
  private function prune(array &$stats): void {
    $dates = array_keys($stats);
    sort($dates);
    while (count($dates) > 30) {
      unset($stats[array_shift($dates)]);
    }
  }

}
