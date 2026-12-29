<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Service;

/**
 * Interface for the notification service.
 */
interface NotificationServiceInterface {

  /**
   * Sends a notification that a redemption was approved.
   *
   * @param int $userId
   *   The user ID who owns the redemption.
   * @param int $redemptionId
   *   The redemption entity ID.
   */
  public function notifyRedemptionApproved(int $userId, int $redemptionId): void;

  /**
   * Sends a notification that a redemption was rejected.
   *
   * @param int $userId
   *   The user ID who owns the redemption.
   * @param int $redemptionId
   *   The redemption entity ID.
   */
  public function notifyRedemptionRejected(int $userId, int $redemptionId): void;

  /**
   * Sends a notification that a challenge was completed.
   *
   * @param int $userId
   *   The user ID who completed the challenge.
   * @param int $challengeId
   *   The challenge entity ID.
   */
  public function notifyChallengeCompleted(int $userId, int $challengeId): void;

  /**
   * Sends a failure notification to the admin (Philipp, user 1).
   *
   * @param int $nodeId
   *   The node ID whose credit grant failed.
   * @param int $challengeId
   *   The challenge entity ID.
   * @param string $errorMessage
   *   The error message to include in the mail.
   */
  public function notifyCreditGrantFailed(int $nodeId, int $challengeId, string $errorMessage): void;

  /**
   * Sends a notification mail to the admin (Philipp, user 1).
   *
   * @param string $key
   *   The mail key (see hook_mail() in aeo_challenges.module).
   * @param array $params
   *   Additional parameters for the mail.
   *
   * @return bool
   *   FALSE, wenn die Mail nicht versendet werden konnte.
   */
  public function notifyAdmin(string $key, array $params = []): bool;

  /**
   * Sends a notification mail to the site address (system.site mail).
   *
   * The params must not contain personal data.
   *
   * @param string $key
   *   The mail key (see hook_mail() in aeo_challenges.module).
   * @param mixed[] $params
   *   Additional parameters for the mail.
   *
   * @return bool
   *   FALSE, wenn die Mail nicht versendet werden konnte.
   */
  public function notifySite(string $key, array $params = []): bool;

  /**
   * Sends a notification mail to a user.
   *
   * @param int $userId
   *   The recipient user ID.
   * @param string $key
   *   The mail key (see hook_mail() in aeo_challenges.module).
   * @param array $params
   *   Additional parameters for the mail.
   */
  public function notifyUser(int $userId, string $key, array $params = []): void;

}
