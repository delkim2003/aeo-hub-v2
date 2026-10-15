<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Controller;

use Drupal\aeo_challenges\Entity\TeamSocialSubmission;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\Core\Url;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use ZipArchive;

/**
 * Controller for downloading files and ZIP archives from social submissions.
 */
final class SocialDownloadController extends ControllerBase implements ContainerInjectionInterface {

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self();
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
    $submissionId = (int) $team_social_submission->id();
    $fileSystem = \Drupal::service('file_system');
    $zipPath = $fileSystem->getTempDirectory() . '/social-zip-' . $submissionId . '-' . uniqid() . '.zip';
    $zip = new ZipArchive();
    $zip->open($zipPath, ZipArchive::CREATE);

    $submissionDir = 'submission-' . $submissionId;

    // ZipArchive kann keine Stream-Wrapper -> echte Pfade via realpath().
    foreach ($team_social_submission->get('images')->referencedEntities() as $image) {
      $real = $fileSystem->realpath($image->getFileUri());
      if (!$real || !$zip->addFile($real, $submissionDir . '/' . $image->getFilename())) {
        $zip->close();
        unlink($zipPath);
        throw new NotFoundHttpException();
      }
    }
    foreach ($team_social_submission->get('video')->referencedEntities() as $video) {
      $real = $fileSystem->realpath($video->getFileUri());
      if (!$real || !$zip->addFile($real, $submissionDir . '/' . $video->getFilename())) {
        $zip->close();
        unlink($zipPath);
        throw new NotFoundHttpException();
      }
    }

    // Libzip verwirft leere Archive (close() erzeugt KEINE Datei) -> kein 500.
    if ($zip->numFiles === 0) {
      $zip->close();
      @unlink($zipPath);
      \Drupal::messenger()->addStatus($this->t('Diese Einreichung enthält keine Dateien.'));
      return new RedirectResponse(Url::fromRoute('aeo_challenges.admin_social_reviews')->toString());
    }

    $zip->close();

    $response = new BinaryFileResponse($zipPath, 200, [], TRUE, 'attachment');
    $response->setContentDisposition('attachment', 'social-submission-' . $submissionId . '.zip');
    $response->deleteFileAfterSend(TRUE);
    return $response;
  }

  /**
   * Downloads all pending submissions as a single ZIP archive.
   *
   * @return \Symfony\Component\HttpFoundation\Response
   *   The ZIP file as a download response, or a redirect when no files exist.
   */
  public function zipAll(): Response {
    $storage = $this->entityTypeManager()->getStorage('team_social_submission');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('status', 'pending')
      ->execute();

    $fileSystem = \Drupal::service('file_system');
    $zipPath = $fileSystem->getTempDirectory() . '/social-zip-all-' . uniqid() . '.zip';
    $zip = new ZipArchive();
    $zip->open($zipPath, ZipArchive::CREATE);

    /** @var \Drupal\aeo_challenges\Entity\TeamSocialSubmission $submission */
    foreach ($storage->loadMultiple($ids) as $submission) {
      $submissionDir = 'submission-' . $submission->id();
      foreach ($submission->get('images')->referencedEntities() as $image) {
        $real = $fileSystem->realpath($image->getFileUri());
        if (!$real || !$zip->addFile($real, $submissionDir . '/' . $image->getFilename())) {
          $zip->close();
          unlink($zipPath);
          throw new NotFoundHttpException();
        }
      }
      foreach ($submission->get('video')->referencedEntities() as $video) {
        $real = $fileSystem->realpath($video->getFileUri());
        if (!$real || !$zip->addFile($real, $submissionDir . '/' . $video->getFilename())) {
          $zip->close();
          unlink($zipPath);
          throw new NotFoundHttpException();
        }
      }
    }

    // Libzip verwirft leere Archive (close() erzeugt KEINE Datei) -> kein 500.
    if ($zip->numFiles === 0) {
      $zip->close();
      @unlink($zipPath);
      \Drupal::messenger()->addStatus($this->t('Keine herunterladbaren Dateien vorhanden.'));
      return new RedirectResponse(Url::fromRoute('aeo_challenges.admin_social_reviews')->toString());
    }

    $zip->close();

    $filename = 'social-submissions-' . date('Ymd') . '.zip';
    $response = new BinaryFileResponse($zipPath, 200, [], TRUE, 'attachment');
    $response->setContentDisposition('attachment', $filename);
    $response->deleteFileAfterSend(TRUE);
    return $response;
  }

}