<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Controller;

use Drupal\aeo_challenges\Entity\TeamRedemption;
use Drupal\aeo_challenges\Entity\TeamSocialSubmission;
use Drupal\aeo_challenges\Form\RewardRedeemForm;
use Drupal\aeo_challenges\Service\ChallengeProgressServiceInterface;
use Drupal\aeo_challenges\Service\CreditServiceInterface;
use Drupal\aeo_challenges\Service\NotificationServiceInterface;
use Drupal\aeo_challenges\Service\ProfileBonusService;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Render\Markup;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * Controller for teamer-facing challenge views.
 */
final class ChallengeTeamerController extends ControllerBase implements ContainerInjectionInterface {

  /**
   * The credit service.
   *
   * @var \Drupal\aeo_challenges\Service\CreditServiceInterface
   */
  private readonly CreditServiceInterface $creditService;

  /**
   * The challenge progress service.
   *
   * @var \Drupal\aeo_challenges\Service\ChallengeProgressServiceInterface
   */
  private readonly ChallengeProgressServiceInterface $progressService;

  /**
   * The notification service.
   *
   * @var \Drupal\aeo_challenges\Service\NotificationServiceInterface
   */
  private readonly NotificationServiceInterface $notificationService;

  /**
   * The time service.
   *
   * @var \Drupal\Component\Datetime\TimeInterface
   */
  private readonly TimeInterface $time;

