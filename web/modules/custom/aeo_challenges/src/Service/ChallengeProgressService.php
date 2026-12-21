<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Service;

use Drupal\aeo_challenges\Entity\TeamChallenge;
use Drupal\Core\Entity\EntityTypeManagerInterface;

/**
 * Service for tracking challenge progress.
 *
 * P2-Aufraeumen (21.12.2026): Die alten persoenlichen Metrik-Methoden
 * (getMetricDefinitions/getProgress/getCurrentValue + Helpers) sind entfernt —
 * sie gehoernten zum alten Completion-System (checkAndComplete, als
 * Doppelbuchungs-Quelle tot). Massgeblich ist nur noch der globale
 * Einheiten-Zaehler.
 */
final class ChallengeProgressService implements ChallengeProgressServiceInterface {

  /**
   * Constructs a ChallengeProgressService.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getGlobalProgress(int $challengeId): array {
    $challenge = $this->entityTypeManager->getStorage('team_challenge')->load($challengeId);
    if (!$challenge instanceof TeamChallenge) {
      return ['current' => 0, 'target' => 0, 'percentage' => 0.0, 'remaining' => 0];
    }
    // Zaehler in EINHEITEN: COUNT(contributions) vs. target (Plan §5). NICHT
    // die persoenliche Metrik des alten Systems – die Anzeige muss dem
    // entsprechen, worueber der Freeze entscheidet (P2).
    $count_query = $this->entityTypeManager->getStorage('team_contribution')
      ->getQuery()
      ->accessCheck(FALSE)
      ->condition('challenge_id', $challengeId);
    $current = (int) $count_query->count()->execute();
    $target_units_value = (int) $challenge->get('target_units')->value;
    $target = $target_units_value > 0 ? $target_units_value : (int) $challenge->get('target')->value;
    $percentage = $target > 0 ? min(100.0, $current / $target * 100) : 0.0;

    return [
      'current' => $current,
      'target' => $target,
      'percentage' => $percentage,
      'remaining' => max(0, $target - $current),
    ];
  }

}
