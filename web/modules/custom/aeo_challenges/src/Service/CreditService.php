<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;

/**
 * Service for managing team credits.
 */
final class CreditService implements CreditServiceInterface {

  /**
   * Constructs a CreditService.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly Connection $database,
    private readonly TimeInterface $time,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function addCredits(int $userId, int $challengeId, int $amount, string $description = ''): void {
    $this->database->insert('aeo_challenge_credits')
      ->fields([
        'user_id' => $userId,
        'challenge_id' => $challengeId,
        'amount' => $amount,
        'description' => $description,
        'status' => 'active',
        'created' => $this->time->getRequestTime(),
        'expires' => $this->time->getRequestTime() + (365 * 24 * 60 * 60),
      ])
      ->execute();
  }

  /**
   * {@inheritdoc}
   */
  public function subtractCredits(int $userId, int $amount, string $description = ''): bool {
    $balance = $this->getBalance($userId);
    if ($balance < $amount) {
      return FALSE;
    }

    $remaining = $amount;
    $records = $this->database->select('aeo_challenge_credits', 'c')
      ->fields('c', ['id', 'amount'])
      ->condition('user_id', $userId)
      ->condition('status', 'active')
      ->condition('expires', $this->time->getRequestTime(), '>')
      ->orderBy('created', 'ASC')
      ->execute()
      ->fetchAll();

    foreach ($records as $record) {
      if ($remaining <= 0) {
        break;
      }

      if ($record->amount <= $remaining) {
        $this->database->update('aeo_challenge_credits')
          ->fields(['status' => 'redeemed'])
          ->condition('id', $record->id)
          ->execute();
        $remaining -= (int) $record->amount;
      }
      else {
        $this->database->update('aeo_challenge_credits')
          ->fields(['amount' => $record->amount - $remaining])
          ->condition('id', $record->id)
          ->execute();

        $this->database->insert('aeo_challenge_credits')
          ->fields([
            'user_id' => $userId,
            'challenge_id' => $record->id,
            'amount' => $remaining,
            'description' => $description ?: 'Partial redemption from record ' . $record->id,
            'status' => 'redeemed',
            'created' => $this->time->getRequestTime(),
            'expires' => $this->time->getRequestTime(),
          ])
          ->execute();

        $remaining = 0;
      }
    }

    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function getBalance(int $userId): int {
    $result = $this->database->select('aeo_challenge_credits', 'c')
      ->condition('user_id', $userId)
      ->condition('status', 'active')
      ->condition('expires', $this->time->getRequestTime(), '>')
      ->addExpression('COALESCE(SUM(amount), 0)')
      ->execute()
      ->fetchField();

    return (int) $result;
  }

  /**
   * {@inheritdoc}
   */
  public function expireCredits(int $expiryTimestamp): int {
    return $this->database->update('aeo_challenge_credits')
      ->fields(['status' => 'expired'])
      ->condition('status', 'active')
      ->condition('expires', $expiryTimestamp, '<=')
      ->execute();
  }

}