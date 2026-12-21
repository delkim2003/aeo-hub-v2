<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Service;

/**
 * Interface for the challenge progress service.
 *
 * P2-Aufraeumen (21.12.2026): Nur noch der globale Einheiten-Zaehler — die
 * alten persoenlichen Metrik-Methoden sind mit dem alten Completion-System
 * (checkAndComplete) entfernt worden.
 */
interface ChallengeProgressServiceInterface {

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
   *   - 'current' (int): Contributed units so far.
   *   - 'target' (int): Target units (0 = not configured).
   *   - 'percentage' (float): Completion percentage (0-100).
   *   - 'remaining' (int): Units still missing (0 when exceeded).
   */
  public function getGlobalProgress(int $challengeId): array;

}
