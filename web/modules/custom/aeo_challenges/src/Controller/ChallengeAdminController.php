<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Controller;

use Drupal\aeo_challenges\Form\RedemptionRejectForm;
use Drupal\aeo_challenges\Form\RedemptionApproveForm;
use Drupal\aeo_challenges\Entity\TeamRedemption;
use Drupal\aeo_challenges\Service\CreditServiceInterface;
use Drupal\aeo_challenges\Service\LeaderboardService;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Access\CsrfTokenGenerator;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Database\Connection;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Admin controller for TeamChallenge overview.
 */
final class ChallengeAdminController extends ControllerBase implements ContainerInjectionInterface {

  /**
   * The credit service.
   *
   * @var \Drupal\aeo_challenges\Service\CreditServiceInterface
   */
  private readonly CreditServiceInterface $creditService;

  /**
   * The leaderboard service.
   *
   * @var \Drupal\aeo_challenges\Service\LeaderboardService
   */
  private readonly LeaderboardService $leaderboardService;

  /**
   * The CSRF token generator.
   *
   * @var \Drupal\Core\Access\CsrfTokenGenerator
   */
  private readonly CsrfTokenGenerator $csrfToken;

  /**
   * Constructs a ChallengeAdminController.
   */
  public function __construct(
    CreditServiceInterface $creditService,
    LeaderboardService $leaderboardService,
    CsrfTokenGenerator $csrfToken,
    private readonly Connection $database,
    private readonly TimeInterface $time,
  ) {
    $this->creditService = $creditService;
    $this->leaderboardService = $leaderboardService;
    $this->csrfToken = $csrfToken;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('aeo_challenges.credit_service'),
      $container->get('aeo_challenges.leaderboard_service'),
      $container->get('csrf_token'),
      $container->get('database'),
      $container->get('datetime.time'),
    );
  }

  /**
   * Displays the challenge overview table.
   *
   * @return array
   *   A render array for the admin overview.
   */
  public function overview(): array {
    $storage = $this->entityTypeManager()->getStorage('team_challenge');
    $entities = $storage->loadMultiple();

    $rows = [];
    /** @var \Drupal\aeo_challenges\Entity\TeamChallenge $challenge */
    foreach ($entities as $challenge) {
      $status = $challenge->get('status')->value ?? 'draft';
      $actions = '';
      $editUrl = Url::fromRoute('entity.team_challenge.edit_form', ['team_challenge' => $challenge->id()]);
      $deleteUrl = Url::fromRoute('entity.team_challenge.delete_form', ['team_challenge' => $challenge->id()]);
      $actions .= '<a href="' . $editUrl->toString() . '" class="btn btn-sm btn-secondary">' . $this->t('Bearbeiten') . '</a> ';
      $actions .= '<a href="' . $deleteUrl->toString() . '" class="btn btn-sm btn-danger">' . $this->t('Löschen') . '</a>';
      if (in_array($status, ['frozen', 'active'], TRUE)) {
        $completeUrl = Url::fromRoute('aeo_challenges.team_challenge_complete', [
          'team_challenge' => $challenge->id(),
        ]);
        $actions .= ' <a href="' . $completeUrl->toString() . '" class="btn btn-sm btn-primary">' . $this->t('Challenge abschliessen') . '</a>';
        if ($status === 'active') {
          $earlyUrl = Url::fromRoute('aeo_challenges.team_challenge_complete', [
            'team_challenge' => $challenge->id(),
          ], ['query' => ['early' => 1]]);
          $actions .= ' <a href="' . $earlyUrl->toString() . '" class="btn btn-sm btn-danger">' . $this->t('Vorzeitig beenden') . '</a>';
        }
      }

      $rows[] = [
        ['data' => $challenge->toLink(), 'data-label' => $this->t('Title')],
        ['data' => $challenge->get('target')->value ?? 0, 'data-label' => $this->t('Ziel')],
        ['data' => (int) $challenge->get('credits_per_unit')->value, 'data-label' => $this->t('Credits/Beitrag')],
        ['data' => (string) $this->t('@bonus (@mode)', [
          '@bonus' => (int) $challenge->get('bonus_credits')->value,
          '@mode' => (string) $challenge->get('bonus_mode')->value,
        ]), 'data-label' => $this->t('Bonus')],
        ['data' => $status, 'data-label' => $this->t('Status')],
        ['data' => $challenge->get('month')->value ?? '-', 'data-label' => $this->t('Month')],
        ['data' => ['#markup' => $actions ?: '-'], 'data-label' => $this->t('Aktion')],
      ];
    }

    $table = [
      '#theme' => 'table',
      '#header' => [
        $this->t('Title'),
        $this->t('Ziel'),
        $this->t('Credits/Beitrag'),
        $this->t('Bonus'),
        $this->t('Status'),
        $this->t('Month'),
        $this->t('Aktion'),
      ],
      '#rows' => $rows,
      '#empty' => $this->t('No challenges found. Add one now.'),
    ];

    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['aeo-table-scroll']],
      'table' => $table,
      '#attached' => [
        'library' => ['aeo_challenges/admin_mobile'],
      ],
    ];
  }

  /**
   * Displays the redemptions management page.
   *
   * @return array
   *   A render array.
   */
  public function redemptions(): array {
    $storage = $this->entityTypeManager()->getStorage('team_redemption');
    $entities = $storage->loadMultiple();

    // Sort: pending first.
    /** @var \Drupal\aeo_challenges\Entity\TeamRedemption[] $entities */
    uasort($entities, function (TeamRedemption $a, TeamRedemption $b) {
      $order = ['pending' => 0, 'approved' => 1, 'rejected' => 2];
      return ($order[$a->get('status')->value] ?? 3) <=> ($order[$b->get('status')->value] ?? 3);
    });

    $rows = [];
    /** @var \Drupal\aeo_challenges\Entity\TeamRedemption $redemption */
    foreach ($entities as $redemption) {
      $status = $redemption->get('status')->value;
      $uid_field_item = $redemption->get('user_id')->first();
      $uid = $uid_field_item ? (int) $uid_field_item->get('target_id')->getValue() : NULL;
      /** @var \Drupal\user\Entity\User|null $user */
      $user = $uid ? $this->entityTypeManager()->getStorage('user')->load($uid) : NULL;
      $userName = $user ? $user->getDisplayName() : "UID {$uid}";

      $rewardIdField = $redemption->get('reward_id')->first();
      $rewardId = $rewardIdField ? (int) $rewardIdField->get('target_id')->getValue() : 0;
      $cost = $redemption->get('credits_cost')->value ?? 0;
      $created = $redemption->get('created')->value;
      $ageSeconds = $created ? max(0, $this->time->getRequestTime() - (int) $created) : 0;
      $slaNotice = '';
      if ($status === 'pending' && $ageSeconds > 172800) {
        $slaNotice = ' <span style="color:#c00;font-weight:bold;">(' . $this->t('SLA-Überzug') . ')</span>';
      }
      $date = $created ? date('d.m.Y H:i', (int) $created) : '-';

      $actions = '-';
      if ($status === 'pending') {
        $approveUrl = '/admin/team-challenges/redemptions/' . $redemption->id() . '/approve';
        $rejectUrl = '/admin/team-challenges/redemptions/' . $redemption->id() . '/reject';
        $csrfApprove = $this->csrfToken->get('aeo_redemption_' . $redemption->id());
        $csrfReject = $this->csrfToken->get('aeo_redemption_' . $redemption->id());
        $actions = [
          'approve' => \Drupal::service('form_builder')->getForm(RedemptionApproveForm::class, $redemption->id()),
          'reject' => \Drupal::service('form_builder')->getForm(RedemptionRejectForm::class, $redemption->id()),
        ];
      }

      $rows[] = [
        ['data' => $userName, 'data-label' => $this->t('Teamer')],
        ['data' => $rewardId, 'data-label' => $this->t('Reward')],
        ['data' => $cost, 'data-label' => $this->t('Credits')],
        ['data' => $status, 'data-label' => $this->t('Status')],
        ['data' => $date, 'data-label' => $this->t('Datum')],
        ['data' => $actions, 'data-label' => $this->t('Aktion (SLA 2 Werktage)')],
      ];
    }

    $table = [
      '#theme' => 'table',
      '#header' => [
        $this->t('Teamer'),
        $this->t('Reward'),
        $this->t('Credits'),
        $this->t('Status'),
        $this->t('Datum'),
        $this->t('Aktion (SLA 2 Werktage)'),
      ],
      '#rows' => $rows,
      '#empty' => $this->t('Keine Redemptions vorhanden.'),
    ];

    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['aeo-table-scroll']],
      'table' => $table,
      '#attached' => [
        'library' => ['aeo_challenges/admin_mobile'],
      ],
    ];
  }

  /**
   * Approves a redemption.
   *
   * @param \Drupal\aeo_challenges\Entity\TeamRedemption $team_redemption
   *   The redemption entity.
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The current request.
   *
   * @return \Symfony\Component\HttpFoundation\RedirectResponse
   *   Redirect back to redemptions page.
   */
  public function redemptionApprove($team_redemption, Request $request): RedirectResponse {
    // Defense: must be a TeamRedemption entity and still pending.
    if (!$team_redemption instanceof TeamRedemption) {
      $this->messenger()->addError(t('Einlösung nicht gefunden.'));
      return new RedirectResponse('/admin/team-challenges/manage-redemptions');
    }
    if ($team_redemption->get('status')->value !== 'pending') {
      $this->messenger()->addError(t('Diese Einlösung wurde bereits bearbeitet.'));
      return new RedirectResponse('/admin/team-challenges/manage-redemptions');
    }
    // CSRF validation.
    $token = $request->request->get('form_token', '');
    if (!$this->csrfToken->validate($token, 'aeo_redemption_' . $team_redemption->id())) {
      $this->messenger()->addError(t('Ungültiges Sicherheitstoken.'));
      return new RedirectResponse('/admin/team-challenges/manage-redemptions');
    }
    try {
      $this->creditService
        ->approveRedemption((int) $team_redemption->id());
      $this->messenger()->addStatus(t('Redemption #%id wurde bestätigt (SLA 2 Werktage).', ['%id' => $team_redemption->id()]));
    }
    catch (\Throwable $e) {
      $this->getLogger('aeo_challenges')->error('Redemption approve fehlgeschlagen: @msg', ['@msg' => $e->getMessage()]);
      $this->messenger()->addError(t('Der Vorgang ist fehlgeschlagen. Bitte erneut versuchen oder den Administrator kontaktieren.'));
    }

    return new RedirectResponse('/admin/team-challenges/manage-redemptions');
  }

  /**
   * Rejects a redemption.
   *
   * @param \Drupal\aeo_challenges\Entity\TeamRedemption $team_redemption
   *   The redemption entity.
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The current request.
   *
   * @return \Symfony\Component\HttpFoundation\RedirectResponse
   *   Redirect back to redemptions page.
   */
  public function redemptionReject($team_redemption, Request $request): RedirectResponse {
    // Defense: must be a TeamRedemption entity and still pending.
    if (!$team_redemption instanceof TeamRedemption) {
      $this->messenger()->addError(t('Einlösung nicht gefunden.'));
      return new RedirectResponse('/admin/team-challenges/manage-redemptions');
    }
    if ($team_redemption->get('status')->value !== 'pending') {
      $this->messenger()->addError(t('Diese Einlösung wurde bereits bearbeitet.'));
      return new RedirectResponse('/admin/team-challenges/manage-redemptions');
    }
    // CSRF validation.
    $token = $request->request->get('form_token', '');
    if (!$this->csrfToken->validate($token, 'aeo_redemption_' . $team_redemption->id())) {
      $this->messenger()->addError(t('Ungültiges Sicherheitstoken.'));
      return new RedirectResponse('/admin/team-challenges/manage-redemptions');
    }
    try {
      $reason = $request->request->get('reason', '');
      $this->creditService
        ->rejectRedemption((int) $team_redemption->id(), $reason);
      $this->messenger()->addStatus(t('Redemption #%id wurde abgelehnt und Credits zurückgebucht.', ['%id' => $team_redemption->id()]));
    }
    catch (\Throwable $e) {
      $this->getLogger('aeo_challenges')->error('Redemption reject fehlgeschlagen: @msg', ['@msg' => $e->getMessage()]);
      $this->messenger()->addError(t('Der Vorgang ist fehlgeschlagen. Bitte erneut versuchen oder den Administrator kontaktieren.'));
    }

    return new RedirectResponse('/admin/team-challenges/manage-redemptions');
  }

  /**
   * Displays the leaderboard.
   *
   * @return array
   *   A render array.
   */
  public function leaderboard(): array {
    $progress = $this->leaderboardService->getUserWeeklyProgress((int) $this->currentUser()->id());

    $build = [];
    $build['progress'] = [
      '#markup' => '<p>' . $this->t('Dein Fortschritt: diese Woche @this_week — letzte Woche @last_week', [
        '@this_week' => $progress['this_week'],
        '@last_week' => $progress['last_week'],
      ]) . '</p>',
    ];

    $tables = [
      'overall' => [
        'caption' => $this->t('Gesamt'),
        'entries' => $this->leaderboardService->getLeaderboard(),
      ],
      'weekly' => [
        'caption' => $this->t('Diese Woche (Mo–So)'),
        'entries' => $this->leaderboardService->getWeeklyLeaderboard(),
      ],
    ];

    foreach ($tables as $key => $table) {
      $rows = [];
      foreach ($table['entries'] as $entry) {
        /** @var \Drupal\user\Entity\User|null $user */
        $user = $this->entityTypeManager()->getStorage('user')->load($entry['uid']);
        $name = $user ? $user->getDisplayName() : $entry['name'];

        $medal = '';
        if ($entry['rank'] === 1) {
          $medal = '🥇 ';
        }
        elseif ($entry['rank'] === 2) {
          $medal = '🥈 ';
        }
        elseif ($entry['rank'] === 3) {
          $medal = '🥉 ';
        }

        $rows[] = [
          ['data' => $medal . $entry['rank']],
          ['data' => $name],
          ['data' => $entry['credits']],
          ['data' => $entry['contributions']],
        ];
      }

      $build[$key] = [
        '#theme' => 'table',
        '#caption' => $table['caption'],
        '#header' => [
          $this->t('Rang'),
          $this->t('Name'),
          $this->t('Credits'),
          $this->t('Beitraege'),
        ],
        '#rows' => $rows,
        '#empty' => $this->t('Noch keine Eintraege.'),
      ];
    }

    $build['#attached'] = [
      'library' => ['aeo_analytics/aeo_dashboard', 'aeo_theme/admin-css'],
    ];

    // „Deine Woche“ ist nutzerspezifisch: Render-Cache pro User trennen.
    $build['#cache'] = ['contexts' => ['user']];
    return $build;
  }

  /**
   * Displays social submissions for review with history tabs and filters.
   *
   * Query parameters: status (all|pending|approved|rejected, default pending),
   * user (uid filter), dir (asc|desc sort by created).
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The current request with the filter query parameters.
   *
   * @return array
   *   A render array.
   */
  public function socialReviews(Request $request): array {
    $storage = $this->entityTypeManager()->getStorage('team_social_submission');
    $statusFilter = (string) $request->query->get('status', 'pending');
    if (!in_array($statusFilter, ['all', 'pending', 'approved', 'rejected'], TRUE)) {
      $statusFilter = 'pending';
    }
    $userFilter = (int) $request->query->get('user', 0);
    $sortDir = $request->query->get('dir') === 'desc' ? 'DESC' : 'ASC';

    $query = $storage->getQuery()->accessCheck(FALSE);
    if ($statusFilter !== 'all') {
      $query->condition('status', $statusFilter);
    }
    if ($userFilter > 0) {
      $query->condition('user_id', $userFilter);
    }
    $ids = $query->sort('created', $sortDir)->execute();

    // History-Tabs: Alle / Offen / Freigegeben / Abgelehnt.
    $tabItems = [];
    $tabLabels = [
      'all' => (string) $this->t('Alle'),
      'pending' => (string) $this->t('Offen'),
      'approved' => (string) $this->t('Freigegeben'),
      'rejected' => (string) $this->t('Abgelehnt'),
    ];
    foreach ($tabLabels as $key => $label) {
      $tabParams = ['status' => $key];
      if ($userFilter > 0) {
        $tabParams['user'] = $userFilter;
      }
      if ($sortDir === 'DESC') {
        $tabParams['dir'] = 'desc';
      }
      $active = ($key === $statusFilter) ? ' aeo-tab--active' : '';
      $tabUrl = Url::fromRoute('aeo_challenges.admin_social_reviews', [], ['query' => $tabParams])->toString();
      $tabItems[] = '<a href="' . Html::escape($tabUrl) . '" class="aeo-tab' . $active . '">' . Html::escape($label) . '</a>';
    }
    $tabs = '<div class="aeo-tabs">' . implode(' | ', $tabItems) . '</div>';
    if ($userFilter > 0) {
      $filterUser = $this->entityTypeManager()->getStorage('user')->load($userFilter);
      $filterName = ($filterUser !== NULL) ? $filterUser->getDisplayName() : 'UID ' . $userFilter;
      $clearParams = ['status' => $statusFilter];
      if ($sortDir === 'DESC') {
        $clearParams['dir'] = 'desc';
      }
      $clearUrl = Url::fromRoute('aeo_challenges.admin_social_reviews', [], ['query' => $clearParams])->toString();
      $tabs .= '<div>' . (string) $this->t('Filter: Teamer @name — <a href=":url">aufheben</a>', [
        '@name' => $filterName,
        ':url' => Html::escape($clearUrl),
      ]) . '</div>';
    }

    /** @var \Drupal\aeo_challenges\Entity\TeamSocialSubmission[] $submissions */
    $submissions = $storage->loadMultiple($ids);
    $user_storage = $this->entityTypeManager()->getStorage('user');
    $now = $this->time->getRequestTime();

    $rows = [];
    foreach ($submissions as $submission) {
      $previews = [];
      $submissionId = (int) $submission->id();
      /** @var \Drupal\file\FileInterface $image */
      foreach ($submission->get('images')->referencedEntities() as $image) {
        $fid = (int) $image->id();
        $downloadUrl = Url::fromRoute('aeo_challenges.admin_social_file', [
          'team_social_submission' => $submissionId,
          'fid' => $fid,
        ])->toString();
        $previews[] = [
          '#theme' => 'image_style',
          '#style_name' => 'thumbnail',
          '#uri' => $image->getFileUri(),
          '#alt' => $image->getFilename(),
          '#attributes' => ['style' => 'max-width:80px;max-height:80px;display:block;margin:2px 0;'],
        ];
        $previews[] = ['#markup' => ' <a href="' . $downloadUrl . '" class="btn btn-sm btn-outline-primary">' . $this->t('Herunterladen') . '</a>'];
      }
      $video_items = $submission->get('video')->referencedEntities();
      if ($video_items) {
        /** @var \Drupal\file\FileInterface $video */
        $video = reset($video_items);
        $videoDownloadUrl = Url::fromRoute('aeo_challenges.admin_social_file', [
          'team_social_submission' => $submissionId,
          'fid' => (int) $video->id(),
        ])->toString();
        $previews[] = ['#markup' => '<div>' . $this->t('Video: @name', ['@name' => $video->getFilename()]) . ' <a href="' . $videoDownloadUrl . '" class="btn btn-sm btn-outline-primary">' . $this->t('Herunterladen') . '</a></div>'];
      }

      // Mediathek-Links: nach Approve oeffentlich kopierte Dateien.
      $publicPaths = array_filter(array_map('trim', explode("\n", (string) $submission->get('media_public_path')->value)), static fn (string $v) => $v !== '');
      if ($publicPaths !== []) {
        $mediaLinks = [];
        foreach ($publicPaths as $publicPath) {
          $publicUrl = \Drupal::service('file_url_generator')->generateAbsoluteString($publicPath);
          $mediaLinks[] = '<a href="' . Html::escape($publicUrl) . '" target="_blank">' . Html::escape(basename($publicPath)) . '</a>';
        }
        $previews[] = ['#markup' => '<div class="aeo-mediathek">' . (string) $this->t('Mediathek:') . '<br>' . implode('<br>', $mediaLinks) . '</div>'];
      }

      $user_id = (int) $submission->get('user_id')->value;
      /** @var \Drupal\user\UserInterface|null $user */
      $user = $user_storage->load($user_id);
      // Username = Klick-Filter auf genau diesen Teamer.
      $userParams = ['status' => $statusFilter, 'user' => $user_id];
      if ($sortDir === 'DESC') {
        $userParams['dir'] = 'desc';
      }
      $userUrl = Url::fromRoute('aeo_challenges.admin_social_reviews', [], ['query' => $userParams])->toString();
      $user_name = '<a href="' . Html::escape($userUrl) . '">' . Html::escape($user ? $user->getDisplayName() : 'UID ' . $user_id) . '</a>';

      $created = (int) $submission->get('created')->value;
      $statusValue = (string) $submission->get('status')->value;
      $age_seconds = max(0, $now - $created);
      if ($statusValue === 'pending') {
        if ($age_seconds < 86400) {
          $age = $this->t('@h Std', ['@h' => (int) floor($age_seconds / 3600)]);
        }
        else {
          $age = $this->t('@d T', ['@d' => (int) floor($age_seconds / 86400)]);
        }
      }
      else {
        // History-Zeilen: Eingangsdatum statt Alter.
        $age = date('d.m.Y', $created);
      }

      // Status-Badge mit Review-Datum fuer History-Zeilen.
      $statusBadges = [
        'pending' => '⏳ ' . (string) $this->t('Offen'),
        'approved' => '✅ ' . (string) $this->t('Freigegeben'),
        'rejected' => '❌ ' . (string) $this->t('Abgelehnt'),
      ];
      $badge = $statusBadges[$statusValue] ?? Html::escape($statusValue);
      if ($statusValue !== 'pending' && (int) $submission->get('reviewed_at')->value > 0) {
        $badge .= '<br><small>' . date('d.m.Y', (int) $submission->get('reviewed_at')->value) . '</small>';
      }

      $checklist = '<label><input type="checkbox"> ' . $this->t('Rechte ok') . '</label><br>'
        . '<label><input type="checkbox"> ' . $this->t('Fairness ok') . '</label><br>'
        . '<label><input type="checkbox"> ' . $this->t('Inhalt ok') . '</label>';

      $ref_ids = $storage->getQuery()
        ->accessCheck(FALSE)
        ->condition('user_id', $user_id)
        ->condition('status', 'approved')
        ->sort('reviewed_at', 'DESC')
        ->range(0, 3)
        ->execute();
      /** @var \Drupal\aeo_challenges\Entity\TeamSocialSubmission[] $ref_submissions */
      $ref_submissions = $storage->loadMultiple($ref_ids);
      $ref_lines = [];
      foreach ($ref_submissions as $ref_submission) {
        $ref_date = date('d.m.Y', (int) ($ref_submission->get('reviewed_at')->value ?: $ref_submission->get('created')->value));
        $ref_text = Html::escape(mb_substr(strip_tags((string) $ref_submission->get('text')->value), 0, 40));
        $ref_lines[] = $ref_date . ($ref_text ? ' – ' . $ref_text : '');
      }
      $reference = $ref_lines ? implode('<br>', array_map('strval', $ref_lines)) : '-';

      $hashes = $this->database->select('team_submission_file_hash', 'h')
        ->fields('h', ['file_hash'])
        ->condition('submission_id', $submission->id())
        ->execute()
        ->fetchCol();
      $cross_warning = '';
      if ($hashes) {
        $cross = $this->database->select('team_submission_file_hash', 'h')
          ->fields('h', ['file_hash'])
          ->condition('file_hash', $hashes, 'IN')
          ->condition('user_id', $user_id, '<>')
          ->range(0, 1)
          ->execute()
          ->fetchField();
        if ($cross) {
          $cross_warning = '<div style="color:#c00;font-weight:bold;">' . $this->t('Warnung: Datei-Hash auch bei anderem User vorhanden!') . '</div>';
        }
      }

      $approveUrl = Url::fromRoute('aeo_challenges.admin_social_approve_confirm', [
        'team_social_submission' => $submission->id(),
      ])->toString();
      $rejectUrl = Url::fromRoute('aeo_challenges.admin_social_reject', [
        'team_social_submission' => $submission->id(),
      ])->toString();
      $deleteUrl = Url::fromRoute('aeo_challenges.admin_social_delete_confirm', [
        'team_social_submission' => $submission->id(),
      ])->toString();
      $zipUrl = Url::fromRoute('aeo_challenges.admin_social_zip', [
        'team_social_submission' => $submissionId,
      ])->toString();

      $actions = '';
      if ($statusValue === 'pending') {
        $actions .= '<a href="' . $approveUrl . '" class="btn btn-sm btn-success">' . $this->t('Freigeben') . '</a> ';
        $actions .= '<a href="' . $rejectUrl . '" class="btn btn-sm btn-danger">' . $this->t('Ablehnen') . '</a> ';
        $actions .= '<a href="' . $deleteUrl . '" class="btn btn-sm btn-danger">' . $this->t('Löschen') . '</a> ';
      }
      $actions .= '<a href="' . $zipUrl . '" class="btn btn-sm btn-primary">' . $this->t('ZIP') . '</a>';

      $rows[] = [
        ['data' => $previews ?: '-', 'data-label' => $this->t('Medien')],
        ['data' => [
          '#markup' => nl2br(
            Html::escape((string) $submission->get('text')->value)
          ) ?: '-',
        ], 'data-label' => $this->t('Text')],
        ['data' => ['#markup' => Markup::create($user_name)], 'data-label' => $this->t('User')],
        ['data' => $age, 'data-label' => $this->t('Datum')],
        ['data' => ['#markup' => Markup::create($badge)], 'data-label' => $this->t('Status')],
        ['data' => ['#markup' => Markup::create($checklist)], 'data-label' => $this->t('Prüfung')],
        ['data' => ['#markup' => $reference], 'data-label' => $this->t('Letzte Freigaben')],
        ['data' => ['#markup' => $cross_warning ?: '-'], 'data-label' => $this->t('Hash-Warnung')],
        ['data' => ['#markup' => Markup::create($actions)], 'data-label' => $this->t('Aktion')],
      ];
    }

    // Zwei Bulk-Downloads: offene UND freigegebene Einreichungen.
    $zipAllPending = Url::fromRoute('aeo_challenges.admin_social_zip_all', ['status' => 'pending'])->toString();
    $zipAllApproved = Url::fromRoute('aeo_challenges.admin_social_zip_all', ['status' => 'approved'])->toString();
    $zipLinks = '<a href="' . $zipAllPending . '" class="btn btn-primary">' . $this->t('Offene als ZIP') . '</a> '
      . '<a href="' . $zipAllApproved . '" class="btn btn-primary">' . $this->t('Freigegeben als ZIP') . '</a>';

    // Datum-Spalte = Sortier-Link (auf/absteigend).
    $sortParams = ['status' => $statusFilter, 'dir' => ($sortDir === 'ASC') ? 'desc' : 'asc'];
    if ($userFilter > 0) {
      $sortParams['user'] = $userFilter;
    }
    $sortUrl = Url::fromRoute('aeo_challenges.admin_social_reviews', [], ['query' => $sortParams])->toString();
    $sortIcon = ($sortDir === 'ASC') ? '▲' : '▼';
    $dateHeader = ['#markup' => Markup::create('<a href="' . Html::escape($sortUrl) . '">' . (string) $this->t('Datum') . ' ' . $sortIcon . '</a>')];

    $table = [
      '#prefix' => $tabs . $zipLinks,
      '#theme' => 'table',
      '#header' => [
        $this->t('Medien'),
        $this->t('Text'),
        $this->t('User'),
        $dateHeader,
        $this->t('Status'),
        $this->t('Prüfung'),
        $this->t('Letzte Freigaben'),
        $this->t('Hash-Warnung'),
        $this->t('Aktion'),
      ],
      '#rows' => $rows,
      '#empty' => $this->t('Keine Social-Einreichungen für diesen Filter.'),
    ];

    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['aeo-table-scroll']],
      'table' => $table,
      '#attached' => [
        'library' => ['aeo_challenges/admin_mobile'],
      ],
      '#cache' => [
        'contexts' => ['url.query_args'],
      ],
    ];
  }

}
