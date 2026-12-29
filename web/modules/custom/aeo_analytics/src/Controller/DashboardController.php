<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Controller;

use Drupal\aeo_hub\Service\AiRateLimit;
use Drupal\Core\Access\CsrfTokenGenerator;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Render\Markup;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\aeo_analytics\Form\ChatRefreshForm;
use Drupal\aeo_analytics\Form\ChatReportPdfForm;
use Drupal\aeo_analytics\Service\ChatAnalyticsServiceInterface;
use Drupal\aeo_sov\Service\SovAggregatorInterface;
use Drupal\aeo_analytics\Service\DashboardDataServiceInterface;
use Drupal\Core\Url;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Controller for the AEO dashboard.
 */
final class DashboardController extends ControllerBase {

  public function __construct(
    private readonly DashboardDataServiceInterface $dashboardData,
    private readonly SovAggregatorInterface $sovAggregator,
    private readonly DateFormatterInterface $dateFormatter,
    private readonly ConfigFactoryInterface $aeoConfigFactory,
    private readonly LoggerInterface $logger,
    private readonly TimeInterface $time,
    EntityTypeManagerInterface $entity_type_manager,
    private readonly ChatAnalyticsServiceInterface $chatAnalytics,
    private readonly CsrfTokenGenerator $csrfTokenGenerator,
    private readonly RendererInterface $renderer,
    private readonly AiRateLimit $rateLimit,
  ) {
    $this->entityTypeManager = $entity_type_manager;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('aeo_analytics.dashboard_data'),
      $container->get('aeo_sov.sov_aggregator'),
      $container->get('date.formatter'),
      $container->get('config.factory'),
      $container->get('logger.factory')->get('aeo_analytics'),
      $container->get('datetime.time'),
      $container->get('entity_type.manager'),
      $container->get('aeo_analytics.chat_analytics'),
      $container->get('csrf_token'),
      $container->get('renderer'),
      $container->get('aeo_hub.ai_rate_limit'),
    );
  }

  /**
   * Builds the main dashboard page.
   */
  public function dashboard(): array {
    $data = $this->dashboardData->buildDashboardData();

    $build = [
      '#type' => 'container',
      '#attributes' => ['class' => ['aeo-dashboard']],
      'stats' => [
        '#type' => 'details',
        '#title' => $this->t('Übersicht'),
        '#open' => TRUE,
        'table' => $this->buildStatsTable($data['stats']),
      ],
      'score' => [
        '#type' => 'details',
        '#title' => $this->t('Score-Verteilung'),
        '#open' => TRUE,
        'table' => $this->buildScoreTable($data['scoreDistribution'], $data['stats']),
      ],
      'sov' => $this->buildSovSection(),
      'crawler' => [
        '#type' => 'details',
        '#title' => $this->t('Crawler-Aktivität'),
        '#open' => TRUE,
        'table' => $this->buildCrawlerTable($data['crawlerStats']),
        '#cache' => ['tags' => ['aeo_hub_crawler_stats']],
      ],
      'llm' => $this->buildLlmSection($data['llmStats'] ?? [], $data['llmRecords'] ?? []),
      'chat_analytics' => $this->buildChatAnalyticsSection($data['chatAnalytics'] ?? []),
      'latest' => [
        '#type' => 'details',
        '#title' => $this->t('Neueste Inhalte'),
        '#open' => TRUE,
        'table' => $this->buildLatestTable($data['latestNodes']),
      ],
      'hubs' => [
        '#type' => 'details',
        '#title' => $this->t('Hubs'),
        '#open' => TRUE,
        'table' => $this->buildHubsTable($data['hubs']),
      ],
      'challenges' => $this->buildChallengesSection(),
      '#cache' => [
        'contexts' => ['session'],
        'tags' => array_merge(
          ['node_list', 'aeo_hub_crawler_stats'],
          array_map(fn($b) => "node_list:$b", array_column($data['contentTypes'] ?? [], 'id')),
        ),
        'max-age' => 300,
      ],
      '#attached' => [
        'library' => ['aeo_analytics/aeo_dashboard'],
      ],
    ];

    return $build;
  }

  /**
   * Liefert den Business-Bericht fuer das Nachladen im Dashboard.
   *
   * Ruft nie das LLM auf (siehe ChatAnalyticsService::getStaleOrQuick()).
   */
  public function businessReport(Request $request): JsonResponse {
    if (!$this->csrfTokenGenerator->validate((string) $request->headers->get('X-CSRF-Token', ''))) {
      return new JsonResponse(['error' => 'Invalid CSRF token'], 403);
    }
    if (!$this->rateLimit->acquire(AiRateLimit::EVENT_BUSINESS_REPORT)) {
      return new JsonResponse(['error' => (string) AiRateLimit::message()], 429);
    }

    try {
      $report = $this->chatAnalytics->getStaleOrQuick();
      $build = [
        'report' => $this->buildBusinessReportContent($report),
        'meta' => $this->buildReportMeta($report),
      ];
      $html = (string) $this->renderer->renderInIsolation($build);
    }
    catch (\Throwable $e) {
      $this->logger->error('Business-Bericht fehlgeschlagen: @msg', ['@msg' => $e->getMessage()]);
      return new JsonResponse(['error' => 'Bericht konnte nicht geladen werden.'], 500);
    }

    return new JsonResponse([
      'html' => $html,
      'timestamp' => (int) $report['generated'],
      'is_stale' => $report['is_stale'],
      // Auch der erste Ersatzbericht (nicht stale) wird noch ersetzt.
      'is_pending' => !$this->chatAnalytics->getReportStatus()['fresh'],
      'age_hours' => $report['age_hours'],
    ]);
  }

  /**
   * Zeitstempel, Berichtstyp und Alters-Hinweise unter dem Bericht.
   *
   * @param array<string, mixed> $report
   *   Ergebnis von ChatAnalyticsService::getStaleOrQuick().
   *
   * @return array<string, mixed>
   *   Render-Array.
   */
  private function buildReportMeta(array $report): array {
    $meta = [
      'timestamp' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#attributes' => ['class' => ['aeo-chat-report-timestamp']],
        '#value' => $this->t('Generiert: @date (@type)', [
          '@date' => date('d.m.Y H:i', (int) $report['generated']),
          '@type' => $this->reportTypeLabel((string) $report['report_type']),
        ]),
      ],
    ];
    $hints = [];
    if ($report['age_hours'] > 48) {
      $hints['old'] = $this->t('Achtung: Dieser Bericht ist älter als 48 Stunden (@hours Stunden).', ['@hours' => $report['age_hours']]);
    }
    if (!$this->chatAnalytics->getReportStatus()['fresh']) {
      $hints['pending'] = $this->t('Ein neuer Bericht wird im Hintergrund erstellt.');
    }
    foreach ($hints as $key => $hint) {
      $meta[$key] = [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#attributes' => ['class' => ['aeo-chat-hint']],
        '#value' => $hint,
      ];
    }
    return $meta;
  }

  /**
   * Anzeigename des Berichtstyps.
   */
  private function reportTypeLabel(string $type): string {
    return match ($type) {
      'llm' => (string) $this->t('LLM-Bericht'),
      'statistical_fallback' => (string) $this->t('Statistische Zusammenfassung'),
      default => '',
    };
  }

  /**
   * Business-Bericht als zugeklappter Container, Inhalt kommt per JavaScript.
   *
   * Der Titel liest nur den State - keine Generierung im Seitenaufruf.
   *
   * @return array<string, mixed>
   *   Render-Array.
   */
  private function buildBusinessReportDetails(): array {
    $status = $this->chatAnalytics->getReportStatus();

    $title = Html::escape((string) $this->t('Business-Bericht'));
    $type = (string) $status['report_type'];
    $typeLabel = $this->reportTypeLabel($type);
    if ($typeLabel !== '') {
      $title .= ' <span class="aeo-chat-report-badge aeo-chat-report-badge--' . Html::escape($type) . '">' . Html::escape($typeLabel) . '</span>';
    }
    if ((int) $status['age_hours'] > 48) {
      $title .= ' <span class="aeo-chat-report-badge aeo-chat-report-badge--old">' . Html::escape((string) $this->t('älter als 48 Stunden')) . '</span>';
    }

    return [
      '#type' => 'details',
      // Markup::create: sonst escaped Twig die Badge-Spans (Werte sind escaped).
      '#title' => Markup::create($title),
      '#open' => FALSE,
      'content' => [
        '#type' => 'container',
        '#attributes' => [
          'class' => ['aeo-chat-report-async'],
          'data-aeo-business-report' => TRUE,
          'data-endpoint' => Url::fromRoute('aeo_analytics.business_report')->toString(),
          'aria-live' => 'polite',
        ],
      ],
      '#attached' => [
        'library' => ['aeo_analytics/chat_business_report'],
        'drupalSettings' => [
          'aeoBusinessReport' => [
            'csrfToken' => $this->csrfTokenGenerator->get(),
          ],
        ],
      ],
    ];
  }

  /**
   * Builds the chat analytics section with KPIs, charts, and report.
   */
  private function buildChatAnalyticsSection(array $chatData): array {
    $total = (int) ($chatData['total_questions'] ?? 0);

    if ($total === 0) {
      return [
        '#type' => 'details',
        '#title' => $this->t('KI-Chat-Analyse (30 Tage)'),
        '#open' => TRUE,
        'empty' => [
          '#markup' => '<p>' . $this->t('Noch keine Chat-Anfragen — der Bericht füllt sich mit echten Kunden-Chats.') . '</p>',
        ],
      ];
    }

    $successRate = (float) ($chatData['success_rate'] ?? 0);
    $avgLen = (int) ($chatData['avg_answer_length'] ?? 0);
    $totalTokens = (int) ($chatData['total_tokens'] ?? 0);
    $costEstimate = (float) ($chatData['cost_estimate'] ?? 0);

    $kpiCards = [
      '#type' => 'container',
      '#attributes' => ['class' => ['aeo-chat-kpi-grid']],
      0 => $this->buildChatKpiCard($this->t('Anfragen gesamt'), (string) $total),
      1 => $this->buildRateCard($successRate, $chatData['trend'] ?? []),
      2 => $this->buildChatKpiCard($this->t('Ø Antwortlänge'), $avgLen . ' Zeichen'),
      3 => $this->buildChatKpiCard(
        $this->t('Token / geschätzte Kosten'),
        number_format($totalTokens, 0, ',', '.') . ' · ' . number_format($costEstimate, 2, ',', '.') . ' €'
      ),
    ];

    $daily = $chatData['daily'] ?? [];
    $hourly = $chatData['hourly'] ?? [];

    $chart = [
      '#type' => 'details',
      '#title' => $this->t('Tägliche Anfragen (30 Tage)'),
      '#open' => FALSE,
      'line' => $this->buildSvgLineChart($daily),
      'hourly_heading' => [
        '#markup' => '<h4>' . $this->t('Anfragen nach Uhrzeit (wann fragen Kunden?)') . '</h4>',
      ],
      'hourly' => $this->buildHourlyChart($hourly),
    ];

    $topQuestionRows = [];
    foreach (array_slice($chatData['top_questions'] ?? [], 0, 5) as $q) {
      $rate = (float) ($q['answered_ok_rate'] ?? 0);
      $rateClass = $rate >= 70 ? 'aeo-check-ok' : ($rate >= 40 ? 'aeo-check-na' : 'aeo-check-fail');
      $stem = htmlspecialchars((string) ($q['stem'] ?? ''));
      $topQuestionRows[] = [
        ['data' => $stem, 'data-label' => 'Frage'],
        ['data' => (int) ($q['count'] ?? 0), 'data-label' => 'Anzahl'],
        ['data' => [
          '#markup' => '<span class="aeo-check ' . $rateClass . '">'
            . $rate . '%</span>',
        ], 'data-label' => 'Erfolgsquote'],
      ];
    }

    $gapRows = [];
    foreach (array_slice($chatData['knowledge_gaps'] ?? [], 0, 5) as $g) {
      $gapRows[] = [
        ['data' => [
          '#markup' => '<span class="aeo-check aeo-check-fail">&#10060;</span> '
            . htmlspecialchars($g['stem'] ?? ''),
        ], 'data-label' => 'Frage'],
        ['data' => (int) ($g['count'] ?? 0), 'data-label' => 'Anzahl'],
      ];
    }

    $section = [
      '#type' => 'details',
      '#title' => $this->t('KI-Chat-Analyse (30 Tage)'),
      '#open' => TRUE,
      'kpi_cards' => $kpiCards,
      'chart' => $chart,
      'top_questions' => [
        '#type' => 'details',
        '#title' => $this->t('Top-Fragen'),
        '#open' => FALSE,
        'table' => [
          '#type' => 'table',
          '#header' => [$this->t('Frage'), $this->t('Anzahl'), $this->t('Erfolgsquote')],
          '#rows' => $topQuestionRows,
          '#attributes' => ['class' => ['aeo-chat-table']],
          '#empty' => $this->t('Keine Daten.'),
        ],
      ],
      'knowledge_gaps' => [
        '#type' => 'details',
        '#title' => $this->t('Wissenslücken (unbeantwortete Fragen)'),
        '#open' => FALSE,
        'table' => [
          '#type' => 'table',
          '#header' => [$this->t('Frage'), $this->t('Anzahl')],
          '#rows' => $gapRows,
          '#attributes' => ['class' => ['aeo-chat-table']],
          '#empty' => $this->t('Keine Wissenslücken — alle Fragen konnten beantwortet werden.'),
        ],
        'hint' => !empty($gapRows) ? [
          '#markup' => '<p class="aeo-chat-hint">' . $this->t('Diese Fragen kann der Chat noch nicht beantworten — Inhalte ergänzen!') . '</p>',
        ] : [],
      ],
      'business_report' => $this->buildBusinessReportDetails(),
      'refresh' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['aeo-chat-refresh']],
      ],
      'pdf_form' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['aeo-chat-pdf-form']],
      ],
    ];

    try {
      $section['refresh']['form'] = $this->formBuilder()->getForm(ChatRefreshForm::class);
    }
    catch (\Throwable $e) {
      $this->messenger()->addWarning($this->t('Chat-Refresh-Formular konnte nicht geladen werden: @error', ['@error' => $e->getMessage()]));
      $section['refresh']['form'] = ['#markup' => ''];
    }

    try {
      $section['pdf_form']['form'] = $this->formBuilder()->getForm(ChatReportPdfForm::class);
    }
    catch (\Throwable $e) {
      $this->messenger()->addWarning($this->t('Chat-Report-PDF-Formular konnte nicht geladen werden: @error', ['@error' => $e->getMessage()]));
      $section['pdf_form']['form'] = ['#markup' => ''];
    }

    return $section;
  }

  /**
   * Builds a chat KPI card render array.
   */
  private function buildChatKpiCard(string|TranslatableMarkup $label, string $value): array {
    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['aeo-chat-kpi-card']],
      'value' => [
        '#markup' => '<span class="aeo-chat-kpi-value">' . htmlspecialchars($value) . '</span>',
      ],
      'label' => [
        '#markup' => '<span class="aeo-chat-kpi-label">' . $label . '</span>',
      ],
    ];
  }

  /**
   * Builds answer rate card with progress bar, 70% target, and trend arrow (UX-Audit 1.1/1.2/1.7). 0 questions -> "—".
   */
  private function buildRateCard(float $rate, array $trend): array {
    $rateDisplay = $rate > 0 ? number_format($rate, 1, ',', '.') . ' %' : '—';
    $pct = min(100, max(0, $rate));
    $trendArrow = '';
    if (!empty($trend['current']) && !empty($trend['previous']) && (int) $trend['previous'] > 0) {
      $delta = (int) $trend['current'] - (int) $trend['previous'];
      $trendArrow = $delta >= 0 ? '▲ ' . abs($delta) : '▼ ' . abs($delta);
    }
    $barColor = $rate >= 70 ? 'aeo-rate-ok' : ($rate >= 40 ? 'aeo-rate-mid' : 'aeo-rate-low');
    $badge = $rate >= 100 ? '<span class="aeo-rate-badge">alle beantwortet</span>' : '';
    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['aeo-chat-kpi-card', 'aeo-rate-card']],
      'value' => [
        '#markup' => '<span class="aeo-chat-kpi-value">' . $rateDisplay . '</span>'
          . ($trendArrow !== '' ? ' <span class="aeo-rate-trend">' . $trendArrow . '</span>' : '')
          . $badge,
      ],
      'bar' => [
        '#markup' => '<div class="aeo-rate-bar"><div class="aeo-rate-fill ' . $barColor . '" style="width:' . $pct . '%"></div><span class="aeo-rate-target"></span></div>',
      ],
      'label' => [
        '#markup' => '<span class="aeo-chat-kpi-label">Beantwortungsquote</span>'
          . '<span class="aeo-rate-subline">Anteil der Fragen, die der Chat mit passenden Inhalten beantworten konnte (Ziel: 70 %)</span>',
      ],
    ];
  }

  /**
   * Builds SVG line chart of daily requests with 7-day moving average (Atlassian: time series -> line; UX-Audit 1.3). All values htmlspecialchars() (Audit P2-5).
   */
  private function buildSvgLineChart(array $daily): array {
    if (empty($daily)) {
      return ['#markup' => '<p>' . $this->t('Keine Daten im Zeitraum.') . '</p>'];
    }
    $counts = array_map(static fn (array $d): int => (int) ($d['count'] ?? 0), $daily);
    $max = max(1, max($counts));
    $n = count($counts);
    $w = 720;
    $h = 180;
    $pad = 28;
    $stepX = $n > 1 ? ($w - 2 * $pad) / ($n - 1) : 0;

    $pts = [];
    foreach ($counts as $i => $c) {
      $pts[] = [
        'x' => round($pad + $i * $stepX, 1),
        'y' => round($h - $pad - ($c / $max) * ($h - 2 * $pad), 1),
        'c' => $c,
        'date' => (string) ($daily[$i]['date'] ?? ''),
      ];
    }
    $line = implode(' ', array_map(static fn (array $p): string => $p['x'] . ',' . $p['y'], $pts));

    $ma = [];
    foreach ($counts as $i => $c) {
      $s = 0;
      $k = 0;
      for ($j = max(0, $i - 6); $j <= $i; $j++) {
        $s += $counts[$j];
        $k++;
      }
      $ma[] = round($s / max(1, $k), 1);
    }
    $maPts = [];
    foreach ($ma as $i => $v) {
      $maPts[] = round($pad + $i * $stepX, 1) . ',' . round($h - $pad - ($v / $max) * ($h - 2 * $pad), 1);
    }

    $dots = '';
    foreach ($pts as $p) {
      $dots .= '<circle cx="' . $p['x'] . '" cy="' . $p['y'] . '" r="2.5" fill="#003ecc"><title>'
        . htmlspecialchars($p['date']) . ': ' . $p['c'] . ' Anfragen</title></circle>';
    }
    $labels = '';
    $labelIdx = array_unique([0, (int) ($n / 2), $n - 1]);
    foreach ($labelIdx as $li) {
      if (isset($pts[$li])) {
        $labels .= '<text x="' . $pts[$li]['x'] . '" y="' . ($h - 8) . '" font-size="10" fill="#888" text-anchor="middle">'
          . htmlspecialchars(substr($pts[$li]['date'], 5)) . '</text>';
      }
    }

    $svg = '<svg class="aeo-chat-svg" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="Tägliche Anfragen">'
      . '<polyline points="' . $line . '" fill="none" stroke="#003ecc" stroke-width="2"/>'
      . '<polyline points="' . implode(' ', $maPts) . '" fill="none" stroke="#888" stroke-width="1.5" stroke-dasharray="4 3"/>'
      . $dots . $labels . '</svg>';

    return [
      // Markup::create = SafeMarkup: Drupal's XSS-Filter wuerde sonst
      // SVG-Tags aus #markup entfernen (nur Text bliebe). Alle dynamischen
      // Werte sind bereits htmlspecialchars()-escaped.
      '#markup' => Markup::create($svg
        . '<p class="aeo-chart-legend"><span class="legend-line legend-blue"></span> Anfragen je Tag'
        . ' <span class="legend-line legend-gray"></span> 7-Tage-Mittel</p>'),
    ];
  }

  /**
   * Stunden-Verteilung (Best Practice Tidio: wann brauchen Kunden Hilfe).
   */
  private function buildHourlyChart(array $hourly): array {
    if (empty($hourly)) {
      return ['#markup' => '<p>' . $this->t('Keine Daten im Zeitraum.') . '</p>'];
    }
    $max = max(1, max(array_map(static fn (array $h): int => (int) ($h['count'] ?? 0), $hourly)));
    $rows = [];
    foreach ($hourly as $h) {
      $count = (int) ($h['count'] ?? 0);
      $pct = round(($count / $max) * 100, 1);
      $rows[] = '<div class="aeo-hour-row"><span class="aeo-hour-label">'
        . str_pad((string) ($h['hour'] ?? 0), 2, '0', STR_PAD_LEFT) . 'h</span>'
        . '<span class="aeo-hour-bar" style="width:' . $pct . '%">' . ($count > 0 ? $count : '') . '</span></div>';
    }
    return ['#markup' => '<div class="aeo-hour-chart">' . implode('', $rows) . '</div>'];
  }

  /**
   * Builds donut chart via CSS conic-gradient for share data (Atlassian: parts of a whole). Only for stats arrays with {category, share_pct}.
   */
  private function buildDonut(array $categories): string {
    if (empty($categories)) {
      return '';
    }
    $colors = ['#003ecc', '#26ce20', '#f59e0b', '#ef4444', '#94a3b8', '#64748b'];
    $total = 0.0;
    foreach ($categories as $c) {
      $total += (float) ($c['share_pct'] ?? 0);
    }
    if ($total <= 0) {
      return '';
    }
    $stops = [];
    $start = 0.0;
    $i = 0;
    foreach ($categories as $c) {
      $pct = (float) ($c['share_pct'] ?? 0);
      $end = $start + $pct * 3.6;
      $stops[] = $colors[$i % count($colors)] . ' ' . round($start, 1) . 'deg ' . round($end, 1) . 'deg';
      $start = $end;
      $i++;
    }
    $legend = '';
    foreach ($categories as $j => $c) {
      $legend .= '<span class="aeo-donut-legend-item"><span class="aeo-donut-dot" style="background:'
        . $colors[$j % count($colors)] . '"></span>'
        . htmlspecialchars((string) ($c['category'] ?? '')) . ' '
        . htmlspecialchars((string) ($c['share_pct'] ?? 0)) . '%</span>';
    }
    return '<div class="aeo-donut-wrap"><div class="aeo-donut" style="background:conic-gradient('
      . implode(',', $stops) . ')"></div></div>'
      . '<div class="aeo-donut-legend">' . $legend . '</div>';
  }

  /**
   * Builds the business report content section.
   */
  private function buildBusinessReportContent(array $report): array {
    $data = $report['data'] ?? [];

    $build = [
      '#type' => 'container',
      '#attributes' => ['class' => ['aeo-chat-report']],
    ];

    if (empty($data)) {
      $build['empty'] = [
        '#markup' => '<p>' . $this->t('Kein Bericht verfügbar.') . '</p>',
      ];
      return $build;
    }

    $sections = [
      'intent_categories' => $this->t('Intent-Kategorien (Kundenabsichten)'),
      'top_themes' => $this->t('Top-Themen'),
      'product_interest' => $this->t('Produktinteresse'),
      'knowledge_gaps' => $this->t('Wissenslücken mit Empfehlungen'),
      'sentiment' => $this->t('Stimmung'),
      'recommendations' => $this->t('Handlungsempfehlungen'),
    ];

    foreach ($sections as $key => $label) {
      if (!isset($data[$key])) {
        continue;
      }
      $value = $data[$key];

      $content = '';
      if (is_array($value)) {
        if ($key === 'intent_categories' && isset($value[0]['category'])) {
          // Grafischer Donut (Anteile am Ganzen) + Legende.
          $donut = $this->buildDonut($value);
          $fallback = [];
          foreach ($value as $i) {
            $fallback[] = htmlspecialchars((string) ($i['category'] ?? ''))
              . ': ' . (int) ($i['share_pct'] ?? 0) . '%';
          }
          $content = $donut !== '' ? $donut : implode(', ', $fallback);
        }
        elseif ($key === 'knowledge_gaps' && isset($value[0])) {
          $items = [];
          foreach (array_slice($value, 0, 5) as $item) {
            if (is_string($item)) {
              $items[] = $item;
            }
            elseif (is_array($item)) {
              $parts = [];
              foreach ($item as $k => $v) {
                if (is_string($v)) {
                  $parts[] = $v;
                }
              }
              $items[] = implode(': ', $parts);
            }
          }
          $content = '<ul class="aeo-chat-checklist"><li>' . implode('</li><li>', array_map('htmlspecialchars', $items)) . '</li></ul>';
        }
        elseif ($key === 'recommendations' && isset($value[0])) {
          $items = [];
          foreach ($value as $item) {
            if (is_string($item)) {
              $items[] = $item;
            }
            elseif (is_array($item)) {
              $parts = [];
              foreach ($item as $v) {
                if (is_string($v)) {
                  $parts[] = $v;
                }
              }
              $items[] = implode(': ', $parts);
            }
          }
          $content = '<ul class="aeo-chat-checklist"><li>' . implode('</li><li>', array_map('htmlspecialchars', $items)) . '</li></ul>';
        }
        elseif ($key === 'top_themes' && isset($value[0])) {
          $items = [];
          foreach (array_slice($value, 0, 5) as $item) {
            if (is_string($item)) {
              $items[] = $item;
            }
            elseif (is_array($item)) {
              $parts = [];
              foreach ($item as $v) {
                if (is_string($v)) {
                  $parts[] = $v;
                }
              }
              $items[] = implode(': ', $parts);
            }
          }
          $content = '<ul class="aeo-chat-checklist"><li>' . implode('</li><li>', array_map('htmlspecialchars', $items)) . '</li></ul>';
        }
        else {
          $content = htmlspecialchars(json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        }
      }
      elseif (is_string($value)) {
        $content = htmlspecialchars($value);
      }

      if ($content !== '') {
        $build[$key] = [
          '#type' => 'container',
          '#attributes' => ['class' => ['aeo-chat-section']],
          'heading' => [
            '#markup' => '<h4>' . $label . '</h4>',
          ],
          'body' => [
            // SafeMarkup: alle dynamischen Werte sind bereits
            // htmlspecialchars()-escaped; ohne Markup::create wuerde der
            // XSS-Filter style-Attribute (Donut) entfernen.
            '#markup' => Markup::create('<div>' . $content . '</div>'),
          ],
        ];
      }
    }

    return $build;
  }

  /**
   * Builds the content stats table.
   */
  private function buildStatsTable(array $stats): array {
    $total = (int) ($stats['total'] ?? 0);
    $published = (int) ($stats['published'] ?? 0);
    $offline = (int) ($stats['offline_published'] ?? 0);
    $needsReview = (int) ($stats['needs_review'] ?? 0);
    $draft = (int) ($stats['draft'] ?? 0);

    $kpis = [
      ['label' => $this->t('Gesamt'), 'value' => $total, 'mod' => ''],
      ['label' => $this->t('Live'), 'value' => $published, 'mod' => 'ok'],
      ['label' => $this->t('Veröffentlicht, aber offline'), 'value' => $offline, 'mod' => 'warn'],
      ['label' => $this->t('Needs Review'), 'value' => $needsReview, 'mod' => 'review'],
      ['label' => $this->t('Entwurf'), 'value' => $draft, 'mod' => ''],
    ];

    $kpiBuild = [
      '#type' => 'container',
      '#attributes' => ['class' => ['aeo-kpi-grid']],
    ];
    foreach ($kpis as $i => $kpi) {
      $kpiBuild['kpi_' . $i] = [
        '#markup' => '<div class="aeo-kpi'
          . ($kpi['mod'] !== '' ? ' aeo-kpi--' . $kpi['mod'] : '')
          . '"><span class="aeo-kpi-value">' . $kpi['value'] . '</span>'
          . '<span class="aeo-kpi-label">' . (string) $kpi['label'] . '</span></div>',
      ];
    }

    // Status-Tabelle pro Content-Type.
    $labels = [
      'type' => 'Inhaltstyp',
      'total' => 'Gesamt',
      'published' => 'Live',
      'offline_published' => 'Offline',
      'needs_review' => 'Needs Review',
      'draft' => 'Entwurf',
    ];
    $rows = [];
    foreach ($stats['perContentType'] ?? [] as $bundle => $counts) {
      $bundleTotal = (int) ($counts['total'] ?? 0);
      if ($bundleTotal === 0) {
        continue;
      }
      $rows[] = [
        ['data' => $bundle, 'data-label' => $labels['type'], 'class' => ['aeo-stat-label']],
        ['data' => $bundleTotal, 'data-label' => $labels['total'], 'class' => ['aeo-stat-value']],
        [
          'data' => (int) ($counts['published'] ?? 0),
          'data-label' => $labels['published'],
          'class' => ['aeo-stat-value'],
        ],
        [
          'data' => (int) ($counts['offline_published'] ?? 0),
          'data-label' => $labels['offline_published'],
          'class' => ['aeo-stat-value'],
        ],
        [
          'data' => (int) ($counts['needs_review'] ?? 0),
          'data-label' => $labels['needs_review'],
          'class' => ['aeo-stat-value'],
        ],
        [
          'data' => (int) ($counts['draft'] ?? 0),
          'data-label' => $labels['draft'],
          'class' => ['aeo-stat-value'],
        ],
      ];
    }

    $table = [
      '#type' => 'table',
      '#header' => [
        $this->t('Inhaltstyp'),
        $this->t('Gesamt'),
        $this->t('Live'),
        $this->t('Offline'),
        $this->t('Needs Review'),
        $this->t('Entwurf'),
      ],
      '#rows' => $rows,
      '#empty' => $this->t('Keine Inhalte vorhanden.'),
      '#attributes' => ['class' => ['aeo-stats-table', 'aeo-table']],
    ];

    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['aeo-stats-block']],
      'kpi' => $kpiBuild,
      'table' => $table,
    ];
  }

  /**
   * Builds the AEO score distribution section (stacked bar + legend).
   *
   * @param array<string, mixed> $distribution
   *   Score distribution data.
   * @param array<string, mixed> $stats
   *   Content stats for the transparency line.
   *
   * @return array<string, mixed>
   *   Render array.
   */
  private function buildScoreTable(array $distribution, array $stats): array {
    $green = (int) ($distribution['green'] ?? 0);
    $yellow = (int) ($distribution['yellow'] ?? 0);
    $red = (int) ($distribution['red'] ?? 0);
    $average = (float) ($distribution['average'] ?? 0);
    $scored = (int) ($distribution['scored'] ?? 0);
    $unscored = (int) ($distribution['unscored'] ?? 0);
    $live = (int) ($stats['published'] ?? 0);

    if ($scored === 0) {
      return [
        '#markup' => '<div class="aeo-empty"><span class="aeo-empty-title">'
          . (string) $this->t('Noch keine Scores berechnet')
          . '</span>' . (string) $this->t('Sobald Blog- oder FAQ-Inhalte bewertet werden, erscheint hier die Verteilung.') . '</div>',
      ];
    }

    // Ø-Badge-Farbe an die Konfigurationsschwellen angleichen.
    $config = $this->aeoConfigFactory->get('aeo_hub.settings');
    $greenCfg = $config->get('score_threshold_green');
    $yellowCfg = $config->get('score_threshold_yellow');
    $thresholdGreen = is_numeric($greenCfg) ? (int) $greenCfg : 70;
    $thresholdYellow = is_numeric($yellowCfg) ? (int) $yellowCfg : 40;
    $avgMod = $average >= $thresholdGreen ? 'ok' : ($average >= $thresholdYellow ? 'warn' : 'fail');

    $pct = static fn (int $count): float => round($count / $scored * 100, 1);

    $bar = '<div class="aeo-stackbar" role="img" aria-label="'
      . (string) $this->t('Grün @g, gelb @y, rot @r', [
        '@g' => $green, '@y' => $yellow, '@r' => $red,
      ]) . '">';
    foreach ([
      ['ok', $green],
      ['warn', $yellow],
      ['fail', $red],
    ] as [$mod, $count]) {
      if ($count > 0) {
        $bar .= '<span class="aeo-stackbar-seg aeo-stackbar-seg--' . $mod . '" style="width:' . $pct($count) . '%"></span>';
      }
    }
    $bar .= '</div>';

    $labelGreen = (string) $this->t('Grün (≥ @t)', ['@t' => $thresholdGreen]);
    $labelYellow = (string) $this->t('Gelb (@a–@b)', ['@a' => $thresholdYellow, '@b' => $thresholdGreen - 1]);
    $labelRed = (string) $this->t('Rot (< @t)', ['@t' => $thresholdYellow]);
    $legend = '<div class="aeo-score-legend">'
      . '<span class="aeo-pill aeo-pill--ok">' . $labelGreen . ' · ' . $green . '</span>'
      . '<span class="aeo-pill aeo-pill--warn">' . $labelYellow . ' · ' . $yellow . '</span>'
      . '<span class="aeo-pill aeo-pill--fail">' . $labelRed . ' · ' . $red . '</span>'
      . '</div>';

    $avgBadge = '<div class="aeo-score-avg"><span class="aeo-kpi-value aeo-score-avg--' . $avgMod . '">'
      . number_format($average, 1, ',', '.') . '</span><span class="aeo-kpi-label">'
      . (string) $this->t('Ø Score') . '</span></div>';

    $transparency = '<p class="aeo-score-transparency">'
      . (string) $this->t('Bewertet: @scored von @live Live-Inhalten', ['@scored' => $scored, '@live' => $live])
      . ($unscored > 0 ? ' · ' . (string) $this->t('@n ohne Score', ['@n' => $unscored]) : '')
      . ' — ' . (string) $this->t('Bewertet werden Blog und FAQ. Produkte und Seiten haben keine AEO-Bewertung.')
      . '</p>';

    // Markup::create: alle Werte sind int/TranslatableMarkup (safe) — der String
    // darf style-Attribute behalten, die Xss::filterAdmin bei rohem #markup streicht.
    return [
      '#markup' => Markup::create('<div class="aeo-score-block">' . $avgBadge . $bar . $legend . $transparency . '</div>'),
    ];
  }

  /**
   * Builds the crawler activity section (KPIs + empty state).
   */
  private function buildCrawlerTable(array $crawlerStats): array {
    $total = (int) ($crawlerStats['total_requests'] ?? 0);
    $jsonld = (int) ($crawlerStats['total_jsonld'] ?? 0);
    $llmstxt = (int) ($crawlerStats['total_llmstxt'] ?? 0);
    $sitemap = (int) ($crawlerStats['total_sitemap'] ?? 0);
    $content = (int) ($crawlerStats['total_content'] ?? 0);
    $days = (int) ($crawlerStats['tracked_days'] ?? 0);
    $avg = (float) ($crawlerStats['daily_average'] ?? 0);
    $breakdown = $crawlerStats['crawler_breakdown'] ?? [];

    if ($total === 0) {
      return [
        '#markup' => Markup::create('<div class="aeo-empty"><span class="aeo-empty-title">'
          . (string) $this->t('Noch keine KI-Crawler-Zugriffe erfasst')
          . '</span>' . (string) $this->t('Das Tracking ist aktiv für Inhaltsseiten (Blog, Produkte), JSON-LD, llms.txt und Sitemap. Sobald ein KI-Crawler (z. B. GPTBot, ClaudeBot) etwas davon abruft, erscheinen hier die Zahlen.')
          . ' ' . (string) $this->t('Hinweis: Das Beta-Gate blockt unbekannte Crawler — deshalb sind null Zugriffe korrekt und kein Fehler.') . '</div>'),
      ];
    }

    $kpis = [
      ['label' => (string) $this->t('Anfragen gesamt'), 'value' => (string) $total],
      ['label' => (string) $this->t('Tage erfasst'), 'value' => (string) $days],
      ['label' => (string) $this->t('Ø pro Tag'), 'value' => number_format($avg, 1, ',', '.')],
    ];
    $kpi = '<div class="aeo-kpi-grid">';
    foreach ($kpis as $k) {
      $kpi .= '<div class="aeo-kpi"><span class="aeo-kpi-value">' . $k['value'] . '</span>'
        . '<span class="aeo-kpi-label">' . $k['label'] . '</span></div>';
    }
    $kpi .= '</div>';

    $endpoints = '<div class="aeo-pill-row">'
      . '<span class="aeo-pill aeo-pill--neutral">'
      . (string) $this->t('JSON-LD: @n', ['@n' => $jsonld]) . '</span>'
      . '<span class="aeo-pill aeo-pill--neutral">'
      . (string) $this->t('llms.txt: @n', ['@n' => $llmstxt]) . '</span>'
      . '<span class="aeo-pill aeo-pill--neutral">'
      . (string) $this->t('Sitemap: @n', ['@n' => $sitemap]) . '</span>'
      . '<span class="aeo-pill aeo-pill--neutral">'
      . (string) $this->t('Inhaltsseiten: @n', ['@n' => $content]) . '</span>'
      . '</div>';

    $list = '';
    if (!empty($breakdown)) {
      $list = '<p class="aeo-sov-hinweis">' . (string) $this->t('Crawler-Verteilung') . '</p><ul class="aeo-crawler-list">';
      foreach (array_slice($breakdown, 0, 5, TRUE) as $name => $count) {
        $list .= '<li>' . Html::escape((string) $name) . ': ' . (int) $count . '</li>';
      }
      $list .= '</ul>';
    }

    return [
      '#markup' => Markup::create('<div class="aeo-crawler-block">' . $kpi . $endpoints . $list . '</div>'),
    ];
  }

  /**
   * Builds the LLM tracking section (KPIs, freshness badge, call table).
   */
  private function buildLlmSection(array $stats, array $records): array {
    $totalCalls = (int) ($stats['total_calls'] ?? 0);
    $totalTokens = (int) ($stats['total_tokens'] ?? 0);
    $avgDuration = (float) ($stats['avg_duration'] ?? 0);

    if ($totalCalls === 0) {
      return [
        '#type' => 'details',
        '#title' => $this->t('LLM Analytics'),
        '#open' => TRUE,
        '#attributes' => ['class' => ['aeo-llm-section']],
        'empty' => [
          '#markup' => Markup::create('<div class="aeo-empty"><span class="aeo-empty-title">'
            . (string) $this->t('Noch keine LLM-Aufrufe erfasst')
            . '</span>' . (string) $this->t('Sobald eine KI-Funktion (Chat, Score, SoV-Messung) ein Sprachmodell aufruft, erscheinen hier Aufrufe, Tokens und Dauer.') . '</div>'),
        ],
      ];
    }

    $kpis = [
      ['label' => (string) $this->t('API-Aufrufe gesamt'), 'value' => (string) $totalCalls],
      ['label' => (string) $this->t('Tokens gesamt'), 'value' => number_format($totalTokens, 0, ',', '.')],
      ['label' => (string) $this->t('Ø Dauer'), 'value' => number_format($avgDuration, 2, ',', '.') . ' s'],
    ];
    $kpi = '<div class="aeo-kpi-grid">';
    foreach ($kpis as $k) {
      $kpi .= '<div class="aeo-kpi"><span class="aeo-kpi-value">' . $k['value'] . '</span>'
        . '<span class="aeo-kpi-label">' . $k['label'] . '</span></div>';
    }
    $kpi .= '</div>';

    // Alter-Badge: die Datenlage transparent machen (Audit-Fund: nur alte Calls).
    $newest = (int) ($records[0]['created'] ?? 0);
    $ageBadge = '';
    if ($newest > 0) {
      $ageDays = (int) floor(($this->time->getRequestTime() - $newest) / 86400);
      $ageText = $ageDays <= 0
        ? (string) $this->t('heute')
        : ($ageDays === 1
          ? (string) $this->t('gestern')
          : (string) $this->t('vor @d Tagen', ['@d' => $ageDays]));
      $ageMod = $ageDays > 7 ? 'warn' : 'ok';
      $dateStr = $this->dateFormatter->format($newest, 'short');
      $ageBadge = '<div class="aeo-pill-row"><span class="aeo-pill aeo-pill--' . $ageMod . '">'
        . (string) $this->t('Letzter Aufruf: @date (@age)', ['@date' => $dateStr, '@age' => $ageText])
        . '</span></div>';
    }

    $rows = [];
    foreach ($records as $record) {
      $rows[] = [
        ['data' => htmlspecialchars((string) ($record['model'] ?? ''), ENT_QUOTES), 'data-label' => 'Modell'],
        ['data' => htmlspecialchars((string) ($record['endpoint'] ?? ''), ENT_QUOTES), 'data-label' => 'Endpoint'],
        ['data' => (int) ($record['tokens'] ?? 0), 'data-label' => 'Tokens'],
        ['data' => number_format((float) ($record['duration'] ?? 0), 2, ',', '.') . ' s', 'data-label' => 'Dauer'],
        [
          'data' => $this->dateFormatter->format((int) ($record['created'] ?? 0), 'short'),
          'data-label' => 'Zeitstempel',
        ],
      ];
    }

    $table = [
      '#type' => 'table',
      '#header' => [
        $this->t('Modell'),
        $this->t('Endpoint'),
        $this->t('Tokens'),
        $this->t('Dauer'),
        $this->t('Zeitstempel'),
      ],
      '#rows' => $rows,
      '#attributes' => ['class' => ['aeo-table']],
      '#empty' => $this->t('Keine LLM-Aufrufe erfasst.'),
    ];

    return [
      '#type' => 'details',
      '#title' => $this->t('LLM Analytics'),
      '#open' => TRUE,
      '#attributes' => ['class' => ['aeo-llm-section']],
      'content' => [
        '#markup' => Markup::create('<div class="aeo-crawler-block">' . $kpi . $ageBadge . '</div>'),
      ],
      'table' => $table,
    ];
  }

  /**
   * Wraps a table cell with a visible label for the mobile card view.
   *
   * The label is real HTML (not CSS attr()) because attr() content does not
   * render reliably — see P3 mobile fix. Desktop hides the label via CSS.
   *
   * @param string $label
   *   The visible cell label (translated by the caller).
   * @param mixed $value
   *   Cell content: a render array or a scalar/stringable value.
   *
   * @return array<string, mixed>
   *   Render array for the table cell content.
   */
  private function cellInner(string $label, mixed $value): array {
    $labelMarkup = '<span class="aeo-td-label">' . htmlspecialchars($label) . '</span>';
    if (is_array($value)) {
      return [
        '#type' => 'container',
        '#attributes' => ['class' => ['aeo-td-inner']],
        'label' => ['#markup' => Markup::create($labelMarkup)],
        'value' => $value,
      ];
    }
    return ['#markup' => Markup::create($labelMarkup . '<span class="aeo-td-value">' . htmlspecialchars((string) $value) . '</span>')];
  }

  /**
   * Builds the latest content nodes table.
   */
  private function buildLatestTable(array $nodes): array {
    $rows = [];
    $config = $this->aeoConfigFactory->get('aeo_hub.settings');
    $greenCfg = $config->get('score_threshold_green');
    $yellowCfg = $config->get('score_threshold_yellow');
    $thresholdGreen = is_numeric($greenCfg) ? (int) $greenCfg : 70;
    $thresholdYellow = is_numeric($yellowCfg) ? (int) $yellowCfg : 40;

    foreach ($nodes as $node) {
      $titleLink = [
        '#type' => 'link',
        '#title' => $node['title'],
        '#url' => Url::fromUri('internal:' . $node['editUrl']),
      ];

      $jsonLdCheck = $node['checkJsonLd'];
      $jsonLdCell = $jsonLdCheck
        ? ['#markup' => '<span class="aeo-check aeo-check-ok">✅</span>']
        : ['#markup' => '<span class="aeo-check aeo-check-fail">❌</span>'];

      $answerCheck = $node['checkAnswer'];
      $answerCell = $answerCheck
        ? ['#markup' => '<span class="aeo-check aeo-check-ok">✅</span>']
        : ['#markup' => '<span class="aeo-check aeo-check-fail">❌</span>'];

      $llmsCheck = $node['checkLlmsTxt'];
      if ($llmsCheck === NULL) {
        $llmsCell = ['#markup' => '<span class="aeo-check aeo-check-na">—</span>'];
      }
      elseif ($llmsCheck) {
        $llmsCell = ['#markup' => '<span class="aeo-check aeo-check-ok">✅</span>'];
      }
      else {
        $llmsCell = ['#markup' => '<span class="aeo-check aeo-check-fail">❌</span>'];
      }

      $sitemapCheck = $node['checkSitemap'];
      if ($sitemapCheck === NULL) {
        // Fremder Hub: gehoert nicht in diese Domain-Sitemap (siehe P8-Check).
        $sitemapCell = ['#markup' => '<span class="aeo-check aeo-check-na">—</span>'];
      }
      elseif ($sitemapCheck) {
        $sitemapCell = ['#markup' => '<span class="aeo-check aeo-check-ok">✅</span>'];
      }
      else {
        $sitemapCell = ['#markup' => '<span class="aeo-check aeo-check-fail">❌</span>'];
      }

      // Score: nur bewertete Bundles (blog/faq) zeigen eine Ampel — alles andere
      // ist „—" statt einer Missverständnis-0 (P7-Audit-Fund).
      $type = (string) ($node['type'] ?? '');
      $scoreRaw = $node['score'];
      if (!in_array($type, ['blog', 'faq'], TRUE) || $scoreRaw === NULL || $scoreRaw === '') {
        $scoreCell = ['#markup' => '<span class="aeo-check aeo-check-na">—</span>'];
      }
      else {
        $score = (int) $scoreRaw;
        $mod = $score >= $thresholdGreen ? 'green' : ($score >= $thresholdYellow ? 'yellow' : 'red');
        $scoreCell = ['#markup' => '<span class="aeo-score-' . $mod . '">' . $score . '</span>'];
      }

      // Status-Pill + Moderation-Transparenz (veröffentlicht-Flag ≠ Workflow).
      $isPublished = (string) $node['status'] === (string) $this->t('Veröffentlicht');
      $pillMod = $isPublished ? 'ok' : 'neutral';
      $statusPill = '<span class="aeo-pill aeo-pill--' . $pillMod . '">' . $node['status'] . '</span>';
      $modState = (string) ($node['moderationState'] ?? '');
      $modLabels = [
        'draft' => (string) $this->t('Entwurf'),
        'needs_review' => (string) $this->t('Needs Review'),
      ];
      if (isset($modLabels[$modState])) {
        $statusPill .= ' <span class="aeo-check aeo-check-na">' . $modLabels[$modState] . '</span>';
      }
      $statusCell = ['#markup' => Markup::create($statusPill)];

      $row = [
        ['data' => $this->cellInner('Titel', $titleLink), 'data-label' => 'Titel'],
        ['data' => $this->cellInner('Typ', $node['type']), 'data-label' => 'Typ'],
        ['data' => $this->cellInner('Status', $statusCell), 'data-label' => 'Status'],
        ['data' => $this->cellInner('Punktzahl', $scoreCell), 'data-label' => 'Score'],
        ['data' => $this->cellInner('Geändert', $node['changed']), 'data-label' => 'Geändert'],
        ['data' => $this->cellInner('Autor', $node['author']), 'data-label' => 'Autor'],
        ['data' => $this->cellInner('JSON-LD', $jsonLdCell), 'data-label' => 'JSON-LD'],
        ['data' => $this->cellInner('Answer', $answerCell), 'data-label' => 'Answer'],
        ['data' => $this->cellInner('llms.txt', $llmsCell), 'data-label' => 'llms.txt'],
        ['data' => $this->cellInner('Sitemap', $sitemapCell), 'data-label' => 'Sitemap'],
      ];

      $canPublish = ($node['moderationState'] === 'needs_review'
          && $this->currentUser()->hasPermission('use editorial transition needs_review_published'))
        || ($node['moderationState'] === 'draft'
          && $this->currentUser()->hasPermission('use editorial transition draft_published'));

      $actions = [
        '#type' => 'link',
        '#title' => $this->t('Bearbeiten'),
        '#url' => Url::fromUri('internal:' . $node['editUrl']),
        '#attributes' => ['class' => ['button', 'button--small']],
      ];
      $actionRender = [$actions];
      if ($canPublish) {
        $actionRender[] = ['#markup' => ' '];
        $actionRender[] = [
          '#type' => 'link',
          '#title' => $this->t('Veröffentlichen'),
          '#url' => Url::fromRoute('aeo_analytics.dashboard_publish', [
            'node' => $node['nid'],
          ]),
          '#attributes' => ['class' => ['button', 'button--small']],
        ];
      }
      $row[] = ['data' => $this->cellInner('Aktion', $actionRender), 'data-label' => 'Aktion'];

      $rows[] = $row;
    }

    $header = [
      $this->t('Titel'),
      $this->t('Typ'),
      $this->t('Status'),
      $this->t('Score'),
      $this->t('Geändert'),
      $this->t('Autor'),
      $this->t('JSON-LD'),
      $this->t('Answer'),
      $this->t('llms.txt'),
      $this->t('Sitemap'),
      $this->t('Aktion'),
    ];

    return [
      '#type' => 'table',
      '#header' => $header,
      '#rows' => $rows,
      '#attributes' => ['class' => ['aeo-latest-table']],
      '#prefix' => '<div class="aeo-latest-table-wrap">',
      '#suffix' => '</div>',
    ];
  }

  /**
   * Builds the hubs distribution table.
   */
  private function buildHubsTable(array $hubs): array {
    $rows = [];
    foreach ($hubs as $hub) {
      $latestCell = '';
      if ($hub['latestNode'] !== NULL) {
        $latestCell = [
          '#type' => 'link',
          '#title' => $hub['latestNode']['title'],
          '#url' => Url::fromUri($hub['latestNode']['url']),
        ];
      }

      $rows[] = [
        ['data' => $hub['label'], 'data-label' => 'Hub'],
        ['data' => $hub['nodeCount'], 'data-label' => 'Nodes gesamt'],
        ['data' => $hub['publishedCount'], 'data-label' => 'Published'],
        ['data' => $latestCell, 'data-label' => 'Letzter Beitrag'],
      ];
    }

    return [
      '#type' => 'table',
      '#header' => [
        $this->t('Hub'),
        $this->t('Nodes gesamt'),
        $this->t('Published'),
        $this->t('Letzter Beitrag'),
      ],
      '#rows' => $rows,
      '#attributes' => ['class' => ['aeo-hubs-table']],
    ];
  }

  /**
   * Builds the Team Challenges section for the dashboard.
   *
   * @return array
   *   A render array.
   */
  private function buildChallengesSection(): array {
    $activeChallenges = 0;
    $totalCredits = 0;
    $pendingRedemptions = 0;

    try {
      $challengeStorage = $this->entityTypeManager->getStorage('team_challenge');
      $query = $challengeStorage->getQuery()->accessCheck(FALSE)->condition('status', 'active')->count();
      $activeChallenges = (int) $query->execute();
    }
    catch (\Throwable $e) {
      // Entity table may not exist yet.
    }

    try {
      $creditStorage = $this->entityTypeManager->getStorage('team_credit');
      $query = $creditStorage->getQuery()->accessCheck(FALSE)->count();
      $totalCredits = (int) $query->execute();
    }
    catch (\Throwable $e) {
    }

    try {
      $redemptionStorage = $this->entityTypeManager->getStorage('team_redemption');
      $query = $redemptionStorage->getQuery()->accessCheck(FALSE)->condition('status', 'pending')->count();
      $pendingRedemptions = (int) $query->execute();
    }
    catch (\Throwable $e) {
    }

    $children = [];

    if ($activeChallenges === 0 && $totalCredits === 0 && $pendingRedemptions === 0) {
      // Empty-State mit CTA statt leerer Nullen-Tabelle.
      $children['empty'] = [
        '#markup' => Markup::create(
          '<div class="aeo-empty">'
          . '<p class="aeo-empty-title">' . $this->t('Noch keine Challenges geplant') . '</p>'
          . '<p>' . $this->t('Team Challenges bündeln AEO-Ziele (z. B. „10 neue Blogs bis Freitag“) mit Credits als Anreiz.') . '</p>'
          . '<p><a class="button button--primary" href="/admin/team-challenges">' . $this->t('Challenge planen') . '</a></p>'
          . '</div>'
        ),
      ];
    }
    else {
      $kpis = [
        [
          'label' => $this->t('Aktive Challenges'),
          'value' => $activeChallenges,
          'pill' => $activeChallenges > 0 ? 'ok' : 'neutral',
          'hint' => $activeChallenges > 0 ? $this->t('läuft') : $this->t('keine aktiv'),
        ],
        [
          'label' => $this->t('Credits vergeben'),
          'value' => $totalCredits,
          'pill' => 'neutral',
          'hint' => $this->t('gesamt'),
        ],
        [
          'label' => $this->t('Offene Redemptions'),
          'value' => $pendingRedemptions,
          'pill' => $pendingRedemptions > 0 ? 'warn' : 'neutral',
          'hint' => $pendingRedemptions > 0 ? $this->t('zu prüfen') : $this->t('alles abgearbeitet'),
        ],
      ];
      $grid = '<div class="aeo-kpi-grid">';
      foreach ($kpis as $kpi) {
        $grid .= '<div class="aeo-kpi"><div class="aeo-kpi-value">' . $kpi['value'] . '</div>'
          . '<div class="aeo-kpi-label">' . $kpi['label'] . '</div>'
          . '<div><span class="aeo-pill aeo-pill--' . $kpi['pill'] . '">' . $kpi['hint'] . '</span></div></div>';
      }
      $grid .= '</div>';
      $children['kpis'] = ['#markup' => Markup::create($grid)];
    }

    // Referenzen UI-nah: Verwaltung als Buttons direkt unter den KPIs.
    $children['refs'] = [
      '#markup' => Markup::create(
        '<div class="aeo-section-actions">'
        . '<a class="button" href="/admin/team-challenges">' . $this->t('Challenges verwalten') . '</a> '
        . '<a class="button" href="/admin/team-challenges/manage-redemptions">' . $this->t('Redemptions') . '</a> '
        . '<a class="button" href="/admin/teamer">' . $this->t('Team-Dashboard') . '</a>'
        . '</div>'
      ),
    ];

    return [
      '#type' => 'details',
      '#title' => $this->t('Team Challenges'),
      '#open' => TRUE,
      '#attributes' => ['class' => ['aeo-challenges-section']],
      'content' => $children,
      '#cache' => [
        'max-age' => 60,
      ],
    ];
  }

  /**
   * Builds the Share of Voice KPI section.
   *
   * @return array
   *   A render array.
   */
  private function buildSovSection(): array {
    try {
      /** @var \Drupal\aeo_sov\Service\SovAggregatorInterface $aggregator */
      $aggregator = $this->sovAggregator;
      $result = $aggregator->aggregate(['weeks' => 4]);

      $sovWc = 0;
      $sovAll = 0;
      $mrHits = 0;
      $mrTotal = 0;
      $recHits = 0;
      $recTotal = 0;
      $engineCount = 0;
      $clusterCount = 0;

      foreach (($result['engines'] ?? []) as $engineData) {
        $engineCount++;
        foreach (($engineData['clusters'] ?? []) as $clusterData) {
          $clusterCount++;
          $sov = $clusterData['sov'] ?? [];
          $sovWc += (int) ($sov['wc_mentions'] ?? 0);
          $sovAll += (int) ($sov['all_mentions'] ?? 0);
          $mentionRate = $clusterData['mention_rate'] ?? [];
          $mrHits += (int) ($mentionRate['hits'] ?? 0);
          $mrTotal += (int) ($mentionRate['total'] ?? 0);
          $recRate = $clusterData['recommendation_rate'] ?? [];
          $recHits += (int) ($recRate['hits'] ?? 0);
          $recTotal += (int) ($recRate['total'] ?? 0);
        }
      }

      if ($sovAll === 0 && $mrTotal === 0) {
        return [
          '#type' => 'details',
          '#title' => $this->t('Share of Voice (P14, 4 Wochen)'),
          '#open' => TRUE,
          'empty' => [
            '#markup' => Markup::create('<div class="aeo-empty"><span class="aeo-empty-title">'
              . (string) $this->t('Noch keine Messdaten')
              . '</span>' . (string) $this->t('Starten Sie den ersten Messlauf, um die Sichtbarkeit von Watercraft Baits in KI-Antworten zu messen.')
              . ' <a href="/admin/reports/share-of-voice">' . (string) $this->t('Ersten Messlauf starten') . '</a></div>'),
          ],
        ];
      }

      $mrPctRaw = $mrTotal > 0 ? ($mrHits / $mrTotal) * 100 : 0;
      $mrPct = (int) round($mrPctRaw);
      $recPctRaw = $recTotal > 0 ? ($recHits / $recTotal) * 100 : 0;
      $recPct = (int) round($recPctRaw);
      $sovPctRaw = $sovAll > 0 ? ($sovWc / $sovAll) * 100 : 0;
      $sovPct = (int) round($sovPctRaw);

      $ampelMod = $mrPctRaw > 50 ? 'ok' : ($mrPctRaw > 20 ? 'warn' : 'fail');

      $hint = (string) $this->t('Gemessen über @count Fragen an KI-Systeme (Marken-, Beratungs- und Vergleichs-Fragen).', ['@count' => $mrTotal]);
      $enginesLine = $this->formatPlural($engineCount, '1 Engine', '@count Engines')
        . ' · ' . $this->formatPlural($clusterCount, '1 Fragengruppe', '@count Fragengruppen')
        . ' · ' . $this->t('4-Wochen-Fenster');

      $html = '<div class="aeo-sov-widget">'
        . '<div class="aeo-sov-head">'
        . '<span class="aeo-kpi-value">' . $mrPct . '</span>'
        . '<span class="aeo-sov-ampel aeo-sov-ampel--' . $ampelMod . '"></span>'
        . '</div>'
        . '<p class="aeo-sov-claim">'
        . (string) $this->t('Watercraft Baits wird in @pct von 100 KI-Antworten genannt', ['@pct' => $mrPct])
        . '</p>'
        . '<div class="aeo-sov-zweit">'
        . '<span class="aeo-pill aeo-pill--neutral">'
        . (string) $this->t('Aktiv empfohlen: @pct von 100', ['@pct' => $recPct]) . '</span>'
        . '<span class="aeo-pill aeo-pill--neutral">'
        . (string) $this->t('Marken-Anteil: @pct%', ['@pct' => $sovPct]) . '</span>'
        . '</div>'
        . '<p class="aeo-sov-hinweis">' . $hint
        . ' <a href="/admin/reports/share-of-voice">' . (string) $this->t('Vollbericht') . '</a></p>'
        . '<details class="aeo-sov-details"><summary>' . (string) $this->t('Details anzeigen') . '</summary>'
        . '<p>' . $enginesLine . '</p>'
        . '<p><strong>Share of Voice</strong> = Watercraft-Nennungen ÷ alle Marken-Nennungen. '
        . '<strong>Mention Rate</strong> = Antworten mit Watercraft-Nennung ÷ alle Antworten. '
        . '<strong>Recommendation Rate</strong> = Antworten mit aktiver Empfehlung ÷ alle Antworten.</p>'
        . '<p><a href="/admin/reports/share-of-voice/methodik">' . (string) $this->t('Methodik (P14-Messplan)') . '</a>'
        . ' · <a href="/admin/reports/share-of-voice">' . (string) $this->t('Vollbericht') . '</a></p>'
        . '</details></div>';

      return [
        '#type' => 'details',
        '#title' => $this->t('Share of Voice'),
        '#open' => TRUE,
        'content' => [
          '#markup' => Markup::create($html),
        ],
      ];
    }
    catch (\Throwable $e) {
      // Fehler ≠ „keine Daten": der Fehlerpfad rendert eine eigene Fehler-Box,
      // nicht den Empty-State (Audit-Fund F4, 23.12.2026).
      $this->logger->error('Share of Voice: aggregation failed: @msg', ['@msg' => $e->getMessage()]);
      return [
        '#type' => 'details',
        '#title' => $this->t('Share of Voice'),
        '#open' => TRUE,
        'error' => [
          '#markup' => Markup::create('<div class="aeo-error"><span class="aeo-error-title">'
            . (string) $this->t('Messdaten konnten nicht geladen werden')
            . '</span>' . (string) $this->t('Beim Abruf der Share-of-Voice-Daten ist ein technischer Fehler aufgetreten. Details stehen im Systemprotokoll.')
            . ' <a href="/admin/reports/share-of-voice">' . (string) $this->t('Vollbericht öffnen') . '</a></div>'),
        ],
      ];
    }
  }

}
