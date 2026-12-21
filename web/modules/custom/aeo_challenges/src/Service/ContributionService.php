<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\aeo_challenges\Entity\TeamChallenge;
use Drupal\aeo_challenges\Entity\TeamContribution;
use Drupal\node\NodeInterface;
use Psr\Log\LoggerInterface;

/**
 * Service for managing challenge contributions (Typ A: Content-Beitrag).
 */
final class ContributionService implements ContributionServiceInterface {

  /**
   * The logger channel for this module.
   *
   * @var \Psr\Log\LoggerInterface
   */
  private readonly LoggerInterface $logger;

  /**
   * Constructs a ContributionService.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly Connection $database,
    private readonly CreditServiceInterface $creditService,
    private readonly TimeInterface $time,
    LoggerInterface $logger,
    private readonly ?NotificationServiceInterface $notificationService = NULL,
  ) {
    $this->logger = $logger;
  }

  /**
   * {@inheritdoc}
   */
  public function grantForPublishedNode(NodeInterface $node): array {
    $result = ['status' => 'skipped', 'contribution_id' => NULL, 'credits' => 0];

    if (!$node->isPublished()) {
      return $result;
    }

    if ($node->get('team_challenge_id')->isEmpty()) {
      // PATCH-2026-10-19-003: challenge-frei → Standardvergütung laut
      // Regelblatt, ohne Challenge-Bonus. Challenge-Entity unangetastet.
      return $this->grantStandardCompensation($node);
    }

    /** @var \Drupal\Core\Field\FieldItemListInterface $challenge_items */
    $challenge_items = $node->get('team_challenge_id');
    /** @var \Drupal\Core\Field\Plugin\Field\FieldType\EntityReferenceItem $challenge_item */
    $challenge_item = $challenge_items->first();
    $challenge_id = (int) $challenge_item->get('target_id')->getValue();

    $challenge_storage = $this->entityTypeManager->getStorage('team_challenge');
    $challenge = $challenge_storage->load($challenge_id);
    if (!$challenge instanceof TeamChallenge) {
      $this->logger->warning('Challenge @cid für Beitrag @nid nicht mehr vorhanden – keine Gutschrift.', [
        '@cid' => $challenge_id,
        '@nid' => $node->id(),
      ]);
      return $result;
    }
    // Challenge-Filter (P2): 'active' bucht immer; 'frozen' bucht nur noch
    // Beitraege, die VOR dem Freeze eingereicht wurden (Uebertreffen-Regel,
    // Plan TEAM_REWARDS §4 – Ziel darf uebertroffen werden, kein Zurueckweisen).
    // Alle anderen Status (draft/completed/archived) buchen nie.
    $challenge_status = (string) $challenge->get('status')->value;
    $frozen_at = (int) ($challenge->get('frozen_at')->value ?? 0);
    $submitted_ts = (int) $node->getCreatedTime();
    $late_after_freeze = FALSE;
    if ($challenge_status === 'frozen') {
      // Strict: gebucht wird nur, wenn VOR dem Freeze eingereicht wurde
      // (submitted < frozen_at). Die Freeze-Sekunde selbst zaehlt nicht mehr
      // mit (Plan §4 „vor Freeze eingereicht" — E2E-Fund P2: Gleichstand
      // buchte sonst als Uebertreffen durch).
      if ($frozen_at <= 0 || $submitted_ts >= $frozen_at) {
        $this->logger->warning('Challenge @cid ist eingefroren – Beitrag @nid wurde erst nach dem Freeze eingereicht, keine Gutschrift.', [
          '@cid' => $challenge_id,
          '@nid' => $node->id(),
        ]);
        $result['status'] = 'submitted_after_freeze';
        return $result;
      }
      $late_after_freeze = TRUE;
    }
    elseif ($challenge_status !== 'active') {
      $this->logger->warning('Challenge @cid ist nicht aktiv (Status @status) – Beitrag @nid wird nicht gutgeschrieben.', [
        '@cid' => $challenge_id,
        '@status' => $challenge_status,
        '@nid' => $node->id(),
      ]);
      return $result;
    }

    $contribution_storage = $this->entityTypeManager->getStorage('team_contribution');
    $existing_ids = $contribution_storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('ref_type', 'node')
      ->condition('ref_id', $node->id())
      ->range(0, 1)
      ->execute();
    if (!empty($existing_ids)) {
      $result['status'] = 'exists';
      $result['contribution_id'] = (int) reset($existing_ids);
      return $result;
    }

    if (!$challenge->get('content_types')->isEmpty()) {
      $allowed = explode(',', (string) $challenge->get('content_types')->value);
      $bundle = (string) $node->bundle();
      $matched = FALSE;
      foreach ($allowed as $ct) {
        if (mb_strtolower(trim($ct)) === mb_strtolower($bundle)) {
          $matched = TRUE;
          break;
        }
      }
      if (!$matched) {
        $this->logger->warning('Challenge @cid: Content-Typ @bundle ist nicht in content_types (@ct) – Beitrag @nid wird nicht gutgeschrieben.', [
          '@cid' => $challenge_id,
          '@bundle' => $bundle,
          '@ct' => $challenge->get('content_types')->value,
          '@nid' => $node->id(),
        ]);
        $result['status'] = 'skipped_type';
        return $result;
      }
    }

    // Fenster-Check: Gutschrift nur innerhalb [start_date, end_date].
    // Feldwerte sind Datums-Strings (Y-m-d\TH:i:s) -> strtotime(), nie (int)-Cast.
    $now = $this->time->getRequestTime();
    $start_raw = $challenge->get('start_date')->value;
    $end_raw = $challenge->get('end_date')->value;
    $start_ts = $start_raw ? (is_numeric((string) $start_raw) ? (int) $start_raw : strtotime((string) $start_raw)) : FALSE;
    $end_ts = $end_raw ? (is_numeric((string) $end_raw) ? (int) $end_raw : strtotime((string) $end_raw)) : FALSE;
    if (($start_ts !== FALSE && $now < $start_ts) || ($end_ts !== FALSE && $now > $end_ts)) {
      $this->logger->warning('Challenge @cid: Beitrag @nid liegt ausserhalb des Zeitfensters – keine Gutschrift.', [
        '@cid' => $challenge_id,
        '@nid' => $node->id(),
      ]);
      $result['status'] = 'skipped_window';
      return $result;
    }

    $credits = (int) $challenge->get('credits_per_unit')->value;
    $author_id = (int) $node->getOwnerId();
    if ($author_id <= 0) {
      // Fund B1 (Audit 20.12.2026): Migration-Nodes ohne Autor (uid 0) duerfen
      // nie gutgeschrieben werden – die Alt-Buchungen landeten saemtlich auf
      // user_id = 0. Ohne Teamer-Autor gibt es keine Buchung, nur eine Warnung.
      $this->logger->warning('Beitrag @nid hat keinen Teamer-Autor (uid @uid) – keine Gutschrift (Fund B1).', [
        '@nid' => $node->id(),
        '@uid' => $author_id,
      ]);
      $result['status'] = 'no_teamer_owner';
      return $result;
    }

    $transaction = $this->database->startTransaction('aeo_challenges_contribution');
    try {
      $contribution = $contribution_storage->create([
        'ref_type' => 'node',
        'ref_id' => $node->id(),
        'user_id' => $author_id,
        'challenge_id' => $challenge_id,
        'credits_awarded' => $credits,
        'created' => $this->time->getRequestTime(),
      ]);
      $contribution->save();

      $this->creditService->addCredits($author_id, $challenge_id, $credits, 'Beitrag #' . $node->id());

      if ($challenge->get('total_credits')->value === NULL) {
        $challenge->set('total_credits', (int) $challenge->get('target_units')->value * (int) $challenge->get('credits_per_unit')->value);
      }
      // total_credits bleibt reine Budget-Anzeige (Resttopf), nie negativ —
      // Uebertreffen zeigt die Anzeige „Ziel erreicht (+N)" in Einheiten (P2).
      $remaining = max(0, (int) $challenge->get('total_credits')->value - $credits);
      $challenge->set('total_credits', $remaining);
      $frozen = FALSE;
      if ($challenge_status === 'active') {
        $count_query = $contribution_storage->getQuery()
          ->accessCheck(FALSE)
          ->condition('challenge_id', $challenge_id);
        $unit_count = (int) $count_query->count()->execute();
        $target_units_value = (int) $challenge->get('target_units')->value;
        $target = $target_units_value > 0 ? $target_units_value : (int) $challenge->get('target')->value;
        if ($target > 0 && $unit_count >= $target) {
          $challenge->set('status', 'frozen');
          $challenge->set('frozen_at', $this->time->getRequestTime());
          $frozen = TRUE;
        }
      }
      $challenge->save();
    }
    catch (\Throwable $e) {
      $transaction->rollBack();
      $challenge_storage->resetCache([$challenge_id]);
      $contribution_storage->resetCache();

      $existing_ids = $contribution_storage->getQuery()
        ->accessCheck(FALSE)
        ->condition('ref_type', 'node')
        ->condition('ref_id', $node->id())
        ->range(0, 1)
        ->execute();
      if (!empty($existing_ids)) {
        $result['status'] = 'exists';
        $result['contribution_id'] = (int) reset($existing_ids);
        return $result;
      }

      $this->logger->error('Gutschrift für Beitrag @nid (Challenge @cid) fehlgeschlagen: @message', [
        '@nid' => $node->id(),
        '@cid' => $challenge_id,
        '@message' => $e->getMessage(),
      ]);
      if ($this->notificationService !== NULL) {
        $this->notificationService->notifyCreditGrantFailed((int) $node->id(), $challenge_id, $e->getMessage());
      }
      $result['status'] = 'credit_failed';
      return $result;
    }

    if ($frozen) {
      $this->logger->warning('Challenge frozen: Challenge @cid durch Beitrag @nid auf den Zählerstand 0 gesetzt.', [
        '@cid' => $challenge_id,
        '@nid' => $node->id(),
      ]);
      if ($this->notificationService !== NULL) {
        try {
          $this->notificationService->notifyAdmin('challenge_frozen', [
            'challenge_id' => $challenge_id,
            'title' => (string) $challenge->label(),
            'trigger' => 'Beitrag #' . $node->id(),
          ]);
        }
        catch (\Throwable $e) {
          $this->logger->error('Freeze-Mail für Challenge @cid fehlgeschlagen: @message', [
            '@cid' => $challenge_id,
            '@message' => $e->getMessage(),
          ]);
        }
      }
    }

    // Mail nach Commit (Plan §6A: contribution_published) — nie in der
    // Transaktion, damit bei Rollback keine Mail rausgeht.
    $this->notifyContributionPublished($author_id, $node, $credits, 'Beitrag #' . $node->id());

    return [
      'status' => $late_after_freeze ? 'granted_overshoot' : 'granted',
      'contribution_id' => (int) $contribution->id(),
      'credits' => $credits,
    ];
  }

