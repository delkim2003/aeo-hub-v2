<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Service;

use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\SelectInterface;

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
   *   Array of leaderboard entries with uid, name, credits, contributions.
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
    $this->onlyEarnings($query);

    $results = $query->execute()->fetchAll();

    $entries = [];
    $rank = 1;
    foreach ($results as $row) {
      $entries[] = [
        'rank' => $rank++,
        'uid' => (int) $row->uid,
        'name' => $row->name,
        'credits' => (int) $row->total_credits,
        'contributions' => 0,
      ];
    }

    if ($entries === []) {
      return $entries;
    }

    $contribution_query = $this->database->select('team_contribution', 'tc');
    $contribution_query->fields('tc', ['user_id']);
    $contribution_query->addExpression('COUNT(*)', 'cnt');
    $contribution_query->condition('tc.user_id', array_column($entries, 'uid'), 'IN');
    $contribution_query->groupBy('tc.user_id');

    $counts = [];
    foreach ($contribution_query->execute()->fetchAll() as $row) {
      $counts[(int) $row->user_id] = (int) $row->cnt;
    }
    foreach ($entries as &$entry) {
      $entry['contributions'] = $counts[$entry['uid']] ?? 0;
    }
    unset($entry);

    return $entries;
  }

  /**
   * Gets the leaderboard for the current week (Monday-Sunday).
   *
   * @param int $limit
   *   Max entries to return.
   *
   * @return array
   *   Array of leaderboard entries with uid, name, credits, contributions.
   */
  public function getWeeklyLeaderboard(int $limit = 20): array {
    [$start, $end] = $this->weekWindow();

    $credit_query = $this->database->select('team_credit', 'c');
    $credit_query->join('users_field_data', 'u', 'c.user_id = u.uid');
    $credit_query->fields('u', ['uid', 'name']);
    $credit_query->addExpression('COALESCE(SUM(c.amount), 0)', 'total_credits');
    $credit_query->condition('u.status', 1);
    $this->onlyEarnings($credit_query);
    $credit_query->condition('c.created', $start, '>=');
    $credit_query->condition('c.created', $end, '<=');
    $credit_query->groupBy('u.uid');
    $credit_query->groupBy('u.name');

    $merged = [];
    foreach ($credit_query->execute()->fetchAll() as $row) {
      $merged[(int) $row->uid] = [
        'name' => $row->name,
        'credits' => (int) $row->total_credits,
        'contributions' => 0,
      ];
    }

    $contribution_query = $this->database->select('team_contribution', 'tc');
    $contribution_query->join('users_field_data', 'u', 'tc.user_id = u.uid');
    $contribution_query->fields('u', ['uid', 'name']);
    $contribution_query->addExpression('COUNT(*)', 'cnt');
    $contribution_query->condition('u.status', 1);
    $contribution_query->condition('tc.created', $start, '>=');
    $contribution_query->condition('tc.created', $end, '<=');
    $contribution_query->groupBy('u.uid');
    $contribution_query->groupBy('u.name');

    foreach ($contribution_query->execute()->fetchAll() as $row) {
      $uid = (int) $row->uid;
      if (!isset($merged[$uid])) {
        $merged[$uid] = [
          'name' => $row->name,
          'credits' => 0,
          'contributions' => 0,
        ];
      }
      $merged[$uid]['contributions'] = (int) $row->cnt;
    }

    $entries = [];
    foreach ($merged as $uid => $data) {
      if ($data['credits'] > 0 || $data['contributions'] > 0) {
        $entries[] = [
          'uid' => (int) $uid,
          'name' => $data['name'],
          'credits' => $data['credits'],
          'contributions' => $data['contributions'],
        ];
      }
    }

    usort($entries, static function (array $a, array $b): int {
      return [$b['credits'], $b['contributions']] <=> [$a['credits'], $a['contributions']];
    });

    $entries = array_slice($entries, 0, $limit);
    foreach ($entries as $index => &$entry) {
      $entry['rank'] = $index + 1;
    }
    unset($entry);

    return $entries;
  }

  /**
   * Gets the weekly credit progress for a user.
   *
   * @param int $userId
   *   The user ID.
   *
   * @return array
   *   Array with 'this_week' and 'last_week' credit sums.
   */
  public function getUserWeeklyProgress(int $userId): array {
    $sums = [];
    foreach ([0, -1] as $offset) {
      [$start, $end] = $this->weekWindow($offset);
      $query = $this->database->select('team_credit', 'c');
      $query->addExpression('COALESCE(SUM(c.amount), 0)', 'total');
      $query->condition('c.user_id', $userId);
      $this->onlyEarnings($query);
      $query->condition('c.created', $start, '>=');
      $query->condition('c.created', $end, '<=');
      $sums[$offset] = (int) $query->execute()->fetchField();
    }

    return [
      'this_week' => $sums[0],
      'last_week' => $sums[-1],
    ];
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

  /**
   * Restricts a team_credit query (alias c) to earned credits.
   *
   * Redemptions, their refunds and expiry debits are no change in earnings.
   * Reversals of deleted content do count.
   */
  private function onlyEarnings(SelectInterface $query): void {
    $query->isNull('c.redemption_id');
    $query->condition($query->orConditionGroup()
      ->isNull('c.source')
      ->condition('c.source', 'expiry_debit', '<>'));
  }

  /**
   * Gets the Monday-Sunday week window timestamps.
   *
   * @param int $offsetWeeks
   *   Week offset relative to the current week.
   *
   * @return array
   *   Array with start (Monday 00:00) and end (Sunday 23:59:59) timestamps.
   */
  private function weekWindow(int $offsetWeeks = 0): array {
    $timezone = new \DateTimeZone('Europe/Berlin');
    $start = new \DateTime('monday this week', $timezone);
    if ($offsetWeeks !== 0) {
      $start->modify(($offsetWeeks > 0 ? '+' : '') . $offsetWeeks . ' week');
    }
    $end = (clone $start)->modify('+7 days')->modify('-1 second');

    return [$start->getTimestamp(), $end->getTimestamp()];
  }

}
