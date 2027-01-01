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

    // Autoren-Profile bringen nur den Profil-Bonus (ProfileBonusService).
    if (!$node->isPublished() || $node->bundle() === 'autor') {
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
    // Einreichzeit: submitted_at, sonst (Alt-Beitraege) created.
    $submitted_ts = $node->hasField('submitted_at') ? (int) $node->get('submitted_at')->value : 0;
    $submitted_ts = $submitted_ts > 0 ? $submitted_ts : (int) $node->getCreatedTime();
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

    // Fenster-Check: Einreichung im Zeitraum, Freigabe innerhalb der Nachfrist.
    if (!$challenge->isCreditEligible($submitted_ts, $this->time->getRequestTime())) {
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
    return $this->revoke(
      'social',
      $submission_id,
      $user_id,
      'Storno Social-Einreichung #' . $submission_id . ' (gelöscht)',
    );
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   Array with 'status' and 'credits'.
   */
  public function revokeForDeletedNode(int $node_id, int $user_id): array {
    return $this->revoke(
      'node',
      $node_id,
      $user_id,
      'Storno Beitrag #' . $node_id . ' (gelöscht)',
      // Die beiden Quelltexte aus grantForPublishedNode().
      ['Beitrag #' . $node_id, 'Standardvergütung (ohne Challenge) — Beitrag #' . $node_id],
    );
  }

  /**
   * Deletes a contribution and adds the negative mirror booking.
   *
   * @param string $ref_type
   *   The contribution reference type.
   * @param int $ref_id
   *   The referenced ID.
   * @param int $user_id
   *   Fallback user ID if the contribution has none.
   * @param string $description
   *   The ledger text of the mirror booking.
   * @param string[] $sources
   *   Ledger texts of the original booking. Already expired parts of it are
   *   not debited a second time.
   *
   * @return array<string, mixed>
   *   Array with 'status' and 'credits'.
   */
  private function revoke(string $ref_type, int $ref_id, int $user_id, string $description, array $sources = []): array {
    $result = ['status' => 'nothing_to_reverse', 'credits' => 0];

    $contribution_storage = $this->entityTypeManager->getStorage('team_contribution');
    $ids = $contribution_storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('ref_type', $ref_type)
      ->condition('ref_id', $ref_id)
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

    $waived = 0;
    $transaction = $this->database->startTransaction('aeo_challenges_revoke');
    try {
      $contribution->delete();
      if ($sources !== [] && $credits > 0) {
        $credits = max(0, $credits - $this->expiredAmount($booked_user, $sources));
      }
      // Nur bis 0 (Folge-Entscheidung R21): Beim Loeschen von Content wird
      // hoechstens das aktuelle Guthaben storniert. Der Rest (bereits
      // ausgegeben) verfaellt bzw. wird nicht nachgefordert.
      // Gilt fuer ALLE Quellen (Beitraege wie Social-Einreichungen).
      if ($credits > 0) {
        // Gleicher Row-Lock wie bei der Einloesung (nur MySQL).
        if ($this->database->driver() === 'mysql') {
          $this->database->query('SELECT name FROM {users_field_data} WHERE uid = :uid FOR UPDATE', [':uid' => $booked_user])->fetchField();
        }
        $due = $credits;
        $credits = min($due, max(0, $this->creditService->getBalance($booked_user)));
        $waived = $due - $credits;
      }
      if ($credits > 0) {
        // Spiegelbuchung (negativ). expireCredits ueberspringt Betraege <= 0
        // (CreditService.php:223) – ein Storno verfaellt nie ein zweites Mal.
        $this->creditService->addCredits(
          $booked_user,
          $challenge_id,
          -$credits,
          $description
        );
      }
    }
    catch (\Throwable $e) {
      $transaction->rollBack();
      $contribution_storage->resetCache();
      $this->logger->error('@booking fehlgeschlagen: @message', [
        '@booking' => $description,
        '@message' => $e->getMessage(),
      ]);
      $result['status'] = 'reversal_failed';
      return $result;
    }

    $this->logger->notice('@booking: @credits Credits storniert (User @uid).', [
      '@booking' => $description,
      '@credits' => $credits,
      '@uid' => $booked_user,
    ]);
    if ($waived > 0) {
      $this->logger->notice('@booking: @waived Credits nicht storniert, Saldo endet bei 0 (User @uid).', [
        '@booking' => $description,
        '@waived' => $waived,
        '@uid' => $booked_user,
      ]);
    }
    $result['status'] = 'reversed';
    $result['credits'] = $credits;
    return $result;
  }

  /**
   * Sums up what has already expired of the given bookings.
   *
   * @param int $user_id
   *   The user ID.
   * @param string[] $sources
   *   Ledger texts of the bookings.
   */
  private function expiredAmount(int $user_id, array $sources): int {
    $query = $this->database->select('team_credit', 'c');
    $query->join('team_credit', 'd', "d.reverses_id = c.id AND d.source = 'expiry_debit'");
    $query->condition('c.user_id', $user_id);
    $query->condition('c.source', $sources, 'IN');
    $query->addExpression('COALESCE(SUM(d.amount), 0)', 'expired');

    return -(int) $query->execute()->fetchField();
  }

}
