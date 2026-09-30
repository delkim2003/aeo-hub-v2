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
    $storage = $this->entityTypeManager->getStorage('team_credit');
    $entity = $storage->create([
      'user_id' => $userId,
      'challenge_id' => $challengeId,
      'amount' => $amount,
      'source' => $description ?: 'challenge:' . $challengeId,
      'expires_at' => $this->time->getRequestTime() + 31536000,
    ]);
    $entity->save();
  }

  /**
   * {@inheritdoc}
   */
  public function subtractCredits(int $userId, int $amount, string $description = ''): bool {
    $balance = $this->getBalance($userId);
    if ($balance < $amount) {
      return FALSE;
    }

    $storage = $this->entityTypeManager->getStorage('team_credit');
    $query = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('user_id', $userId)
      ->condition('amount', 0, '>')
      ->condition('expires_at', $this->time->getRequestTime(), '>')
      ->sort('created', 'ASC');
    $ids = $query->execute();

    if (empty($ids)) {
      return FALSE;
    }

    $entities = $storage->loadMultiple($ids);
    $remaining = $amount;

    foreach ($entities as $entity) {
      /** @var \Drupal\Core\Entity\ContentEntityInterface $entity */
      if ($remaining <= 0) {
        break;
      }

      $recordAmount = (int) $entity->get('amount')->value;

      if ($recordAmount <= $remaining) {
        $remaining -= $recordAmount;
        $entity->set('amount', 0);
        $entity->save();
      }
      else {
        $entity->set('amount', $recordAmount - $remaining);
        $entity->save();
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
    $query = $this->database->select('team_credit', 'c');
    $query->condition('expires_at', $expiryTimestamp, '<=');
    $query->condition('amount', 0, '>');
    $query->addExpression('COUNT(*)', 'cnt');
    $result = $query->execute()->fetchField();

    return (int) $result;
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
