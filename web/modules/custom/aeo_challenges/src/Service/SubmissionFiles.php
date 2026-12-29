<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Service;

use Drupal\aeo_challenges\Entity\TeamSocialSubmission;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\file\FileInterface;
use Drupal\file\FileUsage\FileUsageInterface;
use Psr\Log\LoggerInterface;

/**
 * Regeln fuer die Dateien der Social-Einreichungen (Annahme und Loeschen).
 */
final class SubmissionFiles {

  use StringTranslationTrait;

  /**
   * Speicherort aller Uploads der Einreichungen.
   */
  public const UPLOAD_LOCATION = 'private://social-submissions/';

  /**
   * Speicherort der oeffentlichen Mediathek-Kopien freigegebener Dateien.
   */
  public const COPY_LOCATION = 'public://social/';

  /**
   * Constructs a SubmissionFiles service.
   */
  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
    private FileUsageInterface $fileUsage,
    private AccountProxyInterface $currentUser,
    private Connection $database,
    private LoggerInterface $logger,
  ) {}

  /**
   * Weist neue Datei-IDs ab, die nicht aus einem eigenen Upload stammen.
   *
   * Die IDs kommen aus dem Request und sind frei manipulierbar. Core laesst
   * jede oeffentliche Datei durch, deshalb werden Besitzer und Speicherort
   * hier geprueft.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param string $field_name
   *   The managed_file element key.
   * @param int[] $attached_fids
   *   File IDs already stored on the submission; they are not checked again.
   *
   * @return int[]
   *   The rejected file IDs.
   */
  public function rejectForeignFiles(FormStateInterface $form_state, string $field_name, array $attached_fids = []): array {
    $fids = array_filter(
      array_map('intval', (array) $form_state->getValue($field_name)),
      static fn (int $fid): bool => $fid > 0,
    );
    $new_fids = array_diff($fids, $attached_fids);
    if ($new_fids === []) {
      return [];
    }

    $files = $this->entityTypeManager->getStorage('file')->loadMultiple($new_fids);
    $rejected = [];
    foreach ($new_fids as $fid) {
      $file = $files[$fid] ?? NULL;
      if (!$file instanceof FileInterface
        || (int) $file->getOwnerId() !== (int) $this->currentUser->id()
        || !str_starts_with((string) $file->getFileUri(), self::UPLOAD_LOCATION)
      ) {
        $rejected[] = $fid;
      }
    }
    if ($rejected !== []) {
      $form_state->setErrorByName($field_name, $this->t('Eine ausgewählte Datei darf nicht verwendet werden. Bitte entferne sie und lade deine eigene Datei neu hoch.'));
    }
    return $rejected;
  }

  /**
   * Loescht alle Dateien einer Einreichung: erst Kopien, dann Originale.
   *
   * @param \Drupal\aeo_challenges\Entity\TeamSocialSubmission $submission
   *   The submission that is about to be deleted.
   *
   * @return int
   *   The number of deleted files.
   */
  public function deleteAllFiles(TeamSocialSubmission $submission): int {
    $submission_id = (int) $submission->id();
    $deleted = 0;
    foreach ($this->loadCopies($submission) as $copy) {
      $deleted += (int) $this->deleteSubmissionFile($copy, $submission_id, TRUE);
    }
    // Originale aus den Feldern und aus file_usage (frueher ersetzte Dateien).
    $originals = $this->loadUsedOriginals($submission_id);
    foreach (['images', 'video'] as $field_name) {
      foreach ($submission->get($field_name)->referencedEntities() as $file) {
        $originals[(int) $file->id()] = $file;
      }
    }
    foreach ($originals as $file) {
      $deleted += (int) $this->deleteSubmissionFile($file, $submission_id);
    }
    return $deleted;
  }

  /**
   * Laedt die Originale mit Nutzungseintrag der Einreichung.
   *
   * Findet auch Dateien, die in keinem Feld mehr stehen. Mediathek-Kopien sind
   * nicht enthalten.
   *
   * @param int $submission_id
   *   The submission ID.
   *
   * @return \Drupal\file\FileInterface[]
   *   The originals, keyed by file ID.
   */
  public function loadUsedOriginals(int $submission_id): array {
    $originals = [];
    $files = $this->entityTypeManager->getStorage('file')->loadMultiple($this->usedFids($submission_id));
    foreach ($files as $fid => $file) {
      if ($file instanceof FileInterface && !str_starts_with((string) $file->getFileUri(), self::COPY_LOCATION)) {
        $originals[(int) $fid] = $file;
      }
    }
    return $originals;
  }

  /**
   * Gibt die Datei einer Einreichung frei und loescht sie, wenn moeglich.
   *
   * Entfernt nur die Nutzung dieser Einreichung. Ein Original wird nur
   * geloescht, wenn danach keine Nutzung mehr eingetragen ist. Eine
   * Mediathek-Kopie zeigt Personen oeffentlich und wird auch dann geloescht,
   * wenn ein anderes Modul sie nutzt (z. B. in einem Artikel); nur eine
   * weitere Einreichung haelt sie.
   *
   * @param \Drupal\file\FileInterface $file
   *   The file to release.
   * @param int $submission_id
   *   The ID of the submission that gives up the file.
   * @param bool $is_copy
   *   TRUE for a public copy of an approved file.
   *
   * @return bool
   *   TRUE if the file was deleted, FALSE if it is still in use.
   */
  public function deleteSubmissionFile(FileInterface $file, int $submission_id, bool $is_copy = FALSE): bool {
    // Count 0 entfernt den Eintrag ganz, auch bei mehrfacher Zaehlung.
    $this->fileUsage->delete($file, 'aeo_challenges', 'team_social_submission', (string) $submission_id, 0);
    $usage = $this->fileUsage->listUsage($file);
    if ($usage !== [] && (!$is_copy || isset($usage['aeo_challenges']))) {
      return FALSE;
    }
    if ($usage !== []) {
      $contexts = [];
      foreach ($usage as $module => $types) {
        foreach ($types as $type => $ids) {
          $contexts[] = $module . ': ' . $type . ' ' . implode(', ', array_keys($ids));
        }
      }
      $this->logger->warning('Mediathek-Datei @name (Einreichung @sid) wurde gelöscht, war aber noch eingebunden (@usage). Bitte den Artikel prüfen.', [
        '@name' => $file->getFilename(),
        '@sid' => $submission_id,
        '@usage' => implode('; ', $contexts),
      ]);
    }
    $file->delete();
    return TRUE;
  }

  /**
   * Laedt die Mediathek-Kopien einer Einreichung.
   *
   * Gesucht wird ueber file_usage und ueber die Pfade in media_public_path.
   *
   * @param \Drupal\aeo_challenges\Entity\TeamSocialSubmission $submission
   *   The submission.
   *
   * @return \Drupal\file\FileInterface[]
   *   The copies, keyed by file ID.
   */
  private function loadCopies(TeamSocialSubmission $submission): array {
    $storage = $this->entityTypeManager->getStorage('file');
    $fids = $this->usedFids((int) $submission->id());

    $paths = array_filter(
      array_map('trim', explode("\n", (string) $submission->get('media_public_path')->value)),
      static fn (string $path): bool => str_starts_with($path, self::COPY_LOCATION),
    );
    if ($paths !== []) {
      $fids = array_merge($fids, array_values($storage->getQuery()
        ->accessCheck(FALSE)
        ->condition('uri', $paths, 'IN')
        ->execute()));
    }

    $copies = [];
    foreach ($storage->loadMultiple(array_unique($fids)) as $fid => $file) {
      if ($file instanceof FileInterface && str_starts_with((string) $file->getFileUri(), self::COPY_LOCATION)) {
        $copies[$fid] = $file;
      }
    }
    return $copies;
  }

  /**
   * Liefert die Datei-IDs mit Nutzungseintrag der Einreichung.
   *
   * @return int[]
   *   The file IDs.
   */
  private function usedFids(int $submission_id): array {
    $fids = $this->database->select('file_usage', 'u')
      ->fields('u', ['fid'])
      ->condition('module', 'aeo_challenges')
      ->condition('type', 'team_social_submission')
      ->condition('id', (string) $submission_id)
      ->execute()
      ->fetchCol();
    return array_map('intval', $fids);
  }

}
