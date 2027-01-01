<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Form;

use Drupal\aeo_challenges\Entity\TeamChallenge;
use Drupal\aeo_challenges\Entity\TeamSocialSubmission;
use Drupal\aeo_challenges\Service\NotificationServiceInterface;
use Drupal\aeo_challenges\Service\SubmissionFiles;
use Drupal\aeo_challenges\Service\SubmissionValidator;
use Drupal\Core\Database\Connection;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\file\FileInterface;
use Drupal\file\FileUsage\FileUsageInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Form for teamers to revise their own rejected social submission.
 */
final class SocialSubmissionTeamerEditForm extends FormBase {

  /**
   * The logger channel for this module.
   *
   * @var \Psr\Log\LoggerInterface
   */
  private LoggerInterface $logger;

  /**
   * Constructs a SocialSubmissionTeamerEditForm.
   */
  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
    private Connection $database,
    private FileUsageInterface $fileUsage,
    private TimeInterface $time,
    private SubmissionFiles $submissionFiles,
    private SubmissionValidator $submissionValidator,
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
      $container->get('database'),
      $container->get('file.usage'),
      $container->get('datetime.time'),
      $container->get('aeo_challenges.submission_files'),
      $container->get('aeo_challenges.submission_validator'),
      $container->get('aeo_challenges.notification_service'),
      $container->get('logger.channel.aeo_challenges'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'social_submission_teamer_edit_form';
  }

  /**
   * Re-initializes DI properties from the container after unserialization.
   */
  public function __wakeup(): void {
    $c = \Drupal::getContainer();
    $this->entityTypeManager = $c->get('entity_type.manager');
    $this->database = $c->get('database');
    $this->fileUsage = $c->get('file.usage');
    $this->time = $c->get('datetime.time');
    $this->submissionFiles = $c->get('aeo_challenges.submission_files');
    $this->submissionValidator = $c->get('aeo_challenges.submission_validator');
    $this->notificationService = $c->get('aeo_challenges.notification_service');
    $this->logger = $c->get('logger.channel.aeo_challenges');
  }

