<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Controller;

use Drupal\aeo_analytics\Service\DashboardDataServiceInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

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
      'latest' => [
        '#type' => 'details',
        '#title' => $this->t('Neueste Inhalte'),
        '#open' => TRUE,
        'table' => $this->buildLatestTable($data['latestNodes']),
      ],
      '#cache' => [
        'contexts' => ['session'],
        'tags' => array_merge(
          ['node_list'],
          array_map(fn($b) => "node_list:$b", array_keys($data['contentTypes'])),
        ),
        'max-age' => 300,
      ],
    ];

    return $build;
  }

  public function publish(NodeInterface $node): RedirectResponse {
    if (!$this->currentUser()->hasPermission('use editorial transition needs_review_published')) {
      throw new AccessDeniedHttpException();
    }

    if (!$node->hasField('moderation_state')
        || (string) $node->moderation_state->value !== 'needs_review') {
      $this->messenger()->addError(
        $this->t('Nur Inhalte im Status "Needs Review" können veröffentlicht werden.')
      );
      return new RedirectResponse(Url::fromRoute('aeo_analytics.dashboard')->toString());
    }

    $node->set('moderation_state', 'published');
    $node->save();

    $this->messenger()->addStatus(
      $this->t('Inhalt "@title" veröffentlicht.', ['@title' => $node->label()])
    );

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

  private function buildLatestTable(array $nodes): array {
    $rows = [];
    foreach ($nodes as $node) {
      $titleLink = [
        '#type' => 'link',
        '#title' => $node['title'],
        '#url' => Url::fromUri('internal:' . $node['editUrl']),
      ];

      $row = [
        ['data' => $titleLink],
        ['data' => $node['type']],
        ['data' => $node['status']],
        ['data' => $node['score']],
        ['data' => $node['changed']],
        ['data' => $node['author']],
      ];

      if ($node['moderationState'] === 'needs_review') {
        $publishUrl = Url::fromRoute('aeo_analytics.dashboard_publish', [
          'node' => $node['nid'],
        ], [
          'query' => ['token' => \Drupal::csrfToken()->get('aeo_analytics.dashboard_publish')],
        ]);
        $publishForm = [
          '#type' => 'form',
          '#action' => $publishUrl->toString(),
          '#method' => 'post',
          'submit' => [
            '#type' => 'submit',
            '#value' => $this->t('Veröffentlichen'),
            '#attributes' => ['class' => ['button', 'button--small']],
          ],
        ];
        $row[] = ['data' => $publishForm];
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
      $this->t('Aktion'),
    ];

    return [
      '#type' => 'table',
      '#header' => $header,
      '#rows' => $rows,
      '#attributes' => ['class' => ['aeo-latest-table']],
    ];
  }

}
