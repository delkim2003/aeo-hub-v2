<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;

/**
 * Service that checks and auto-completes challenges for users.
 */
final class ChallengeCompletionService implements ChallengeCompletionServiceInterface {

  /**
   * Constructs a ChallengeCompletionService.
   */
  public function __construct(
    private readonly CreditServiceInterface $creditService,
    private readonly ChallengeProgressServiceInterface $progressService,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly Connection $database,
    private readonly TimeInterface $time,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function checkAndComplete(int $userId): int {
    $storage = $this->entityTypeManager->getStorage('team_challenge');
    $query = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('status', 'active');
    $ids = $query->execute();

    if (empty($ids)) {
      return 0;
    }

    $completed = 0;
    $entities = $storage->loadMultiple($ids);

    foreach ($entities as $challenge) {
      /** @var \Drupal\Core\Entity\ContentEntityInterface $challenge */
      $challengeId = (int) $challenge->id();

      if ($this->isAlreadyCompleted($userId, $challengeId)) {
        continue;
      }

      $progress = $this->progressService->getProgress($userId, $challengeId);
      if ($progress['current'] >= $progress['target']) {
        $credits = (int) $challenge->get('credits')->value;
        $this->creditService->addCredits(
          $userId,
          $challengeId,
          $credits,
          'Challenge completed: ' . $challenge->label(),
        );

        $this->recordCompletion($userId, $challengeId);
        $completed++;
      }
    }

    return $completed;
  }

  /**
   * Checks if a user has already completed a specific challenge.
   */
  private function isAlreadyCompleted(int $userId, int $challengeId): bool {
    $result = $this->database->select('aeo_challenge_completions', 'c')
      ->condition('user_id', $userId)
      ->condition('challenge_id', $challengeId)
      ->countQuery()
      ->execute()
      ->fetchField();

    return (int) $result > 0;
  }

  /**
   * Records that a user has completed a challenge.
   */
  private function recordCompletion(int $userId, int $challengeId): void {
    $this->database->merge('aeo_challenge_completions')
      ->keys([
        'user_id' => $userId,
        'challenge_id' => $challengeId,
      ])
      ->fields([
        'completed_at' => $this->time->getRequestTime(),
      ])
      ->execute();
  }

}
