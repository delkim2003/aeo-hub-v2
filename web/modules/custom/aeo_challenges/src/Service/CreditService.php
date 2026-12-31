<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Service;

use Drupal\aeo_challenges\Exception\CreditRedeemException;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Service for managing team credits.
 *
 * The team_credit rows form an immutable booking journal: rows are never
 * mutated after creation (amount stays untouched); corrections are always
 * new rows (redeem_debit, redeem_refund, expiry_debit).
 */
final class CreditService implements CreditServiceInterface {

  use StringTranslationTrait;

  /**
   * The logger channel for this module.
   *
   * @var \Psr\Log\LoggerInterface
   */
  private readonly LoggerInterface $logger;

  /**
   * Constructs a CreditService.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly Connection $database,
    private readonly TimeInterface $time,
    LoggerChannelFactoryInterface $loggerFactory,
    private readonly NotificationServiceInterface $notificationService,
    private readonly MessengerInterface $messenger,
    private readonly RequestStack $requestStack,
    private readonly LockBackendInterface $lock,
  ) {
    $this->logger = $loggerFactory->get('aeo_challenges');
  }

  /**
   * {@inheritdoc}
   */
  public function addCredits(int $userId, int $challengeId, int $amount, string $description = ''): void {
    try {
      $storage = $this->entityTypeManager->getStorage('team_credit');
      $entity = $storage->create([
        'user_id' => $userId,
        'challenge_id' => $challengeId,
        'amount' => $amount,
        'source' => $description ?: 'challenge:' . $challengeId,
        'expires_at' => $this->time->getRequestTime() + $this->getCreditExpirySeconds(),
      ]);
      $entity->save();
    }
    catch (\Throwable $e) {
      $this->reportBookingFailure('Gutschrift fuer User ' . $userId . ', Challenge ' . $challengeId, $e);
      throw $e;
    }
  }

  /**
   * {@inheritdoc}
   */
  public function getBalance(int $userId): int {
    $query = $this->database->select('team_credit', 'c');
    $query->condition('user_id', $userId);
    $query->addExpression('COALESCE(SUM(amount), 0)', 'balance');
    $result = $query->execute()->fetchField();

    return (int) $result;
  }

  /**
   * {@inheritdoc}
   */
  public function getHistory(int $userId): array {
    $rows = $this->database->select('team_credit', 'c')
      ->fields('c', ['id', 'amount', 'source', 'challenge_id', 'created', 'expires_at', 'redemption_id'])
      ->condition('user_id', $userId)
      ->orderBy('created', 'DESC')
      ->orderBy('id', 'DESC')
      ->execute()
      ->fetchAll();

    $titles = [];
    $history = [];
    foreach ($rows as $row) {
      $challengeId = (int) ($row->challenge_id ?? 0);
      if ($challengeId > 0 && !array_key_exists($challengeId, $titles)) {
        $challenge = $this->entityTypeManager->getStorage('team_challenge')->load($challengeId);
        $title = $challenge ? (string) $challenge->label() : '';
        $titles[$challengeId] = $title !== '' ? $title : '—';
      }
      $history[] = [
        'id' => (int) $row->id,
        'amount' => (int) $row->amount,
        'source' => (string) $row->source,
        'challenge_id' => $challengeId,
        'challenge_title' => $challengeId > 0 ? ($titles[$challengeId] ?? '—') : '—',
        'created' => (int) $row->created,
        'expires_at' => (int) $row->expires_at,
        'redemption_id' => (int) ($row->redemption_id ?? 0),
      ];
    }

    return $history;
  }

