<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Service;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\file\FileInterface;
use Drupal\file\FileUsage\FileUsageInterface;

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
   * Constructs a SubmissionFiles service.
   */
  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
    private FileUsageInterface $fileUsage,
    private AccountProxyInterface $currentUser,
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
   * Gibt die Datei einer Einreichung frei und loescht sie, wenn moeglich.
   *
   * Entfernt nur die Nutzung dieser Einreichung. Die Datei selbst wird nur
   * geloescht, wenn danach keine andere Nutzung mehr eingetragen ist.
   *
   * @param \Drupal\file\FileInterface $file
   *   The file to release.
   * @param int $submission_id
   *   The ID of the submission that gives up the file.
   *
   * @return bool
   *   TRUE if the file was deleted, FALSE if it is still in use.
   */
  public function deleteSubmissionFile(FileInterface $file, int $submission_id): bool {
    // Count 0 entfernt den Eintrag ganz, auch bei mehrfacher Zaehlung.
    $this->fileUsage->delete($file, 'aeo_challenges', 'team_social_submission', (string) $submission_id, 0);
    if ($this->fileUsage->listUsage($file) !== []) {
      return FALSE;
    }
    $file->delete();
    return TRUE;
  }

}
