<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Service;

use Drupal\aeo_hub\Exception\LlmException;
use Drupal\aeo_hub\Service\LlmClientInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\State\StateInterface;

final class ChatAnalyticsService implements ChatAnalyticsServiceInterface {

  public function __construct(
    private readonly Connection $database,
    private readonly LlmClientInterface $llmClient,
    private readonly StateInterface $state,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  public function getStats(int $days = 30): array {
    $start = \time() - ($days * 86400);

    $totals = $this->database->query(
      'SELECT COUNT(*) AS total, SUM(CASE WHEN answered_ok = 1 THEN 1 ELSE 0 END) AS answered, AVG(LENGTH(answer)) AS avg_len FROM {aeo_chat_log} WHERE timestamp >= :start',
      [':start' => $start]
    )->fetchAssoc();

    $totalQuestions = (int) ($totals['total'] ?? 0);
    $answeredCount = (int) ($totals['answered'] ?? 0);
    $successRate = $totalQuestions > 0
      ? round(($answeredCount / $totalQuestions) * 100, 1)
      : 0.0;
    $avgAnswerLength = (int) round((float) ($totals['avg_len'] ?? 0));

    $dailyRaw = $this->database->query(
      "SELECT FROM_UNIXTIME(timestamp, '%Y-%m-%d') AS date, COUNT(*) AS cnt FROM {aeo_chat_log} WHERE timestamp >= :start GROUP BY date ORDER BY date ASC",
      [':start' => $start]
    )->fetchAllAssoc('date', \PDO::FETCH_ASSOC);

    $daily = [];
    for ($i = $days - 1; $i >= 0; $i--) {
      $d = date('Y-m-d', \time() - ($i * 86400));
      $daily[] = ['date' => $d, 'count' => (int) ($dailyRaw[$d]['cnt'] ?? 0)];
    }

    $topQuestionsRaw = $this->database->query(
      'SELECT question_stem AS stem, COUNT(*) AS cnt, SUM(CASE WHEN answered_ok = 1 THEN 1 ELSE 0 END) AS ok_count FROM {aeo_chat_log} WHERE timestamp >= :start GROUP BY stem ORDER BY cnt DESC, stem ASC LIMIT 10',
      [':start' => $start]
    )->fetchAll(\PDO::FETCH_ASSOC);

    $topQuestions = [];
    foreach ($topQuestionsRaw as $row) {
      $rowCount = (int) ($row['cnt'] ?? 0);
      $rowOk = (int) ($row['ok_count'] ?? 0);
      $topQuestions[] = [
        'stem' => (string) ($row['stem'] ?? ''),
        'count' => $rowCount,
        'answered_ok_rate' => $rowCount > 0 ? round(($rowOk / $rowCount) * 100, 1) : 0.0,
      ];
    }

    $knowledgeGapsRaw = $this->database->query(
      'SELECT question_stem AS stem, COUNT(*) AS cnt FROM {aeo_chat_log} WHERE timestamp >= :start AND answered_ok = 0 GROUP BY stem ORDER BY cnt DESC, stem ASC LIMIT 10',
      [':start' => $start]
    )->fetchAll(\PDO::FETCH_ASSOC);

    $knowledgeGaps = [];
    foreach ($knowledgeGapsRaw as $row) {
      $knowledgeGaps[] = [
        'stem' => (string) ($row['stem'] ?? ''),
        'count' => (int) ($row['cnt'] ?? 0),
      ];
    }

    $sourceRows = $this->database->query(
      'SELECT sources FROM {aeo_chat_log} WHERE timestamp >= :start',
      [':start' => $start]
    )->fetchCol();

    $sourceTitles = [];
    foreach ($sourceRows as $json) {
      if ($json === NULL || $json === '') {
        continue;
      }
      try {
        $parsed = json_decode((string) $json, TRUE, 512, JSON_THROW_ON_ERROR);
      }
      catch (\JsonException) {
        continue;
      }
      if (!is_array($parsed)) {
        continue;
      }
      foreach ($parsed as $source) {
        $title = (string) ($source['title'] ?? '');
        if ($title === '') {
          continue;
        }
        $sourceTitles[$title] = ($sourceTitles[$title] ?? 0) + 1;
      }
    }
    arsort($sourceTitles);
    $topSources = [];
    $i = 0;
    foreach ($sourceTitles as $title => $hits) {
      $topSources[] = ['title' => $title, 'hits' => $hits];
      $i++;
      if ($i >= 10) {
        break;
      }
    }

    $now = \time();
    $currentEnd = $now;
    $currentStart = $now - (7 * 86400);
    $previousEnd = $currentStart;
    $previousStart = $previousEnd - (7 * 86400);

    $trendCurrent = (int) $this->database->query(
      'SELECT COUNT(*) FROM {aeo_chat_log} WHERE timestamp >= :start AND timestamp < :end',
      [':start' => $currentStart, ':end' => $currentEnd]
    )->fetchField();

    $trendPrevious = (int) $this->database->query(
      'SELECT COUNT(*) FROM {aeo_chat_log} WHERE timestamp >= :start AND timestamp < :end',
      [':start' => $previousStart, ':end' => $previousEnd]
    )->fetchField();

    return [
      'total_questions' => $totalQuestions,
      'answered_count' => $answeredCount,
      'success_rate' => $successRate,
      'avg_answer_length' => $avgAnswerLength,
      'daily' => $daily,
      'top_questions' => $topQuestions,
      'knowledge_gaps' => $knowledgeGaps,
      'top_sources' => $topSources,
      'trend' => ['current' => $trendCurrent, 'previous' => $trendPrevious],
    ];
  }

  public function generateBusinessReport(int $days = 30, bool $force = FALSE): array {
    $cacheKey = 'aeo_chat_report_' . date('Ymd') . '_' . $days . 'd';
    if (!$force) {
      $cached = $this->state->get($cacheKey);
      if ($cached !== NULL) {
        return $cached;
      }
    }

    $stats = $this->getStats($days);

    $topQuestionsLl = array_slice($stats['top_questions'], 0, 30);
    $knowledgeGapsLl = array_slice($stats['knowledge_gaps'], 0, 20);

    // Stems vor dem LLM-Prompt maskieren: lange Zahlenfolgen (IDs,
    // Bestellnummern) duerfen nicht an den US-Dienstleister (Audit S-P0.4).
    $maskIds = static fn (string $s): string => (string) preg_replace('/\b\d{4,}\b/', '[id]', $s);
    $topQuestionsLl = array_map(static function (array $q) use ($maskIds): array {
      $q['stem'] = $maskIds((string) ($q['stem'] ?? ''));
      return $q;
    }, $topQuestionsLl);
    $knowledgeGapsLl = array_map(static function (array $g) use ($maskIds): array {
      $g['stem'] = $maskIds((string) ($g['stem'] ?? ''));
      return $g;
    }, $knowledgeGapsLl);

    $now = \time();
    $input = [
      'period' => [
        'start' => date('Y-m-d', $now - ($days * 86400)),
        'end' => date('Y-m-d', $now),
      ],
      'total_questions' => $stats['total_questions'],
      'success_rate' => $stats['success_rate'],
      'trend' => $stats['trend'],
      'avg_answer_length' => $stats['avg_answer_length'],
      'daily_trend' => array_slice($stats['daily'], -7),
      'top_questions' => $topQuestionsLl,
      'knowledge_gaps' => $knowledgeGapsLl,
      'top_sources' => array_slice($stats['top_sources'], 0, 10),
    ];

    $config = $this->configFactory->get('aeo_hub.settings');
    $model = $config->get('chat_model') ?: 'mistralai/mistral-small-3.2-24b-instruct';

    $messages = [
      [
        'role' => 'system',
        'content' => 'Du bist ein Business-Analyst fuer einen Angel-Shop (Watercraft Baits, Karpfenangeln). Analysiere die Kunden-Chat-Daten und erstelle einen Business-Bericht.',
      ],
      [
        'role' => 'user',
        'content' => json_encode($input, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\nAnalysiere die Daten. Beruecksichtige auch den Trend (current vs previous), die taegliche Verteilung der letzten 7 Tage und die durchschnittliche Antwortlaenge bei deinen Empfehlungen. Antworte NUR als JSON-Objekt mit:\n- intent_categories: Top-5 Kategorien mit anteil % (z.B. Produkt, Zubereitung, Strategie, Preis, Sonstiges)\n- top_themes: Top-5 Kundenthemen mit begruendung\n- knowledge_gaps: Top-5 Wissensluecken mit content_empfehlung\n- product_interest: Welche Produkte werden gesucht, verkaufschance\n- sentiment: ueberwiegende Stimmung aus Fragen\n- recommendations: 3-5 konkrete Handlungsempfehlungen",
      ],
    ];

    try {
      $result = $this->llmClient->chat($messages, [
        'model' => $model,
        'temperature' => 0.1,
        'max_tokens' => 1200,
        'json_mode' => TRUE,
      ]);
      $decoded = json_decode($result['content'], TRUE, 512, JSON_THROW_ON_ERROR);
      if (!is_array($decoded)) {
        throw new \RuntimeException('LLM returned non-array JSON');
      }
      $report = [
        'report_type' => 'llm',
        'generated' => $now,
        'data' => $decoded,
      ];
    }
    catch (LlmException | \JsonException | \RuntimeException $e) {
      $this->logWarning('LLM business report failed: @msg', ['@msg' => $e->getMessage()]);

      $intentCategories = $this->keywordIntentCategories($topQuestionsLl);
      $report = [
        'report_type' => 'statistical_fallback',
        'generated' => $now,
        'data' => [
          'intent_categories' => $intentCategories,
          'recommendations' => [
            'Chat-Logs pruefen, Wissensluecken (knowledge_gaps) mit Inhalten schliessen',
          ],
        ],
      ];
    }

    $this->state->set($cacheKey, $report);
    $this->registerReportKey($cacheKey);
    $this->cleanupOldReportKeys();

    return $report;
  }

  /**
   * @param list<array{stem: string, count: int, answered_ok_rate: float}> $topQuestions
   *
   * @return list<array{category: string, share_pct: float}>
   */
  private function keywordIntentCategories(array $topQuestions): array {
    $keywords = [
      'Produkt' => ['boilie', 'pellet', 'tigernuss', 'haken', 'montage', 'rute', 'rolle', 'schnur', 'futter', 'attrakt', 'dip', 'popup', 'wafter', 'blei', 'vorschalt', 'mix', 'groundbait', 'bait', 'koeder'],
      'Zubereitung' => ['kochen', 'zubereiten', 'zubereitung', 'rezept', 'mischung', 'anmischen', 'aufbereiten', 'vorbereiten'],
      'Strategie' => ['winter', 'sommer', 'gewaesser', 'strategie', 'taktik', 'fischen', 'angel', 'platzwahl', 'wetter', 'temperatur', 'jahreszeit', 'fruhjahr', 'herbst', 'tiefe', 'ufer', 'vorkommen'],
      'Preis' => ['preis', 'kosten', 'geld', 'euro', 'guenstig', 'teuer', 'rabatt', 'angebot'],
    ];

    $categoryCounts = [];
    $categorizedCount = 0;

    foreach ($topQuestions as $q) {
      $stem = mb_strtolower($q['stem']);
      $matched = FALSE;
      foreach ($keywords as $cat => $terms) {
        foreach ($terms as $term) {
          if (mb_strpos($stem, $term) !== FALSE) {
            $categoryCounts[$cat] = ($categoryCounts[$cat] ?? 0) + $q['count'];
            $categorizedCount += $q['count'];
            $matched = TRUE;
            break 2;
          }
        }
      }
      if (!$matched) {
        $categoryCounts['Sonstiges'] = ($categoryCounts['Sonstiges'] ?? 0) + $q['count'];
        $categorizedCount += $q['count'];
      }
    }

    $total = $categorizedCount > 0 ? $categorizedCount : 1;
    $result = [];
    foreach ($categoryCounts as $cat => $cnt) {
      $result[] = ['category' => $cat, 'share_pct' => round(($cnt / $total) * 100, 1)];
    }

    usort($result, fn(array $a, array $b) => $b['share_pct'] <=> $a['share_pct']);

    return array_slice($result, 0, 5);
  }

  private function registerReportKey(string $key): void {
    $keys = $this->state->get('aeo_chat_report_keys', []);
    if (!is_array($keys)) {
      $keys = [];
    }
    $keys[] = $key;
    $this->state->set('aeo_chat_report_keys', array_unique($keys));
  }

  private function cleanupOldReportKeys(): void {
    $cutoff = date('Ymd', \time() - (7 * 86400));
    $keys = $this->state->get('aeo_chat_report_keys', []);
    if (!is_array($keys)) {
      return;
    }
    $remainingKeys = [];
    foreach ($keys as $key) {
      if (!str_starts_with($key, 'aeo_chat_report_')) {
        $remainingKeys[] = $key;
        continue;
      }
      $datePart = substr($key, strlen('aeo_chat_report_'));
      // Tages-Key: aeo_chat_report_YYYYMMDD_<days>d
      if (preg_match('/^\d{8}_\d{1,3}d$/', $datePart)) {
        $dateOnly = substr($datePart, 0, 8);
        if ($dateOnly < $cutoff) {
          $this->state->delete($key);
        }
        else {
          $remainingKeys[] = $key;
        }
        continue;
      }
      // Range-Key: aeo_chat_report_YYYY-MM-DD_YYYY-MM-DD (PDF-Export)
      if (preg_match('/^(\d{4}-\d{2}-\d{2})_(\d{4}-\d{2}-\d{2})$/', $datePart, $m)) {
        $toDate = str_replace('-', '', $m[2]);
        if ($toDate < $cutoff) {
          $this->state->delete($key);
        }
        else {
          $remainingKeys[] = $key;
        }
        continue;
      }
      $remainingKeys[] = $key;
    }
    $this->state->set('aeo_chat_report_keys', $remainingKeys);
  }

  private function logWarning(string $message, array $context = []): void {
    \Drupal::logger('aeo_analytics')->warning($message, $context);
  }

}