  /**
   * {@inheritdoc}
   */
  public function getExpiringSummary(int $userId): array {
    $rows = $this->database->select('team_credit', 'c')
      ->fields('c', ['id', 'amount', 'source', 'expires_at', 'reverses_id'])
      ->condition('user_id', $userId)
      ->orderBy('created', 'ASC')
      ->orderBy('id', 'ASC')
      ->execute()
      ->fetchAll();

    $remaining = $this->computeFifoRemaining($rows);
    $has_expiry_debit = [];
    foreach ($rows as $row) {
      if ($row->source === 'expiry_debit' && !empty($row->reverses_id)) {
        $has_expiry_debit[(int) $row->reverses_id] = TRUE;
      }
    }

    $amount = 0;
    $date = NULL;
    foreach ($rows as $row) {
      $row_id = (int) $row->id;
      if ((int) $row->amount <= 0) {
        continue;
      }
      $rest = (int) ($remaining[$row_id] ?? 0);
      if ($rest <= 0) {
        continue;
      }
      if (!empty($has_expiry_debit[$row_id])) {
        continue;
      }
      $expires_at = (int) $row->expires_at;
      if ($expires_at <= 0) {
        continue;
      }
      $amount += $rest;
      if ($date === NULL || $expires_at < $date) {
        $date = $expires_at;
      }
    }

    return ['amount' => $amount, 'date' => $date];
  }

  /**
   * {@inheritdoc}
   *
   * @return array<int, int>
   *   Map of team_credit ID => remaining rest after debits.
   */
  public function getRemainingByCredit(int $userId): array {
    $rows = $this->database->select('team_credit', 'c')
      ->fields('c', ['id', 'amount', 'source', 'reverses_id'])
      ->condition('user_id', $userId)
      ->orderBy('created', 'ASC')
      ->orderBy('id', 'ASC')
      ->execute()
      ->fetchAll();

    return $this->computeFifoRemaining($rows);
  }

  /**
   * Computes the FIFO remaining rest for each positive booking row.
   *
   * @param array $user_rows
   *   The booking rows of one user, sorted created ASC, id ASC.
   *
   * @return array
   *   Map of row ID => remaining rest.
   */
  private function computeFifoRemaining(array $user_rows): array {
    // FIFO-Quellen in chronologischer Reihenfolge; die queue wird NICHT
    // geloescht (Position bleibt), damit Storno-Buchungen konsumierte Quellen
    // wiederherstellen koennen (Plan §6.3 Storno-Kette).
    $sources = [];
    $remaining = [];
    $consumption = [];
    foreach ($user_rows as $row) {
      $row_id = (int) $row->id;
      $amount = (int) $row->amount;
      if ($amount > 0) {
        if ((int) ($row->reverses_id ?? 0) > 0) {
          // Storno/Korrektur-Buchung (z. B. redeem_refund): rekonstruiert die
          // vom verknuepften Debit konsumierten Quellen (in umgekehrter
          // Reihenfolge) — KEINE eigene Quelle, kein eigenes Verfallsdatum.
          $consumed = $consumption[(int) $row->reverses_id] ?? [];
          foreach (array_reverse($consumed) as [$front, $take]) {
            $remaining[$front] = ($remaining[$front] ?? 0) + $take;
          }
          continue;
        }
        $sources[] = $row_id;
        $remaining[$row_id] = $amount;
      }
      elseif ($amount < 0) {
        if ($row->source === 'expiry_debit' && !empty($row->reverses_id)) {
          $remaining[(int) $row->reverses_id] = 0;
          continue;
        }
        $need = -$amount;
        $consumed = [];
        foreach ($sources as $sid) {
          if ($need <= 0) {
            break;
          }
          $avail = $remaining[$sid] ?? 0;
          if ($avail <= 0) {
            continue;
          }
          $take = min($avail, $need);
          $remaining[$sid] = $avail - $take;
          $consumed[] = [$sid, $take];
          $need -= $take;
        }
        $consumption[$row_id] = $consumed;
      }
    }

    return $remaining;
  }

