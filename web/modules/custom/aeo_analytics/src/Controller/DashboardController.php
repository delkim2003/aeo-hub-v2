<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Controller;

use Drupal\aeo_analytics\Service\DashboardDataServiceInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

final class DashboardController extends ControllerBase {

  public function __construct(
    private readonly DashboardDataServiceInterface $dashboardData,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('aeo_analytics.dashboard_data'),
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