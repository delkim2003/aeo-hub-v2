<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Service;

/**
 * Interface for the challenge progress service.
 */
interface ChallengeProgressServiceInterface {

  /**
   * Returns the progress data for a user on a specific challenge.
   *
   * @param int $userId
   *   The user ID.
   * @param int $challengeId
   *   The challenge entity ID.
   *
   * @return array
   *   An associative array with keys:
   *   - 'current' (int): Current progress value.
   *   - 'target' (int): Target value.
   *   - 'percentage' (float): Completion percentage (0-100).
   */
  public function getProgress(int $userId, int $challengeId): array;

  /**
   * Returns the GLOBAL progress of a challenge in contribution units.
   *
   * Counts all team_contribution rows of the challenge against its target
   * (Plan TEAM_REWARDS §5: Zaehler = target − COUNT(contributions)). This is
   * the display twin of the freeze logic – both must use the same numbers.
   *
   * @param int $challengeId
   *   The team_challenge ID.
   *
   * @return array{current: int, target: int, percentage: float, remaining: int}
   *   Array with keys:
   *   - 'target' (int): Target units (0 = not configured).
   *   - 'percentage' (float): Completion percentage (0-100).
   *   - 'remaining' (int): Units still missing (0 when exceeded).
   */
  public function getGlobalProgress(int $challengeId): array;

  /**
   * Returns the raw current value for a user based on the given metric.
   *
   * @param int $userId
   *   The user ID.
   * @param string $metric
   *   The metric identifier.
   * @param string|null $month
   *   Optional month filter (format YYYY-MM).
   *
   * @return int
   *   The current metric value.
   */
  public function getCurrentValue(int $userId, string $metric, ?string $month = NULL): int;

}