  /**
   * {@inheritdoc}
   */
  public function expireCredits(int $expiryTimestamp): int {
    $rows = $this->database->select('team_credit', 'c')
      ->fields('c', ['id', 'user_id', 'amount', 'source', 'expires_at', 'reverses_id'])
      ->orderBy('created', 'ASC')
      ->orderBy('id', 'ASC')
      ->execute()
      ->fetchAll();

    $rows_by_user = [];
    $has_expiry_debit = [];
    foreach ($rows as $row) {
      $rows_by_user[(int) $row->user_id][] = $row;
      if ($row->source === 'expiry_debit' && !empty($row->reverses_id)) {
        $has_expiry_debit[(int) $row->reverses_id] = TRUE;
      }
    }

    $expired = 0;
    $transaction = $this->database->startTransaction('aeo_challenges_expire');
    try {
      $creditStorage = $this->entityTypeManager->getStorage('team_credit');
      foreach ($rows_by_user as $user_id => $user_rows) {
        $remaining = $this->computeFifoRemaining($user_rows);

        foreach ($user_rows as $row) {
          $row_id = (int) $row->id;
          if ((int) $row->amount <= 0) {
            continue;
          }
          // Nur echte Quellen verfallen (Plan §6.2): Storno-Wiederherstellungen
          // (positive rows MIT reverses_id, z. B. redeem_refund) verfallen nie —
          // sie tragen kein eigenes Verfallsdatum.
          if ((int) ($row->reverses_id ?? 0) > 0) {
            continue;
          }
          if ((int) $row->expires_at > $expiryTimestamp) {
            continue;
          }
          if (($remaining[$row_id] ?? 0) <= 0) {
            continue;
          }
          if (!empty($has_expiry_debit[$row_id])) {
            continue;
          }
          $rest = $remaining[$row_id];
          $debit = $creditStorage->create([
            'user_id' => (int) $row->user_id,
            'amount' => -$rest,
            'source' => 'expiry_debit',
            'reverses_id' => $row_id,
            'expires_at' => 0,
          ]);
          $debit->save();
          $remaining[$row_id] = 0;
          $expired++;
        }
      }
    }
    catch (\Throwable $e) {
      $transaction->rollBack();
      $this->reportBookingFailure('Verfall von Credits', $e);
      throw $e;
    }

    return $expired;
  }

  /**
   * {@inheritdoc}
   */
  public function isRewardAvailable(EntityInterface $reward): bool {
    return $this->rewardUnavailableReason($reward) === NULL;
  }

  /**
   * Returns why a reward cannot be redeemed right now.
   *
   * @param \Drupal\Core\Entity\EntityInterface $reward
   *   The team_reward entity.
   *
   * @return string|null
   *   The reason, or NULL if the reward is redeemable.
   */
  private function rewardUnavailableReason(EntityInterface $reward): ?string {
    /** @var \Drupal\aeo_challenges\Entity\TeamReward $reward */
    $isActive = $reward->get('is_active')->value;
    if ($isActive !== NULL && !$isActive) {
      return 'Reward nicht verfuegbar';
    }

    // Gueltigkeitsfenster (Plan §15): Reward nur zwischen valid_from und
    // valid_until einloesbar, leere Felder = sofort/unbefristet.
    $now = $this->time->getRequestTime();
    $valid_from = (string) ($reward->get('valid_from')->value ?? '');
    $valid_until = (string) ($reward->get('valid_until')->value ?? '');
    if ($valid_from !== '' && strtotime($valid_from) > $now) {
      return 'Reward noch nicht gültig (ab ' . $valid_from . ')';
    }
    if ($valid_until !== '' && strtotime($valid_until . ' 23:59:59') < $now) {
      return 'Reward nicht mehr gültig (bis ' . $valid_until . ')';
    }
    return NULL;
  }

