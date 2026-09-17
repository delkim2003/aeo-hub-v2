<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Service;

/**
 * Interface for the challenge completion service.
 */
interface ChallengeCompletionServiceInterface {

  /**
   * Checks all active challenges for a user and auto-completes eligible ones.
   *
   * For each active challenge, verifies if the user's progress meets or
   * exceeds the target. If so, awards credits and marks the challenge
   * as completed for that user.
   *
   * @param int $userId
   *   The user ID to check.
   *
   * @return int
   *   The number of challenges completed in this run.
   */
  public function checkAndComplete(int $userId): int;

}