  /**
   * {@inheritdoc}
   *
   * Der Route-Parameter kommt als Raw-ID (no_conversion, kein Entity-Upcasting:
   * ein Upcasting-404 wuerde die ID-Existenz verraten). Die Entity wird hier
   * geladen, und nicht existierende IDs erhalten exakt dieselbe Antwort wie
   * fremde Einreichungen — kein Existenz-Orakel.
   */
  public function buildForm(array $form, FormStateInterface $form_state, $team_social_submission = NULL): array {
    // Formular zeigt Nutzerdaten: Render-Cache pro User trennen (Cache-Leak-Schutz).
    $form['#cache'] = ['contexts' => ['user']];
    $submission = $this->loadOwnSubmission((int) $team_social_submission);
    if ($submission === NULL) {
      // Identische Meldung fuer fremde und nicht existierende IDs: kein
      // Existenz-Orakel ueber ID-Proben.
      $this->messenger()->addError($this->t('Einreichung nicht gefunden.'));
      return $this->buildUnavailableForm($form);
    }

    if ((string) $submission->get('status')->value !== 'rejected') {
      $this->messenger()->addError($this->t('Diese Einreichung kann nicht nachgebessert werden (Status: @status).', [
        '@status' => $submission->get('status')->value,
      ]));
      return $this->buildUnavailableForm($form);
    }

    // Nur die ID merken: Nach einem Upload kommt das Formular aus dem Cache,
    // private Eigenschaften des Formular-Objekts sind dann leer.
    $form_state->set('submission_id', (int) $submission->id());

    $form['submission_type'] = SocialSubmissionForm::typeElement();
    $form['submission_type']['#default_value'] = $submission->getSubmissionType();

    $form['text'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Text'),
      '#maxlength' => 500,
      '#rows' => 4,
      '#default_value' => (string) $submission->get('text')->value,
    ];

    $form['images'] = [
      '#type' => 'managed_file',
      '#title' => $this->t('Bilder'),
      '#multiple' => TRUE,
      '#upload_location' => SubmissionFiles::UPLOAD_LOCATION,
      '#description' => $this->t('JPG, PNG oder WebP, max. 10 MB pro Datei.'),
      '#upload_validators' => [
        'FileExtension' => ['extensions' => 'jpg jpeg png webp'],
        'FileSizeLimit' => ['fileLimit' => 10 * 1024 * 1024],
        'FileIsImage' => [],
      ],
      '#default_value' => array_values(array_map(static fn ($item): int => (int) $item->get('target_id')->getValue(), iterator_to_array($submission->get('images')))),
    ];

    $form['video_wrapper'] = SocialSubmissionForm::videoWrapper();
    $form['video_wrapper']['video'] = [
      '#type' => 'managed_file',
      '#title' => $this->t('Video'),
      '#upload_location' => SubmissionFiles::UPLOAD_LOCATION,
      '#description' => $this->t('MP4 oder MOV, max. 100 MB.'),
      '#upload_validators' => [
        'FileExtension' => ['extensions' => 'mp4 mov'],
        'FileSizeLimit' => ['fileLimit' => 100 * 1024 * 1024],
      ],
      '#default_value' => array_values(array_map(static fn ($item): int => (int) $item->get('target_id')->getValue(), iterator_to_array($submission->get('video')))),
    ];

    // PATCH-2026-10-15-026: "Auswahl entfernen" ohne Core-Ajax senden
    // (Muster aus SocialSubmissionForm).
    $form['images']['#after_build'][] = [SocialSubmissionForm::class, 'stripRemoveButtonAjax'];
    $form['video_wrapper']['video']['#after_build'][] = [SocialSubmissionForm::class, 'stripRemoveButtonAjax'];

    $form['actions'] = [
      '#type' => 'actions',
    ];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Nachbessern'),
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    // "Auswahl entfernen" soll nur entfernen, ohne Pruefungen.
    $trigger = $form_state->getTriggeringElement();
    if (isset($trigger['#name']) && str_ends_with($trigger['#name'], '_remove_button')) {
      return;
    }

    // Mindestens ein Inhalt (Bild, Text oder Video) erforderlich.
    $text = trim((string) $form_state->getValue('text'));
    $image_fids = array_filter((array) $form_state->getValue('images'));
    $video_fids = array_filter((array) $form_state->getValue('video'));
    if ($text === '' && empty($image_fids) && empty($video_fids)) {
      $form_state->setErrorByName('text', $this->t('Mindestens ein Inhalt (Bild, Text oder Video) ist erforderlich.'));
    }

    // Dieselben Pruefungen wie beim Einreichen. Bereits gespeicherte Dateien
    // duerfen bleiben, neue nur aus eigenem Upload.
    $submission = $this->loadOwnSubmission((int) $form_state->get('submission_id'));
    $challenge = NULL;
    if ($submission !== NULL && (int) $submission->get('challenge_id')->value > 0) {
      $challenge = $this->entityTypeManager->getStorage('team_challenge')->load((int) $submission->get('challenge_id')->value);
    }
    $this->submissionValidator->validate(
      $form_state,
      $challenge instanceof TeamChallenge ? $challenge : NULL,
      $submission !== NULL ? $this->attachedFids($submission) : [],
      $submission !== NULL ? (int) $submission->id() : 0,
    );
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $submission = $this->loadOwnSubmission((int) $form_state->get('submission_id'));
    if ($submission === NULL) {
      $this->messenger()->addError($this->t('Deine Änderungen wurden nicht gespeichert: Einreichung nicht gefunden. Bitte öffne „Nachbessern“ erneut.'));
      $form_state->setRedirect('aeo_challenges.teamer_submissions');
      return;
    }

    $id = (int) $submission->id();
    $now = $this->time->getRequestTime();
    $image_fids = array_values(array_filter((array) $form_state->getValue('images')));
    $video_fids = array_values(array_filter((array) $form_state->getValue('video')));
    $original_fids = $this->attachedFids($submission);
    $fids = array_unique(array_map('intval', array_merge($image_fids, $video_fids)));

    // Status, Inhalt, Nutzung und Hashes gehoeren zusammen: Bei einem Fehler
    // bleibt die abgelehnte Einreichung unveraendert.
    $storage = $this->entityTypeManager->getStorage('team_social_submission');
    $file_storage = $this->entityTypeManager->getStorage('file');
    $transaction = $this->database->startTransaction();
    try {
      // Atomarer Gate-Update: Nur wenn die Einreichung aktuell noch
      // 'rejected' ist, wird sie zurueck auf 'pending' gesetzt. 0 Zeilen =
      // inzwischen bereits bearbeitet (doppeltes Submit / Admin-Aktion).
      $updated = $this->database->update('team_social_submission')
        ->fields([
          'status' => 'pending',
          'reviewed_at' => NULL,
          'reviewed_by' => NULL,
          'changed' => $now,
        ])
        ->condition('id', $id)
        ->condition('status', 'rejected')
        ->execute();

      if ($updated === 0) {
        $this->messenger()->addError($this->t('Diese Einreichung wurde bereits bearbeitet.'));
        return;
      }

      // Static Cache verwerfen, sonst schreibt der alte Stand die
      // Gate-Aenderung beim naechsten Save zurueck. Alle Felder explizit
      // setzen.
      $storage->resetCache([$id]);
      $sub = $storage->load($id);
      if (!$sub instanceof TeamSocialSubmission) {
        throw new \RuntimeException('Einreichung nach Gate-Update nicht ladbar.');
      }

      $sub->set('submission_type', $form_state->getValue('submission_type'));
      $sub->set('text', (string) $form_state->getValue('text'));
      $sub->set('images', $image_fids);
      $sub->set('video', $video_fids);
      $sub->set('status', 'pending');
      $sub->set('reviewed_at', NULL);
      $sub->set('reviewed_by', NULL);
      // Spec: changed=now explizit setzen (Lektion 412: vor save() setzen).
      $sub->set('changed', $now);
      $sub->save();

      // Hashes der Einreichung komplett ersetzen, entfernte Dateien fallen so
      // aus der Duplikat-Sperre.
      $this->database->delete('team_submission_file_hash')
        ->condition('submission_id', $id)
        ->execute();
      $files = $file_storage->loadMultiple($fids);
      foreach ($fids as $fid) {
        $file = $files[$fid] ?? NULL;
        $hash = $file instanceof FileInterface && is_readable($file->getFileUri())
          ? hash_file('sha256', $file->getFileUri())
          : FALSE;
        if (!$file instanceof FileInterface || !$hash) {
          throw new \RuntimeException('Datei ' . $fid . ' nicht lesbar.');
        }
        // File-Usage nur fuer neue Fids.
        if (!in_array($fid, $original_fids, TRUE)) {
          $file->setPermanent();
          $file->save();
          $this->fileUsage->add($file, 'aeo_challenges', 'team_social_submission', (string) $id, 1);
        }
        $this->database->insert('team_submission_file_hash')
          ->fields([
            'submission_id' => $id,
            'user_id' => (int) $this->currentUser()->id(),
            'file_hash' => $hash,
            'created' => $now,
          ])
          ->execute();
      }
    }
    catch (\Throwable $e) {
      $transaction->rollBack();
      $storage->resetCache([$id]);
      $file_storage->resetCache($fids);
      $this->logger->error('Nachbessern von Einreichung @sid fehlgeschlagen: @message', [
        '@sid' => $id,
        '@message' => $e->getMessage(),
      ]);
      $this->messenger()->addError($this->t('Der Vorgang ist fehlgeschlagen. Bitte erneut versuchen oder den Administrator kontaktieren.'));
      return;
    }
    // Commit, erst danach Dateien loeschen (nicht rueckrollbar) und mailen.
    unset($transaction);

    // Auch frueher ersetzte Dateien freigeben, die nur noch file_usage kennt.
    $used_fids = array_keys($this->submissionFiles->loadUsedOriginals($id));
    $this->releaseFiles(array_diff(array_unique(array_merge($original_fids, $used_fids)), $fids), $id);

    try {
      $this->notificationService->notifySite('social_submission_revised', ['submission_id' => $id]);
    }
    catch (\Throwable $e) {
      $this->logger->error('Nachbessern: Admin-Mail fehlgeschlagen (Einreichung @sid): @message', [
        '@sid' => $id,
        '@message' => $e->getMessage(),
      ]);
    }

    $this->messenger()->addStatus($this->t('Einreichung wurde nachgebessert.'));
    $form_state->setRedirect('aeo_challenges.teamer_submissions');
  }

