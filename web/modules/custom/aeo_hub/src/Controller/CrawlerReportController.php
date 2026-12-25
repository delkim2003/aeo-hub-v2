<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Controller;

use Drupal\aeo_hub\Service\LlmTrackerInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\PageCache\ResponsePolicyInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Controller for the AEO Crawler tracking report.
 */
final class CrawlerReportController extends ControllerBase {

  public function __construct(
    private readonly LlmTrackerInterface $llmTracker,
    private readonly ResponsePolicyInterface $pageCacheKillSwitch,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('aeo_hub.llm_tracker'),
      $container->get('page_cache_kill_switch'),
    );
  }

  /**
   * Builds the crawler report page with KPI cards and charts.
   *
   * @return array
   *   A render array.
   */
  public function report(): array {
    $this->pageCacheKillSwitch->trigger();

    $crawlerStats = $this->llmTracker->getCrawlerStats();
    $records = $this->llmTracker->getRecords();

    $build = [
      '#cache' => ['max-age' => 0],
      'kpi_cards' => $this->buildKpiCards($crawlerStats),
      'crawler_breakdown' => $this->buildCrawlerBreakdown($crawlerStats),
      'hubs' => $this->buildHubTable($this->llmTracker->getHubCrawlerStats()),
      'last_7_days' => $this->buildLast7Days($crawlerStats),
      'records' => $this->buildRecordsTable($records),
    ];

    $build['#attached']['library'][] = 'aeo_analytics/aeo_dashboard';

    return $build;
  }

  /**
   * Builds KPI summary cards.
   */
  private function buildKpiCards(array $stats): array {
    $cards = [
      ['label' => 'Gesamt-Anfragen', 'value' => number_format($stats['total_requests']), 'color' => '#003ecc'],
      ['label' => 'JSON-LD', 'value' => number_format($stats['total_jsonld']), 'color' => '#06D6A0'],
      ['label' => 'llms.txt', 'value' => number_format($stats['total_llmstxt']), 'color' => '#FFD93D'],
      ['label' => 'Sitemap', 'value' => number_format($stats['total_sitemap']), 'color' => '#FF6B6B'],
      ['label' => 'Inhaltsseiten', 'value' => number_format($stats['total_content']), 'color' => '#316b00'],
      ['label' => 'Erfasste Tage', 'value' => number_format($stats['tracked_days']), 'color' => '#6c757d'],
      ['label' => 'Tages-Durchschnitt', 'value' => number_format($stats['daily_average'], 1), 'color' => '#6c757d'],
    ];

    $items = '';
    foreach ($cards as $card) {
      $items .= sprintf(
        '<div style="background:#f8f9fa;border-top:4px solid %s;padding:1rem;margin:0 0.75rem 0.75rem 0;flex:1 1 180px;min-width:160px;border-radius:2px;box-shadow:0 1px 3px rgba(0,0,0,0.06);">'
        . '<div style="font-size:0.75rem;text-transform:uppercase;color:#6c757d;margin-bottom:0.375rem;">%s</div>'
        . '<div style="font-size:1.5rem;font-weight:700;color:#1a1a1a;">%s</div>'
        . '</div>',
        $card['color'],
        htmlspecialchars($card['label']),
        $card['value']
      );
    }

    return [
      '#type' => 'details',
      '#title' => $this->t('Zusammenfassung'),
      '#open' => TRUE,
      'wrapper' => [
        '#markup' => '<div style="display:flex;flex-wrap:wrap;padding:0.75rem 0 0 0.75rem;">' . $items . '</div>',
      ],
    ];
  }

  /**
   * Builds the crawler counts per hub.
   *
   * @param array<string, array<string, int>> $hubStats
   *   Hub-ID => Crawler => Anzahl.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  private function buildHubTable(array $hubStats): array {
    $rows = [];
    foreach ($hubStats as $hubId => $crawlers) {
      arsort($crawlers);
      $parts = array_map(static fn (string $name, int $count): string => $name . ': ' . $count, array_keys($crawlers), $crawlers);
      $rows[] = [$hubId, array_sum($crawlers), implode(', ', $parts)];
    }
    return [
      '#type' => 'details',
      '#title' => $this->t('Crawler nach Hub'),
      '#open' => TRUE,
      'table' => [
        '#type' => 'table',
        '#header' => [$this->t('Hub'), $this->t('Anfragen'), $this->t('Crawler')],
        '#rows' => $rows,
        '#empty' => $this->t('Noch keine KI-Crawler erfasst.'),
      ],
    ];
  }

  /**
   * Builds the crawler-type breakdown with CSS bars.
   */
  private function buildCrawlerBreakdown(array $stats): array {
    $breakdown = $stats['crawler_breakdown'];

    if (empty($breakdown)) {
      return [
        '#type' => 'details',
        '#title' => $this->t('Crawler nach Typ'),
        '#open' => TRUE,
        'content' => [
          '#markup' => '<p style="padding:0.75rem;color:#6c757d;font-style:italic;">'
            . $this->t('Noch keine KI-Crawler erfasst.') . '</p>',
        ],
      ];
    }

    $max = max($breakdown);
    $html = '<div style="padding:0.75rem;">';
    foreach ($breakdown as $name => $count) {
      $width = $max > 0 ? round(($count / $max) * 100, 1) : 0;
      $html .= sprintf(
        '<div style="display:flex;align-items:center;margin-bottom:0.5rem;">'
        . '<div style="width:150px;font-size:0.85rem;font-weight:600;color:#374151;flex-shrink:0;">%s</div>'
        . '<div style="flex:1;min-width:0;background:#e5e7eb;border-radius:3px;height:22px;overflow:hidden;">'
        . '<div style="background:#003ecc;height:100%%;width:%s%%;border-radius:3px;"></div>'
        . '</div>'
        . '<div style="width:60px;text-align:right;font-size:0.85rem;font-weight:600;color:#1a1a1a;margin-left:0.75rem;flex-shrink:0;">%d</div>'
        . '</div>',
        htmlspecialchars($name),
        $width,
        $count
      );
    }
    $html .= '</div>';

    return [
      '#type' => 'details',
      '#title' => $this->t('Crawler nach Typ'),
      '#open' => TRUE,
      'content' => ['#markup' => $html],
    ];
  }

  /**
   * Builds the last-7-days bar chart.
   */
  private function buildLast7Days(array $stats): array {
    $last7 = $stats['last_7_days'];

    if (empty($last7)) {
      return [
        '#type' => 'details',
        '#title' => $this->t('Letzte 7 Tage'),
        '#open' => TRUE,
        'content' => [
          '#markup' => '<p style="padding:0.75rem;color:#6c757d;font-style:italic;">'
            . $this->t('Keine Daten für die letzten 7 Tage verfügbar.') . '</p>',
        ],
      ];
    }

    $maxTotal = 0;
    foreach ($last7 as $day) {
      $t = $day['total'] ?? 0;
      if ($t > $maxTotal) {
        $maxTotal = $t;
      }
    }

    $html = '<div style="padding:0.75rem;">';
    foreach ($last7 as $date => $day) {
      $total = $day['total'] ?? 0;
      $width = $maxTotal > 0 ? round(($total / $maxTotal) * 100, 1) : 0;
      $displayDate = date('d.m.', strtotime($date));
      $html .= sprintf(
        '<div style="display:flex;align-items:center;margin-bottom:0.5rem;">'
        . '<div style="width:60px;font-size:0.8rem;font-weight:600;color:#374151;flex-shrink:0;">%s</div>'
        . '<div style="flex:1;min-width:0;background:#e5e7eb;border-radius:3px;height:22px;overflow:hidden;">'
        . '<div style="background:#06D6A0;height:100%%;width:%s%%;border-radius:3px;"></div>'
        . '</div>'
        . '<div style="width:50px;text-align:right;font-size:0.85rem;font-weight:600;color:#1a1a1a;margin-left:0.75rem;flex-shrink:0;">%d</div>'
        . '</div>',
        htmlspecialchars($displayDate),
        $width,
        $total
      );
    }
    $html .= '</div>';

    return [
      '#type' => 'details',
      '#title' => $this->t('Letzte 7 Tage'),
      '#open' => TRUE,
      'content' => ['#markup' => $html],
    ];
  }

  /**
   * Builds the latest crawler records table.
   */
  private function buildRecordsTable(array $records): array {
    $header = [
      $this->t('Model'),
      $this->t('Endpoint'),
      $this->t('Duration'),
      $this->t('Tokens'),
      $this->t('Created'),
    ];

    $rows = [];
    foreach ($records as $record) {
      $rows[] = [
        $record['model'] ?? '',
        $record['endpoint'] ?? '',
        number_format((float) ($record['duration'] ?? 0), 4) . ' s',
        (int) ($record['tokens'] ?? 0),
        $record['created'] ? date('Y-m-d H:i:s', (int) $record['created']) : '',
      ];
    }

    return [
      '#type' => 'details',
      '#title' => $this->t('Letzte Crawl-Einträge'),
      '#open' => TRUE,
      'table' => [
        '#type' => 'table',
        '#header' => $header,
        '#rows' => $rows,
        '#empty' => $this->t('No crawler calls recorded yet.'),
      ],
    ];
  }

}
