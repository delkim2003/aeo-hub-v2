<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Form;

use Drupal\aeo_challenges\Entity\TeamChallenge;
use Drupal\aeo_challenges\Entity\TeamSocialSubmission;
use Drupal\aeo_challenges\Service\CreditServiceInterface;
use Drupal\aeo_challenges\Service\NotificationServiceInterface;
use Drupal\aeo_challenges\Service\StandardCompensation;
use Drupal\aeo_challenges\Service\SubmissionValidator;
use Drupal\aeo_challenges\SocialFileNaming;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Confirmation form to approve a social submission and award credits.
 */
final class SocialSubmissionApproveForm extends ConfirmFormBase {

  /**
   * The logger channel for this module.
   *
   * @var \Psr\Log\LoggerInterface
   */
  private LoggerInterface $logger;

  /**
   * The social submission to approve.
   *
   * @var \Drupal\aeo_challenges\Entity\TeamSocialSubmission|null
   */
  private ?TeamSocialSubmission $submission = NULL;

  /**
   * Constructs a SocialSubmissionApproveForm.
   */
  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
    private CreditServiceInterface $creditService,
    private Connection $database,
    private TimeInterface $time,
    private NotificationServiceInterface $notificationService,
    LoggerInterface $logger,
  ) {
    $this->logger = $logger;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('aeo_challenges.credit_service'),
      $container->get('database'),
      $container->get('datetime.time'),
      $container->get('aeo_challenges.notification_service'),
      $container->get('logger.channel.aeo_challenges'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'social_submission_approve_form';
  }

  /**
   * Re-initializes DI properties from the container after unserialization.
   */
  public function __wakeup(): void {
    $c = \Drupal::getContainer();
    $this->entityTypeManager = $c->get('entity_type.manager');
    $this->creditService = $c->get('aeo_challenges.credit_service');
    $this->database = $c->get('database');
    $this->time = $c->get('datetime.time');
    $this->notificationService = $c->get('aeo_challenges.notification_service');
    $this->logger = $c->get('logger.channel.aeo_challenges');
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?TeamSocialSubmission $team_social_submission = NULL): array {
    if (!$team_social_submission instanceof TeamSocialSubmission) {
      $this->messenger()->addError($this->t('Einreichung nicht gefunden.'));
      return $this->buildUnavailableForm($form);
    }

    if ((string) $team_social_submission->get('status')->value !== 'pending') {
      $this->messenger()->addError($this->t('Einreichung #@id wurde bereits verarbeitet.', ['@id' => $team_social_submission->id()]));
      return $this->buildUnavailableForm($form);
    }

    $this->submission = $team_social_submission;
    $form = parent::buildForm($form, $form_state);

    // Vor der Freigabe warnen: Ein nicht angenommener Typ bringt keine Credits.
    $challenge_id = (int) $team_social_submission->get('challenge_id')->value;
    $challenge = $challenge_id > 0
      ? $this->entityTypeManager->getStorage('team_challenge')->load($challenge_id)
      : NULL;
    if ($challenge instanceof TeamChallenge
      && !SubmissionValidator::acceptsContentType($challenge, $team_social_submission->getSubmissionType())) {
      $form['type_warning'] = [
        '#type' => 'container',
        '#weight' => -10,
        '#attributes' => ['class' => ['messages', 'messages--warning']],
        'text' => [
          '#plain_text' => (string) $this->t('Die Challenge „@title“ nimmt die Art „@type“ nicht an. Bei Freigabe werden keine Credits gutgeschrieben.', [
            '@title' => $challenge->label(),
            '@type' => $team_social_submission->getTypeLabel(),
          ]),
        ],
      ];
    }
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function getQuestion() {
    if ($this->submission === NULL) {
      return $this->t('Einreichung freigeben');
    }
    return $this->t('Einreichung #@id (@type) freigeben?', [
      '@id' => $this->submission->id(),
      '@type' => $this->submission->getTypeLabel(),
    ]);
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription() {
    return $this->t('Art der Einreichung: @type. Die Einreichung wird freigegeben und dem Teamer werden Credits gutgeschrieben (sofern die Challenge aktiv ist und der Content-Typ erlaubt ist).', [
      '@type' => $this->submission?->getTypeLabel() ?? '-',
    ]);
  }

  /**
   * {@inheritdoc}
   */
  public function getConfirmText() {
    return $this->t('Freigeben');
  }

  /**
   * {@inheritdoc}
   */
  public function getCancelUrl() {
    return Url::fromRoute('aeo_challenges.admin_social_reviews');
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $redirect = Url::fromRoute('aeo_challenges.admin_social_reviews');

    if ($this->submission === NULL) {
      $form_state->setRedirectUrl($redirect);
      return;
    }

    $submission_id = (int) $this->submission->id();
    $user_id = (int) $this->submission->get('user_id')->value;
    $challenge_id = (int) $this->submission->get('challenge_id')->value;
    $now = $this->time->getRequestTime();

    $challenge = $challenge_id
      ? $this->entityTypeManager->getStorage('team_challenge')->load($challenge_id)
      : NULL;

    // Challenge-Filter (P2, analog ContributionService): 'active' bucht immer;
    // 'frozen' bucht nur Einreichungen, die VOR dem Freeze eingereicht wurden
    // (Uebertreffen-Regel, Plan TEAM_REWARDS §4). Andere Status buchen nie.
    $challenge_status = $challenge instanceof TeamChallenge ? (string) $challenge->get('status')->value : '';
    $frozen_at = $challenge instanceof TeamChallenge ? (int) ($challenge->get('frozen_at')->value ?? 0) : 0;
    $submitted_ts = (int) ($this->submission->get('created')->value ?? 0);
    $late_after_freeze = $challenge_status === 'frozen' && $frozen_at > 0 && $submitted_ts < $frozen_at;
    $challenge_open = $challenge instanceof TeamChallenge
      && ($challenge_status === 'active' || $late_after_freeze);

    $granted = 0;
    $frozen = FALSE;
    $transaction = $this->database->startTransaction('aeo_challenges_social_approve');
    try {
      // Atomic status check: only the first parallel call succeeds.
      $updated = $this->database->update('team_social_submission')
        ->fields(['status' => 'approved', 'reviewed_at' => $now])
        ->condition('id', $submission_id)
        ->condition('status', 'pending')
        ->execute();
      if ($updated === 0) {
        $transaction->rollBack();
        $this->messenger()->addWarning($this->t('Diese Einreichung wurde bereits bearbeitet.'));
        $form_state->setRedirectUrl($redirect);
        return;
      }

      // Gleiche Fristen wie beim Blog (TeamChallenge::isCreditEligible).
      if ($challenge_open && $challenge instanceof TeamChallenge && !$challenge->isCreditEligible($submitted_ts, $now)) {
        $this->logger->warning('Challenge @cid: Social-Einreichung @sid liegt ausserhalb des Zeitfensters – keine Gutschrift.', [
          '@cid' => $challenge_id,
          '@sid' => $submission_id,
        ]);
      }
      elseif ($challenge_open && $challenge instanceof TeamChallenge) {
        // PATCH-V1: content_types beachten, massgeblich ist der gewaehlte Typ.
        $type_allowed = SubmissionValidator::acceptsContentType($challenge, $this->submission->getSubmissionType());
        if (!$type_allowed) {
          $this->logger->warning('Challenge @cid: Content-Typ @expected ist nicht in content_types (@ct) – Einreichung @sid wird nicht gutgeschrieben.', [
            '@cid' => $challenge_id,
            '@expected' => $this->submission->getContentType(),
            '@ct' => (string) $challenge->get('content_types')->value,
            '@sid' => $submission_id,
          ]);
        }
        $contribution_storage = $this->entityTypeManager->getStorage('team_contribution');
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
          // total_credits bleibt reine Budget-Anzeige (nie negativ); der Freeze
          // entscheidet ueber die EINHEITEN (Plan §5: Zaehler =
          // target − COUNT(contributions)), analog ContributionService (P2).
          $remaining = max(0, (int) $challenge->get('total_credits')->value - $credits);
          $challenge->set('total_credits', $remaining);
          if ($challenge_status === 'active') {
            $count_query = $contribution_storage->getQuery()
              ->accessCheck(FALSE)
              ->condition('challenge_id', $challenge_id);
            $unit_count = (int) $count_query->count()->execute();
            $target_units_value = (int) $challenge->get('target_units')->value;
            $target = $target_units_value > 0 ? $target_units_value : (int) $challenge->get('target')->value;
            if ($target > 0 && $unit_count >= $target) {
              $challenge->set('status', 'frozen');
              $challenge->set('frozen_at', $now);
              $frozen = TRUE;
              $this->logger->warning('Challenge frozen: Challenge @cid durch Social-Einreichung @sid auf das Zielerreicht.', [
                '@cid' => $challenge_id,
                '@sid' => $submission_id,
              ]);
            }
          }
          $challenge->save();
          $granted = $credits;
        }
      }
      else {
        if ($challenge_id === 0) {
          // PATCH-2026-10-19-003: challenge-frei → Standardvergütung laut
          // Regelblatt, ohne Challenge-Bonus. Challenge-Entity unangetastet.
          $credits = StandardCompensation::forType($this->submission->getContentType());
          $contribution_storage = $this->entityTypeManager->getStorage('team_contribution');
          $existing_ids = $contribution_storage->getQuery()
            ->accessCheck(FALSE)
            ->condition('ref_type', 'social')
            ->condition('ref_id', $submission_id)
            ->range(0, 1)
            ->execute();
          if (empty($existing_ids)) {
            $contribution = $contribution_storage->create([
              'ref_type' => 'social',
              'ref_id' => $submission_id,
              'user_id' => $user_id,
              'challenge_id' => 0,
              'credits_awarded' => $credits,
              'created' => $now,
            ]);
            $contribution->save();

            $this->creditService->addCredits($user_id, 0, $credits, 'Standardvergütung (ohne Challenge) — Social-Einreichung #' . $submission_id);
            $granted = $credits;
          }
        }
        else {
          $this->logger->warning('Social-Einreichung @sid ohne aktive Challenge (@cid) freigegeben – keine Gutschrift.', [
            '@sid' => $submission_id,
            '@cid' => $challenge_id,
          ]);
        }
      }

      // Status and reviewed_at already set by the atomic UPDATE above (gate).
      // Explicitly set all three fields again on save: the entity may come back
      // from the static cache with the OLD status and would write 'pending' back.
      $loaded = $this->entityTypeManager->getStorage('team_social_submission')->load($submission_id);
      $this->submission = $loaded instanceof TeamSocialSubmission ? $loaded : NULL;
      if ($this->submission instanceof TeamSocialSubmission) {
        $this->submission->set('status', 'approved');
        $this->submission->set('reviewed_at', $now);
        $this->submission->set('reviewed_by', (int) $this->currentUser()->id());
        $this->submission->save();
        $this->copyToMediathek($this->submission);
      }
    }
    catch (\Throwable $e) {
      $transaction->rollBack();
      $this->logger->error('Social-Approve für Einreichung @sid fehlgeschlagen: @msg', [
        '@sid' => $submission_id,
        '@msg' => $e->getMessage(),
      ]);
      $this->messenger()->addError($this->t('Der Vorgang ist fehlgeschlagen. Bitte erneut versuchen oder den Administrator kontaktieren.'));
      $form_state->setRedirectUrl($redirect);
      return;
    }

    try {
      $this->notificationService->notifyUser($user_id, 'social_submission_approved', [
        'submission_id' => $submission_id,
        'credits' => $granted,
      ]);
    }
    catch (\Throwable $e) {
      $this->logger->error('Social-Approve: Mail an User @uid fehlgeschlagen: @msg', [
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
        $this->logger->error('Freeze-Mail für Challenge @cid fehlgeschlagen: @msg', [
          '@cid' => $challenge_id,
          '@msg' => $e->getMessage(),
        ]);
      }
    }

    if ($granted > 0) {
      $this->messenger()->addStatus($this->t('Einreichung #@id wurde freigegeben (@credits Credits gutgeschrieben).', [
        '@id' => $submission_id,
        '@credits' => $granted,
      ]));
    }
    else {
      $this->messenger()->addStatus($this->t('Einreichung #@id wurde freigegeben (ohne Gutschrift).', [
        '@id' => $submission_id,
      ]));
    }

    $form_state->setRedirectUrl($redirect);
  }

  /**
   * Builds a minimal form without submit button when approval is not allowed.
   */
  private function buildUnavailableForm(array $form): array {
    $form['info'] = ['#markup' => '<p>' . $this->t('Diese Einreichung kann nicht freigegeben werden.') . '</p>'];
    $form['actions'] = [
      '#type' => 'actions',
      'cancel' => [
        '#type' => 'link',
        '#title' => $this->t('Zurück zu Social Reviews'),
        '#url' => Url::fromRoute('aeo_challenges.admin_social_reviews'),
      ],
    ];
    return $form;
  }

  /**
   * Copies approved files into the public media library (operator workflow).
   *
   * Files land in public://social/{Ym}/ with the sortable naming and are
   * registered as managed files with usage tracking. Failures never block
   * the approval itself — they are logged as warnings instead.
   *
   * @param \Drupal\aeo_challenges\Entity\TeamSocialSubmission $submission
   *   The approved submission.
   */
  private function copyToMediathek(TeamSocialSubmission $submission): void {
    try {
      $fs = \Drupal::service('file_system');
      $file_storage = $this->entityTypeManager->getStorage('file');
      $usage = \Drupal::service('file.usage');
      $prefix = SocialFileNaming::prefix($submission);
      $dest_dir = 'public://social/' . date('Ym', (int) $submission->get('created')->value);
      $fs->prepareDirectory($dest_dir, FileSystemInterface::CREATE_DIRECTORY);

      $source_files = [];
      foreach ($submission->get('images')->referencedEntities() as $image) {
        $source_files[] = $image;
      }
      foreach ($submission->get('video')->referencedEntities() as $video) {
        $source_files[] = $video;
      }

      $paths = [];
      foreach ($source_files as $source_file) {
        $target = $dest_dir . '/' . $prefix . SocialFileNaming::safeFilename($source_file->getFilename());
        if ($fs->copy($source_file->getFileUri(), $target, FileExists::Replace) === FALSE) {
          $this->logger->warning('Mediathek-Kopie fehlgeschlagen (Einreichung @sid): @uri', [
            '@sid' => (int) $submission->id(),
            '@uri' => $source_file->getFileUri(),
          ]);
          continue;
        }
        $public_file = $file_storage->create([
          'uri' => $target,
          'uid' => (int) $submission->get('user_id')->value,
          'status' => 1,
        ]);
        $public_file->save();
        $usage->add($public_file, 'aeo_challenges', 'team_social_submission', (int) $submission->id());
        $paths[] = $target;
      }

      if ($paths !== []) {
        $submission->set('media_public_path', implode("\n", $paths));
        $submission->save();
      }
    }
    catch (\Throwable $e) {
      $this->logger->warning('Mediathek-Kopie fehlgeschlagen (Einreichung @sid): @msg', [
        '@sid' => (int) $submission->id(),
        '@msg' => $e->getMessage(),
      ]);
    }
  }

}
