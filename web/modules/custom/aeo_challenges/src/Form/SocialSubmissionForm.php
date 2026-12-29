<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Form;

use Drupal\aeo_challenges\Entity\TeamChallenge;
use Drupal\aeo_challenges\VideoDuration;
use Drupal\aeo_challenges\Service\NotificationServiceInterface;
use Drupal\aeo_challenges\Service\SubmissionFiles;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\file\FileInterface;
use Drupal\file\FileUsage\FileUsageInterface;
use Drupal\file\Validation\FileValidatorInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Social upload form for teamers.
 */
final class SocialSubmissionForm extends FormBase {

  /**
   * The logger channel for this module.
   *
   * @var \Psr\Log\LoggerInterface
   */
  private LoggerInterface $logger;

  /**
   * Constructs a SocialSubmissionForm.
   */
  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
    private Connection $database,
    private TimeInterface $time,
    private FileValidatorInterface $fileValidator,
    private FileUsageInterface $fileUsage,
    private NotificationServiceInterface $notificationService,
    private SubmissionFiles $submissionFiles,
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
      $container->get('datetime.time'),
      $container->get('file.validator'),
      $container->get('file.usage'),
      $container->get('aeo_challenges.notification_service'),
      $container->get('aeo_challenges.submission_files'),
      $container->get('logger.channel.aeo_challenges'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'social_submission_form';
  }

  /**
   * Re-initializes DI properties from the container after unserialization.
   */
  public function __wakeup(): void {
    $c = \Drupal::getContainer();
    $this->entityTypeManager = $c->get('entity_type.manager');
    $this->database = $c->get('database');
    $this->time = $c->get('datetime.time');
    $this->fileValidator = $c->get('file.validator');
    $this->fileUsage = $c->get('file.usage');
    $this->notificationService = $c->get('aeo_challenges.notification_service');
    $this->submissionFiles = $c->get('aeo_challenges.submission_files');
    $this->logger = $c->get('logger.channel.aeo_challenges');
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $now = $this->time->getRequestTime();
    $challenge_storage = $this->entityTypeManager->getStorage('team_challenge');
    $ids = $challenge_storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('status', 'active')
      ->sort('title')
      ->execute();

    $options = [0 => $this->t('Keine passende Challenge')];
    foreach ($challenge_storage->loadMultiple($ids) as $challenge) {
      /** @var \Drupal\aeo_challenges\Entity\TeamChallenge $challenge */
      // PATCH-2026-10-15-027 / PATCH-V1: content_types = zentrale Filter-Dimension.
      // Dropdown zeigt ALLE Challenges mit 'social' ODER 'video'
      // (content_types leer = alle Typen, ungefiltert zeigen).
      $type_ok = TRUE;
      if (!$challenge->get('content_types')->isEmpty()) {
        $cts = array_map('trim', explode(',', mb_strtolower((string) $challenge->get('content_types')->value)));
        $type_ok = in_array('social', $cts, TRUE) || in_array('video', $cts, TRUE);
      }
      if ($challenge->isRunning($now) && $type_ok) {
        $options[(int) $challenge->id()] = $challenge->label();
      }
    }

    $form['challenge_id'] = [
      '#type' => 'select',
      '#title' => $this->t('Challenge'),
      '#options' => $options,
      '#default_value' => 0,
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
    ];

    $form['video'] = [
      '#type' => 'managed_file',
      '#title' => $this->t('Video (optional)'),
      '#upload_location' => SubmissionFiles::UPLOAD_LOCATION,
      '#description' => $this->t('MP4 oder MOV, max. 100 MB.'),
      '#upload_validators' => [
        'FileExtension' => ['extensions' => 'mp4 mov'],
        'FileSizeLimit' => ['fileLimit' => 100 * 1024 * 1024],
      ],
    ];

    $form['text'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Text'),
      '#maxlength' => 500,
      '#rows' => 4,
    ];

    $form['consent_checkbox'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Ich bestätige: Ich besitze alle Rechte an den hochgeladenen Medien und darf sie veröffentlichen (Rechte-Erklärung). Alle abgebildeten Personen haben eingewilligt, ich handle fair und einvernehmlich (Fairness-Erklärung) und ich akzeptiere die AGB.'),
      '#required' => TRUE,
    ];

    $form['actions'] = [
      '#type' => 'actions',
    ];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Einreichen'),
      '#attributes' => [
        'class' => ['social-submit-button'],
      ],
    ];