  /**
   * Gibt ersetzte Dateien frei und loescht sie, wenn sonst niemand sie nutzt.
   *
   * @param int[] $fids
   *   The file IDs removed from the submission.
   * @param int $submission_id
   *   The submission ID.
   */
  private function releaseFiles(array $fids, int $submission_id): void {
    foreach ($this->entityTypeManager->getStorage('file')->loadMultiple($fids) as $file) {
      if (!$file instanceof FileInterface) {
        continue;
      }
      try {
        $this->submissionFiles->deleteSubmissionFile($file, $submission_id);
      }
      catch (\Throwable $e) {
        $this->logger->error('Nachbessern: Datei @fid (Einreichung @sid) nicht gelöscht: @message', [
          '@fid' => $file->id(),
          '@sid' => $submission_id,
          '@message' => $e->getMessage(),
        ]);
      }
    }
  }

  /**
   * Liefert die an der Einreichung gespeicherten Datei-IDs.
   *
   * @return int[]
   *   The file IDs of images and video.
   */
  private function attachedFids(TeamSocialSubmission $submission): array {
    $fids = [];
    foreach (['images', 'video'] as $field_name) {
      foreach ($submission->get($field_name) as $item) {
        $tid = $item->get('target_id')->getValue();
        if ($tid !== NULL) {
          $fids[] = (int) $tid;
        }
      }
    }
    return $fids;
  }

  /**
   * Laedt eine Einreichung, wenn sie dem aktuellen Teamer gehoert.
   */
  private function loadOwnSubmission(int $id): ?TeamSocialSubmission {
    $submission = $id > 0 ? $this->entityTypeManager->getStorage('team_social_submission')->load($id) : NULL;
    if (!$submission instanceof TeamSocialSubmission) {
      return NULL;
    }
    return (int) $submission->get('user_id')->value === (int) $this->currentUser()->id() ? $submission : NULL;
  }

  /**
   * Builds a minimal form without submit button when revision is not allowed.
   */
  private function buildUnavailableForm(array $form): array {
    $form['info'] = ['#markup' => '<p>' . $this->t('Diese Einreichung kann nicht nachgebessert werden.') . '</p>'];
    $form['actions'] = [
      '#type' => 'actions',
      'cancel' => [
        '#type' => 'link',
        '#title' => $this->t('Zurück zu meinen Einreichungen'),
        '#url' => Url::fromRoute('aeo_challenges.teamer_submissions'),
      ],
    ];
    return $form;
  }

}
