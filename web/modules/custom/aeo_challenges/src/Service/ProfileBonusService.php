<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Service;

use Drupal\aeo_challenges\Entity\TeamChallenge;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\node\NodeInterface;
use Drupal\user\UserInterface;
use Psr\Log\LoggerInterface;

/**
 * Einmaliger Bonus fuer ein vollstaendiges Autoren-Profil.
 *
 * Gebucht wird mit ref_type 'profile' und ref_id = uid. Ein zweites oder neu
 * angelegtes Profil bringt deshalb nichts, und ein Loeschen des Profils
 * storniert nichts.
 */
final class ProfileBonusService {

  /**
   * Mindestlaenge der Biografie ohne HTML.
   */
  public const BIO_MIN_LENGTH = 100;

  /**
   * Die Social-Link-Felder, mindestens eines muss gefuellt sein.
   */
  private const SOCIAL_FIELDS = [
    'field_autor_social_facebook',
    'field_autor_social_instagram',
    'field_autor_social_linkedin',
    'field_autor_social_tiktok',
    'field_autor_social_twitter',
    'field_autor_social_youtube',
  ];

  /**
   * Constructs a ProfileBonusService.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly Connection $database,
    private readonly CreditServiceInterface $creditService,
    private readonly TimeInterface $time,
    private readonly LoggerInterface $logger,
    private readonly NotificationServiceInterface $notificationService,
  ) {}

  /**
   * Ob die Challenge ausdruecklich den Profil-Bonus vergibt.
   *
   * Ein leeres content_types (alle Typen) zaehlt nicht.
   */
  public static function isProfileChallenge(TeamChallenge $challenge): bool {
    $types = TeamChallenge::parseContentTypes((string) $challenge->get('content_types')->value);
    return in_array('profile', $types, TRUE);
  }

  /**
   * Die noch fehlenden Angaben eines Profils.
   *
   * @return array<string, string>
   *   Bezeichnungen, nach Kriterium. Leer = vollstaendig.
   */
  public function missingFields(NodeInterface $node): array {
    $missing = [];

    $bio = $node->hasField('field_autor_bio') ? (string) $node->get('field_autor_bio')->value : '';
    $bio = html_entity_decode(strip_tags($bio), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $bio = trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $bio));
    if (mb_strlen($bio) < self::BIO_MIN_LENGTH) {
      $missing['bio'] = 'Biografie (mindestens ' . self::BIO_MIN_LENGTH . ' Zeichen)';
    }

    $has_image = $node->hasField('field_autor_image')
      && !$node->get('field_autor_image')->isEmpty()
      && $this->entityTypeManager->getStorage('file')->load((int) $node->get('field_autor_image')->target_id) !== NULL;
    if (!$has_image) {
      $missing['image'] = 'Profilbild';
    }

    $has_social = FALSE;
    foreach (self::SOCIAL_FIELDS as $field_name) {
      $has_social = $has_social || ($node->hasField($field_name) && !$node->get($field_name)->isEmpty());
    }
    if (!$has_social) {
      $missing['social'] = 'mindestens ein Social-Kanal';
    }

    if (!$node->hasField('field_autor_sortiment') || $node->get('field_autor_sortiment')->isEmpty()) {
      $missing['sortiment'] = 'Sortiments-Schwerpunkte';
    }

