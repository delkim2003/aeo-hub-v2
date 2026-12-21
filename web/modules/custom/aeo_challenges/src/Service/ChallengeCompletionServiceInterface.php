<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Service;

/**
 * Interface for the challenge completion service.
 */
interface ChallengeCompletionServiceInterface {

  /**
   * Completes a team challenge and distributes the bonus pot.
   *
   * The status change to 'completed' is done atomically via SQL, so a second
   * call can never pay out the bonus twice. The bonus pot is distributed to
   * all contributors of the challenge in one single database transaction:
   * 'equal' splits the pot evenly, 'proportional' splits it by contribution
   * count. The distributed sum always equals the pot exactly.
   *
   * @param int $challengeId
   *   The team_challenge entity ID.
   * @param bool $early
   *   TRUE when the challenge is ended early (before the target was reached).
   *
   * @return array
   *   An array with the keys:
   *   - status: 'completed', 'completed_no_contributors' or
   *     'already_completed'.
   *   - bonus: The distributed bonus pot (0 if no bonus was paid).
   *   - payouts: Mapping of user ID => paid credits.
   *
   * @throws \Throwable
   *   When the bonus payout transaction fails (after rollback).
   */
  public function complete(int $challengeId, bool $early = FALSE): array;

  /**
   * Previews the bonus distribution for a challenge without paying anything.
   *
   * @param int $challengeId
   *   The team_challenge entity ID.
   *
   * @return array
   *   An array with the keys:
   *   - contributors: Mapping of user ID => contribution count.
   *   - count: The number of contributors.
   *   - bonus_credits: The bonus pot.
   *   - bonus_mode: 'equal' or 'proportional'.
   *   - payouts: Mapping of user ID => planned credits.
   */
  public function getBonusPreview(int $challengeId): array;

}
