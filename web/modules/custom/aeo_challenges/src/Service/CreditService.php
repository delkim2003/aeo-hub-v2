<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Service;

use Drupal\aeo_challenges\Service\NotificationServiceInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Psr\Log\LoggerInterface;

/**
 * Service for managing team credits.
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
      'expires_at' => $this->time->getRequestTime() + 31536000,
    ]);
    $entity->save();
  }

  /**
   * {@inheritdoc}
   */
  public function subtractCredits(int $userId, int $amount, string $description = ''): bool {
    $balance = $this->getBalance($userId);
    if ($balance < $amount) {
      return FALSE;
    }

    $storage = $this->entityTypeManager->getStorage('team_credit');
    $query = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('user_id', $userId)
      ->condition('amount', 0, '>')
      ->condition('expires_at', $this->time->getRequestTime(), '>')
      ->sort('created', 'ASC');
    $ids = $query->execute();

    if (empty($ids)) {
      return FALSE;
    }

    $entities = $storage->loadMultiple($ids);
    $remaining = $amount;

    $transaction = $this->database->startTransaction('aeo_challenges_subtract');
    try {
      foreach ($entities as $entity) {
        /** @var \Drupal\Core\Entity\ContentEntityInterface $entity */
        if ($remaining <= 0) {
          break;
        }

        $recordAmount = (int) $entity->get('amount')->value;

        if ($recordAmount <= $remaining) {
          $remaining -= $recordAmount;
          $entity->set('amount', 0);
          $entity->save();
        }
        else {
          $entity->set('amount', $recordAmount - $remaining);
          $entity->save();
          $remaining = 0;
        }
      }
    }
    catch (\Exception $e) {
      $transaction->rollBack();
      $this->logger->error('Failed to subtract @amount credits from user @uid: @message', [
        '@amount' => $amount,
        '@uid' => $userId,
        '@message' => $e->getMessage(),
      ]);
      throw $e;
    }

    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function getBalance(int $userId): int {
    $query = $this->database->select('team_credit', 'c');
    $query->condition('user_id', $userId);
    $query->condition('expires_at', $this->time->getRequestTime(), '>');
    $query->addExpression('COALESCE(SUM(amount), 0)', 'balance');
    $result = $query->execute()->fetchField();

    return (int) $result;
  }

  /**
   * {@inheritdoc}
   */
  public function expireCredits(int $expiryTimestamp): int {
    $query = $this->database->update('team_credit');
    $query->fields(['amount' => 0]);
    $query->condition('expires_at', $expiryTimestamp, '<=');
    $query->condition('amount', 0, '>');

    return (int) $query->execute();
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
   * @throws \Exception
   *   If the reward does not exist or the user has insufficient credits.
   */
  public function redeemCredits(int $userId, int $rewardId, int $cost): EntityInterface {
    $rewardStorage = $this->entityTypeManager->getStorage('team_reward');
    $reward = $rewardStorage->load($rewardId);
    if (!$reward) {
      throw new \Exception('Reward nicht verfuegbar');
    }
    /** @var \Drupal\aeo_challenges\Entity\TeamReward $reward */

    $isActive = $reward->get('is_active')->value;
    if ($isActive !== NULL && !$isActive) {
      throw new \Exception('Reward nicht verfuegbar');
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
      throw new \Exception('Einloesung bereits offen');
    }

    $balance = $this->getBalance($userId);
    if ($balance < $rewardCost) {
      throw new \Exception('Zu wenig Guthaben (' . $balance . ' von ' . $rewardCost . ')');
    }

    $transaction = $this->database->startTransaction('aeo_challenges_redeem');
    try {
      $subCredits = $this->subtractCredits($userId, $rewardCost, 'redeem');
      if (!$subCredits) {
        throw new \RuntimeException('Zu wenig Guthaben (' . $balance . ' von ' . $rewardCost . ')');
      }

      $redemption = $redemptionStorage->create([
        'user_id' => $userId,
        'reward_id' => $rewardId,
        'credits_cost' => $rewardCost,
        'status' => 'pending',
        'created' => $this->time->getRequestTime(),
      ]);
      $redemption->save();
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
      $reversal = $creditStorage->create([
        'user_id' => $userId,
        'amount' => $cost,
        'source' => 'redeem_reversal',
        'expires_at' => $this->time->getRequestTime() + 31536000,
      ]);
      $reversal->save();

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

}
