<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Service;

use Drupal\Core\Database\Connection;
use Drupal\user\Entity\User;

/**
 * Service for building the team leaderboard.
 */
final class LeaderboardService {

  /**
   * Constructs a LeaderboardService.
   */
  public function __construct(
    private readonly Connection $database,
  ) {}

  /**
   * Gets the leaderboard sorted by total credits descending.
   *
   * @param int $limit
   *   Max entries to return.
   *
   * @return array
   *   Array of leaderboard entries with uid, name, credits.
   */
  public function getLeaderboard(int $limit = 20): array {
    $query = $this->database->select('team_credit', 'c');
    $query->join('users_field_data', 'u', 'c.user_id = u.uid');
    $query->fields('u', ['uid', 'name']);
    $query->addExpression('COALESCE(SUM(c.amount), 0)', 'total_credits');
    $query->groupBy('c.user_id');
    $query->groupBy('u.name');
    $query->orderBy('total_credits', 'DESC');
    $query->range(0, $limit);
    $query->condition('u.status', 1);

    $results = $query->execute()->fetchAll();

    $entries = [];
    $rank = 1;
    foreach ($results as $row) {
      $entries[] = [
        'rank' => $rank++,
        'uid' => (int) $row->uid,
        'name' => $row->name,
        'credits' => (int) $row->total_credits,
      ];
    }

    return $entries;
  }

  /**
   * Gets the rank for a specific user.
   *
   * @param int $userId
   *   The user ID.
   *
   * @return int|null
   *   The rank (1-based) or NULL if not ranked.
   */
  public function getUserRank(int $userId): ?int {
    $leaderboard = $this->getLeaderboard(100);
    foreach ($leaderboard as $entry) {
      if ($entry['uid'] === $userId) {
        return $entry['rank'];
      }
    }
    return NULL;
  }

}