  /**
   * Redeem credits for a reward.
   *
   * The credit cost is never taken from the caller; it is loaded from the
   * reward entity's credits_cost field.
   *
   * @param int $userId
   *   The user ID.
   * @param int $rewardId
   *   The reward entity ID.
   * @param int $cost
   *   Ignored. The cost is determined by the reward's credits_cost field.
   *
   * @return \Drupal\Core\Entity\EntityInterface
   *   The team_redemption entity.
   *
   * @throws \Drupal\aeo_challenges\Exception\CreditRedeemException
   *   If the reward does not exist or the user has insufficient credits.
   */
  public function redeemCredits(int $userId, int $rewardId, int $cost): EntityInterface {
    $rewardStorage = $this->entityTypeManager->getStorage('team_reward');
    $reward = $rewardStorage->load($rewardId);
    if (!$reward) {
      throw new CreditRedeemException('Reward nicht verfuegbar');
    }
    /** @var \Drupal\aeo_challenges\Entity\TeamReward $reward */

    $reason = $this->rewardUnavailableReason($reward);
    if ($reason !== NULL) {
      throw new CreditRedeemException($reason);
    }

    $rewardCost = (int) $reward->get('credits_cost')->value;

    // Ein Lock je User: Pruefungen und Buchung laufen nie parallel. Es wird
    // vor der Transaktion geholt und erst nach dem Commit freigegeben.
    $lockName = 'aeo_challenges_redeem:' . $userId;
    if (!$this->lock->acquire($lockName)) {
      $this->lock->wait($lockName, 10);
      if (!$this->lock->acquire($lockName)) {
        throw new CreditRedeemException((string) $this->t('Eine Einlösung läuft bereits. Bitte kurz warten und erneut versuchen.'));
      }
    }
    try {
      $redemption = $this->bookRedemption($userId, $rewardId, $rewardCost);
    }
    finally {
      $this->lock->release($lockName);
    }

    $redemptionId = (int) $redemption->id();
    $this->logger->info('Redeem credits for user @uid: reward @rid, redemption @redid', [
      '@uid' => $userId,
      '@rid' => $rewardId,
      '@redid' => $redemptionId,
    ]);

    // Die Einloesung ist gebucht: ein Mailfehler darf sie nicht abbrechen.
    try {
      $this->notificationService->notifyAdmin('redemption_created', [
        'user_id' => $userId,
        'redemption_id' => $redemptionId,
      ]);
    }
    catch (\Throwable $e) {
      $this->logger->error('Admin-Mail zur Einloesung @id fehlgeschlagen: @message', [
        '@id' => $redemptionId,
        '@message' => $e->getMessage(),
      ]);
    }

    return $redemption;
  }