  /**
   * Constructs a ChallengeTeamerController.
   */
  public function __construct(
    CreditServiceInterface $creditService,
    ChallengeProgressServiceInterface $progressService,
    NotificationServiceInterface $notificationService,
    TimeInterface $time,
    private readonly ProfileBonusService $profileBonus,
  ) {
    $this->creditService = $creditService;
    $this->progressService = $progressService;
    $this->notificationService = $notificationService;
    $this->time = $time;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('aeo_challenges.credit_service'),
      $container->get('aeo_challenges.progress_service'),
      $container->get('aeo_challenges.notification_service'),
      $container->get('datetime.time'),
      $container->get('aeo_challenges.profile_bonus'),
    );
  }

  /**
   * Displays active challenges for the current teamer.
   *
   * @return array
   *   A render array.
   */
  public function challenges(): array {
    $storage = $this->entityTypeManager()->getStorage('team_challenge');
    $now = $this->time->getRequestTime();
    $ids = $storage->getQuery()
      ->accessCheck(TRUE)
      ->condition('status', 'active')
      ->sort('created', 'DESC')
      ->pager(50)
      ->execute();

    $entities = $storage->loadMultiple($ids);
    // Laufende zuerst. Beendete bleiben sichtbar, bis der Admin sie
    // abschliesst. Kuenftige erscheinen erst am Starttag.
    $running = [];
    $ended = [];
    foreach ($entities as $entity) {
      /** @var \Drupal\aeo_challenges\Entity\TeamChallenge $entity */
      if ($entity->hasEnded($now)) {
        $ended[] = $entity;
      }
      elseif ($entity->hasStarted($now)) {
        $running[] = $entity;
      }
    }
    $filtered = array_merge($running, $ended);

    if (empty($filtered)) {
      return [
        '#cache' => ['contexts' => ['user']],
        '#prefix' => '<div class="teamer-challenges">',
        '#suffix' => '</div>',
        'blog_link' => $this->blogCreateLink(),
        'rules_link' => $this->rulesLink(),
        'credits_link' => $this->creditsLink(),
        'social_submissions' => $this->socialSubmissionLinks(),
        'content' => ['#markup' => '<p>' . $this->t('No active challenges at the moment. Check back later!') . '</p>'],
      ];
    }

    foreach ($filtered as $challenge) {
      $start = $this->formatDay((string) $challenge->get('start_date')->value);
      $end = $this->formatDay((string) $challenge->get('end_date')->value);
      $lauf = '';
      if ($challenge->hasEnded($now)) {
        $lauf = $this->t('Beendet am @end – keine Teilnahme mehr möglich', ['@end' => $end]);
      }
      elseif ($start !== '' && $end !== '') {
        $lauf = $this->t('Läuft @start – @end', ['@start' => $start, '@end' => $end]);
      }
      elseif ($start !== '') {
        $lauf = $this->t('Läuft @start – unbefristet', ['@start' => $start]);
      }
      elseif ($end !== '') {
        $lauf = $this->t('Läuft bis @end', ['@end' => $end]);
      }

      // Fortschritt (P2): globale EINHEITEN – die Anzeige zeigt exakt die
      // Zahlen, ueber die der Freeze entscheidet (Plan §5), plus die
      // Uebertreffen-Anzeige „Ziel erreicht (+N)" (Plan §4).
      $progress = $this->progressService->getGlobalProgress((int) $challenge->id());
      $current = (int) $progress['current'];
      $target = (int) $progress['target'];
      if ($target > 0 && $current > $target) {
        $label = (string) $this->t('Ziel erreicht (+@over)', ['@over' => $current - $target]);
      }
      elseif ($target > 0) {
        $label = (string) $this->t('@current von @target geschafft — noch @remaining', [
          '@current' => $current,
          '@target' => $target,
          '@remaining' => (int) $progress['remaining'],
        ]);
      }
      else {
        $label = (string) $this->t('@current Beiträge', ['@current' => $current]);
      }
      $progressMarkup = sprintf(
        '<div>%s</div>'
        . '<div style="width:100%%;flex:0 0 100%%;height:8px;border-radius:4px;background:#f1f5f9;margin-top:4px">'
        . '<div style="width:%s%%;height:8px;border-radius:4px;background:#16a34a"></div>'
        . '</div>',
        $label,
        min(100, $progress['percentage']),
      );
      $progress_cell = ['#markup' => Markup::create($progressMarkup)];
      if (ProfileBonusService::isProfileChallenge($challenge)) {
        $progress_cell = $this->profileStatus();
      }
      $rows[] = [
        ['data' => $challenge->label(), 'data-label' => (string) $this->t('Challenge')],
        ['data' => strip_tags(
          (string) ($challenge->get('description')->value ?? '')
        ), 'data-label' => (string) $this->t('Description')],
        ['data' => $challenge->get('target')->value ?? 0, 'data-label' => (string) $this->t('Ziel')],
        [
          'data' => (int) $challenge->get('credits_per_unit')->value,
          'data-label' => (string) $this->t('Credits/Beitrag'),
        ],
        ['data' => (string) $this->t('@bonus (@mode)', [
          '@bonus' => (int) $challenge->get('bonus_credits')->value,
          '@mode' => (string) $challenge->get('bonus_mode')->value,
        ]), 'data-label' => (string) $this->t('Bonus')],
        ['data' => $lauf, 'data-label' => (string) $this->t('Läuft')],
        ['data' => $progress_cell, 'data-label' => (string) $this->t('Fortschritt')],
      ];
    }

    $build = [
      '#cache' => ['contexts' => ['user']],
      '#prefix' => '<div class="teamer-challenges">',
      '#suffix' => '</div>',
      'blog_link' => $this->blogCreateLink(),
      'rules_link' => $this->rulesLink(),
      'credits_link' => $this->creditsLink(),
      'social_submissions' => $this->socialSubmissionLinks(),
      'table' => [
        '#theme' => 'table',
        '#header' => [
          $this->t('Challenge'),
          $this->t('Description'),
          $this->t('Ziel'),
          $this->t('Credits/Beitrag'),
          $this->t('Bonus'),
          $this->t('Läuft'),
          $this->t('Fortschritt'),
        ],
        '#rows' => $rows,
        '#empty' => $this->t('No active challenges.'),
        '#attributes' => ['class' => ['teamer-challenges__table']],
      ],
      'pager' => ['#type' => 'pager'],
    ];

    $build['#attached']['library'][] = 'aeo_challenges/admin_mobile';
    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['aeo-table-scroll']],
      'content' => $build,
    ];
  }

  /**
   * Displays the credit booking history for the current teamer.
   *
   * @return array
   *   A render array.
   */
  public function credits(): array {
    $userId = (int) $this->currentUser()->id();
    $balance = $this->creditService->getBalance($userId);
    $history = $this->creditService->getHistory($userId);

    $sourceLabels = [
      'challenge_unit' => 'Beitrag',
      'challenge_bonus' => 'Challenge-Bonus',
      'social_unit' => 'Social-Beitrag',
      'mix_bonus' => 'Mix-Bonus',
      'redeem_debit' => 'Einloesung',
      'redeem_refund' => 'Rueckbuchung',
      'expiry_debit' => 'Verfall',
    ];

    $rows = [];
    foreach ($history as $entry) {
      $source = $sourceLabels[$entry['source']] ?? $entry['source'];
      $expiry = '—';
      if ($entry['amount'] > 0 && $entry['expires_at'] > 0) {
        $expiry = date('d.m.Y', (int) $entry['expires_at']);
      }
      $rows[] = [
        ['data' => date('d.m.Y', (int) $entry['created'])],
        ['data' => Html::escape((string) $source)],
        ['data' => Html::escape((string) $entry['challenge_title'])],
        ['data' => sprintf('%+d', (int) $entry['amount'])],
        ['data' => $expiry],
      ];
    }

    return [
      '#cache' => ['contexts' => ['user']],
      'balance' => [
        '#type' => 'html_tag',
        '#tag' => 'h3',
        '#value' => $this->t('Guthaben: @credits Credits', ['@credits' => $balance]),
      ],
      'heading' => [
        '#type' => 'html_tag',
        '#tag' => 'h3',
        '#value' => $this->t('Meine Credits'),
      ],
      'table' => [
        '#theme' => 'table',
        '#header' => [
          $this->t('Datum'),
          $this->t('Quelle'),
          $this->t('Challenge'),
          $this->t('Betrag'),
          $this->t('Ablaufdatum'),
        ],
        '#rows' => $rows,
        '#empty' => $this->t('Noch keine Buchungen.'),
      ],
    ];
  }

  /**
   * Displays the redemption page for teamers.
   *
   * @return array
   *   A render array.
   */
  public function redeem(): array {
    $userId = (int) $this->currentUser()->id();
    $balance = $this->creditService->getBalance($userId);
    $now = $this->time->getRequestTime();
    $expiring = $this->creditService->getExpiringSummary($userId);

    // Fetch pending redemptions for the current user.
    $redemptionStorage = $this->entityTypeManager()->getStorage('team_redemption');
    $pendingIds = $redemptionStorage->getQuery()
      ->accessCheck(FALSE)
      ->condition('user_id', $userId)
      ->condition('status', 'pending')
      ->sort('created', 'ASC')
      ->execute();
    $pendingSection = [];
    $openDays = NULL;
    if (!empty($pendingIds)) {
      $pendingRedemptions = $redemptionStorage->loadMultiple($pendingIds);
      $pendingRows = [];
      $oldestCreated = NULL;
      foreach ($pendingRedemptions as $r) {
        /** @var \Drupal\aeo_challenges\Entity\TeamRedemption $r */
        $created = (int) $r->get('created')->value;
        if ($oldestCreated === NULL || $created < $oldestCreated) {
          $oldestCreated = $created;
        }
        $ageSeconds = max(0, $now - $created);
        $ageDays = (int) floor($ageSeconds / 86400);
        $rewardIdField = $r->get('reward_id')->first();
        $rid = $rewardIdField ? (int) $rewardIdField->get('target_id')->getValue() : 0;
        $reward = $rid ? $this->entityTypeManager()->getStorage('team_reward')->load($rid) : NULL;
        $rewardName = $reward ? $reward->label() : 'Reward #' . $rid;

        $actions = [
          'age' => ['#markup' => $this->t('Offene Einlösung seit @days Tagen', ['@days' => $ageDays]) . ' '],
        ];
        if ($ageSeconds >= 172800) {
          // Echter Link statt HTML-Formular: der XSS-Filter von #markup
          // entfernt form/input/button. Das Token haengt die Route an.
          $actions['reversal'] = [
            '#type' => 'link',
            '#title' => $this->t('Rückbuchung verlangen'),
            '#url' => Url::fromRoute('aeo_challenges.teamer_redemption_reversal_request', ['team_redemption' => $r->id()]),
            '#attributes' => ['class' => ['button', 'btn', 'btn-sm', 'btn-warning'], 'rel' => 'nofollow'],
          ];
        }

        $pendingRows[] = [
          ['data' => $rewardName],
          ['data' => $r->get('credits_cost')->value ?? 0],
          ['data' => $ageDays],
          ['data' => $actions],
        ];
      }
      if ($oldestCreated !== NULL) {
        $openDays = (int) ceil(max(0, $now - $oldestCreated) / 86400);
      }
      $pendingSection = [
        '#prefix' => '<h3>' . t('Deine offenen Einlösungen') . '</h3>',
        '#theme' => 'table',
        '#header' => [
          $this->t('Belohnung'),
          $this->t('Kosten'),
          $this->t('Tage offen'),
          $this->t('Status'),
        ],
        '#rows' => $pendingRows,
      ];
    }

    $build = [
      'balance' => [
        '#type' => 'html_tag',
        '#tag' => 'h3',
        '#value' => $this->t('Dein Guthaben: @credits Credits', ['@credits' => $balance]),
      ],
    ];

    // Belohnungskatalog (P6, Plan §8.4): Name | Punkte | EK/Barwert/Rabatt.
    $catalogStorage = $this->entityTypeManager->getStorage('team_reward');
    $catalogIds = $catalogStorage->getQuery()
      ->accessCheck(FALSE)
      ->condition('is_active', 1)
      ->sort('credits_cost', 'ASC')
      ->execute();
    if ($catalogIds !== []) {
      $catalogRows = [];
      foreach ($catalogStorage->loadMultiple($catalogIds) as $reward) {
        /** @var \Drupal\aeo_challenges\Entity\TeamReward $reward */
        $catalogRows[] = [
          ['data' => Html::escape((string) $reward->label())],
          ['data' => (int) $reward->get('credits_cost')->value],
          ['data' => Html::escape((string) $reward->get('description')->value)],
        ];
      }
      $build['catalog'] = [
        '#prefix' => '<h3>' . $this->t('Belohnungskatalog') . '</h3>',
        '#theme' => 'table',
        '#header' => [
          $this->t('Belohnung'),
          $this->t('Punkte'),
          $this->t('EK / Barwert / Rabatt'),
        ],
        '#rows' => $catalogRows,
        '#empty' => $this->t('Keine Belohnungen verfügbar.'),
      ];
    }

    if ($expiring['date'] !== NULL) {
      $build['expiring'] = [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('davon laufen @amount Credits am @date ab', [
          '@amount' => (int) $expiring['amount'],
          '@date' => date('d.m.Y', (int) $expiring['date']),
        ]),
      ];
    }

    if ($openDays !== NULL) {
      $build['pending_note'] = [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Offene Einloesung seit @days Tagen', ['@days' => $openDays]),
      ];
    }

    $build['credits_link'] = [
      '#type' => 'link',
      '#title' => $this->t('Meine Credits'),
      '#url' => Url::fromRoute('aeo_challenges.teamer_credits'),
    ];
    $build['redeem_form'] = $this->formBuilder()->getForm(RewardRedeemForm::class);

    if ($pendingSection) {
      $build['pending'] = $pendingSection;
    }

    // Nutzerspezifisch (Guthaben/Redemptions): Render-Cache pro User trennen.
    $build['#cache'] = ['contexts' => ['user']];
    $build['#attached']['library'][] = 'aeo_challenges/admin_mobile';
    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['aeo-table-scroll']],
      'content' => $build,
    ];
  }

  /**
   * Handles a teamer reversal request for a pending redemption.
   *
   * @param \Drupal\aeo_challenges\Entity\TeamRedemption $team_redemption
   *   The redemption entity.
   *
   * @return \Symfony\Component\HttpFoundation\RedirectResponse
   *   Redirect back to the redeem page.
   */
  public function reversalRequest($team_redemption): RedirectResponse {
    /** @var \Drupal\aeo_challenges\Entity\TeamRedemption $team_redemption */
    $redirect = new RedirectResponse('/admin/team-challenges/redeem');

    // Defense: must be a TeamRedemption entity.
    if (!$team_redemption instanceof TeamRedemption) {
      $this->messenger()->addError(t('Einlösung nicht gefunden.'));
      return $redirect;
    }

    $userId = (int) $this->currentUser()->id();
    $ownerIdField = $team_redemption->get('user_id')->first();
    $ownerId = (int) ($ownerIdField ? $ownerIdField->get('target_id')->getValue() : 0);
    if ($ownerId !== $userId) {
      $this->messenger()->addError(t('Diese Einlösung gehört nicht zu Ihrem Konto.'));
      return $redirect;
    }

    if ($team_redemption->get('status')->value !== 'pending') {
      $this->messenger()->addError(t('Diese Einlösung ist nicht mehr offen.'));
      return $redirect;
    }

    try {
      $sent = $this->notificationService->notifyAdmin('redemption_reversal_requested', [
        'user_id' => $userId,
        'redemption_id' => $team_redemption->id(),
      ]);
      if ($sent) {
        $this->messenger()->addStatus(t('Rückbuchung wurde angefordert. Der Admin wurde benachrichtigt.'));
      }
      else {
        $this->getLogger('aeo_challenges')->error('Reversal request for redemption @id: admin mail not sent.', ['@id' => $team_redemption->id()]);
        $this->messenger()->addError(t('Die Rückbuchungs-Anfrage ist fehlgeschlagen. Bitte erneut versuchen.'));
      }
    }
    catch (\Throwable $e) {
      $this->getLogger('aeo_challenges')->error('Reversal request failed: @msg', ['@msg' => $e->getMessage()]);
      $this->messenger()->addError(t('Die Rückbuchungs-Anfrage ist fehlgeschlagen. Bitte erneut versuchen.'));
    }

    return $redirect;
  }

  /**
   * Formatiert den Wert eines Datumsfelds (JJJJ-MM-TT) als Tag.
   */
  private function formatDay(string $value): string {
    if ($value === '') {
      return '';
    }
    // Altbestand: Zeitstempel statt Datum.
    return is_numeric($value) ? date('d.m.Y', (int) $value) : (new \DateTimeImmutable($value))->format('d.m.Y');
  }

  /**
   * Builds a link to the rulebook page.
   *
   * @return array
   *   A render array for the link.
   */
  private function rulesLink(): array {
    $url = Url::fromRoute('aeo_challenges.teamer_rules');
    return [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#attributes' => ['class' => ['teamer-challenges__rules-link']],
      '#value' => '<a href="' . $url->toString() . '">' . $this->t('Regelblatt') . '</a>',
    ];
  }

  /**
   * Builds the "Meine Credits" link for the dashboard link row.
   */
  private function creditsLink(): array {
    $url = Url::fromRoute('aeo_challenges.teamer_credits');
    return [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#attributes' => ['class' => ['teamer-challenges__credits-link']],
      '#value' => '<a href="' . $url->toString() . '">' . $this->t('Meine Credits') . '</a>',
    ];
  }

  /**
   * Builds the "Blog-Beitrag schreiben" CTA for the challenge link row.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  private function blogCreateLink(): array {
    $url = Url::fromRoute('node.add', ['node_type' => 'blog']);
    return [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#attributes' => ['class' => ['teamer-challenges__blog-link']],
      '#value' => '<a href="' . $url->toString() . '"><strong>' . $this->t('Blog-Beitrag schreiben') . '</strong></a>',
    ];
  }

  /**
   * Displays the current user's social submissions.
   *
   * @return array
   *   A render array.
   */
  public function mySubmissions(): array {
    $userId = (int) $this->currentUser()->id();
    $storage = $this->entityTypeManager()->getStorage('team_social_submission');
    $ids = $storage->getQuery()
      // Query is user-scoped: accessCheck(FALSE) safe because filtered by current user_id.
      ->accessCheck(FALSE)
      ->condition('user_id', $userId)
      ->sort('created', 'DESC')
      ->execute();

    if (empty($ids)) {
      return [
        '#cache' => ['contexts' => ['user']],
        '#attached' => [
          'library' => ['aeo_challenges/admin_mobile'],
        ],
        '#markup' => Markup::create(
          '<p class="empty-state"><strong>Noch keine Einreichungen.</strong>'
          . ' <strong>Starte jetzt und sammle deinen ersten Social-Credit!</strong></p>'
        ),
        'links' => [
          '#type' => 'link',
          '#title' => '📱 Social einreichen →',
          '#url' => Url::fromRoute('aeo_challenges.social_submit'),
          '#attributes' => ['class' => ['button']],
        ],
      ];
    }

    $challengeStorage = $this->entityTypeManager()->getStorage('team_challenge');
    $rows = [];
    foreach ($storage->loadMultiple($ids) as $submission) {
      if (!$submission instanceof TeamSocialSubmission) {
        continue;
      }
      $status = (string) $submission->get('status')->value;
      $challenge = $challengeStorage->load((int) $submission->get('challenge_id')->value);
      $challengeTitle = $challenge ? $challenge->label() : '#' . $submission->id();

      $type = $submission->getTypeLabel();

      if ($status === 'pending') {
        $statusLabel = '⏳ Prüfung';
      }
      elseif ($status === 'approved') {
        $statusLabel = '✅ Freigegeben';
      }
      else {
        $statusLabel = '❌ Zurückgewiesen';
      }

      $note = '';
      if ($status === 'rejected') {
        $note = strip_tags((string) $submission->get('admin_note')->value);
      }

      $action = '—';
      if ($status === 'pending') {
        $action = [
          '#type' => 'link',
          '#title' => '🗑 Löschen',
          '#url' => Url::fromRoute('aeo_challenges.teamer_social_delete', [
            'team_social_submission' => $submission->id(),
          ]),
        ];
      }
      elseif ($status === 'rejected') {
        $action = [
          '#type' => 'link',
          '#title' => '✏️ Nachbessern',
          '#url' => Url::fromRoute('aeo_challenges.teamer_social_edit', [
            'team_social_submission' => $submission->id(),
          ]),
        ];
      }

      $rows[] = [
        ['data' => $submission->id(), 'data-label' => (string) $this->t('#')],
        ['data' => $challengeTitle, 'data-label' => (string) $this->t('Challenge')],
        ['data' => $type, 'data-label' => (string) $this->t('Typ')],
        ['data' => date(
          'd.m.Y',
          (int) $submission->get('created')->value
        ), 'data-label' => (string) $this->t('Eingereicht')],
        ['data' => $statusLabel, 'data-label' => (string) $this->t('Status')],
        ['data' => $note, 'data-label' => (string) $this->t('Hinweis')],
        ['data' => $action, 'data-label' => (string) $this->t('Aktionen')],
      ];
    }

    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['aeo-table-scroll']],
      '#attached' => [
        'library' => ['aeo_challenges/admin_mobile'],
      ],
      'table' => [
        '#theme' => 'table',
        '#cache' => ['contexts' => ['user']],
        '#header' => [
          (string) $this->t('#'),
          (string) $this->t('Challenge'),
          (string) $this->t('Typ'),
          (string) $this->t('Eingereicht'),
          (string) $this->t('Status'),
          (string) $this->t('Hinweis'),
          (string) $this->t('Aktionen'),
        ],
        '#rows' => $rows,
        '#empty' => (string) $this->t('Noch keine Einreichungen.'),
      ],
    ];
  }

  /**
   * Zeigt statt eines Zaehlers, was am eigenen Autoren-Profil noch fehlt.
   *
   * @return array<string, mixed>
   *   Das Render-Array der Fortschritts-Zelle.
   */
  private function profileStatus(): array {
    $uid = (int) $this->currentUser()->id();
    if ($this->profileBonus->hasBonus($uid)) {
      return ['#plain_text' => (string) $this->t('Profil-Bonus gutgeschrieben')];
    }
    $storage = $this->entityTypeManager()->getStorage('node');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('type', 'autor')
      ->condition('uid', $uid)
      ->sort('nid')
      ->range(0, 1)
      ->execute();
    $node = $ids === [] ? NULL : $storage->load(reset($ids));
    if (!$node instanceof NodeInterface) {
      return ['#plain_text' => (string) $this->t('Dir ist noch kein Autoren-Profil zugeordnet.')];
    }
    $missing = $this->profileBonus->missingFields($node);
    return [
      'text' => [
        '#plain_text' => $missing === []
          ? (string) $this->t('Profil vollständig. Zum Gutschreiben einmal speichern.')
          : (string) $this->t('Es fehlt: @fields.', ['@fields' => implode(', ', $missing)]),
      ],
      'link' => [
        '#type' => 'link',
        '#title' => $this->t('Profil bearbeiten'),
        '#url' => Url::fromRoute('entity.node.edit_form', ['node' => $node->id()]),
        '#prefix' => ' ',
      ],
    ];
  }

  /**
   * Builds delete links for the current user's pending social submissions.
   *
   * @return array
   *   A render array (empty when there are no pending submissions).
   */
  private function socialSubmissionLinks(): array {
    $userId = (int) $this->currentUser()->id();
    $storage = $this->entityTypeManager()->getStorage('team_social_submission');
    $ids = $storage->getQuery()
      // Query is user-scoped: accessCheck(FALSE) safe because filtered by current user_id.
      ->accessCheck(FALSE)
      ->condition('user_id', $userId)
      ->condition('status', 'pending')
      ->sort('created', 'DESC')
      ->execute();

    if (empty($ids)) {
      return ['#cache' => ['contexts' => ['user']]];
    }

    $items = [];
    foreach ($storage->loadMultiple($ids) as $submission) {
      $delete_url = Url::fromRoute('aeo_challenges.teamer_social_delete', [
        'team_social_submission' => $submission->id(),
      ]);
      $items[] = [
        '#markup' => '<a href="' . $delete_url->toString() . '" class="teamer-challenges__social-delete">' . $this->t('Einreichung #@id löschen', ['@id' => $submission->id()]) . '</a>',
      ];
    }

    return [
      '#theme' => 'item_list',
      '#cache' => ['contexts' => ['user']],
      '#items' => $items,
      '#prefix' => '<div class="teamer-challenges__social-panel"><h3 class="teamer-challenges__social-title">' . $this->t('Deine offenen Social-Einreichungen') . '</h3>',
      '#suffix' => '<a href="' . Url::fromRoute('aeo_challenges.teamer_submissions')->toString() . '" class="teamer-challenges__social-all">' . $this->t('Alle meine Einreichungen ansehen →') . '</a></div>',
      '#wrapper_attributes' => ['class' => ['teamer-challenges__social-list']],
    ];
  }

}