  /**
   * Awards the standard compensation for a published node without challenge.
   *
   * Only the bundle 'blog' is compensated (Standardvergütung laut Regelblatt);
   * all other bundles are skipped. No challenge is touched, so nothing counts
   * towards Ziel/total_credits/Freeze. Idempotent per node like the challenge
   * path (ref_type 'node' + ref_id).
   */
  private function grantStandardCompensation(NodeInterface $node): array {
    $result = ['status' => 'skipped', 'contribution_id' => NULL, 'credits' => 0];

    if ($node->bundle() !== 'blog') {
      return $result;
    }

    $credits = StandardCompensation::forType('blog');
    $contribution_storage = $this->entityTypeManager->getStorage('team_contribution');
    $existing_ids = $contribution_storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('ref_type', 'node')
      ->condition('ref_id', $node->id())
      ->range(0, 1)
      ->execute();
    if (!empty($existing_ids)) {
      $result['status'] = 'exists';
      $result['contribution_id'] = (int) reset($existing_ids);
      return $result;
    }

    $author_id = (int) $node->getOwnerId();
    if ($author_id <= 0) {
      // Fund B1 (Audit 20.12.2026): siehe Challenge-Pfad – ohne Teamer-Autor
      // (uid 0) keine Buchung. Genau hier landeten die 36 Alt-Buchungen
      // („Standardvergütung — Beitrag #288–#327") auf user_id = 0.
      $this->logger->warning('Beitrag @nid hat keinen Teamer-Autor (uid @uid) – keine Standardvergütung (Fund B1).', [
        '@nid' => $node->id(),
        '@uid' => $author_id,
      ]);
      $result['status'] = 'no_teamer_owner';
      return $result;
    }
    $transaction = $this->database->startTransaction('aeo_challenges_contribution');
    try {
      $contribution = $contribution_storage->create([
        'ref_type' => 'node',
        'ref_id' => $node->id(),
        'user_id' => $author_id,
        'challenge_id' => 0,
        'credits_awarded' => $credits,
        'created' => $this->time->getRequestTime(),
      ]);
      $contribution->save();

      $this->creditService->addCredits($author_id, 0, $credits, 'Standardvergütung (ohne Challenge) — Beitrag #' . $node->id());
    }
    catch (\Throwable $e) {
      $transaction->rollBack();
      $contribution_storage->resetCache();

      $existing_ids = $contribution_storage->getQuery()
        ->accessCheck(FALSE)
        ->condition('ref_type', 'node')
        ->condition('ref_id', $node->id())
        ->range(0, 1)
        ->execute();
      if (!empty($existing_ids)) {
        $result['status'] = 'exists';
        $result['contribution_id'] = (int) reset($existing_ids);
        return $result;
      }

      $this->logger->error('Standardvergütung für Beitrag @nid fehlgeschlagen: @message', [
        '@nid' => $node->id(),
        '@message' => $e->getMessage(),
      ]);
      if ($this->notificationService !== NULL) {
        $this->notificationService->notifyCreditGrantFailed((int) $node->id(), 0, $e->getMessage());
      }
      $result['status'] = 'credit_failed';
      return $result;
    }

    $this->notifyContributionPublished($author_id, $node, $credits, 'Standardvergütung (ohne Challenge)');

    return ['status' => 'credited_standard', 'contribution_id' => (int) $contribution->id(), 'credits' => $credits];
  }