  /**
   * Prueft und bucht eine Einloesung in einer Transaktion.
   *
   * Nur unter dem Lock des Users aufrufen.
   *
   * @param int $userId
   *   The user ID.
   * @param int $rewardId
   *   The reward entity ID.
   * @param int $rewardCost
   *   The credit cost of the reward.
   *
   * @return \Drupal\Core\Entity\EntityInterface
   *   The committed team_redemption entity.
   *
   * @throws \Drupal\aeo_challenges\Exception\CreditRedeemException
   *   If a redemption is already pending or the balance is too low.
   */
  private function bookRedemption(int $userId, int $rewardId, int $rewardCost): EntityInterface {
    $redemptionStorage = $this->entityTypeManager->getStorage('team_redemption');

    $transaction = $this->database->startTransaction('aeo_challenges_redeem');
    try {
      // Row-Lock gegen Doppel-Einloesung. 'FOR UPDATE' ist MySQL-spezifisch
      // (SQLite unterstuetzt es nicht) — nur auf MySQL anwenden.
      if ($this->database->driver() === 'mysql') {
        $this->database->query('SELECT name FROM {users_field_data} WHERE uid = :uid FOR UPDATE', [':uid' => $userId])->fetchField();
      }

      // Doppel-Guard per direktem SQL, NICHT Entity-Query (E2E-Fund P3): die
      // User-Isolation (aeo_challenges_entity_query_alter) injiziert fuer
      // Nicht-Admins 'user_id = aktueller User' — system-interne Checks (CLI,
      // Cron, uid 0) sehen die eigenen pending-Einloesungen sonst nicht und
      // die Doppel-Einloesung geht durch.
      $existing = (int) $this->database->query(
        'SELECT COUNT(*) FROM {team_redemption} WHERE user_id = :u AND reward_id = :r AND status = :s',
        [':u' => $userId, ':r' => $rewardId, ':s' => 'pending']
      )->fetchField();
      if ($existing > 0) {
        throw new CreditRedeemException('Einloesung bereits offen');
      }

      $balance = $this->getBalance($userId);
      if ($balance < $rewardCost) {
        throw new CreditRedeemException('Zu wenig Guthaben (' . $balance . ' von ' . $rewardCost . ')');
      }

      $redemption = $redemptionStorage->create([
        'user_id' => $userId,
        'reward_id' => $rewardId,
        'credits_cost' => $rewardCost,
        'status' => 'pending',
        'created' => $this->time->getRequestTime(),
      ]);
      $redemption->save();

      $creditStorage = $this->entityTypeManager->getStorage('team_credit');
      $debit = $creditStorage->create([
        'user_id' => $userId,
        'amount' => -$rewardCost,
        'source' => 'redeem_debit',
        'redemption_id' => $redemption->id(),
        'expires_at' => 0,
      ]);
      $debit->save();
    }
    catch (CreditRedeemException $e) {
      // Fachliche Ablehnung (z. B. zu wenig Guthaben), kein Buchungsfehler.
      // Den Hinweis zeigt der Aufrufer.
      $transaction->rollBack();
      $this->logger->warning('Einloesung abgelehnt fuer User @uid: @message', [
        '@uid' => $userId,
        '@message' => $e->getMessage(),
      ]);
      throw $e;
    }
    catch (\Throwable $e) {
      $transaction->rollBack();
      $this->reportBookingFailure('Einloesung fuer User ' . $userId . ', Reward ' . $rewardId, $e);
      throw $e;
    }
    // Commit, solange der Aufrufer den Lock noch haelt.
    unset($transaction);

    return $redemption;
  }

  /**
   * Approve a pending redemption.
   *
   * @param int $redemptionId
   *   The redemption entity ID.
   */
  public function approveRedemption(int $redemptionId): void {
    $storage = $this->entityTypeManager->getStorage('team_redemption');
    /** @var \Drupal\aeo_challenges\Entity\TeamRedemption $redemption */
    $redemption = $storage->load($redemptionId);
    if ($redemption === NULL) {
      return;
    }

    // Atomarer Statuswechsel (Plan §6.4): nur bei affected_rows == 1 weiter —
    // verhindert Doppel-Freigabe/Race (Muster complete(): Atomic-Guard).
    $affected = $this->database->update('team_redemption')
      ->fields(['status' => 'approved', 'resolved_at' => $this->time->getRequestTime()])
      ->condition('id', $redemptionId)
      ->condition('status', 'pending')
      ->execute();
    if ($affected !== 1) {
      return;
    }
    $storage->resetCache([$redemptionId]);

    /** @var \Drupal\Core\Field\Plugin\Field\FieldType\EntityReferenceItem $user_item */
    $user_item = $redemption->get('user_id')->first();
    $userId = (int) ($user_item ? $user_item->target_id : 0);

    try {
      $this->notificationService->notifyRedemptionApproved($userId, $redemptionId);
    }
    catch (\Throwable $e) {
      $this->logger->error('Failed to send approval notification for redemption @id: @message', [
        '@id' => $redemptionId,
        '@message' => $e->getMessage(),
      ]);
    }
  }

