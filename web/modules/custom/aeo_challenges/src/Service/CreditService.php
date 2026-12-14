<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Service;

use Drupal\aeo_challenges\Exception\CreditRedeemException;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Psr\Log\LoggerInterface;

/**
 * Service for managing team credits.
 *
 * The team_credit rows form an immutable booking journal: rows are never
 * mutated after creation (amount stays untouched); corrections are always
 * new rows (redeem_debit, redeem_refund, expiry_debit).
 */
final class CreditService implements CreditServiceInterface {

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
  ) {
    $this->logger = $loggerFactory->get('aeo_challenges');
  }

  /**
   * {@inheritdoc}
   */
  public function addCredits(int $userId, int $challengeId, int $amount, string $description = ''): void {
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
   * Computes the FIFO remaining rest for each positive booking row.
   *
   * @param array $user_rows
   *   The booking rows of one user, sorted created ASC, id ASC.
   *
   * @return array
   *   Map of row ID => remaining rest.
   */
  private function computeFifoRemaining(array $user_rows): array {
    $queue = [];
    $remaining = [];
    foreach ($user_rows as $row) {
      $row_id = (int) $row->id;
      $amount = (int) $row->amount;
      if ($amount > 0) {
        $queue[] = $row_id;
        $remaining[$row_id] = $amount;
      }
      elseif ($amount < 0) {
        if ($row->source === 'expiry_debit' && !empty($row->reverses_id)) {
          $remaining[(int) $row->reverses_id] = 0;
          continue;
        }
        $need = -$amount;
        while ($need > 0 && !empty($queue)) {
          $front = $queue[0];
          $take = min($remaining[$front], $need);
          $remaining[$front] -= $take;
          $need -= $take;
          if ($remaining[$front] <= 0) {
            array_shift($queue);
          }
        }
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
    catch (\Exception $e) {
      $transaction->rollBack();
      $this->logger->error('Failed to expire credits: @message', [
        '@message' => $e->getMessage(),
      ]);
      throw $e;
    }

    return $expired;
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

    $isActive = $reward->get('is_active')->value;
    if ($isActive !== NULL && !$isActive) {
      throw new CreditRedeemException('Reward nicht verfuegbar');
    }

    $rewardCost = (int) $reward->get('credits_cost')->value;

    $redemptionStorage = $this->entityTypeManager->getStorage('team_redemption');
    $existingIds = $redemptionStorage->getQuery()
      ->accessCheck(FALSE)
      ->condition('user_id', $userId)
      ->condition('reward_id', $rewardId)
      ->condition('status', 'pending')
      ->range(0, 1)
      ->execute();
    if (!empty($existingIds)) {
      throw new CreditRedeemException('Einloesung bereits offen');
    }

    $transaction = $this->database->startTransaction('aeo_challenges_redeem');
    try {
      $this->database->query('SELECT name FROM users_field_data WHERE uid = :uid FOR UPDATE', [':uid' => $userId])->fetchField();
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
    catch (\Exception $e) {
      $transaction->rollBack();
      $this->logger->error('Failed to redeem credits for user @uid: @message', [
        '@uid' => $userId,
        '@message' => $e->getMessage(),
      ]);
      throw $e;
    }

    $redemptionId = (int) $redemption->id();
    try {
      $this->logger->info('Redeem credits for user @uid: reward @rid, redemption @redid', [
        '@uid' => $userId,
        '@rid' => $rewardId,
        '@redid' => $redemptionId,
      ]);
    }
    catch (\Throwable $e) {
      $this->logger->error('Failed to log redeem notification: @message', [
        '@message' => $e->getMessage(),
      ]);
    }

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
    $redemption = $storage->load($redemptionId);
    /** @var \Drupal\Core\Entity\ContentEntityInterface $redemption */

    if (!$redemption || $redemption->get('status')->value !== 'pending') {
      return;
    }

    $redemption->set('status', 'approved');
    $redemption->set('resolved_at', $this->time->getRequestTime());
    $redemption->save();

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
      $creditStorage = $this->entityTypeManager->getStorage('team_credit');
      $refund = $creditStorage->create([
        'user_id' => $userId,
        'amount' => $cost,
        'source' => 'redeem_refund',
        'redemption_id' => $redemptionId,
        'expires_at' => $this->time->getRequestTime() + $this->getCreditExpirySeconds(),
      ]);
      $refund->save();

      $redemption->set('status', 'rejected');
      if ($reason) {
        $redemption->set('admin_note', ['value' => $reason]);
      }
      $redemption->set('resolved_at', $this->time->getRequestTime());
      $redemption->save();
    }
    catch (\Exception $e) {
      $transaction->rollBack();
      $this->logger->error('Failed to reject redemption #@id: @message', [
        '@id' => $redemptionId,
        '@message' => $e->getMessage(),
      ]);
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
   * Returns the credit expiry period in seconds (credit_expiry_months * 30 days).
   *
   * @return int
   *   The expiry period in seconds.
   */
  private function getCreditExpirySeconds(): int {
    $months = (int) \Drupal::config('aeo_challenges.settings')->get('credit_expiry_months');
    if ($months <= 0) {
      $months = 12;
    }

    return $months * 30 * 86400;
  }

}
