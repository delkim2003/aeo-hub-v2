<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Controller;

use Drupal\aeo_analytics\Service\ScoreCalculatorInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\PageCache\ResponsePolicyInterface;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

final class TeamerDashboardController extends ControllerBase {

  public function __construct(
    private readonly ScoreCalculatorInterface $scoreCalculator,
    private readonly ResponsePolicyInterface $pageCacheKillSwitch,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('aeo_analytics.score_calculator'),
      $container->get('page_cache_kill_switch'),
    );
  }

  public function dashboard(): array {
    $this->pageCacheKillSwitch->trigger();

    $user = $this->currentUser();

    $nids = $this->entityTypeManager()->getStorage('node')->getQuery()
      ->condition('uid', $user->id())
      ->condition('type', ['blog', 'faq'], 'IN')
      ->accessCheck(TRUE)
      ->sort('created', 'DESC')
      ->range(0, 50)
      ->execute();

    $nodes = !empty($nids) ? $this->entityTypeManager()->getStorage('node')->loadMultiple($nids) : [];
    $calc = $this->scoreCalculator;
    $published = 0;
    $totalScore = 0;

    foreach ($nodes as $n) {
      if ($n->isPublished()) {
        $published++;
      }
      $totalScore += $calc->calculateNodeScore($n)['score'];
    }
    $avgScore = count($nodes) > 0 ? round($totalScore / count($nodes)) : 0;

    $build = [];
    $build['#attached']['library'][] = 'claro/global-styling';

    $build['header'] = [
      '#type' => 'html_tag',
      '#tag' => 'h1',
      '#attributes' => ['style' => 'font-size:1.3rem;margin-bottom:1rem;'],
      '#value' => 'Willkommen, ' . $user->getDisplayName(),
    ];

    $build['kpi'] = [
      '#type' => 'container',
      '#attributes' => ['style' => 'display:flex;gap:20px;margin-bottom:1.5rem;'],
    ];
    $build['kpi']['total'] = $this->kpiCard('Meine Beiträge', count($nodes), '#06D6A0');
    $build['kpi']['published'] = $this->kpiCard('Veröffentlicht', $published, '#4ADE80');
    $build['kpi']['avg'] = $this->kpiCard('Ø AEO-Score', $avgScore . '/100', '#FFD93D');

    // Challenges / Credits section.
    $balance = 0;
    $activeChallengeCount = 0;
    try {
      $balance = (int) \Drupal::service('aeo_challenges.credit_service')->getBalance((int) $user->id());
      $activeChallengeCount = (int) \Drupal::entityTypeManager()->getStorage('team_challenge')
        ->getQuery()->accessCheck(FALSE)->condition('status', 'active')->count()->execute();
    }
    catch (\Throwable $e) {
      // Tables may not exist.
    }

    $build['challenges'] = [
      '#type' => 'details',
      '#title' => 'Meine Challenges & Credits',
      '#open' => TRUE,
      '#attributes' => ['style' => 'margin:1.5rem 0;'],
    ];
    $build['challenges']['kpi'] = [
      '#type' => 'container',
      '#attributes' => ['style' => 'display:flex;gap:20px;margin-bottom:1rem;'],
    ];
    $build['challenges']['kpi']['balance'] = $this->kpiCard('Mein Guthaben', $balance . ' Credits', '#06D6A0');
    $build['challenges']['kpi']['active'] = $this->kpiCard('Aktive Challenges', (string) $activeChallengeCount, '#4ADE80');
    $build['challenges']['redeem_link'] = [
      '#type' => 'link',
      '#title' => 'Credits einlösen →',
      '#url' => Url::fromRoute('aeo_challenges.teamer_redeem'),
      '#attributes' => ['class' => ['button']],
    ];
    $build['challenges']['challenges_link'] = [
      '#type' => 'link',
      '#title' => 'Alle Challenges anzeigen →',
      '#url' => Url::fromRoute('aeo_challenges.teamer_challenges'),
      '#attributes' => ['class' => ['button'], 'style' => 'margin-left:1rem;'],
    ];

    $build['actions'] = [
      '#type' => 'container',
      '#attributes' => ['style' => 'margin:1rem 0;'],
    ];
    $build['actions']['new_blog'] = [
      '#type' => 'link',
      '#title' => '+ Neuer Blog-Artikel',
      '#url' => Url::fromRoute('node.add', ['node_type' => 'blog']),
      '#attributes' => ['class' => ['button', 'button--primary']],
    ];

    $autor_nids = $this->entityTypeManager()->getStorage('node')->getQuery()
      ->condition('uid', $user->id())
      ->condition('type', 'autor')
      ->accessCheck(TRUE)
      ->range(0, 1)
      ->execute();

    if (!empty($autor_nids)) {
      $autor_nid = reset($autor_nids);
      $build['actions']['edit_autor'] = [
        '#type' => 'link',
        '#title' => 'Mein Profil bearbeiten',
        '#url' => Url::fromRoute('entity.node.edit_form', ['node' => $autor_nid]),
        '#attributes' => ['class' => ['button', 'button--primary']],
      ];
    }
    else {
      $build['actions']['new_autor'] = [
        '#type' => 'link',
        '#title' => 'Mein Profil erstellen',
        '#url' => Url::fromRoute('node.add', ['node_type' => 'autor']),
        '#attributes' => ['class' => ['button', 'button--primary']],
      ];
    }
    $build['actions']['all_content'] = [
      '#type' => 'link',
      '#title' => 'Alle meine Inhalte',
      '#url' => Url::fromRoute('system.admin_content'),
      '#options' => ['query' => ['uid' => $user->id()]],
      '#attributes' => ['class' => ['button', 'button--primary']],
    ];

    if (empty($nodes)) {
      $build['empty'] = [
        '#markup' => '<div style="background:#f8f9fa;padding:40px;text-align:center;font-size:0.9rem;border-radius:8px;border:1px solid #d4d4d8;"><p style="font-size:1.2em;">Noch keine Inhalte erstellt.</p><p>Klicke auf <strong>Neuer Blog-Artikel</strong> um loszulegen.</p></div>',
      ];
      return $build;
    }

    $header = ['Titel', 'Status', 'Score', 'Antwort', 'Struktur', 'Lesbarkeit', 'KI', ''];
    $rows = [];
    foreach ($nodes as $node) {
      $score = $calc->calculateNodeScore($node);
      $f = $score['factors'];
      $color = $score['score'] >= 70 ? '#06D6A0' : ($score['score'] >= 40 ? '#FFD93D' : '#FF6B6B');

      $rows[] = [
        $node->toLink()->toString(),
        ($node->hasField('moderation_state') && !$node->get('moderation_state')->isEmpty()
          ? ($node->get('moderation_state')->value === 'published' ? '✅ Live' : '⏳ Entwurf')
          : ($node->isPublished() ? '✅ Live' : '⏳ Entwurf')),
        ['data' => [
          '#type' => 'inline_template',
          '#template' => '<strong style="color:{{ color }}">{{ score }}/100</strong>',
          '#context' => ['color' => $color, 'score' => $score['score']],
        ]],
        $f[0]['score'] . '/' . $f[0]['max'],
        $f[1]['score'] . '/' . $f[1]['max'],
        $f[2]['score'] . '/' . $f[2]['max'],
        $f[3]['score'] . '/' . $f[3]['max'],
        $node->toLink('✏️ Bearbeiten', 'edit-form', ['attributes' => ['class' => ['button', 'button--small']]])->toString(),
      ];
    }

    $build['table'] = [
      '#type' => 'table',
      '#header' => $header,
      '#rows' => $rows,
      '#empty' => 'Noch keine Inhalte.',
    ];

    return $build;
  }

  protected function kpiCard(string $label, $value, string $color): array {
    $numericValue = is_string($value) && str_contains($value, '/')
        ? (int) explode('/', $value)[0]
        : (int) $value;

    $scoreColor = $numericValue >= 70 ? '#06D6A0' : ($numericValue >= 40 ? '#FFD93D' : '#FF6B6B');

    $textColor = is_string($value) && str_contains($value, '/') ? $scoreColor : $color;

    return [
      '#type' => 'container',
      '#attributes' => [
        'style' => "flex:1;background:#f8f9fa;padding:24px;border-radius:8px;border:1px solid #d4d4d8;border-top:4px solid $color;",
      ],
      'label' => [
        '#type' => 'html_tag',
        '#tag' => 'div',
        '#attributes' => ['style' => 'color:#222330;font-size:0.75rem;font-weight:600;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:8px;'],
        '#value' => $label,
      ],
      'value' => [
        '#type' => 'html_tag',
        '#tag' => 'div',
        '#attributes' => ['style' => 'font-size:2rem;font-weight:800;color:' . $textColor . ';'],
        '#value' => $value,
      ],
    ];
  }

}