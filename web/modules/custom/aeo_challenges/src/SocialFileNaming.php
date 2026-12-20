<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges;

use Drupal\aeo_challenges\Entity\TeamSocialSubmission;

/**
 * Shared naming helpers for social submission files (ZIP + Mediathek).
 */
final class SocialFileNaming {

  /**
   * Builds the sortable name prefix {Teamer}_{Datum}_{ID}_ for a submission.
   *
   * @param \Drupal\aeo_challenges\Entity\TeamSocialSubmission $submission
   *   The submission entity.
   * @param string|null $display_name
   *   Optional display name (avoids a user lookup when already known).
   *
   * @return string
   *   The prefix, always ending with an underscore.
   */
  public static function prefix(TeamSocialSubmission $submission, ?string $display_name = NULL): string {
    $uid = (int) $submission->get('user_id')->value;
    if ($display_name === NULL) {
      $user = \Drupal::entityTypeManager()->getStorage('user')->load($uid);
      $display_name = ($user !== NULL) ? $user->getDisplayName() : 'uid' . $uid;
    }
    $name = strtr($display_name, [
      'ä' => 'ae',
      'ö' => 'oe',
      'ü' => 'ue',
      'Ä' => 'Ae',
      'Ö' => 'Oe',
      'Ü' => 'Ue',
      'ß' => 'ss',
    ]);
    $name = (string) preg_replace('/[^A-Za-z0-9-]/', '', $name);
    $name = trim($name, '-');
    if ($name === '') {
      $name = 'Teamer';
    }
    $date = date('Ymd', (int) $submission->get('created')->value);
    return $name . '_' . $date . '_' . sprintf('%04d', (int) $submission->id()) . '_';
  }

  /**
   * Sanitizes an original filename for use inside ZIP archives and folders.
   *
   * @param string $filename
   *   The original filename.
   *
   * @return string
   *   The filename without path separators or control characters.
   */
  public static function safeFilename(string $filename): string {
    $filename = (string) preg_replace('#[/\\\\:*?"<>|]#', '', $filename);
    $filename = (string) preg_replace('/[\x00-\x1F]/', '', $filename);
    $filename = trim($filename);
    return $filename === '' ? 'datei' : $filename;
  }

}
