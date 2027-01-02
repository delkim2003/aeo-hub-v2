<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Controller;

use Drupal\user\Entity\User;
use Drupal\aeo_analytics\Service\ScoreCalculatorInterface;
use Drupal\aeo_challenges\Entity\TeamChallenge;
use Drupal\aeo_challenges\Service\CreditServiceInterface;
use Drupal\aeo_challenges\Service\LeaderboardService;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\PageCache\ResponsePolicyInterface;
use Drupal\Core\Url;
use Drupal\Core\Block\BlockManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Controller for the teamer dashboard.
 */
final class TeamerDashboardController extends ControllerBase {

  public function __construct(
    private readonly ScoreCalculatorInterface $scoreCalculator,
    private readonly ResponsePolicyInterface $pageCacheKillSwitch,
    private readonly CreditServiceInterface $creditService,
    private readonly LeaderboardService $leaderboardService,
    private readonly BlockManagerInterface $blockManager,
    private readonly LoggerInterface $analyticsLogger,
    private readonly LoggerInterface $feedbackLogger,
    EntityTypeManagerInterface $entity_type_manager,
  ) {
    $this->entityTypeManager = $entity_type_manager;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('aeo_analytics.score_calculator'),
      $container->get('page_cache_kill_switch'),
      $container->get('aeo_challenges.credit_service'),
      $container->get('aeo_challenges.leaderboard_service'),
      $container->get('plugin.manager.block'),
      $container->get('logger.channel.aeo_analytics'),
      $container->get('logger.channel.aeo_feedback'),
      $container->get('entity_type.manager'),
    );
  }

  /**
   * Builds the teamer dashboard page.
   */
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
      /** @var \Drupal\node\NodeInterface $n */
      if ($n->isPublished()) {
        $published++;
      }
      $totalScore += $calc->calculateNodeScore($n)['score'];
    }
    $avgScore = count($nodes) > 0 ? round($totalScore / count($nodes)) : 0;

    $build = [];
    $build['#attached']['library'][] = 'claro/global-styling';
    $build['#attached']['library'][] = 'aeo_theme/admin-css';

    $build['header'] = [
      '#type' => 'html_tag',
      '#tag' => 'h1',
      '#attributes' => ['class' => ['teamer-dashboard-header']],
      '#value' => 'Willkommen, ' . $user->getDisplayName(),
    ];

    $build['kpi'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['teamer-kpi-row']],
    ];
    $build['kpi']['total'] = $this->kpiCard('Meine Beiträge', count($nodes), '#06D6A0');
    $build['kpi']['published'] = $this->kpiCard('Veröffentlicht', $published, '#4ADE80');
    $build['kpi']['avg'] = $this->kpiCard('Ø AEO-Score', $avgScore . '/100', '#FFD93D');

    // Challenges / Credits section.
    $balance = 0;
    $activeChallengeCount = 0;
    try {
      $balance = $this->creditService->getBalance((int) $user->id());
      // Nur laufende zaehlen, passend zur Liste unter /teamer/challenges.
      $now = \Drupal::time()->getRequestTime();
      $activeChallengeCount = count(array_filter(
        $this->entityTypeManager->getStorage('team_challenge')->loadByProperties(['status' => 'active']),
        static fn ($challenge): bool => $challenge instanceof TeamChallenge && $challenge->isRunning($now),
      ));
    }
    catch (\Throwable $e) {
      // Tables may not exist.
    }

    $build['challenges'] = [
      '#type' => 'details',
      '#title' => 'Meine Challenges & Credits',
      '#open' => TRUE,
      '#attributes' => ['class' => ['teamer-challenges-section']],
    ];
    $build['challenges']['kpi'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['teamer-challenges-kpi']],
    ];
    $build['challenges']['kpi']['balance'] = $this->kpiCard('Mein Guthaben', $balance . ' Credits', '#06D6A0');
    $build['challenges']['kpi']['active'] = $this->kpiCard('Aktive Challenges', (string) $activeChallengeCount, '#4ADE80');
    // Ablaufdatum im Guthaben sichtbar (Plan §5 Ablauf-Regel).
    try {
      $expiring = $this->creditService->getExpiringSummary((int) $user->id());
      if ((int) ($expiring['amount'] ?? 0) > 0) {
        $build['challenges']['kpi']['expiring'] = $this->kpiCard(
          'Verfallen am',
          date('d.m.Y', (int) $expiring['date']) . ' (' . (int) $expiring['amount'] . ' Credits)',
          '#FFD93D'
        );
      }
    }
    catch (\Throwable $e) {
      // Tables may not exist.
    }
    $build['challenges']['redeem_link'] = [
      '#type' => 'link',
      '#title' => 'Credits einlösen →',
      '#url' => Url::fromRoute('aeo_challenges.teamer_redeem'),
      '#attributes' => ['class' => ['button']],
    ];
    $build['challenges']['social_link'] = [
      '#type' => 'link',
      '#title' => '📱 Social einreichen →',
      '#url' => Url::fromRoute('aeo_challenges.social_submit'),
      '#attributes' => ['class' => ['button']],
    ];
    $build['challenges']['submissions_link'] = [
      '#type' => 'link',
      '#title' => '📱 Meine Einreichungen →',
      '#url' => Url::fromRoute('aeo_challenges.teamer_submissions'),
      '#attributes' => ['class' => ['button']],
    ];
    $build['challenges']['rules_link'] = [
      '#type' => 'link',
      '#title' => '📜 Regeln & Ablauf →',
      '#url' => Url::fromRoute('aeo_challenges.teamer_rules'),
      '#attributes' => ['class' => ['button']],
    ];
    $build['challenges']['credits_link'] = [
      '#type' => 'link',
      '#title' => '💰 Meine Credits →',
      '#url' => Url::fromRoute('aeo_challenges.teamer_credits'),
      '#attributes' => ['class' => ['button']],
    ];
    $build['challenges']['catalog_link'] = [
      '#type' => 'link',
      '#title' => '🎁 Reward-Katalog →',
      '#url' => Url::fromRoute('aeo_challenges.teamer_catalog'),
      '#attributes' => ['class' => ['button']],
    ];
    // „Credits folgen"-Marker (Plan R3 E3-F2/P5): veröffentlichte Beiträge
    // ohne Contribution-Buchung = Gutschrift offen oder fehlgeschlagen.
    $pending_nids = [];
    $node_storage = $this->entityTypeManager->getStorage('node');
    try {
      $published_nids = $node_storage->getQuery()
        ->condition('uid', $user->id())
        ->condition('type', 'blog')
        ->condition('status', 1)
        ->accessCheck(TRUE)
        ->sort('created', 'DESC')
        ->range(0, 10)
        ->execute();
      if ($published_nids !== []) {
        // Explizite skalare Platzhalter (D11: Array-Expansion braucht ':n[]',
        // funktional hier eindeutiger als IN-Expansion).
        $placeholders = [];
        $args = [':t' => 'node'];
        foreach (array_values($published_nids) as $i => $p5nid) {
          $placeholders[] = ':n' . $i;
          $args[':n' . $i] = (int) $p5nid;
        }
        $booked = array_map('intval', \Drupal::database()->query(
          'SELECT ref_id FROM {team_contribution} WHERE ref_type = :t AND ref_id IN (' . implode(', ', $placeholders) . ')',
          $args
        )->fetchCol());
        foreach ($published_nids as $nid) {
          if (!in_array((int) $nid, $booked, TRUE)) {
            $pending_nids[] = (int) $nid;
          }
        }
      }
    }
    catch (\Throwable $e) {
      // Tables may not exist.
    }
    if ($pending_nids !== []) {
      $items = [];
      foreach ($node_storage->loadMultiple($pending_nids) as $pnode) {
        $items[] = '⏳ ' . (string) $pnode->label() . ' — Credits folgen';
      }
      $build['challenges']['credits_folgen'] = [
        '#type' => 'details',
        '#title' => '⏳ Credits folgen (' . count($items) . ')',
        '#open' => TRUE,
        '#attributes' => ['class' => ['teamer-credits-folgen']],
        'list' => [
          '#theme' => 'item_list',
          '#items' => $items,
        ],
      ];
    }
    $build['challenges']['challenges_link'] = [
      '#type' => 'link',
      '#title' => 'Alle Challenges anzeigen →',
      '#url' => Url::fromRoute('aeo_challenges.teamer_challenges'),
      '#attributes' => ['class' => ['button']],
    ];
    $build['challenges']['leaderboard_link'] = [
      '#type' => 'link',
      '#title' => '🏆 Rangliste →',
      '#url' => Url::fromRoute('aeo_challenges.leaderboard'),
      '#attributes' => ['class' => ['button']],
    ];
    $build['challenges']['password_link'] = [
      '#type' => 'link',
      '#title' => '🔐 Passwort ändern →',
      '#url' => Url::fromRoute('entity.user.edit_form', ['user' => $user->id()]),
      '#attributes' => ['class' => ['button']],
    ];
    $build['challenges']['termine_link'] = [
      '#type' => 'link',
      '#title' => '📅 Teamer-Termine →',
      '#url' => Url::fromRoute('aeo_teamer_terms.monatsansicht'),
      '#attributes' => ['class' => ['button']],
    ];
    // Block „Naechste Teamer-Termine" (aeo_teamer_terms) inline rendern.
    try {
      $block_manager = $this->blockManager;
      if ($block_manager->hasDefinition('next_termine_block')) {
        $build['challenges']['termine_block'] = $block_manager->createInstance('next_termine_block')->build();
      }
    }
    catch (\Throwable $e) {
      $this->analyticsLogger->error('NextTermineBlock-Render fehlgeschlagen: @m', ['@m' => $e->getMessage()]);
    }

    // Inline leaderboard (top 5).
    try {
      $leaderboard = $this->leaderboardService->getLeaderboard(5);
      if (!empty($leaderboard)) {
        $rows = [];
        foreach ($leaderboard as $entry) {
          $medal = $entry['rank'] === 1 ? '🥇' : ($entry['rank'] === 2 ? '🥈' : ($entry['rank'] === 3 ? '🥉' : '#' . $entry['rank']));
          $user_entity = User::load($entry['uid']);
          $name = $user_entity ? $user_entity->getDisplayName() : $entry['name'];
          $rows[] = [
            ['data' => $medal],
            ['data' => $name],
            ['data' => $entry['credits'] . ' Credits'],
          ];
        }
        $build['challenges']['leaderboard_table'] = [
          '#type' => 'details',
          '#title' => '🏆 Top 5 Rangliste',
          '#open' => TRUE,
          '#attributes' => ['class' => ['teamer-challenges-section']],
          'table' => [
            '#theme' => 'table',
            '#header' => ['', 'Teamer', 'Credits'],
            '#rows' => $rows,
          ],
        ];
      }
    }
    catch (\Throwable $e) {
      // Leaderboard service not available.
    }

    $build['actions'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['teamer-actions']],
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

    // ── Feedback & Fragen ───────────────────────────────────────────
    if ($this->currentUser()->hasPermission('submit team feedback')) {
      $build['feedback'] = [
        '#type' => 'details',
        '#title' => 'Feedback & Fragen',
        '#open' => FALSE,
        '#attributes' => ['class' => ['teamer-feedback-section']],
      ];
      $build['feedback']['intro'] = [
        '#markup' => '<p>Anregungen, Bugs, Produktprobleme oder Fragen? Schreib uns direkt — das Team liest jede Nachricht.</p>',
      ];
      try {
        $build['feedback']['form'] = $this->formBuilder()->getForm('Drupal\aeo_feedback\Form\FeedbackForm');
      }
      catch (\Throwable $e) {
        $this->feedbackLogger->error('Feedback-Formular konnte nicht geladen werden: @message (@class in @file:@line)', [
          '@message' => $e->getMessage() ?: '(leere Message)',
          '@class' => get_class($e),
          '@file' => $e->getFile(),
          '@line' => $e->getLine(),
        ]);
        $build['feedback']['error'] = [
          '#markup' => '<p>Das Feedback-Formular ist derzeit nicht verfügbar.</p>',
        ];
      }
    }

    if (empty($nodes)) {
      $build['empty'] = [
        '#markup' => '<div style="background:#f8f9fa;padding:40px;text-align:center;font-size:0.9rem;border-radius:8px;border:1px solid #d4d4d8;"><p style="font-size:1.2em;">Noch keine Inhalte erstellt.</p><p>Klicke auf <strong>Neuer Blog-Artikel</strong> um loszulegen.</p></div>',
      ];
      return $build;
    }

    $header = ['Titel', 'Status', 'Score', 'Antwort', 'FAQ', 'Überschriften', 'Inhalt', ''];
    $rows = [];
    foreach ($nodes as $node) {
      /** @var \Drupal\node\NodeInterface $node */
      $score = $calc->calculateNodeScore($node);
      $f = $score['factors'];
      $color = $this->scoreColor((int) $score['score']);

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
        self::factorCell($f, 'answer'),
        self::factorCell($f, 'faq'),
        self::factorCell($f, 'headings'),
        self::factorCell($f, 'content'),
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

  /**
   * Returns the traffic-light color for a score from config thresholds.
   *
   * Re-Audit 24.12.2026: vorher hardcodierte 70/40 an zwei Stellen — bei
   * einer Schwellen-Aenderung in aeo_hub.settings wies die Ampel ab.
   */
  private function scoreColor(int $score): string {
    $config = $this->config('aeo_hub.settings');
    $greenCfg = $config->get('score_threshold_green');
    $yellowCfg = $config->get('score_threshold_yellow');
    $green = is_numeric($greenCfg) ? (int) $greenCfg : 70;
    $yellow = is_numeric($yellowCfg) ? (int) $yellowCfg : 40;
    return $score >= $green ? '#06D6A0' : ($score >= $yellow ? '#FFD93D' : '#FF6B6B');
  }

  /**
   * Builds a KPI card render array.
   */
  protected function kpiCard(string $label, $value, string $color): array {
    $numericValue = is_string($value) && str_contains($value, '/')
        ? (int) explode('/', $value)[0]
        : (int) $value;

    $scoreColor = $this->scoreColor($numericValue);

    $textColor = is_string($value) && str_contains($value, '/') ? $scoreColor : $color;

    return [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['teamer-kpi-card'],
        'style' => "--kpi-color: {$color};",
      ],
      'label' => [
        '#type' => 'html_tag',
        '#tag' => 'div',
        '#attributes' => ['class' => ['teamer-kpi-label']],
        '#value' => $label,
      ],
      'value' => [
        '#type' => 'html_tag',
        '#tag' => 'div',
        '#attributes' => ['class' => ['teamer-kpi-value'], 'style' => "color:{$textColor};"],
        '#value' => $value,
      ],
    ];
  }

  /**
   * Liefert die Zelle "score/max" eines Faktors per Namen.
   *
   * Namens-Zugriff statt hartem Index: bricht nicht mehr still, wenn sich
   * die Reihenfolge der Faktoren in calculateNodeScore() aendert.
   *
   * @param array<int, array<string, mixed>> $factors
   *   Die Faktor-Liste des Scores.
   * @param string $name
   *   Der Faktor-Name (z. B. 'answer').
   *
   * @return string
   *   "score/max" oder '-', wenn der Faktor fehlt.
   */
  private static function factorCell(array $factors, string $name): string {
    foreach ($factors as $factor) {
      if (($factor['name'] ?? NULL) === $name) {
        return $factor['score'] . '/' . $factor['max'];
      }
    }
    return '-';
  }

}