  /**
   * Sends the contribution_published notification after a successful booking.
   *
   * Mail-Key contribution_published (Plan §5 Mail-Keys): der Teamer erfährt
   * direkt bei der Veröffentlichung von der Gutschrift. Fehler werden nur
   * geloggt — die Buchung ist bereits erfolgt.
   *
   * @param int $authorId
   *   The receiving user ID.
   * @param \Drupal\node\NodeInterface $node
   *   The published node.
   * @param int $credits
   *   The credits awarded.
   * @param string $source
   *   The ledger source label.
   */
  private function notifyContributionPublished(int $authorId, NodeInterface $node, int $credits, string $source): void {
    if ($this->notificationService === NULL) {
      return;
    }
    try {
      $this->notificationService->notifyUser($authorId, 'contribution_published', [
        'title' => (string) $node->label(),
        'credits' => $credits,
        'source' => $source,
        'nid' => $node->id(),
      ]);
    }
    catch (\Throwable $e) {
      $this->logger->error('contribution_published-Mail für Beitrag @nid fehlgeschlagen: @message', [
        '@nid' => $node->id(),
        '@message' => $e->getMessage(),
      ]);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function revokeForDeletedSubmission(int $submission_id, int $user_id): array {
    $result = ['status' => 'nothing_to_reverse', 'credits' => 0];

    $contribution_storage = $this->entityTypeManager->getStorage('team_contribution');
    $ids = $contribution_storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('ref_type', 'social')
      ->condition('ref_id', $submission_id)
      ->range(0, 1)
      ->execute();
    if ($ids === []) {
      return $result;
    }
    $contribution = $contribution_storage->load((int) reset($ids));
    if (!$contribution instanceof TeamContribution) {
      return $result;
    }

    $credits = (int) $contribution->get('credits_awarded')->value;
    $challenge_id = (int) $contribution->get('challenge_id')->value;
    $booked = (int) $contribution->get('user_id')->value;
    $booked_user = $booked > 0 ? $booked : $user_id;

    $transaction = $this->database->startTransaction('aeo_challenges_revoke');
    try {
      $contribution->delete();
      if ($credits > 0) {
        // Spiegelbuchung (negativ). expireCredits ueberspringt Betraege <= 0
        // (CreditService.php:223) – ein Storno verfaellt nie ein zweites Mal.
        $this->creditService->addCredits(
          $booked_user,
          $challenge_id,
          -$credits,
          'Storno Social-Einreichung #' . $submission_id . ' (gelöscht)'
        );
      }
    }
    catch (\Throwable $e) {
      $transaction->rollBack();
      $contribution_storage->resetCache();
      $this->logger->error('Storno für gelöschte Social-Einreichung @sid fehlgeschlagen: @message', [
        '@sid' => $submission_id,
        '@message' => $e->getMessage(),
      ]);
      $result['status'] = 'reversal_failed';
      return $result;
    }

    $this->logger->notice('Social-Einreichung @sid gelöscht: Buchung über @credits Credits storniert (User @uid).', [
      '@sid' => $submission_id,
      '@credits' => $credits,
      '@uid' => $booked_user,
    ]);
    $result['status'] = 'reversed';
    $result['credits'] = $credits;
    return $result;
  }

}
