<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Controller;

use Drupal\aeo_hub\Service\LlmTrackerInterface;
use Drupal\Core\Controller\ControllerBase;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Controller for the AEO Crawler tracking report.
 */
final class CrawlerReportController extends ControllerBase {

  public function __construct(
    private readonly LlmTrackerInterface $llmTracker,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('aeo_hub.llm_tracker'),
    );
  }

  /**
   * Builds the crawler report page.
   *
   * @return array
   *   A render array.
   */
  public function report(): array {
    $stats = $this->llmTracker->getStats();
    $records = $this->llmTracker->getRecords();

    $build = [];

    $build['summary'] = [
      '#type' => 'details',
      '#title' => $this->t('Summary'),
      '#open' => TRUE,
    ];

    $summaryRows = [
      [$this->t('Total Calls'), $stats['total_calls']],
      [$this->t('Total Tokens'), $stats['total_tokens']],
      [$this->t('Avg Duration'), number_format($stats['avg_duration'], 4) . ' s'],
    ];

    $build['summary']['table'] = [
      '#type' => 'table',
      '#header' => [$this->t('Metric'), $this->t('Value')],
      '#rows' => $summaryRows,
      '#empty' => $this->t('No data available.'),
    ];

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

    $build['records'] = [
      '#type' => 'table',
      '#header' => $header,
      '#rows' => $rows,
      '#empty' => $this->t('No crawler calls recorded yet.'),
    ];

    return $build;
  }

}