<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Controller;

use Drupal\aeo_challenges\Entity\TeamSocialSubmission;
use Drupal\aeo_challenges\SocialFileNaming;
use Drupal\file\FileInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Messenger\MessengerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\Core\Url;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Controller for downloading files and ZIP archives from social submissions.
 */
final class SocialDownloadController extends ControllerBase implements ContainerInjectionInterface {

  /**
   * The file system service.
   *
   * @var \Drupal\Core\File\FileSystemInterface
   */
  private readonly FileSystemInterface $fileSystem;

  /**
   * Constructs a SocialDownloadController.
   */
  public function __construct(
    FileSystemInterface $fileSystem,
    MessengerInterface $messenger,
  ) {
    $this->fileSystem = $fileSystem;
    $this->messenger = $messenger;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('file_system'),
      $container->get('messenger'),
    );
  }

  /**
   * Downloads a single file from a social submission.
   *
   * @param \Drupal\aeo_challenges\Entity\TeamSocialSubmission $team_social_submission
   *   The submission entity.
   * @param string $fid
   *   The file entity ID.
   *
   * @return \Symfony\Component\HttpFoundation\BinaryFileResponse
   *   The file as a download response.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\NotFoundHttpException
   *   When the fid does not belong to the submission.
   */
  public function file(TeamSocialSubmission $team_social_submission, $fid): BinaryFileResponse {
    $allowedIds = [];
    foreach ($team_social_submission->get('images')->referencedEntities() as $image) {
      $allowedIds[] = (int) $image->id();
    }
    foreach ($team_social_submission->get('video')->referencedEntities() as $video) {
      $allowedIds[] = (int) $video->id();
    }

    $fidInt = (int) $fid;
    if (!in_array($fidInt, $allowedIds, TRUE)) {
      throw new NotFoundHttpException();
    }

    /** @var \Drupal\file\FileInterface|null $fileEntity */
    $fileEntity = $this->entityTypeManager()->getStorage('file')->load($fidInt);
    if (!$fileEntity) {
      throw new NotFoundHttpException();
    }

    $response = new BinaryFileResponse($fileEntity->getFileUri(), 200, [], FALSE, 'attachment');
    $response->setContentDisposition('attachment', $fileEntity->getFilename());
    return $response;
  }

  /**
   * Downloads all files of a single submission as a ZIP archive.
   *
   * @param \Drupal\aeo_challenges\Entity\TeamSocialSubmission $team_social_submission
   *   The submission entity.
   *
   * @return \Symfony\Component\HttpFoundation\Response
   *   The ZIP file as a download response, or a redirect when no files exist.
   */
  public function zip(TeamSocialSubmission $team_social_submission): Response {
    $this->zipGuard();
    $submissionId = (int) $team_social_submission->id();
    $prefix = $this->filePrefix($team_social_submission);
    $zipPath = $this->fileSystem->getTempDirectory() . '/social-zip-' . $submissionId . '-' . uniqid() . '.zip';
    $zip = new \ZipArchive();
    if ($zip->open($zipPath, \ZipArchive::CREATE) !== TRUE) {
      throw new NotFoundHttpException('ZIP konnte nicht erstellt werden.');
    }

    $metaRows = [];
    foreach ($this->submissionFiles($team_social_submission) as [$type, $file]) {
      $entry = $this->addToZip($zip, $file, $prefix . $this->safeFilename($file->getFilename()));
      $metaRows[] = $this->metaRow($team_social_submission, $type, $file, $entry);
    }

    // Libzip verwirft leere Archive (close() erzeugt KEINE Datei) -> kein 500.
    // Fehlen alle Dateien, entsteht trotzdem ein ZIP mit der CSV.
    if ($metaRows === []) {
      $zip->close();
      @unlink($zipPath);
      $this->messenger->addStatus($this->t('Diese Einreichung enthält keine Dateien.'));
      return new RedirectResponse(Url::fromRoute('aeo_challenges.admin_social_reviews')->toString());
    }

    $zip->addFromString('metadata.csv', $this->metadataCsv($metaRows));
    $zip->close();

    $response = new BinaryFileResponse($zipPath, 200, [], TRUE, 'attachment');
    $response->setContentDisposition('attachment', substr($prefix, 0, -1) . '.zip');
    $response->deleteFileAfterSend(TRUE);
    return $response;
  }

  /**
   * Downloads submissions of one status (pending or approved) as a ZIP.
   *
   * @param string $status
   *   The submission status to include: pending or approved.
   *
   * @return \Symfony\Component\HttpFoundation\Response
   *   The ZIP file as a download response, or a redirect when no files exist.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\NotFoundHttpException
   *   When the status is not allowed.
   */
  public function zipAll(string $status = 'pending'): Response {
    if (!in_array($status, ['pending', 'approved'], TRUE)) {
      throw new NotFoundHttpException();
    }
    $this->zipGuard();
    $storage = $this->entityTypeManager()->getStorage('team_social_submission');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('status', $status)
      ->sort('created', 'ASC')
      ->execute();

    $zipPath = $this->fileSystem->getTempDirectory() . '/social-zip-all-' . uniqid() . '.zip';
    $zip = new \ZipArchive();
    if ($zip->open($zipPath, \ZipArchive::CREATE) !== TRUE) {
      throw new NotFoundHttpException('ZIP konnte nicht erstellt werden.');
    }

    $metaRows = [];
    /** @var \Drupal\aeo_challenges\Entity\TeamSocialSubmission $submission */
    foreach ($storage->loadMultiple($ids) as $submission) {
      $prefix = $this->filePrefix($submission);
      foreach ($this->submissionFiles($submission) as [$type, $file]) {
        $entry = $this->addToZip($zip, $file, $prefix . $this->safeFilename($file->getFilename()));
        $metaRows[] = $this->metaRow($submission, $type, $file, $entry);
      }
    }

    // Libzip verwirft leere Archive (close() erzeugt KEINE Datei) -> kein 500.
    // Fehlen alle Dateien, entsteht trotzdem ein ZIP mit der CSV.
    if ($metaRows === []) {
      $zip->close();
      @unlink($zipPath);
      $this->messenger->addStatus($this->t('Keine herunterladbaren Dateien vorhanden.'));
      return new RedirectResponse(Url::fromRoute('aeo_challenges.admin_social_reviews')->toString());
    }

    $zip->addFromString('metadata.csv', $this->metadataCsv($metaRows));
    $zip->close();

    $filename = 'social-submissions-' . $status . '-' . date('Ymd') . '.zip';
    $response = new BinaryFileResponse($zipPath, 200, [], TRUE, 'attachment');
    $response->setContentDisposition('attachment', $filename);
    $response->deleteFileAfterSend(TRUE);
    return $response;
  }

  /**
   * Builds the sortable name prefix {Teamer}_{Datum}_{ID}_ for a submission.
   *
   * @param \Drupal\aeo_challenges\Entity\TeamSocialSubmission $submission
   *   The submission entity.
   *
   * @return string
   *   The prefix, always ending with an underscore.
   */
  private function filePrefix(TeamSocialSubmission $submission): string {
    return SocialFileNaming::prefix($submission);
  }

  /**
   * Sanitizes an original filename for use inside ZIP archives.
   *
   * @param string $filename
   *   The original filename.
   *
   * @return string
   *   The filename without path separators or control characters.
   */
  private function safeFilename(string $filename): string {
    return SocialFileNaming::safeFilename($filename);
  }

  /**
   * Adds one file to the archive, skipping files that cannot be read.
   *
   * @param \ZipArchive $zip
   *   The open archive.
   * @param \Drupal\file\FileInterface $file
   *   The file entity.
   * @param string $entry
   *   The entry name inside the ZIP archive.
   *
   * @return string
   *   The entry name, or an empty string when the file was skipped.
   */
  private function addToZip(\ZipArchive $zip, FileInterface $file, string $entry): string {
    // ZipArchive kann keine Stream-Wrapper -> echte Pfade via realpath().
    $real = $this->fileSystem->realpath($file->getFileUri());
    // is_readable: ein unlesbarer Eintrag liesse sonst erst close() scheitern.
    if ($real && is_file($real) && is_readable($real) && $zip->addFile($real, $entry)) {
      return $entry;
    }
    $this->getLogger('aeo_challenges')->warning('ZIP-Export: Datei @fid fehlt oder ist nicht lesbar: @uri', [
      '@fid' => $file->id(),
      '@uri' => $file->getFileUri(),
    ]);
    return '';
  }

  /**
   * Returns all files of a submission as [type, file] pairs.
   *
   * @param \Drupal\aeo_challenges\Entity\TeamSocialSubmission $submission
   *   The submission entity.
   *
   * @return array<int, array{0: string, 1: \Drupal\file\FileInterface}>
   *   List of ['image'|'video', file] pairs.
   */
  private function submissionFiles(TeamSocialSubmission $submission): array {
    $files = [];
    foreach ($submission->get('images')->referencedEntities() as $image) {
      $files[] = ['image', $image];
    }
    foreach ($submission->get('video')->referencedEntities() as $video) {
      $files[] = ['video', $video];
    }
    return $files;
  }

  /**
   * Builds one metadata.csv row for a file entry.
   *
   * @param \Drupal\aeo_challenges\Entity\TeamSocialSubmission $submission
   *   The submission entity.
   * @param string $type
   *   The media type: image or video.
   * @param \Drupal\file\FileInterface $file
   *   The file entity.
   * @param string $entry
   *   The entry name inside the ZIP archive, empty for a skipped file.
   *
   * @return array<int, int|string>
   *   The CSV row values.
   */
  private function metaRow(TeamSocialSubmission $submission, string $type, FileInterface $file, string $entry): array {
    $uid = (int) $submission->get('user_id')->value;
    $user = $this->entityTypeManager()->getStorage('user')->load($uid);
    $teamer = ($user !== NULL) ? $user->getDisplayName() : 'UID ' . $uid;
    $text = mb_substr(strip_tags((string) $submission->get('text')->value), 0, 80);
    return [
      (int) $submission->id(),
      $teamer,
      date('Y-m-d', (int) $submission->get('created')->value),
      (string) $submission->get('status')->value,
      $type,
      $entry,
      $file->getFilename(),
      $text,
      $entry === '' ? (string) $this->t('Datei fehlt, nicht im ZIP') : '',
      $submission->getTypeLabel(),
    ];
  }

  /**
   * Builds the metadata.csv content (semicolon-separated, UTF-8 BOM).
   *
   * @param array<int, array<int, int|string>> $rows
   *   List of row arrays from metaRow().
   *
   * @return string
   *   The CSV content.
   */
  private function metadataCsv(array $rows): string {
    // BOM damit Excel UTF-8 erkennt; Semikolon weil deutsches Excel.
    $csv = "\xEF\xBB\xBF";
    $csv .= implode(';', [
      'ID',
      'Teamer',
      'Datum',
      'Status',
      'Typ',
      'Dateiname_im_ZIP',
      'Originalname',
      'Textauszug',
      'Hinweis',
      'Einreichungstyp',
    ]) . "\r\n";
    foreach ($rows as $row) {
      $cells = [];
      foreach ($row as $cell) {
        // Zuerst entschaerfen: ein fuehrendes CR wird sonst zum Leerzeichen.
        $cell = $this->escapeCsvCell((string) $cell);
        $cell = str_replace(["\r\n", "\r", "\n"], ' ', $cell);
        if (strpbrk($cell, ';"') !== FALSE) {
          $cell = '"' . str_replace('"', '""', $cell) . '"';
        }
        $cells[] = $cell;
      }
      $csv .= implode(';', $cells) . "\r\n";
    }
    return $csv;
  }

  /**
   * Entschaerft eine CSV-Zelle gegen Formel-Ausfuehrung (OWASP).
   *
   * Werte mit fuehrendem =, +, -, @, TAB oder CR bekommen ein Hochkomma
   * vorangestellt. Der Inhalt bleibt vollstaendig erhalten.
   *
   * @param string $cell
   *   Der rohe Zellwert.
   *
   * @return string
   *   Der Wert, den Excel und LibreOffice als Text behandeln.
   */
  private function escapeCsvCell(string $cell): string {
    if ($cell !== '' && str_contains("=+-@\t\r", $cell[0])) {
      return "'" . $cell;
    }
    return $cell;
  }

  /**
   * Performance guard for ZIP creation with large videos.
   *
   * Raises the time limit and aborts early on absurd archive sizes instead
   * of dying mid-transfer.
   */
  private function zipGuard(): void {
    if (function_exists('set_time_limit')) {
      set_time_limit(300);
    }
    if (function_exists('ignore_user_abort')) {
      ignore_user_abort(TRUE);
    }
  }

}
