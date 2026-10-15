<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Controller;

use Drupal\aeo_challenges\Entity\TeamChallenge;
use Drupal\aeo_challenges\Entity\TeamRedemption;
use Drupal\aeo_challenges\Entity\TeamSocialSubmission;
use Drupal\aeo_challenges\Service\CreditServiceInterface;
use Drupal\aeo_challenges\Service\LeaderboardService;
use Drupal\aeo_challenges\Service\NotificationServiceInterface;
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
    private readonly NotificationServiceInterface $notificationService,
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
      $container->get('aeo_challenges.notification_service'),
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
        ['data' => $challenge->get('metric')->value ?? '-', 'data-label' => $this->t('Metric')],
        ['data' => $challenge->get('target')->value ?? 0, 'data-label' => $this->t('Target')],
        ['data' => $challenge->get('credits')->value ?? 0, 'data-label' => $this->t('Credits')],
        ['data' => $challenge->get('difficulty')->value ?? '-', 'data-label' => $this->t('Difficulty')],
        ['data' => $status, 'data-label' => $this->t('Status')],
        ['data' => $challenge->get('month')->value ?? '-', 'data-label' => $this->t('Month')],
        ['data' => ['#markup' => $actions ?: '-'], 'data-label' => $this->t('Aktion')],
      ];
    }

    $table = [
      '#theme' => 'table',
      '#header' => [
        $this->t('Title'),
        $this->t('Metric'),
        $this->t('Target'),
        $this->t('Credits'),
        $this->t('Difficulty'),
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
          'approve' => \Drupal::service('form_builder')->getForm(\Drupal\aeo_challenges\Form\RedemptionApproveForm::class, $redemption->id()),
          'reject' => \Drupal::service('form_builder')->getForm(\Drupal\aeo_challenges\Form\RedemptionRejectForm::class, $redemption->id()),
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
   *
   * @return \Symfony\Component\HttpFoundation\RedirectResponse
   *   Redirect back to redemptions page.
   */
  public function redemptionApprove($team_redemption, Request $request): RedirectResponse {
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
   *
   * @return \Symfony\Component\HttpFoundation\RedirectResponse
   *   Redirect back to redemptions page.
   */
  public function redemptionReject($team_redemption, Request $request): RedirectResponse {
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

    return $build;
  }

  /**
   * Displays pending social submissions for review.
   *
   * @return array
   *   A render array.
   */
  public function socialReviews(): array {
    $storage = $this->entityTypeManager()->getStorage('team_social_submission');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('status', 'pending')
      ->sort('created', 'ASC')
      ->execute();

    if (empty($ids)) {
      return [
        '#markup' => '<p>' . $this->t('Keine offenen Social-Einreichungen.') . '</p>',
        '#attached' => [
          'library' => ['aeo_challenges/admin_mobile'],
        ],
      ];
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

      $user_id = (int) $submission->get('user_id')->value;
      /** @var \Drupal\user\UserInterface|null $user */
      $user = $user_storage->load($user_id);
      $user_name = $user ? Html::escape($user->getDisplayName()) : 'UID ' . $user_id;

      $created = (int) $submission->get('created')->value;
      $age_seconds = max(0, $now - $created);
      if ($age_seconds < 86400) {
        $age = $this->t('@h Std', ['@h' => (int) floor($age_seconds / 3600)]);
      }
      else {
        $age = $this->t('@d T', ['@d' => (int) floor($age_seconds / 86400)]);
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

      $approveUrl = '/admin/team-challenges/social-reviews/' . $submission->id() . '/approve';
      $deleteUrl = '/admin/team-challenges/social-reviews/' . $submission->id() . '/delete';
      $rejectUrl = Url::fromRoute('aeo_challenges.admin_social_reject', [
        'team_social_submission' => $submission->id(),
      ])->toString();
      $csrfApprove = $this->csrfToken->get('aeo_social_approve_' . $submission->id());
      $csrfDelete = $this->csrfToken->get('aeo_social_delete_' . $submission->id());

      $actions = '<form method="post" action="' . $approveUrl . '" style="display:inline">';
      $actions .= '<input type="hidden" name="form_token" value="' . $csrfApprove . '">';
      $actions .= '<button type="submit" class="btn btn-sm btn-success">' . $this->t('Freigeben') . '</button></form> ';
      $actions .= '<a href="' . $rejectUrl . '" class="btn btn-sm btn-danger">' . $this->t('Ablehnen') . '</a> ';
      $actions .= '<form method="post" action="' . $deleteUrl . '" style="display:inline">';
      $actions .= '<input type="hidden" name="form_token" value="' . $csrfDelete . '">';
      $actions .= '<button type="submit" class="btn btn-sm btn-danger">' . $this->t('Löschen') . '</button></form>';
      $zipUrl = Url::fromRoute('aeo_challenges.admin_social_zip', [
        'team_social_submission' => $submissionId,
      ])->toString();
      $actions .= ' <a href="' . $zipUrl . '" class="btn btn-sm btn-primary">' . $this->t('ZIP') . '</a>';

      $rows[] = [
        ['data' => $previews ?: '-', 'data-label' => $this->t('Medien')],
        ['data' => ['#markup' => nl2br(Html::escape((string) $submission->get('text')->value)) ?: '-'], 'data-label' => $this->t('Text')],
        ['data' => $user_name, 'data-label' => $this->t('User')],
        ['data' => $age, 'data-label' => $this->t('Alter')],
        ['data' => ['#markup' => Markup::create($checklist)], 'data-label' => $this->t('Prüfung')],
        ['data' => ['#markup' => $reference], 'data-label' => $this->t('Letzte Freigaben')],
        ['data' => ['#markup' => $cross_warning ?: '-'], 'data-label' => $this->t('Hash-Warnung')],
        ['data' => ['#markup' => Markup::create($actions)], 'data-label' => $this->t('Aktion')],
      ];
    }

    $zipAllUrl = Url::fromRoute('aeo_challenges.admin_social_zip_all')->toString();
    $zipAllLink = '<a href="' . $zipAllUrl . '" class="btn btn-primary">' . $this->t('Alle als ZIP') . '</a>';

    $table = [
      '#prefix' => $zipAllLink,
      '#theme' => 'table',
      '#header' => [
        $this->t('Medien'),
        $this->t('Text'),
        $this->t('User'),
        $this->t('Alter'),
        $this->t('Prüfung'),
        $this->t('Letzte Freigaben'),
        $this->t('Hash-Warnung'),
        $this->t('Aktion'),
      ],
      '#rows' => $rows,
      '#empty' => $this->t('Keine offenen Social-Einreichungen.'),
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
   * Approves a social submission, awards credits and sends a user mail.
   *
   * @param \Drupal\aeo_challenges\Entity\TeamSocialSubmission $team_social_submission
   *   The social submission entity.
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The current request.
   *
   * @return \Symfony\Component\HttpFoundation\RedirectResponse
   *   Redirect back to the social reviews page.
   */
  public function socialApprove(TeamSocialSubmission $team_social_submission, Request $request): RedirectResponse {
    $redirect = new RedirectResponse('/admin/team-challenges/social-reviews');

    $token = $request->request->get('form_token', '');
    if (!$this->csrfToken->validate($token, 'aeo_social_approve_' . $team_social_submission->id())) {
      $this->messenger()->addError(t('Ungültiges Sicherheitstoken.'));
      return $redirect;
    }
    if ($team_social_submission->get('status')->value !== 'pending') {
      $this->messenger()->addError(t('Einreichung #@id wurde bereits verarbeitet.', ['@id' => $team_social_submission->id()]));
      return $redirect;
    }

    $submission_id = (int) $team_social_submission->id();
    $user_id = (int) $team_social_submission->get('user_id')->value;
    $challenge_id = (int) $team_social_submission->get('challenge_id')->value;
    $now = $this->time->getRequestTime();

    $challenge = $challenge_id
      ? $this->entityTypeManager()->getStorage('team_challenge')->load($challenge_id)
      : NULL;

    $granted = 0;
    $frozen = FALSE;
    $transaction = $this->database->startTransaction('aeo_challenges_social_approve');
    try {
      if ($challenge instanceof TeamChallenge && $challenge->get('status')->value === 'active') {
        // PATCH-2026-10-15-027: content_types beachten – 'social' muss erlaubt sein.
        $type_allowed = TRUE;
        if (!$challenge->get('content_types')->isEmpty()) {
          $allowed = array_map('trim', explode(',', mb_strtolower((string) $challenge->get('content_types')->value)));
          $type_allowed = in_array('social', $allowed, TRUE);
          if (!$type_allowed) {
            $this->getLogger('aeo_challenges')->warning('Challenge @cid: Content-Typ social ist nicht in content_types (@ct) – Einreichung @sid wird nicht gutgeschrieben.', [
              '@cid' => $challenge_id,
              '@ct' => (string) $challenge->get('content_types')->value,
              '@sid' => $submission_id,
            ]);
          }
        }
        $contribution_storage = $this->entityTypeManager()->getStorage('team_contribution');
        $existing_ids = $contribution_storage->getQuery()
          ->accessCheck(FALSE)
          ->condition('ref_type', 'social')
          ->condition('ref_id', $submission_id)
          ->range(0, 1)
          ->execute();
        if (empty($existing_ids) && $type_allowed) {
          $credits = (int) $challenge->get('credits_per_unit')->value;
          $contribution = $contribution_storage->create([
            'ref_type' => 'social',
            'ref_id' => $submission_id,
            'user_id' => $user_id,
            'challenge_id' => $challenge_id,
            'credits_awarded' => $credits,
            'created' => $now,
          ]);
          $contribution->save();

          $this->creditService->addCredits($user_id, $challenge_id, $credits, 'Social-Einreichung #' . $submission_id);

          if ($challenge->get('total_credits')->value === NULL) {
            $challenge->set('total_credits', (int) $challenge->get('target_units')->value * (int) $challenge->get('credits_per_unit')->value);
          }
          $remaining_before = (int) $challenge->get('total_credits')->value;
          $remaining = $remaining_before - $credits;
          $challenge->set('total_credits', $remaining);
          if ($remaining_before > 0 && $remaining <= 0 && $challenge->get('status')->value === 'active') {
            $challenge->set('status', 'frozen');
            $challenge->set('frozen_at', $now);
            $frozen = TRUE;
            $this->getLogger('aeo_challenges')->warning('Challenge frozen: Challenge @cid durch Social-Einreichung @sid auf den Zählerstand 0 gesetzt.', [
              '@cid' => $challenge_id,
              '@sid' => $submission_id,
            ]);
          }
          $challenge->save();
          $granted = $credits;
        }
      }
      else {
        $this->getLogger('aeo_challenges')->warning('Social-Einreichung @sid ohne aktive Challenge (@cid) freigegeben – keine Gutschrift.', [
          '@sid' => $submission_id,
          '@cid' => $challenge_id,
        ]);
      }

      $team_social_submission->set('status', 'approved');
      $team_social_submission->set('reviewed_at', $now);
      $team_social_submission->set('reviewed_by', (int) $this->currentUser()->id());
      $team_social_submission->save();
    }
    catch (\Throwable $e) {
      $transaction->rollBack();
      $this->getLogger('aeo_challenges')->error('Social-Approve für Einreichung @sid fehlgeschlagen: @msg', [
        '@sid' => $submission_id,
        '@msg' => $e->getMessage(),
      ]);
      $this->messenger()->addError(t('Der Vorgang ist fehlgeschlagen. Bitte erneut versuchen oder den Administrator kontaktieren.'));
      return $redirect;
    }

    try {
      $this->notificationService->notifyUser($user_id, 'social_submission_approved', [
        'submission_id' => $submission_id,
      ]);
    }
    catch (\Throwable $e) {
      $this->getLogger('aeo_challenges')->error('Social-Approve: Mail an User @uid fehlgeschlagen: @msg', [
        '@uid' => $user_id,
        '@msg' => $e->getMessage(),
      ]);
    }

    if ($frozen) {
      try {
        $this->notificationService->notifyAdmin('challenge_frozen', [
          'challenge_id' => $challenge_id,
          'title' => $challenge instanceof TeamChallenge ? (string) $challenge->label() : '',
          'trigger' => 'Social-Einreichung #' . $submission_id,
        ]);
      }
      catch (\Throwable $e) {
        $this->getLogger('aeo_challenges')->error('Freeze-Mail für Challenge @cid fehlgeschlagen: @msg', [
          '@cid' => $challenge_id,
          '@msg' => $e->getMessage(),
        ]);
      }
    }

    if ($granted > 0) {
      $this->messenger()->addStatus(t('Einreichung #@id wurde freigegeben (@credits Credits gutgeschrieben).', [
        '@id' => $submission_id,
        '@credits' => $granted,
      ]));
    }
    else {
      $this->messenger()->addStatus(t('Einreichung #@id wurde freigegeben (ohne Gutschrift).', [
        '@id' => $submission_id,
      ]));
    }

    return $redirect;
  }

  /**
   * Deletes a social submission with its files and file hash rows.
   *
   * @param \Drupal\aeo_challenges\Entity\TeamSocialSubmission $team_social_submission
   *   The social submission entity.
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The current request.
   *
   * @return \Symfony\Component\HttpFoundation\RedirectResponse
   *   Redirect back to the social reviews page.
   */
  public function socialDelete(TeamSocialSubmission $team_social_submission, Request $request): RedirectResponse {
    $redirect = new RedirectResponse('/admin/team-challenges/social-reviews');

    $token = $request->request->get('form_token', '');
    if (!$this->csrfToken->validate($token, 'aeo_social_delete_' . $team_social_submission->id())) {
      $this->messenger()->addError(t('Ungültiges Sicherheitstoken.'));
      return $redirect;
    }

    $submission_id = (int) $team_social_submission->id();
    try {
      $this->database->delete('team_submission_file_hash')
        ->condition('submission_id', $submission_id)
        ->execute();

      $file_ids = [];
      foreach (['images', 'video'] as $field_name) {
        foreach ($team_social_submission->get($field_name)->referencedEntities() as $file) {
          $file_ids[] = (int) $file->id();
        }
      }
      if ($file_ids) {
        $files = $this->entityTypeManager()->getStorage('file')->loadMultiple($file_ids);
        foreach ($files as $file) {
          $file->delete();
        }
      }

      $team_social_submission->delete();
      $this->messenger()->addStatus(t('Einreichung #@id wurde gelöscht.', ['@id' => $submission_id]));
    }
    catch (\Throwable $e) {
      $this->getLogger('aeo_challenges')->error('Social-Delete für Einreichung @sid fehlgeschlagen: @msg', [
        '@sid' => $submission_id,
        '@msg' => $e->getMessage(),
      ]);
      $this->messenger()->addError(t('Der Vorgang ist fehlgeschlagen. Bitte erneut versuchen oder den Administrator kontaktieren.'));
    }

    return $redirect;
  }

}
