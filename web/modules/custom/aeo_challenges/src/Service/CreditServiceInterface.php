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
   * Subtracts credits for a user.
   *
   * @param int $userId
   *   The user ID.
   * @param int $amount
   *   The number of credits to subtract.
   * @param string $description
   *   Optional description for the credit transaction.
   *
   * @return bool
   *   TRUE if sufficient credits were available, FALSE otherwise.
   */
  public function subtractCredits(int $userId, int $amount, string $description = ''): bool;

  /**
   * Returns the current credit balance for a user.
   *
   * @param int $userId
   *   The user ID.
   *
   * @return int
   *   The total credit balance.
   */
  public function getBalance(int $userId): int;

  /**
   * Expires credits older than the given timestamp.
   *
   * @param int $expiryTimestamp
   *   Unix timestamp. Credits created before this are expired.
   *
   * @return int
   *   The number of credit records expired.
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