    // PATCH-2026-10-15-026: "Auswahl entfernen" ohne Core-Ajax senden.
    // Der uploadAjaxCallback/insert-Flow ersetzt den Ajax-Wrapper mit einer
    // pro Request zufaellig neu generierten ID (Html::getUniqueId), wodurch
    // das replaceWith im DOM danebenlief und die Auswahl sichtbar blieb.
    // Ein normales Formular-POST rendert das Widget deterministisch neu.
    $form['images']['#after_build'][] = [static::class, 'stripRemoveButtonAjax'];
    $form['video']['#after_build'][] = [static::class, 'stripRemoveButtonAjax'];

    $form['#attributes']['class'][] = 'social-submit-form';
    $form['#attached']['library'][] = 'aeo_challenges/social_submit_once';
    $form['#attached']['library'][] = 'aeo_challenges/admin_mobile';

    return $form;
  }

  /**
   * After-Build: Entfernt den Core-Ajax-Pfad der Managed-File-Remove-Buttons.
   *
   * @return array
   *   Das (ggf. geänderte) Element.
   */
  public static function stripRemoveButtonAjax(array $element, FormStateInterface $form_state): array {
    if (isset($element['remove_button'])) {
      unset($element['remove_button']['#ajax']);
      // PATCH-F9: Remove-Button soll keine vollständige Validierung auslösen.
      $element['remove_button']['#limit_validation_errors'] = [];
    }
    return $element;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    // PATCH-2026-10-15-026: "Auswahl entfernen" soll NUR entfernen — die
    // Duplikat-/Feld-Validierung darf diesen Vorgang nicht blockieren.
    $trigger = $form_state->getTriggeringElement();
    if ($trigger && isset($trigger['#name']) && substr($trigger['#name'], -13) === '_remove_button') {
      return;
    }

    // PATCH-F9: Mindestens ein Inhalt (Bild, Text oder Video) erforderlich.
    $text = trim((string) $form_state->getValue('text'));
    $image_fids = array_filter((array) $form_state->getValue('images'));
    $video_fids = array_filter((array) $form_state->getValue('video'));
    if ($text === '' && empty($image_fids) && empty($video_fids)) {
      $form_state->setErrorByName('text', $this->t('Mindestens ein Inhalt (Bild, Text oder Video) ist erforderlich.'));
      return;
    }

    $image_validators = [
      'FileExtension' => ['extensions' => 'jpg jpeg png webp'],
      'FileSizeLimit' => ['fileLimit' => 10 * 1024 * 1024],
      'FileIsImage' => [],
    ];
    $video_validators = [
      'FileExtension' => ['extensions' => 'mp4 mov'],
      'FileSizeLimit' => ['fileLimit' => 100 * 1024 * 1024],
    ];

    /** @var \Drupal\file\FileInterface[] $files */
    $files = [];
    $files += $this->loadFieldFiles($form_state, 'images', $image_validators);
    $video_files = $this->loadFieldFiles($form_state, 'video', $video_validators);
    $files += $video_files;

    // Video-MIME-Check (Polyglot-Schutz): echter INHALT muss passen (finfo, nicht Extension).
    foreach ($video_files as $video_file) {
      $real = (string) \Drupal::service('file_system')->realpath($video_file->getFileUri());
      $mime = function_exists('finfo_open') ? (string) (new \finfo(FILEINFO_MIME_TYPE))->file($real) : (string) mime_content_type($real);
      if (!in_array($mime, ['video/mp4', 'video/quicktime'], TRUE)) {
        $form_state->setErrorByName('video', $this->t('Datei @name: Videotyp nicht erlaubt.', [
          '@name' => $video_file->getFilename(),
        ]));
      }
    }

    // PATCH-V1: Cross-Validation Video ↔ Challenge content_types.
    // Video-Einreichung → Challenge muss 'video' in content_types haben.
    // Nur-Bilder → Challenge muss 'social' in content_types haben.
    // Leeres content_types = alle Typen erlaubt (kein Block).
    $challenge_id = (int) $form_state->getValue('challenge_id');
    if ($challenge_id > 0) {
      $challenge = $this->entityTypeManager->getStorage('team_challenge')->load($challenge_id);
      // Nach einem Upload kommt das Formular aus dem Cache: Die Challenge kann
      // inzwischen beendet sein.
      if (!$challenge instanceof TeamChallenge || !$challenge->isRunning($this->time->getRequestTime())) {
        $form_state->setErrorByName('challenge_id', $this->t('Diese Challenge ist beendet oder läuft noch nicht. Bitte wähle eine laufende Challenge oder „Keine passende Challenge“.'));
      }
      elseif (!$challenge->get('content_types')->isEmpty()) {
        $allowed_cts = array_map('trim', explode(',', mb_strtolower((string) $challenge->get('content_types')->value)));
        $has_video = !empty($video_files);
        if ($has_video && !in_array('video', $allowed_cts, TRUE)) {
          $form_state->setErrorByName('video', $this->t('Diese Challenge (@title) akzeptiert keine Video-Einreichungen. Bitte wähle eine Challenge mit Video-Unterstützung.', [
            '@title' => $challenge->label(),
          ]));
        }
        elseif (!$has_video && !in_array('social', $allowed_cts, TRUE)) {
          $form_state->setErrorByName('video', $this->t('Diese Challenge (@title) akzeptiert nur Video-Einreichungen. Bitte lade ein Video hoch oder wähle eine andere Challenge.', [
            '@title' => $challenge->label(),
          ]));
        }
      }
    }

    // PATCH-V2: Video-Dauer-Warnung (30-60s). Warnung via Messenger,
    // Upload geht IMMER durch — KEIN form_error.
    foreach ($video_files as $video_file) {
      $real = (string) \Drupal::service('file_system')->realpath($video_file->getFileUri());
      $duration = VideoDuration::getDuration($real);
      if ($duration !== NULL) {
        if ($duration < 30.0 || $duration > 60.0) {
          $this->messenger()->addWarning($this->t(
            'Video "@name" ist @duration Sekunden lang — Reels brauchen 30–60 Sekunden.',
            [
              '@name' => $video_file->getFilename(),
              '@duration' => number_format($duration, 1),
            ]
          ));
        }
      }
      else {
        \Drupal::logger('aeo_challenges')->notice(
          'Video-Dauer für "@name" (Submission) nicht lesbar — kein MP4/MOV?',
          ['@name' => $video_file->getFilename()]
        );
      }
    }

    $seen_hashes = [];
    foreach ($files as $file) {
      $hash = hash_file('sha256', $file->getFileUri());
      if (!$hash) {
        $form_state->setErrorByName('images', $this->t('Hash für Datei @name konnte nicht berechnet werden.', [
          '@name' => $file->getFilename(),
        ]));
        continue;
      }
      if (isset($seen_hashes[$hash])) {
        $form_state->setErrorByName('images', $this->t('Datei bereits eingereicht (@name).', [
          '@name' => $file->getFilename(),
        ]));
        continue;
      }
      $seen_hashes[$hash] = TRUE;

      $existing = $this->database->select('team_submission_file_hash', 'h')
        ->fields('h', ['submission_id'])
        ->condition('file_hash', $hash)
        ->range(0, 1)
        ->execute()
        ->fetchField();
      if ($existing) {
        $form_state->setErrorByName('images', $this->t('Datei bereits eingereicht (@name).', [
          '@name' => $file->getFilename(),
        ]));
      }
    }
  }

  /**
   * Loads the uploaded files of a managed_file element and validates them.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param string $field_name
   *   The managed_file element key.
   * @param array $validators
   *   The upload validators to apply.
   *
   * @return \Drupal\file\FileInterface[]
   *   The loaded file entities, keyed by file ID.
   */
  private function loadFieldFiles(FormStateInterface $form_state, string $field_name, array $validators): array {
    // Abgewiesene Dateien werden weder geprueft noch gehasht.
    $rejected = $this->submissionFiles->rejectForeignFiles($form_state, $field_name);
    $fids = array_diff(array_filter((array) $form_state->getValue($field_name)), $rejected);
    if (empty($fids)) {
      return [];
    }

    /** @var \Drupal\file\FileInterface[] $files */
    $files = [];
    $loaded = $this->entityTypeManager->getStorage('file')->loadMultiple($fids);
    foreach ($fids as $fid) {
      $file = $loaded[$fid] ?? NULL;
      if (!$file instanceof FileInterface) {
        $form_state->setErrorByName($field_name, $this->t('Die hochgeladene Datei konnte nicht geladen werden.'));
        continue;
      }
      if ($validators) {
        $violations = $this->fileValidator->validate($file, $validators);
        if (count($violations) > 0) {
          foreach ($violations as $violation) {
            $form_state->setErrorByName($field_name, $this->t('Datei @name: @message', [
              '@name' => $file->getFilename(),
              '@message' => $violation->getMessage(),
            ]));
          }
          continue;
        }
      }
      $files[(int) $fid] = $file;
    }
    return $files;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $account = $this->currentUser();
    $uid = (int) $account->id();
    $now = $this->time->getRequestTime();
    $challenge_id = (int) $form_state->getValue('challenge_id');

    $image_fids = array_filter((array) $form_state->getValue('images'));
    $video_fids = array_filter((array) $form_state->getValue('video'));
    /** @var \Drupal\file\FileInterface[] $all_files */
    $all_files = $this->entityTypeManager->getStorage('file')->loadMultiple(array_merge($image_fids, $video_fids));

    $storage = $this->entityTypeManager->getStorage('team_social_submission');
    /** @var \Drupal\aeo_challenges\Entity\TeamSocialSubmission $submission */
    $submission = $storage->create([
      'challenge_id' => $challenge_id,
      'user_id' => $uid,
      'text' => (string) $form_state->getValue('text'),
      'status' => 'pending',
      'terms_version' => 'v1',
      'consent_given' => TRUE,
      'consent_at' => $now,
      'created' => $now,
    ]);
    $submission->set('images', array_values($image_fids));
    if ($video_fids) {
      $submission->set('video', [reset($video_fids)]);
    }
    $submission->save();

    $hash_rows = [];
    foreach ($all_files as $file) {
      $file->setPermanent();
      $file->save();
      $this->fileUsage->add($file, 'aeo_challenges', 'team_social_submission', $submission->id(), 1);
      $hash_rows[] = [
        'submission_id' => (int) $submission->id(),
        'user_id' => $uid,
        'file_hash' => hash_file('sha256', $file->getFileUri()),
        'created' => $now,
      ];
    }
    if ($hash_rows) {
      $insert = $this->database->insert('team_submission_file_hash')
        ->fields(['submission_id', 'user_id', 'file_hash', 'created']);
      foreach ($hash_rows as $row) {
        $insert->values($row);
      }
      $insert->execute();
    }

    try {
      $this->notificationService->notifyAdmin('social_submission_created', [
        'submission_id' => (int) $submission->id(),
        'user_id' => $uid,
      ]);
    }
    catch (\Throwable $e) {
      $this->logger->error('Social-Upload: Mail an Philipp fehlgeschlagen (Einreichung @sid): @message', [
        '@sid' => $submission->id(),
        '@message' => $e->getMessage(),
      ]);
    }

    $this->messenger()->addStatus($this->t('Danke! Deine Einreichung wurde gespeichert und wird geprüft.'));

    if ($challenge_id === 0) {
      $this->messenger()->addStatus($this->t('Hinweis: Ohne Challenge erhältst du die standardisierte Vergütung laut Regelblatt (Blog 200 / Video 100 / Post 50 Credits).'));
    }

    $form_state->setRedirect('aeo_challenges.social_submit');
  }

}
