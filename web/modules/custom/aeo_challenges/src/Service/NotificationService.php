<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Mail\MailManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Service for sending email notifications.
 */
final class NotificationService implements NotificationServiceInterface {

  /**
   * The logger channel.
   *
   * @var \Psr\Log\LoggerInterface
   */
  private readonly LoggerInterface $logger;

  /**
   * Constructs a NotificationService.
   */
  public function __construct(
    private readonly MailManagerInterface $mailManager,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    LoggerInterface $logger,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly LanguageManagerInterface $languageManager,
  ) {
    $this->logger = $logger;
  }

  /**
   * {@inheritdoc}
   */
  public function notifyRedemptionApproved(int $userId, int $redemptionId): void {
    try {
      $params = [
        'redemption_id' => $redemptionId,
        'user_id' => $userId,
      ];
      $this->sendMail($userId, 'redemption_approved', $params);
    }
    catch (\Throwable $e) {
      $this->logger->error('Failed to send redemption_approved notification for user @uid: @message', [
        '@uid' => $userId,
        '@message' => $e->getMessage(),
      ]);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function notifyRedemptionRejected(int $userId, int $redemptionId): void {
    try {
      $params = [
        'redemption_id' => $redemptionId,
        'user_id' => $userId,
      ];
      $this->sendMail($userId, 'redemption_rejected', $params);
    }
    catch (\Throwable $e) {
      $this->logger->error('Failed to send redemption_rejected notification for user @uid: @message', [
        '@uid' => $userId,
        '@message' => $e->getMessage(),
      ]);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function notifyChallengeCompleted(int $userId, int $challengeId): void {
    try {
      $params = [
        'challenge_id' => $challengeId,
        'user_id' => $userId,
      ];
      $this->sendMail($userId, 'challenge_completed', $params);
    }
    catch (\Throwable $e) {
      $this->logger->error('Failed to send challenge_completed notification for user @uid: @message', [
        '@uid' => $userId,
        '@message' => $e->getMessage(),
      ]);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function notifyCreditGrantFailed(int $nodeId, int $challengeId, string $errorMessage): void {
    try {
      $params = [
        'node_id' => $nodeId,
        'challenge_id' => $challengeId,
        'error' => $errorMessage,
      ];
      $this->sendMail(1, 'credit_grant_failed', $params);
    }
    catch (\Throwable $e) {
      $this->logger->error('Failed to send credit_grant_failed notification for node @nid: @message', [
        '@nid' => $nodeId,
        '@message' => $e->getMessage(),
      ]);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function notifyAdmin(string $key, array $params = []): bool {
    return $this->sendMail(1, $key, $params);
  }

  /**
   * {@inheritdoc}
   */
  public function notifySite(string $key, array $params = []): bool {
    $to = (string) $this->configFactory->get('system.site')->get('mail');
    if ($to === '') {
      $this->logger->error('Mail @key nicht gesendet: system.site mail ist leer.', ['@key' => $key]);
      return FALSE;
    }
    return $this->deliver($to, $this->languageManager->getDefaultLanguage()->getId(), $key, $params);
  }

  /**
   * {@inheritdoc}
   */
  public function notifyUser(int $userId, string $key, array $params = []): void {
    $this->sendMail($userId, $key, $params);
  }

  /**
   * Sends a mail to a user.
   *
   * @param int $userId
   *   The recipient user ID.
   * @param string $key
   *   The mail key.
   * @param array $params
   *   Additional parameters for the mail.
   *
   * @return bool
   *   FALSE, wenn die Mail nicht versendet werden konnte.
   */
  private function sendMail(int $userId, string $key, array $params): bool {
    $account = $this->entityTypeManager->getStorage('user')->load((int) $userId);
    if (!$account) {
      $this->logger->error('Cannot send notification: user @uid not found.', [
        '@uid' => $userId,
      ]);
      return FALSE;
    }

    /** @var \Drupal\user\UserInterface $account */
    $langcode = $account->getPreferredLangcode();
    return $this->deliver((string) $account->getEmail(), $langcode, $key, $params);
  }

  /**
   * Hands a mail to the mail manager and logs a failed delivery.
   *
   * @param string $to
   *   The recipient address.
   * @param string $langcode
   *   The mail language.
   * @param string $key
   *   The mail key.
   * @param mixed[] $params
   *   Additional parameters for the mail.
   *
   * @return bool
   *   FALSE, wenn die Mail nicht versendet werden konnte.
   */
  private function deliver(string $to, string $langcode, string $key, array $params): bool {
    $result = $this->mailManager->mail('aeo_challenges', $key, $to, $langcode, $params);
    if (($result['result'] ?? NULL) === FALSE) {
      $this->logger->error('Mail @key fehlgeschlagen.', ['@key' => $key]);
      return FALSE;
    }
    return TRUE;
  }

}
