<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Service;

use Drupal\Core\Entity\EntityInterface;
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
    $this->database->insert('team_credit')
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
    $records = $this->database->select('team_credit', 'c')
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
        $this->database->update('team_credit')
          ->fields(['status' => 'redeemed'])
          ->condition('id', $record->id)
          ->execute();
        $remaining -= (int) $record->amount;
      }
      else {
        $this->database->update('team_credit')
          ->fields(['amount' => $record->amount - $remaining])
          ->condition('id', $record->id)
          ->execute();

        $this->database->insert('team_credit')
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
    $query = $this->database->select('team_credit', 'c');
    $query->condition('user_id', $userId);
    $query->condition('expires_at', $this->time->getRequestTime(), '>');
    $query->addExpression('COALESCE(SUM(amount), 0)', 'balance');
    $result = $query->execute()->fetchField();

    return (int) $result;
  }

  /**
   * {@inheritdoc}
   */
  public function expireCredits(int $expiryTimestamp): int {
    return $this->database->update('team_credit')
      ->fields(['status' => 'expired'])
      ->condition('status', 'active')
      ->condition('expires', $expiryTimestamp, '<=')
      ->execute();
  }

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
  public function redeemCredits(int $userId, int $rewardId, int $cost): EntityInterface {
    $balance = $this->getBalance($userId);
    if ($balance < $cost) {
      throw new \Exception("Insufficient credits: has {$balance}, needs {$cost}");
    }

    $storage = $this->entityTypeManager->getStorage('team_redemption');
    $redemption = $storage->create([
      'uid' => $userId,
      'reward_id' => $rewardId,
      'credits_cost' => $cost,
      'status' => 'pending',
      'created' => $this->time->getRequestTime(),
    ]);
    $redemption->save();

    return $redemption;
  }

  /**
   * Approve a pending redemption.
   *
   * @param int $redemptionId
   *   The redemption entity ID.
   */
  public function approveRedemption(int $redemptionId): void {
    $storage = $this->entityTypeManager->getStorage('team_redemption');
    $redemption = $storage->load($redemptionId);
    /** @var \Drupal\Core\Entity\ContentEntityInterface $redemption */

    if (!$redemption || $redemption->get('status')->value !== 'pending') {
      return;
    }

    /** @var \Drupal\Core\Field\Plugin\Field\FieldType\EntityReferenceItem $uid_item */
    $uid_item = $redemption->get('uid')->first();
    $userId = (int) ($uid_item ? $uid_item->get('target_id')->getValue() : 0);
    $cost = (int) $redemption->get('credits_cost')->value;

    $redemption->set('status', 'approved');
    $redemption->set('approved_time', $this->time->getRequestTime());
    $redemption->save();

    $this->subtractCredits($userId, $cost, 'Redemption approved #' . $redemptionId);
  }

  /**
   * Reject a pending redemption.
   *
   * @param int $redemptionId
   *   The redemption entity ID.
   * @param string $reason
   *   The rejection reason.
   */
  public function rejectRedemption(int $redemptionId, string $reason = ''): void {
    $storage = $this->entityTypeManager->getStorage('team_redemption');
    $redemption = $storage->load($redemptionId);
    /** @var \Drupal\Core\Entity\ContentEntityInterface $redemption */

    if (!$redemption || $redemption->get('status')->value !== 'pending') {
      return;
    }

    $redemption->set('status', 'rejected');
    if ($reason) {
      $redemption->set('rejected_reason', $reason);
    }
    $redemption->save();
  }

}
