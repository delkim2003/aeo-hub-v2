<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Service;

use Drupal\aeo_challenges\Entity\TeamChallenge;
use Drupal\aeo_challenges\Entity\TeamSocialSubmission;
use Drupal\aeo_challenges\VideoDuration;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\file\FileInterface;
use Drupal\file\Validation\FileValidatorInterface;
use Psr\Log\LoggerInterface;

/**
 * Gemeinsame Pruefungen fuer das Einreichen und das Nachbessern.
 */
final class SubmissionValidator {

  use StringTranslationTrait;

  /**
   * Upload-Regeln je Formularfeld.
   */
  private const VALIDATORS = [
    'images' => [
      'FileExtension' => ['extensions' => 'jpg jpeg png webp'],
      'FileSizeLimit' => ['fileLimit' => 10 * 1024 * 1024],
      'FileIsImage' => [],
    ],
    'video' => [
      'FileExtension' => ['extensions' => 'mp4 mov'],
      'FileSizeLimit' => ['fileLimit' => 100 * 1024 * 1024],
    ],
  ];

  /**
   * Constructs a SubmissionValidator.
   */
  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
    private Connection $database,
    private FileValidatorInterface $fileValidator,
    private FileSystemInterface $fileSystem,
    private MessengerInterface $messenger,
    private SubmissionFiles $submissionFiles,
    private LoggerInterface $logger,
  ) {}

  /**
   * Ob die Challenge einen Einreichungstyp annimmt (leer = alle Typen).
   *
   * Gemeinsame Regel fuer Einreich-Formular, Pruefung und Freigabe.
   */
  public static function acceptsContentType(TeamChallenge $challenge, string $submission_type): bool {
    return $challenge->acceptsContentType(TeamSocialSubmission::contentTypeFor($submission_type));
  }

  /**
   * Prueft Typ, Dateien und die Challenge-Vorgaben eines Formulars.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state with the values 'submission_type', 'images', 'video' and
   *   'text'.
   * @param \Drupal\aeo_challenges\Entity\TeamChallenge|null $challenge
   *   The challenge whose content types apply, if any.
   * @param int[] $attached_fids
   *   File IDs already stored on the submission (owner check is skipped).
   * @param int $submission_id
   *   The submission being revised (its own hashes are ignored), 0 if new.
   */
  public function validate(FormStateInterface $form_state, ?TeamChallenge $challenge, array $attached_fids = [], int $submission_id = 0): void {
    $files = $this->loadFieldFiles($form_state, 'images', $attached_fids);
    $video_files = $this->loadFieldFiles($form_state, 'video', $attached_fids);
    $files += $video_files;

    // Video-MIME-Check (Polyglot-Schutz): echter INHALT muss passen (finfo,
    // nicht Extension).
    foreach ($video_files as $video_file) {
      $real = (string) $this->fileSystem->realpath($video_file->getFileUri());
      $mime = function_exists('finfo_open') ? (string) (new \finfo(FILEINFO_MIME_TYPE))->file($real) : (string) mime_content_type($real);
      if (!in_array($mime, ['video/mp4', 'video/quicktime'], TRUE)) {
        $form_state->setErrorByName('video', $this->t('Datei @name: Videotyp nicht erlaubt.', [
          '@name' => $video_file->getFilename(),
        ]));
      }
    }

    $type = (string) $form_state->getValue('submission_type');
    if (!isset(TeamSocialSubmission::TYPES[$type])) {
      $form_state->setErrorByName('submission_type', $this->t('Bitte wähle, ob du einen Social-Beitrag oder ein Video einreichst.'));
    }
    else {
      $this->checkTypeContent($form_state, $type);
      if ($challenge !== NULL) {
        // Beim Nachbessern ist die Challenge nicht mehr waehlbar.
        $this->checkContentTypes($form_state, $challenge, $type, $submission_id === 0);
      }
    }
    $this->warnVideoDuration($video_files);
    $this->rejectDuplicates($form_state, $files, $submission_id);
  }

  /**
   * Prueft, ob der Inhalt zum gewaehlten Typ passt.
   */
  private function checkTypeContent(FormStateInterface $form_state, string $type): void {
    $is_fid = static fn (mixed $fid): bool => (int) $fid > 0;
    $has_video = array_filter((array) $form_state->getValue('video'), $is_fid) !== [];
    if ($type === 'video') {
      if (!$has_video) {
        $form_state->setErrorByName('video', $this->t('Für die Art „Video“ ist eine Videodatei erforderlich.'));
      }
      return;
    }
    if ($has_video) {
      $form_state->setErrorByName('submission_type', $this->t('Ein Social-Beitrag darf kein Video enthalten. Bitte wähle „Video“ oder entferne dort die Videodatei.'));
    }
    elseif (array_filter((array) $form_state->getValue('images'), $is_fid) === [] && trim((string) $form_state->getValue('text')) === '') {
      $form_state->setErrorByName('text', $this->t('Ein Social-Beitrag braucht ein Bild oder einen Text.'));
    }
  }

  /**
   * Cross-Validation Typ und Challenge content_types.
   */
  private function checkContentTypes(FormStateInterface $form_state, TeamChallenge $challenge, string $type, bool $can_choose): void {
    if (self::acceptsContentType($challenge, $type)) {
      return;
    }
    $args = ['@title' => $challenge->label()];
    if ($type === 'video') {
      $form_state->setErrorByName('submission_type', $can_choose
        ? $this->t('Diese Challenge (@title) akzeptiert keine Video-Einreichungen. Bitte wähle eine Challenge mit Video-Unterstützung.', $args)
        : $this->t('Diese Challenge (@title) akzeptiert keine Video-Einreichungen. Bitte wähle „Social-Beitrag“ und entferne das Video.', $args));
    }
    else {
      $form_state->setErrorByName('submission_type', $can_choose
        ? $this->t('Diese Challenge (@title) akzeptiert nur Video-Einreichungen. Bitte lade ein Video hoch oder wähle eine andere Challenge.', $args)
        : $this->t('Diese Challenge (@title) akzeptiert nur Video-Einreichungen. Bitte wähle „Video“ und lade ein Video hoch.', $args));
    }
  }

  /**
   * Warnt bei Videos ausserhalb von 30-60s. Der Upload geht immer durch.
   *
   * @param \Drupal\file\FileInterface[] $video_files
   *   The video files.
   */
  private function warnVideoDuration(array $video_files): void {
    foreach ($video_files as $video_file) {
      $real = (string) $this->fileSystem->realpath($video_file->getFileUri());
      $duration = VideoDuration::getDuration($real);
      if ($duration === NULL) {
        $this->logger->notice('Video-Dauer für "@name" (Submission) nicht lesbar — kein MP4/MOV?', [
          '@name' => $video_file->getFilename(),
        ]);
      }
      elseif ($duration < 30.0 || $duration > 60.0) {
        $this->messenger->addWarning($this->t('Video "@name" ist @duration Sekunden lang — Reels brauchen 30–60 Sekunden.', [
          '@name' => $video_file->getFilename(),
          '@duration' => number_format($duration, 1),
        ]));
      }
    }
  }

  /**
   * Weist Dateien ab, deren Inhalt schon eingereicht wurde.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param \Drupal\file\FileInterface[] $files
   *   The files to check.
   * @param int $submission_id
   *   The submission whose own hashes are ignored, 0 if new.
   */
  private function rejectDuplicates(FormStateInterface $form_state, array $files, int $submission_id): void {
    $seen_hashes = [];
    foreach ($files as $file) {
      $hash = hash_file('sha256', $file->getFileUri());
      if (!$hash) {
        $form_state->setErrorByName('images', $this->t('Hash für Datei @name konnte nicht berechnet werden.', [
          '@name' => $file->getFilename(),
        ]));
        continue;
      }
      $duplicate = isset($seen_hashes[$hash]);
      $seen_hashes[$hash] = TRUE;
      if (!$duplicate) {
        $query = $this->database->select('team_submission_file_hash', 'h')
          ->fields('h', ['submission_id'])
          ->condition('file_hash', $hash)
          ->range(0, 1);
        if ($submission_id > 0) {
          $query->condition('submission_id', $submission_id, '<>');
        }
        $duplicate = (bool) $query->execute()->fetchField();
      }
      if ($duplicate) {
        $form_state->setErrorByName('images', $this->t('Datei bereits eingereicht (@name).', [
          '@name' => $file->getFilename(),
        ]));
      }
    }
  }

  /**
   * Loads the files of a managed_file element and validates them.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param string $field_name
   *   The managed_file element key.
   * @param int[] $attached_fids
   *   File IDs already stored on the submission.
   *
   * @return \Drupal\file\FileInterface[]
   *   The valid file entities, keyed by file ID.
   */
  private function loadFieldFiles(FormStateInterface $form_state, string $field_name, array $attached_fids): array {
    // Abgewiesene Dateien werden weder geprueft noch gehasht.
    $rejected = $this->submissionFiles->rejectForeignFiles($form_state, $field_name, $attached_fids);
    $fids = array_diff(
      array_filter(array_map('intval', (array) $form_state->getValue($field_name)), static fn (int $fid): bool => $fid > 0),
      $rejected,
    );
    if ($fids === []) {
      return [];
    }

    $files = [];
    $loaded = $this->entityTypeManager->getStorage('file')->loadMultiple($fids);
    foreach ($fids as $fid) {
      $file = $loaded[$fid] ?? NULL;
      if (!$file instanceof FileInterface) {
        $form_state->setErrorByName($field_name, $this->t('Die hochgeladene Datei konnte nicht geladen werden.'));
        continue;
      }
      $violations = $this->fileValidator->validate($file, self::VALIDATORS[$field_name]);
      if (count($violations) > 0) {
        foreach ($violations as $violation) {
          $form_state->setErrorByName($field_name, $this->t('Datei @name: @message', [
            '@name' => $file->getFilename(),
            '@message' => $violation->getMessage(),
          ]));
        }
        continue;
      }
      $files[(int) $fid] = $file;
    }
    return $files;
  }

}
