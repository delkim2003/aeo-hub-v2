<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Controller;

use Drupal\aeo_analytics\Service\ChatAnalyticsServiceInterface;
use Drupal\aeo_analytics\Service\DashboardDataServiceInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\State\StateInterface;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;

final class DashboardController extends ControllerBase {

  public function __construct(
    private readonly DashboardDataServiceInterface $dashboardData,
    private readonly ChatAnalyticsServiceInterface $chatAnalytics,
    private readonly StateInterface $state,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('aeo_analytics.dashboard_data'),
      $container->get('aeo_analytics.chat_analytics'),
      $container->get('state'),
    );
  }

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
        'table' => $this->buildScoreTable($data['scoreDistribution']),
      ],
      'crawler' => [
        '#type' => 'details',
        '#title' => $this->t('Crawler-Aktivität'),
        '#open' => TRUE,
        'table' => $this->buildCrawlerTable($data['crawlerStats']),
        '#cache' => ['tags' => ['aeo_hub_crawler_stats']],
      ],
      'chat_analytics' => $this->buildChatAnalyticsSection($data['chatAnalytics'] ?? [], $data['chatBusinessReport'] ?? []),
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
      '#cache' => [
        'contexts' => ['session'],
        'tags' => array_merge(
          ['node_list', 'aeo_hub_crawler_stats'],
          array_map(fn($b) => "node_list:$b", array_keys($data['contentTypes'] ?? [])),
        ),
        'max-age' => 300,
      ],
      '#attached' => [
        'library' => ['aeo_analytics/aeo_dashboard'],
      ],
    ];

    return $build;
  }

  private function buildChatAnalyticsSection(array $chatData, array $businessReport): array {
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
    $topTheme = !empty($chatData['top_questions']) ? $chatData['top_questions'][0]['stem'] : '—';

    $kpiCards = [
      '#type' => 'container',
      '#attributes' => ['class' => ['aeo-chat-kpi-grid']],
      0 => $this->buildChatKpiCard($this->t('Anfragen gesamt'), (string) $total),
      1 => $this->buildChatKpiCard($this->t('Erfolgsquote'), $successRate . '%'),
      2 => $this->buildChatKpiCard($this->t('Ø Antwortlänge'), $avgLen . ' Zeichen'),
      3 => $this->buildChatKpiCard($this->t('Top-Thema'), $topTheme),
    ];

    $daily = $chatData['daily'] ?? [];
    $maxDaily = 1;
    foreach ($daily as $d) {
      $maxDaily = max($maxDaily, (int) $d['count']);
    }

    $chartBars = [];
    foreach ($daily as $d) {
      $count = (int) $d['count'];
      $pct = round(($count / $maxDaily) * 100, 1);
      $chartBars[] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['aeo-chat-bar-row']],
        'label' => [
          '#markup' => '<span class="aeo-chat-bar-label">' . substr($d['date'] ?? '', 5) . '</span>',
        ],
        'bar' => [
          '#markup' => '<span class="aeo-chat-bar" style="width:' . $pct . '%">' . ($count > 0 ? $count : '') . '</span>',
        ],
      ];
    }

    $chart = [
      '#type' => 'details',
      '#title' => $this->t('Tägliche Anfragen'),
      '#open' => FALSE,
      'bars' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['aeo-chat-chart']],
        'items' => $chartBars,
      ],
    ];

    $topQuestionRows = [];
    foreach (array_slice($chatData['top_questions'] ?? [], 0, 5) as $q) {
      $rate = (float) ($q['answered_ok_rate'] ?? 0);
      $rateClass = $rate >= 70 ? 'aeo-check-ok' : ($rate >= 40 ? 'aeo-check-na' : 'aeo-check-fail');
      $stem = $q['stem'] ?? '';
      $topQuestionRows[] = [
        ['data' => $stem],
        ['data' => (int) ($q['count'] ?? 0)],
        ['data' => ['#markup' => '<span class="aeo-check ' . $rateClass . '">' . $rate . '%</span>']],
      ];
    }

    $gapRows = [];
    foreach (array_slice($chatData['knowledge_gaps'] ?? [], 0, 5) as $g) {
      $gapRows[] = [
        ['data' => ['#markup' => '<span class="aeo-check aeo-check-fail">&#10060;</span> ' . ($g['stem'] ?? '')]],
        ['data' => (int) ($g['count'] ?? 0)],
      ];
    }

    $reportContent = $this->buildBusinessReportContent($businessReport);
    $reportTimestamp = !empty($businessReport['generated'])
      ? $this->t('Generiert: @date', ['@date' => date('d.m.Y H:i', (int) $businessReport['generated'])])
      : '';
    $reportType = $businessReport['report_type'] ?? '';
    $reportTypeLabel = $reportType === 'llm'
      ? $this->t('LLM-Bericht')
      : ($reportType === 'statistical_fallback' ? $this->t('Statistische Zusammenfassung') : '');
    $reportBadge = $reportTypeLabel
      ? ' <span class="aeo-chat-report-badge aeo-chat-report-badge--' . htmlspecialchars($reportType) . '">' . $reportTypeLabel . '</span>'
      : '';

    return [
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
      'business_report' => [
        '#type' => 'details',
        '#title' => $this->t('Business-Bericht') . $reportBadge,
        '#open' => FALSE,
        'content' => $reportContent,
        'timestamp' => $reportTimestamp ? [
          '#markup' => '<p class="aeo-chat-report-timestamp">' . $reportTimestamp . '</p>',
        ] : [],
      ],
      'refresh' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['aeo-chat-refresh']],
        'link' => [
          '#type' => 'link',
          '#title' => $this->t('Bericht aktualisieren'),
          '#url' => Url::fromRoute('aeo_analytics.chat_report_refresh'),
          '#attributes' => ['class' => ['button', 'aeo-chat-refresh-btn']],
        ],
      ],
    ];
  }

  private function buildChatKpiCard(string|\Drupal\Core\StringTranslation\TranslatableMarkup $label, string $value): array {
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
          $items = [];
          foreach ($value as $item) {
            $items[] = $item['category'] . ': ' . $item['share_pct'] . '%';
          }
          $content = implode(', ', $items);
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
          $content = '<ul><li>' . implode('</li><li>', array_map('htmlspecialchars', $items)) . '</li></ul>';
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
          $content = '<ul><li>' . implode('</li><li>', array_map('htmlspecialchars', $items)) . '</li></ul>';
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
          $content = '<ul><li>' . implode('</li><li>', array_map('htmlspecialchars', $items)) . '</li></ul>';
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
            '#markup' => '<div>' . $content . '</div>',
          ],
        ];
      }
    }

    return $build;
  }

  public function refreshChatReport(): RedirectResponse {
    $lastRefresh = (int) $this->state->get('aeos_chat_refresh_last', 0);
    $now = \time();

    if ($lastRefresh > 0 && ($now - $lastRefresh) < 6 * 3600) {
      $this->messenger()->addStatus($this->t('Bericht wurde vor weniger als 6 Stunden aktualisiert.'));
    }
    else {
      $this->chatAnalytics->generateBusinessReport(30, TRUE);
      $this->state->set('aeos_chat_refresh_last', $now);
      $this->messenger()->addStatus($this->t('Bericht aktualisiert.'));
    }

    return new RedirectResponse(Url::fromRoute('aeo_analytics.dashboard')->toString());
  }

  private function buildStatsTable(array $stats): array {
    $rows = [
      [
        ['data' => $this->t('Gesamt'), 'class' => ['aeo-stat-label']],
        ['data' => $stats['total'], 'class' => ['aeo-stat-value']],
      ],
      [
        ['data' => $this->t('Veröffentlicht'), 'class' => ['aeo-stat-label']],
        ['data' => $stats['published'], 'class' => ['aeo-stat-value']],
      ],
      [
        ['data' => $this->t('Needs Review'), 'class' => ['aeo-stat-label']],
        ['data' => $stats['needs_review'], 'class' => ['aeo-stat-value']],
      ],
      [
        ['data' => $this->t('Entwurf'), 'class' => ['aeo-stat-label']],
        ['data' => $stats['draft'], 'class' => ['aeo-stat-value']],
      ],
    ];

    return [
      '#type' => 'table',
      '#header' => [$this->t('Status'), $this->t('Anzahl')],
      '#rows' => $rows,
      '#attributes' => ['class' => ['aeo-stats-table']],
    ];
  }

  private function buildScoreTable(array $distribution): array {
    $rows = [
      [
        ['data' => $this->t('Grün (≥ 70)'), 'class' => ['aeo-score-green']],
        ['data' => $distribution['green'], 'class' => ['aeo-score-value']],
      ],
      [
        ['data' => $this->t('Gelb (40–69)'), 'class' => ['aeo-score-yellow']],
        ['data' => $distribution['yellow'], 'class' => ['aeo-score-value']],
      ],
      [
        ['data' => $this->t('Rot (< 40)'), 'class' => ['aeo-score-red']],
        ['data' => $distribution['red'], 'class' => ['aeo-score-value']],
      ],
      [
        ['data' => $this->t('Durchschnitt'), 'class' => ['aeo-score-label']],
        ['data' => $distribution['average'], 'class' => ['aeo-score-value']],
      ],
    ];

    return [
      '#type' => 'table',
      '#header' => [$this->t('Kategorie'), $this->t('Anzahl')],
      '#rows' => $rows,
      '#attributes' => ['class' => ['aeo-score-table']],
    ];
  }

  private function buildCrawlerTable(array $crawlerStats): array {
    $rows = [
      [
        ['data' => $this->t('Gesamt-Anfragen'), 'class' => ['aeo-stat-label']],
        ['data' => $crawlerStats['total_requests'], 'class' => ['aeo-stat-value']],
      ],
      [
        ['data' => $this->t('JSON-LD'), 'class' => ['aeo-stat-label']],
        ['data' => $crawlerStats['total_jsonld'], 'class' => ['aeo-stat-value']],
      ],
      [
        ['data' => $this->t('llms.txt'), 'class' => ['aeo-stat-label']],
        ['data' => $crawlerStats['total_llmstxt'], 'class' => ['aeo-stat-value']],
      ],
      [
        ['data' => $this->t('Sitemap'), 'class' => ['aeo-stat-label']],
        ['data' => $crawlerStats['total_sitemap'], 'class' => ['aeo-stat-value']],
      ],
      [
        ['data' => $this->t('Tage erfasst'), 'class' => ['aeo-stat-label']],
        ['data' => $crawlerStats['tracked_days'], 'class' => ['aeo-stat-value']],
      ],
      [
        ['data' => $this->t('Tages-Durchschnitt'), 'class' => ['aeo-stat-label']],
        ['data' => $crawlerStats['daily_average'], 'class' => ['aeo-stat-value']],
      ],
    ];

    if (!empty($crawlerStats['crawler_breakdown'])) {
      $rows[] = [
        ['data' => $this->t('Crawler-Verteilung'), 'class' => ['aeo-stat-label']],
        ['data' => [
          '#theme' => 'item_list',
          '#items' => array_map(
            fn($name, $count) => "$name: $count",
            array_keys(array_slice($crawlerStats['crawler_breakdown'], 0, 5, TRUE)),
            array_slice($crawlerStats['crawler_breakdown'], 0, 5),
          ),
        ]],
      ];
    }

    return [
      '#type' => 'table',
      '#header' => [$this->t('Metrik'), $this->t('Wert')],
      '#rows' => $rows,
      '#attributes' => ['class' => ['aeo-crawler-table']],
    ];
  }

  private function buildLatestTable(array $nodes): array {
    $rows = [];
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
      $sitemapCell = $sitemapCheck
        ? ['#markup' => '<span class="aeo-check aeo-check-ok">✅</span>']
        : ['#markup' => '<span class="aeo-check aeo-check-fail">❌</span>'];

      $row = [
        ['data' => $titleLink],
        ['data' => $node['type']],
        ['data' => $node['status']],
        ['data' => $node['score']],
        ['data' => $node['changed']],
        ['data' => $node['author']],
        ['data' => $jsonLdCell],
        ['data' => $answerCell],
        ['data' => $llmsCell],
        ['data' => $sitemapCell],
      ];

      $canPublish = ($node['moderationState'] === 'needs_review'
          && $this->currentUser()->hasPermission('use editorial transition needs_review_published'))
        || ($node['moderationState'] === 'draft'
          && $this->currentUser()->hasPermission('use editorial transition draft_published'));

      if ($canPublish) {
        $row[] = [
          'data' => [
            '#type' => 'link',
            '#title' => $this->t('Veröffentlichen'),
            '#url' => Url::fromRoute('aeo_analytics.dashboard_publish', [
              'node' => $node['nid'],
            ]),
            '#attributes' => ['class' => ['button', 'button--small']],
          ],
        ];
      }
      else {
        $row[] = ['data' => ''];
      }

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
        ['data' => $hub['label']],
        ['data' => $hub['nodeCount']],
        ['data' => $hub['publishedCount']],
        ['data' => $latestCell],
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

}