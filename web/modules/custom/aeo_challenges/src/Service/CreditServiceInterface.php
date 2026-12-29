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
   * Returns the full booking history of a user (all rows, also negative ones).
   *
   * @param int $userId
   *   The user ID.
   *
   * @return array
   *   A list of booking rows sorted by created DESC, id DESC. Every row is an
   *   array with the keys id (int), amount (int), source (string),
   *   challenge_id (int), challenge_title (string), created (int),
   *   expires_at (int) and redemption_id (int). challenge_title is the title
   *   of the referenced challenge or '—' when challenge_id is 0 or unknown.
   */
  public function getHistory(int $userId): array;

  /**
   * Returns the expiring credits summary for a user.
   *
   * The amount is the sum of the FIFO remaining rests of all active positive
   * booking rows that have no own expiry_debit booking (reverses_id) and an
   * expiry date; date is the earliest expires_at of these rows.
   *
   * @param int $userId
   *   The user ID.
   *
   * @return array
   *   An array with the keys amount (int) and date (int|null). amount is 0
   *   and date is NULL when no credits expire.
   */
  public function getExpiringSummary(int $userId): array;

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

  /**
   * Returns the configured credit lifetime in seconds.
   *
   * Config aeo_challenges.settings:credit_expiry_months (default 24), one
   * month counting as 30 days (Plan 6.2).
   */
  public function getCreditExpirySeconds(): int;

  /**
   * Checks whether a reward is active and inside its validity window.
   *
   * @param \Drupal\Core\Entity\EntityInterface $reward
   *   The team_reward entity.
   *
   * @return bool
   *   TRUE if the reward can be redeemed now.
   */
  public function isRewardAvailable(EntityInterface $reward): bool;

  /**
   * Returns the FIFO remaining rest of a user's credit bookings.
   *
   * @param int $userId
   *   The user ID.
   *
   * @return array<int, int>
   *   Map of team_credit ID => remaining rest after debits.
   */
  public function getRemainingByCredit(int $userId): array;

}
