<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Service;

use Drupal\aeo_hub\Exception\LlmException;
use Drupal\aeo_hub\Service\LlmClientInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Statement\FetchAs;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Queue\QueueFactory;
use Drupal\Core\State\StateInterface;

/**
 * Service for chat analytics and business reporting.
 */
final class ChatAnalyticsService implements ChatAnalyticsServiceInterface {

  /**
   * State-Key des letzten erfolgreichen LLM-Tagesberichts.
   */
  private const LAST_GOOD_KEY = 'aeo_chat_report_last_good';

  /**
   * Maximale Fehlversuche des LLM-Tagesberichts pro Tag.
   */
  private const MAX_DAILY_FAILURES = 3;

  /**
   * Lock-Name fuer das Einreihen in die Report-Queue.
   */
  private const ENQUEUE_LOCK = 'aeo_chat_report_enqueue';

  public function __construct(
    private readonly Connection $database,
    private readonly LlmClientInterface $llmClient,
    private readonly StateInterface $state,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly LoggerChannelFactoryInterface $loggerFactory,
    private readonly QueueFactory $queueFactory,
    private readonly LockBackendInterface $lock,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getStats(int $days = 30): array {
    $start = \time() - ($days * 86400);
    return $this->queryStats($start, \time(), $days);
  }

  /**
   * Gets statistics for a date range (PDF export, Audit-P0-1). $from/$to as Y-m-d (inclusive).
   */
  public function getStatsForRange(string $from, string $to): array {
    $start = strtotime($from . ' 00:00:00');
    $end = strtotime($to . ' 23:59:59');
    if ($start === FALSE || $end === FALSE || $end < $start) {
      return [];
    }
    $days = (int) ceil(($end - $start + 1) / 86400);
    return $this->queryStats($start, $end, $days);
  }

  /**
   * Queries chat statistics for a given time range.
   */
  private function queryStats(int $start, int $end, int $days): array {
    try {
      return $this->queryStatsRaw($start, $end, $days);
    }
    catch (\Throwable $e) {
      $this->loggerFactory->get('aeo_analytics')->error('queryStats fehlgeschlagen: @msg', ['@msg' => $e->getMessage()]);
      return [];
    }
  }

  /**
   * Roh-DB-Abfrage — nur ueber queryStats() (mit Absicherung) aufrufen.
   */
  private function queryStatsRaw(int $start, int $end, int $days): array {
    $totals = $this->database->query(
      'SELECT COUNT(*) AS total, SUM(CASE WHEN answered_ok = 1 THEN 1 ELSE 0 END) AS answered, SUM(CASE WHEN degraded = 1 THEN 1 ELSE 0 END) AS degraded, AVG(LENGTH(answer)) AS avg_len, SUM(tokens) AS total_tokens FROM {aeo_chat_log} WHERE timestamp >= :start AND timestamp <= :end',
      [':start' => $start, ':end' => $end]
    )->fetchAssoc();

    $totalQuestions = (int) ($totals['total'] ?? 0);
    $answeredCount = (int) ($totals['answered'] ?? 0);
    $degradedCount = (int) ($totals['degraded'] ?? 0);
    $successRate = $totalQuestions > 0
      ? round(($answeredCount / $totalQuestions) * 100, 1)
      : 0.0;
    $avgAnswerLength = (int) round((float) ($totals['avg_len'] ?? 0));
    $totalTokens = (int) ($totals['total_tokens'] ?? 0);
    // B3: Modellabhängiger Mischpreis statt Festpreis. GLM 5.3 (OpenRouter-
    // Katalog 17.12.2026): prompt $0,07/M, completion $1,4/M; Mischung ~85/15.
    $cost = round($totalTokens / 1000000 * 0.27, 2);

    $dailyRaw = $this->database->query(
      "SELECT FROM_UNIXTIME(timestamp, '%Y-%m-%d') AS date, COUNT(*) AS cnt FROM {aeo_chat_log} WHERE timestamp >= :start AND timestamp <= :end GROUP BY date ORDER BY date ASC",
      [':start' => $start, ':end' => $end]
    )->fetchAllAssoc('date', FetchAs::Associative);

    $daily = [];
    for ($i = $days - 1; $i >= 0; $i--) {
      $d = date('Y-m-d', $end - ($i * 86400));
      $daily[] = ['date' => $d, 'count' => (int) ($dailyRaw[$d]['cnt'] ?? 0)];
    }

    $hourlyRaw = $this->database->query(
      "SELECT FROM_UNIXTIME(timestamp, '%H') AS hour, COUNT(*) AS cnt FROM {aeo_chat_log} WHERE timestamp >= :start AND timestamp <= :end GROUP BY hour ORDER BY hour ASC",
      [':start' => $start, ':end' => $end]
    )->fetchAll(FetchAs::Associative);
    $hourly = [];
    foreach ($hourlyRaw as $h) {
      $hourly[] = ['hour' => (int) $h['hour'], 'count' => (int) $h['cnt']];
    }

    $topQuestionsRaw = $this->database->query(
      'SELECT question_stem AS stem, COUNT(*) AS cnt, SUM(CASE WHEN answered_ok = 1 THEN 1 ELSE 0 END) AS ok_count FROM {aeo_chat_log} WHERE timestamp >= :start AND timestamp <= :end GROUP BY stem ORDER BY cnt DESC, stem ASC LIMIT 10',
      [':start' => $start, ':end' => $end]
    )->fetchAll(FetchAs::Associative);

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
      'SELECT question_stem AS stem, COUNT(*) AS cnt FROM {aeo_chat_log} WHERE timestamp >= :start AND timestamp <= :end AND answered_ok = 0 AND degraded = 0 GROUP BY stem ORDER BY cnt DESC, stem ASC LIMIT 10',
      [':start' => $start, ':end' => $end]
    )->fetchAll(FetchAs::Associative);

    $knowledgeGaps = [];
    foreach ($knowledgeGapsRaw as $row) {
      $knowledgeGaps[] = [
        'stem' => (string) ($row['stem'] ?? ''),
        'count' => (int) ($row['cnt'] ?? 0),
      ];
    }

    $sourceRows = $this->database->query(
      'SELECT sources FROM {aeo_chat_log} WHERE timestamp >= :start AND timestamp <= :end LIMIT 5000',
      [':start' => $start, ':end' => $end]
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

    // Trend: aktuelle vs vorherige Woche relativ zum BEREICH (falls Bereich
    // >= 7 Tage), sonst relativ zu now (Kurzzeitbereiche).
    $rangeDays = (int) round(($end - $start) / 86400);
    $currentEnd = $end;
    $currentStart = $start;
    $previousEnd = $start;
    $previousStart = $start - ($end - $start);

    $trendCurrent = (int) $this->database->query(
      'SELECT COUNT(*) FROM {aeo_chat_log} WHERE timestamp >= :start AND timestamp <= :end',
      [':start' => $currentStart, ':end' => $currentEnd]
    )->fetchField();

    $trendPrevious = (int) $this->database->query(
      'SELECT COUNT(*) FROM {aeo_chat_log} WHERE timestamp >= :start AND timestamp <= :end',
      [':start' => $previousStart, ':end' => $previousEnd]
    )->fetchField();

    return [
      'total_questions' => $totalQuestions,
      'answered_count' => $answeredCount,
      'degraded_count' => $degradedCount,
      'success_rate' => $successRate,
      'avg_answer_length' => $avgAnswerLength,
      'total_tokens' => $totalTokens,
      'cost_estimate' => $cost,
      'daily' => $daily,
      'hourly' => $hourly,
      'top_questions' => $topQuestions,
      'knowledge_gaps' => $knowledgeGaps,
      'top_sources' => $topSources,
      'trend' => ['current' => $trendCurrent, 'previous' => $trendPrevious],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function generateBusinessReport(int $days = 30, bool $force = FALSE): array {
    $stats = $this->getStats($days);
    $now = \time();
    return $this->generateReport($stats, $this->dailyKey($days), $force, TRUE, $now - ($days * 86400), $now);
  }

  /**
   * {@inheritdoc}
   */
  public function getReportStatus(): array {
    $today = $this->state->get($this->dailyKey(30));
    $lastGood = $this->state->get(self::LAST_GOOD_KEY);
    $report = $today ?? $lastGood ?? $this->state->get($this->variantKey($this->dailyKey(30), 'fallback'));
    $generated = isset($report['generated']) ? (int) $report['generated'] : NULL;
    return [
      'fresh' => $today !== NULL,
      'stale' => $today === NULL && $lastGood !== NULL,
      'age_hours' => $generated === NULL ? NULL : $this->ageHours($generated),
      'generated' => $generated,
      'report_type' => $report['report_type'] ?? NULL,
    ];
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   Bericht mit is_stale und age_hours.
   */
  public function getStaleOrQuick(): array {
    $report = $this->state->get($this->dailyKey(30));
    $isStale = FALSE;
    if ($report === NULL) {
      $this->enqueueReport();
      $report = $this->state->get(self::LAST_GOOD_KEY);
      $isStale = $report !== NULL;
      // Ohne guten Stand: gespeicherter Ersatz, sonst ad hoc (nicht cachen).
      $report ??= $this->state->get($this->variantKey($this->dailyKey(30), 'fallback'))
        ?? $this->buildStatisticalReport($this->getStats(30));
    }
    return $report + [
      'is_stale' => $isStale,
      'age_hours' => $this->ageHours((int) $report['generated']),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function enqueueReport(bool $force = FALSE): bool {
    // Guenstige Vorpruefung, damit der Normalfall ohne Lock auskommt.
    if (!$this->needsEnqueue($force)) {
      return FALSE;
    }
    // Pruefen und Setzen des Pending-Flags nur unter Lock (N17).
    if (!$this->lock->acquire(self::ENQUEUE_LOCK)) {
      return FALSE;
    }
    try {
      // Ein paralleler Request kann inzwischen geschrieben haben.
      $this->state->resetCache();
      if (!$this->needsEnqueue($force)) {
        return FALSE;
      }
      $date = date('Ymd');
      if ($this->queueFactory->get('aeo_analytics_chat_report')->createItem(['date' => $date]) === FALSE) {
        return FALSE;
      }
      $this->state->set('aeo_chat_report_pending_' . $date, TRUE);
      return TRUE;
    }
    finally {
      $this->lock->release(self::ENQUEUE_LOCK);
    }
  }

  /**
   * Prueft, ob fuer heute ein Queue-Eintrag angelegt werden soll.
   */
  private function needsEnqueue(bool $force): bool {
    // Der Worker haette nichts zu tun: LLM-Bericht da oder Versuche verbraucht.
    $key = $this->dailyKey(30);
    if (($this->state->get($key)['report_type'] ?? NULL) === 'llm' || $this->failureCount($key) >= self::MAX_DAILY_FAILURES) {
      return FALSE;
    }
    return $force || $this->state->get('aeo_chat_report_pending_' . date('Ymd')) === NULL;
  }

  /**
   * State-Key des heutigen Berichts.
   */
  private function dailyKey(int $days): string {
    return 'aeo_chat_report_' . date('Ymd') . '_' . $days . 'd';
  }

  /**
   * Nebenschluessel eines Tagesberichts ('fallback' oder 'retries').
   *
   * Aus dem Tagesschluessel abgeleitet, damit das Datum auch dann passt, wenn
   * der LLM-Aufruf ueber Mitternacht laeuft.
   */
  private function variantKey(string $dailyKey, string $variant): string {
    return str_replace('aeo_chat_report_', 'aeo_chat_report_' . $variant . '_', $dailyKey);
  }

  /**
   * Anzahl der fehlgeschlagenen LLM-Versuche zu einem Tagesschluessel.
   */
  private function failureCount(string $dailyKey): int {
    return (int) $this->state->get($this->variantKey($dailyKey, 'retries'), 0);
  }

  /**
   * Alter in vollen Stunden.
   */
  private function ageHours(int $generated): int {
    return (int) floor(max(0, \time() - $generated) / 3600);
  }

  /**
   * Generates a business report for a date range (PDF export, Audit-P0-1). Cache-key: aeo_chat_report_<from>_<to> (Cleanup in cleanupOldReportKeys).
   */
  public function generateBusinessReportForRange(string $from, string $to, bool $force = FALSE): array {
    $cacheKey = 'aeo_chat_report_' . $from . '_' . $to;
    $stats = $this->getStatsForRange($from, $to);
    $start = (int) strtotime($from . ' 00:00:00');
    $end = (int) strtotime($to . ' 23:59:59');
    return $this->generateReport($stats, $cacheKey, $force, FALSE, $start, $end);
  }

  /**
   * Generates a report from stats, with caching.
   *
   * Ein vorhandener LLM-Bericht wird nie ueberschrieben, auch nicht mit $force.
   * Bei Tagesberichten ($isDaily) landet ein Ersatzbericht unter eigenem
   * Schluessel, und nach MAX_DAILY_FAILURES Fehlschlaegen ruht das LLM.
   * Ein Ersatzbericht fuer einen Zeitraum wird gar nicht gespeichert.
   * $start und $end begrenzen die Beispielantworten im Prompt.
   */
  private function generateReport(array $stats, string $cacheKey, bool $force, bool $isDaily, int $start, int $end): array {
    $cached = $this->state->get($cacheKey);
    // Zeitraum-Export: ein frueher gecachter Ersatzbericht zaehlt nicht.
    if ($cached !== NULL && (($cached['report_type'] ?? NULL) === 'llm' || ($isDaily && !$force))) {
      return $cached;
    }
    if ($isDaily && $this->failureCount($cacheKey) >= self::MAX_DAILY_FAILURES) {
      return $this->state->get($this->variantKey($cacheKey, 'fallback')) ?? $this->buildStatisticalReport($stats);
    }

    $topQuestionsLl = $this->maskStems(array_slice($stats['top_questions'] ?? [], 0, 30));
    $knowledgeGapsLl = $this->maskStems(array_slice($stats['knowledge_gaps'] ?? [], 0, 20));

    $daily = $stats['daily'] ?? [];
    $periodStart = !empty($daily) ? $daily[0]['date'] : date('Y-m-d');
    $periodEnd = !empty($daily) ? $daily[count($daily) - 1]['date'] : date('Y-m-d');

    $now = \time();
    $input = [
      'period' => [
        'start' => $periodStart,
        'end' => $periodEnd,
      ],
      'total_questions' => $stats['total_questions'] ?? 0,
      'success_rate' => $stats['success_rate'] ?? 0,
      'trend' => $stats['trend'] ?? ['current' => 0, 'previous' => 0],
      'avg_answer_length' => $stats['avg_answer_length'] ?? 0,
      'total_tokens' => $stats['total_tokens'] ?? 0,
      'cost_estimate' => $stats['cost_estimate'] ?? 0,
      'daily_trend' => array_slice($daily, -7),
      'top_questions' => $topQuestionsLl,
      'knowledge_gaps' => $knowledgeGapsLl,
      'top_sources' => array_slice($stats['top_sources'] ?? [], 0, 10),
    ];

    // FIX-R6-02: Letzte 15 beantwortete Antworten des Zeitraums ins Prompt.
    $answerSamples = [];
    foreach ($this->database->query(
      'SELECT question_stem, answer FROM {aeo_chat_log} WHERE answered_ok = 1 AND timestamp >= :start AND timestamp <= :end ORDER BY timestamp DESC LIMIT 15',
      [':start' => $start, ':end' => $end]
    )->fetchAll(FetchAs::Associative) as $row) {
      $stem = $this->maskIds((string) ($row['question_stem'] ?? ''));
      $answer = $this->maskIds((string) ($row['answer'] ?? ''));
      // Zeichenweise kuerzen: Byte-Schnitte zerlegen Umlaute und Emojis.
      if (mb_strlen($answer, 'UTF-8') > 300) {
        $answer = mb_substr($answer, 0, 300, 'UTF-8') . '...';
      }
      $answerSamples[] = ['question_stem' => $stem, 'answer_excerpt' => $answer];
    }
    $input['answer_samples'] = $answerSamples;

    $config = $this->configFactory->get('aeo_hub.settings');
    $model = $config->get('chat_model') ?: 'mistralai/mistral-small-3.2-24b-instruct';

    try {
      // Im try: kaputtes UTF-8 fuehrt zum Fallback statt zu leerem Prompt.
      $messages = [
        [
          'role' => 'system',
          'content' => 'Du bist ein Business-Analyst fuer einen Angel-Shop (Watercraft Baits, Karpfenangeln). Analysiere die Kunden-Chat-Daten und erstelle einen Business-Bericht.',
        ],
        [
          'role' => 'user',
          'content' => json_encode($input, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n\nAnalysiere die Daten. Beruecksichtige auch den Trend (current vs previous), die taegliche Verteilung der letzten 7 Tage und die durchschnittliche Antwortlaenge bei deinen Empfehlungen. answer_samples = echte Antworten des Chat-Bots — bewerte deren Antwort-Güte in knowledge_gaps/recommendations. Antworte NUR als JSON-Objekt mit:\n- intent_categories: EXAKT 5 Kategorien mit anteil % — verwende NUR diese feste Liste: Produkt, Zubereitung, Strategie, Preis, Sonstiges (jede mit share_pct, Summe ~100)\n- top_themes: Top-5 Kundenthemen mit begruendung\n- knowledge_gaps: Top-5 Wissensluecken mit content_empfehlung\n- product_interest: Welche Produkte werden gesucht, verkaufschance\n- sentiment: ueberwiegende Stimmung aus Fragen\n- recommendations: 3-5 konkrete Handlungsempfehlungen",
        ],
      ];

      $result = $this->llmClient->chat($messages, [
        'model' => $model,
        'temperature' => 0.1,
        // Reasoning zaehlt mit: 2048 endete mit leerem oder halbem JSON,
        // vollstaendige Berichte brauchten 5200-6500 Tokens und bis 40 s.
        // 6500 wurde live am 29.12.2026 ABGESCHNITTEN (finish_reason length,
        // "Antwort am Token-Limit abgeschnitten") -> 8000 als bewaehrter Wert.
        'max_tokens' => 8000,
        'timeout' => 90,
        'json_mode' => TRUE,
      ]);
      if (($result['finish_reason'] ?? '') === 'length') {
        throw new \RuntimeException('Antwort am Token-Limit abgeschnitten');
      }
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

      $report = $this->buildStatisticalReport($stats);
    }

    if (!$isDaily && $report['report_type'] !== 'llm') {
      return $report;
    }

    $storeKey = $cacheKey;
    if ($isDaily && $report['report_type'] !== 'llm') {
      $storeKey = $this->variantKey($cacheKey, 'fallback');
      $retriesKey = $this->variantKey($cacheKey, 'retries');
      $this->state->set($retriesKey, $this->failureCount($cacheKey) + 1);
      $this->registerReportKey($retriesKey);
    }
    $this->state->set($storeKey, $report);
    // Nur Tagesberichte (30d), nicht den Zeitraum-Export.
    if ($report['report_type'] === 'llm' && str_ends_with($cacheKey, '_30d')) {
      $this->state->set(self::LAST_GOOD_KEY, $report);
    }
    $this->registerReportKey($storeKey);
    $this->cleanupOldReportKeys();

    return $report;
  }

  /**
   * Maskiert lange Zahlenfolgen (IDs, Bestellnummern).
   */
  private function maskIds(string $text): string {
    return (string) preg_replace('/\b\d{4,}\b/', '[id]', $text);
  }

  /**
   * Maskiert die Stems einer Fragenliste.
   *
   * Vor dem LLM-Prompt noetig: IDs duerfen nicht an den US-Dienstleister
   * (Audit S-P0.4).
   *
   * @param list<array<string, mixed>> $rows
   *   Zeilen mit Schluessel 'stem'.
   *
   * @return list<array<string, mixed>>
   *   Zeilen mit maskiertem Stem.
   */
  private function maskStems(array $rows): array {
    return array_map(function (array $row): array {
      $row['stem'] = $this->maskIds((string) ($row['stem'] ?? ''));
      return $row;
    }, $rows);
  }

  /**
   * Vollwertiger statistischer Fallback ohne LLM.
   *
   * ALLE Sektionen deterministisch aus den Stats - kein "leerer" Bericht
   * (Philipp-Feedback 05.08.).
   *
   * @param array<string, mixed> $stats
   *   Ergebnis von getStats().
   *
   * @return array<string, mixed>
   *   Bericht mit report_type, generated und data.
   */
  private function buildStatisticalReport(array $stats): array {
    $topQuestions = $this->maskStems(array_slice($stats['top_questions'] ?? [], 0, 30));
    $gaps = $this->maskStems(array_slice($stats['knowledge_gaps'] ?? [], 0, 20));
    return [
      'report_type' => 'statistical_fallback',
      'generated' => \time(),
      'data' => [
        'intent_categories' => $this->keywordIntentCategories($topQuestions),
        'top_themes' => $this->fallbackTopThemes($topQuestions),
        'product_interest' => $this->fallbackProductInterest($topQuestions),
        'sentiment' => $this->fallbackSentiment($topQuestions, $stats),
        'knowledge_gaps' => $this->fallbackKnowledgeGaps($gaps),
        'recommendations' => $this->fallbackRecommendations($topQuestions, $gaps, $stats),
      ],
    ];
  }

  /**
   * Heuristic sentiment analysis from answered_ok_rate and keyword signals.
   *
   * @param list<array{stem: string, count: int, answered_ok_rate: float}> $topQuestions
   *   The top questions with stems, counts and answer rates.
   * @param array<string, mixed> $stats
   *   The statistics array with success_rate.
   *
   * @return string
   *   The sentiment description.
   */
  private function fallbackSentiment(array $topQuestions, array $stats): string {
    $rate = (float) ($stats['success_rate'] ?? 0);
    $negativeKeywords = ['problem', 'geht nicht', 'fehler', 'kaputt', 'ärger', 'reklamation', 'teuer'];
    $positiveKeywords = ['danke', 'super', 'gut', 'toll'];

    $negHits = 0;
    $posHits = 0;
    foreach ($topQuestions as $q) {
      $stem = mb_strtolower((string) ($q['stem'] ?? ''));
      foreach ($negativeKeywords as $kw) {
        if (mb_strpos($stem, $kw) !== FALSE) {
          $negHits += (int) ($q['count'] ?? 0);
          break;
        }
      }
      foreach ($positiveKeywords as $kw) {
        if (mb_strpos($stem, $kw) !== FALSE) {
          $posHits += (int) ($q['count'] ?? 0);
          break;
        }
      }
    }

    if ($rate >= 70 && $negHits === 0) {
      return 'Überwiegend positiv: Die Kunden sind mit den Antworten zufrieden (Beantwortungsquote ' . number_format($rate, 1, ',', '.') . ' %) und es gibt kaum negative Signalwörter in den Fragen.';
    }
    if ($rate < 50 || $negHits > $posHits * 3) {
      return 'Eher negativ: Die Beantwortungsquote liegt bei ' . number_format($rate, 1, ',', '.') . ' %, und es häufen sich Formulierungen wie „Problem", „Fehler" oder „Reklamation" in den Anfragen. Hier besteht dringender Handlungsbedarf.';
    }
    if ($rate >= 50 && $rate < 70) {
      return 'Gemischt, tendenziell sachlich: Die Beantwortungsquote (' . number_format($rate, 1, ',', '.') . ' %) liegt im mittleren Bereich. Die Kunden fragen gezielt nach, teils mit kritischen Untertönen. Verbesserung der Wissensbasis empfohlen.';
    }
    return 'Überwiegend sachlich und produktbezogen: Die Kunden fragen gezielt nach Produkten, Zubereitung und Angel-Strategien.';
  }

  /**
   * Categorizes questions by intent using keyword matching.
   *
   * @param list<array{stem: string, count: int, answered_ok_rate: float}> $topQuestions
   *   The top questions with stems, counts and answer rates.
   *
   * @return list<array{category: string, share_pct: float}>
   *   The intent categories with share percentages.
   */
  private function keywordIntentCategories(array $topQuestions): array {
    $keywords = [
      'Produkt' => [
        'boilie', 'pellet', 'tigernuss', 'haken', 'montage', 'rute',
        'rolle', 'schnur', 'futter', 'attrakt', 'dip', 'popup', 'wafter',
        'blei', 'vorschalt', 'mix', 'groundbait', 'bait', 'koeder',
      ],
      'Zubereitung' => [
        'kochen', 'zubereiten', 'zubereitung', 'rezept', 'mischung',
        'anmischen', 'aufbereiten', 'vorbereiten',
      ],
      'Strategie' => [
        'winter', 'sommer', 'gewaesser', 'strategie', 'taktik', 'fischen',
        'angel', 'platzwahl', 'wetter', 'temperatur', 'jahreszeit',
        'fruhjahr', 'herbst', 'tiefe', 'ufer', 'vorkommen',
      ],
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

  /**
   * Fallback top themes from the most frequent question stems (deterministic, no LLM).
   *
   * @param list<array{stem: string, count: int, answered_ok_rate: float}> $topQuestions
   *   The top questions with stems, counts and answer rates.
   *
   * @return list<string>
   *   The top themes list.
   */
  private function fallbackTopThemes(array $topQuestions): array {
    $themes = [];
    foreach (array_slice($topQuestions, 0, 5) as $q) {
      $stem = trim((string) ($q['stem'] ?? ''));
      if ($stem === '') {
        continue;
      }
      $count = (int) ($q['count'] ?? 0);
      $rate = (float) ($q['answered_ok_rate'] ?? 0);
      $themes[] = $stem . ' (' . $count . '× Anfragen, Beantwortungsquote ' . number_format($rate, 1, ',', '.') . ' %)';
    }
    return $themes;
  }

  /**
   * Fallback knowledge gaps: stem + generic content recommendation.
   *
   * @param list<array{stem: string, count: int}> $gaps
   *   The knowledge gaps with stems and counts.
   *
   * @return list<array{stem: string, count: int, content_empfehlung: string}>
   *   The knowledge gaps with recommendations.
   */
  private function fallbackKnowledgeGaps(array $gaps): array {
    $result = [];
    foreach (array_slice($gaps, 0, 10) as $g) {
      $stem = trim((string) ($g['stem'] ?? ''));
      if ($stem === '') {
        continue;
      }
      $result[] = [
        'stem' => $stem,
        'count' => (int) ($g['count'] ?? 0),
        'content_empfehlung' => 'Erstellen Sie einen Leitfaden bzw. Artikel zu „' . $stem . '" (FAQ-Eintrag oder Blog) — der Chat kann diese Frage aktuell nicht beantworten.',
      ];
    }
    return $result;
  }

  /**
   * Fallback product interest: keyword matching on product terms.
   *
   * @param list<array{stem: string, count: int, answered_ok_rate: float}> $topQuestions
   *   The top questions with stems, counts and answer rates.
   */
  private function fallbackProductInterest(array $topQuestions): string {
    $products = [
      'Boilies' => ['boilie', 'boilies'],
      'Pellets' => ['pellet', 'pellets'],
      'Tigernüsse' => ['tigernuss', 'tigernuesse'],
      'Spod-Mix' => ['spod', 'spomb'],
      'Grundfutter/Mixe' => ['futter', 'mix', 'groundbait'],
      'Haken/Montagen' => ['haken', 'montage', 'vorschalt'],
      'Ruten/Rollen' => ['rute', 'rolle', 'schnur'],
      'Dips/Attraktoren' => ['dip', 'attrakt', 'popup', 'wafter'],
    ];
    $hits = [];
    foreach ($topQuestions as $q) {
      $stem = mb_strtolower((string) ($q['stem'] ?? ''));
      foreach ($products as $label => $terms) {
        foreach ($terms as $term) {
          if (mb_strpos($stem, $term) !== FALSE) {
            $hits[$label] = ($hits[$label] ?? 0) + (int) ($q['count'] ?? 0);
            break;
          }
        }
      }
    }
    if (empty($hits)) {
      return 'Keine eindeutigen Produktnennungen in den Anfragen erkannt.';
    }
    arsort($hits);
    $top = array_slice($hits, 0, 4, TRUE);
    $parts = [];
    foreach ($top as $label => $count) {
      $parts[] = $label . ' (' . $count . '×)';
    }
    return 'Hauptinteresse an: ' . implode(', ', $parts) . '. Diese Produkte werden in den Chat-Anfragen am häufigsten gesucht.';
  }

  /**
   * Fallback recommendations: concrete, data-driven action items.
   *
   * @param list<array{stem: string, count: int, answered_ok_rate: float}> $topQuestions
   *   The top questions with stems, counts and answer rates.
   * @param list<array{stem: string, count: int}> $gaps
   *   The knowledge gaps with stems and counts.
   * @param array<string, mixed> $stats
   *   The statistics array with success_rate.
   *
   * @return list<string>
   *   The recommendation strings.
   */
  private function fallbackRecommendations(array $topQuestions, array $gaps, array $stats): array {
    $recs = [];
    if (!empty($gaps)) {
      $gapStems = array_values(array_filter(
        array_map(static fn (array $g): string => (string) ($g['stem'] ?? ''), array_slice($gaps, 0, 3)),
        static fn (string $s): bool => trim($s) !== ''
      ));
      if (!empty($gapStems)) {
        $recs[] = 'Wissenslücken schließen: Erstellen Sie Inhalte zu ' . implode(', ', array_map(static fn (string $s): string => '„' . $s . '"', $gapStems)) . ' — diese Fragen bleiben aktuell unbeantwortet.';
      }
    }
    $topStem = !empty($topQuestions) ? (string) $topQuestions[0]['stem'] : '';
    if ($topStem !== '') {
      $recs[] = 'Häufigste Anfrage „' . $topStem . '" vertieft beantworten (Blog/FAQ) — hohe Nachfrage, direkt adressierbar.';
    }
    $productInterest = $this->fallbackProductInterest($topQuestions);
    if (!str_starts_with($productInterest, 'Keine')) {
      $recs[] = 'Produktnachfrage bedienen: ' . $productInterest;
    }
    $rate = (float) ($stats['success_rate'] ?? 0);
    if ($rate > 0 && $rate < 70) {
      $recs[] = 'Beantwortungsquote (' . number_format($rate, 1, ',', '.') . ' %) liegt unter dem Ziel von 70 % — Wissensbasis ausbauen.';
    }
    elseif ($rate >= 70) {
      $recs[] = 'Beantwortungsquote (' . number_format($rate, 1, ',', '.') . ' %) erreicht das Ziel von 70 % — Fokus auf neue Themen/Produktempfehlungen.';
    }
    $recs[] = 'Wöchentlich prüfen: neue Fragen, Wissenslücken und Produktinteresse im KI-Chat-Dashboard verfolgen.';
    return $recs;
  }

  /**
   * Registers a report cache key for cleanup tracking.
   */
  private function registerReportKey(string $key): void {
    $keys = $this->state->get('aeo_chat_report_keys', []);
    if (!is_array($keys)) {
      $keys = [];
    }
    $keys[] = $key;
    $this->state->set('aeo_chat_report_keys', array_unique($keys));
  }

  /**
   * Cleans up report cache keys older than 7 days.
   *
   * Zeitraum-Berichte altern ab ihrer Erzeugung, nicht ab dem Bis-Datum.
   */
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
      // Tages-Key: aeo_chat_report_[fallback_|retries_]YYYYMMDD_<days>d.
      if (preg_match('/^(?:(?:fallback|retries)_)?(\d{8})_\d{1,3}d$/', $datePart, $m)) {
        if ($m[1] < $cutoff) {
          $this->state->delete($key);
        }
        else {
          $remainingKeys[] = $key;
        }
        continue;
      }
      // Range-Key: aeo_chat_report_YYYY-MM-DD_YYYY-MM-DD (PDF-Export)
      if (preg_match('/^\d{4}-\d{2}-\d{2}_\d{4}-\d{2}-\d{2}$/', $datePart)) {
        $generated = (int) ($this->state->get($key)['generated'] ?? 0);
        if ($generated < \time() - (7 * 86400)) {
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

  /**
   * Logs a warning via the analytics logger channel.
   */
  private function logWarning(string $message, array $context = []): void {
    $this->loggerFactory->get('aeo_analytics')->warning($message, $context);
  }

}