  /**
   * Reject a pending redemption.
   *
   * @param int $redemptionId
   *   The redemption entity ID.
   * @param string $reason
   *   The rejection reason.
   */
  public function rejectRedemption(int $redemptionId, string $reason = ''): void {
    $storage = $this->entityTypeManager->getStorage('team_redemption');
    $redemption = $storage->load($redemptionId);
    /** @var \Drupal\Core\Entity\ContentEntityInterface $redemption */

    if (!$redemption || $redemption->get('status')->value !== 'pending') {
      return;
    }

    /** @var \Drupal\Core\Field\Plugin\Field\FieldType\EntityReferenceItem $user_item */
    $user_item = $redemption->get('user_id')->first();
    $userId = (int) ($user_item ? $user_item->target_id : 0);
    $cost = (int) $redemption->get('credits_cost')->value;

    $transaction = $this->database->startTransaction('aeo_challenges_reject');
    try {
      // Storno-Kette (Plan §6.3): der Refund verweist per reverses_id auf den
      // zugehoerigen redeem_debit — FIFO rekonstruiert damit die konsumierten
      // Quellen; der Refund selbst verfaellt nie.
      $debit_id = (int) $this->database->query(
        'SELECT id FROM {team_credit} WHERE redemption_id = :rid AND source = :src ORDER BY id DESC',
        [':rid' => $redemptionId, ':src' => 'redeem_debit']
      )->fetchField();

      // Atomarer Statuswechsel zuerst (Plan §6.4): nur bei affected_rows == 1
      // wird erstattet — Doppel-Refund-Race tot.
      $update_fields = [
        'status' => 'rejected',
        'resolved_at' => $this->time->getRequestTime(),
      ];
      if ($reason) {
        $update_fields['admin_note__value'] = $reason;
      }
      $affected = $this->database->update('team_redemption')
        ->fields($update_fields)
        ->condition('id', $redemptionId)
        ->condition('status', 'pending')
        ->execute();
      if ($affected !== 1) {
        return;
      }
      $storage->resetCache([$redemptionId]);
      $creditStorage = $this->entityTypeManager->getStorage('team_credit');
      $refund = $creditStorage->create([
        'user_id' => $userId,
        'amount' => $cost,
        'source' => 'redeem_refund',
        'redemption_id' => $redemptionId,
        'reverses_id' => $debit_id > 0 ? $debit_id : NULL,
        'expires_at' => 0,
      ]);
      $refund->save();
    }
    catch (\Throwable $e) {
      $transaction->rollBack();
      $storage->resetCache([$redemptionId]);
      $this->reportBookingFailure('Rueckbuchung der Einloesung ' . $redemptionId, $e);
      throw $e;
    }

    try {
      $this->notificationService->notifyRedemptionRejected($userId, $redemptionId);
    }
    catch (\Throwable $e) {
      $this->logger->error('Failed to send rejection notification for redemption @id: @message', [
        '@id' => $redemptionId,
        '@message' => $e->getMessage(),
      ]);
    }
  }

  /**
   * Meldet einen Buchungsfehler im Log und, wenn moeglich, sichtbar.
   *
   * @param string $context
   *   Beschreibung der betroffenen Buchung.
   * @param \Throwable $e
   *   Die Ursache.
   */
  private function reportBookingFailure(string $context, \Throwable $e): void {
    $this->logger->error('Buchung fehlgeschlagen: @context: @message', [
      '@context' => $context,
      '@message' => $e->getMessage(),
    ]);
    // Die Ursache steht nur im Log, der Hinweis ist auch fuer Teamer sichtbar.
    if ($this->requestStack->getCurrentRequest() !== NULL) {
      $this->messenger->addError($this->t('Buchung fehlgeschlagen. Die Credits wurden nicht verändert, Details stehen im Protokoll.'));
    }
  }

  /**
   * Returns the credit expiry period in seconds (24 Monate = 730 Tage).
   *
   * @return int
   *   The expiry period in seconds.
   */
  public function getCreditExpirySeconds(): int {
    $months = (int) \Drupal::config('aeo_challenges.settings')->get('credit_expiry_months');
    if ($months <= 0) {
      // Plan §6.2: 24 Monate (frueherer Default 12 Monate war zu kurz).
      $months = 24;
    }

    // Monate zu 30 Tagen ergaeben nur 720 Tage fuer 24 Monate.
    return (int) round($months * 365 / 12) * 86400;
  }

}
