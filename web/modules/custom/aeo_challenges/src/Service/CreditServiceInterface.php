<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Service;

use Drupal\Core\Entity\EntityInterface;

/**
 * Interface for the credit service.
 */
interface CreditServiceInterface {

  /**
   * Adds credits for a user from a specific challenge.
   *
   * @param int $userId
   *   The user ID.
   * @param int $challengeId
   *   The challenge entity ID.
   * @param int $amount
   *   The number of credits to add.
   * @param string $description
   *   Optional description for the credit transaction.
   */
  public function addCredits(int $userId, int $challengeId, int $amount, string $description = ''): void;

  /**
   * Returns the current credit balance for a user.
   *
   * The balance is the sum of all booking rows of the user (no expires_at
   * filter); expiry runs via expiry_debit rows.
   *
   * @param int $userId
   *   The user ID.
   *
   * @return int
   *   The total credit balance.
   */
  public function getBalance(int $userId): int;

  /**
   * Expires credits by writing expiry_debit rows (FIFO, immutable journal).
   *
   * @param int $expiryTimestamp
   *   Unix timestamp. Positive rows with expires_at <= this and remaining
   *   FIFO rest get an expiry_debit row. Idempotent.
   *
   * @return int
   *   The number of expired rows.
   */
  public function expireCredits(int $expiryTimestamp): int;

  /**
   * Redeem credits for a reward.
   *
   * @param int $userId
   *   The user ID.
   * @param int $rewardId
   *   The reward entity ID.
   * @param int $cost
   *   The credit cost.
   *
   * @return \Drupal\Core\Entity\EntityInterface
   *   The team_redemption entity.
   *
   * @throws \Exception
   *   If insufficient credits.
   */
  public function redeemCredits(int $userId, int $rewardId, int $cost): EntityInterface;

  /**
   * Approve a pending redemption.
   *
   * @param int $redemptionId
   *   The redemption entity ID.
   */
  public function approveRedemption(int $redemptionId): void;

  /**
   * Reject a pending redemption.
   *
   * @param int $redemptionId
   *   The redemption entity ID.
   * @param string $reason
   *   The rejection reason.
   */
  public function rejectRedemption(int $redemptionId, string $reason = ''): void;

}