    return $missing;
  }

  /**
   * Ob das Konto den Profil-Bonus schon erhalten hat.
   *
   * @phpstan-impure
   */
  public function hasBonus(int $uid): bool {
    return $this->entityTypeManager->getStorage('team_contribution')->getQuery()
      ->accessCheck(FALSE)
      ->condition('ref_type', 'profile')
      ->condition('ref_id', $uid)
      ->range(0, 1)
      ->execute() !== [];
  }

  /**
   * Bucht den Bonus an den Eigentuemer, wenn alle Bedingungen erfuellt sind.
   *
   * @return bool
   *   TRUE, wenn in diesem Aufruf gebucht wurde.
   */
  public function grantIfComplete(NodeInterface $node): bool {
    if ($node->bundle() !== 'autor') {
      return FALSE;
    }
    $uid = (int) $node->getOwnerId();
    // Nur Teamer: kein uid 0, kein Admin, kein Konto ohne Rolle.
    $owner = $uid > 1 ? $this->entityTypeManager->getStorage('user')->load($uid) : NULL;
    if (!$owner instanceof UserInterface || !$owner->hasRole('content_editor') || $owner->hasRole('administrator')) {
      return FALSE;
    }
    if ($this->missingFields($node) !== [] || $this->hasBonus($uid)) {
      return FALSE;
    }
    $challenge = $this->selectedProfileChallenge($node) ?? $this->findRunningChallenge();
    $credits = $challenge === NULL ? 0 : (int) $challenge->get('credits_per_unit')->value;
    if ($challenge === NULL || $credits <= 0) {
      return FALSE;
    }

    // Weder Freeze noch total_credits: Die Challenge bleibt unveraendert.
    $storage = $this->entityTypeManager->getStorage('team_contribution');
    $transaction = $this->database->startTransaction('aeo_challenges_profile_bonus');
    try {
      $storage->create([
        'ref_type' => 'profile',
        'ref_id' => $uid,
        'user_id' => $uid,
        'challenge_id' => (int) $challenge->id(),
        'credits_awarded' => $credits,
        'created' => $this->time->getRequestTime(),
      ])->save();
      $this->creditService->addCredits($uid, (int) $challenge->id(), $credits, 'Profil-Bonus');
    }
    catch (\Throwable $e) {
      $transaction->rollBack();
      $storage->resetCache();
      // Ein paralleler Speichervorgang war schneller (Unique-Key).
      if (!$this->hasBonus($uid)) {
        $this->logger->error('Profil-Bonus für User @uid fehlgeschlagen: @message', [
          '@uid' => $uid,
          '@message' => $e->getMessage(),
        ]);
      }
      return FALSE;
    }
    unset($transaction);

    $this->notifyAfterCommit($uid, $credits);
    return TRUE;
  }

  /**
   * Die im Profil gewaehlte Challenge, falls gueltig.
   *
   * NULL ohne Auswahl oder bei ungueltiger Auswahl.
   */
  private function selectedProfileChallenge(NodeInterface $node): ?TeamChallenge {
    if (!$node->hasField('team_challenge_id') || $node->get('team_challenge_id')->isEmpty()) {
      return NULL;
    }
    $challenge = $this->entityTypeManager->getStorage('team_challenge')
      ->load((int) $node->get('team_challenge_id')->target_id);
    return $challenge instanceof TeamChallenge
      && self::isProfileChallenge($challenge)
      && $challenge->isRunning($this->time->getRequestTime())
      ? $challenge : NULL;
  }

  /**
   * Die laufende Profil-Challenge mit der niedrigsten ID.
   */
  private function findRunningChallenge(): ?TeamChallenge {
    $storage = $this->entityTypeManager->getStorage('team_challenge');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('status', 'active')
      ->sort('id')
      ->execute();
    foreach ($storage->loadMultiple($ids) as $challenge) {
      if ($challenge instanceof TeamChallenge
        && self::isProfileChallenge($challenge)
        && $challenge->isRunning($this->time->getRequestTime())) {
        return $challenge;
      }
    }
    return NULL;
  }

  /**
   * Sendet die Mail erst nach dem Commit der aeussersten Transaktion.
   *
   * Node-Hooks laufen in der Save-Transaktion von Core. Bei deren Rollback
   * darf keine Mail rausgehen.
   */
  private function notifyAfterCommit(int $uid, int $credits): void {
    $notifications = $this->notificationService;
    $logger = $this->logger;
    $send = static function (bool $success) use ($notifications, $logger, $uid, $credits): void {
      if (!$success) {
        return;
      }
      try {
        $notifications->notifyUser($uid, 'profile_bonus', ['credits' => $credits]);
      }
      catch (\Throwable $e) {
        $logger->error('profile_bonus-Mail für User @uid fehlgeschlagen: @message', [
          '@uid' => $uid,
          '@message' => $e->getMessage(),
        ]);
      }
    };
    if ($this->database->inTransaction()) {
      $this->database->transactionManager()->addPostTransactionCallback($send);
    }
    else {
      $send(TRUE);
    }
  }

}
