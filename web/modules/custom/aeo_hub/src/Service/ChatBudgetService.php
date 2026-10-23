<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Site\Settings;
use Drupal\Core\State\StateInterface;
use Psr\Log\LoggerInterface;

/**
 * Provides chat budget tracking and enforcement.
 */
final class ChatBudgetService implements ChatBudgetServiceInterface {

  /**
   * The logger.
   *
   * @var \Psr\Log\LoggerInterface
   */
  private readonly LoggerInterface $logger;

  public function __construct(
    private readonly StateInterface $state,
    private readonly ConfigFactoryInterface $configFactory,
    LoggerInterface $logger,
  ) {
    $this->logger = $logger;
  }

  /**
   * Pseudonymisierter Key-Hash: SHA-256+HMAC mit Drupal-Hash-Salt (MD5 war gebrochen — Audit S-P1.3).
   *
   * @return string
   *   The hashed key.
   */
  private function hashKey(string $clientKey): string {
    $salt = (string) Settings::get('hash_salt', '');
    return substr(hash_hmac('sha256', $clientKey, $salt), 0, 16);
  }

  /**
   * Checks if a client is under the budget limit.
   */
  public function isAllowed(string $clientKey): bool {
    try {
      $config = $this->configFactory->get('aeo_hub.settings');
      $ipDailyLimit = (int) ($config->get('chat_budget_ip_daily') ?: 5000);
      $globalDailyLimit = (int) ($config->get('chat_budget_global_daily') ?: 100000);
      $globalMonthlyLimit = (int) ($config->get('chat_budget_global_monthly') ?: 1000000);

      $date = date('Ymd');
      $month = date('Ym');

      $hash = $this->hashKey($clientKey);
      $ipKey = 'aeo_chat_budget_' . $date . '_' . $hash;
      $globalDayKey = 'aeo_chat_budget_global_' . $date;
      $globalMonthKey = 'aeo_chat_budget_month_' . $month;

      $ipUsed = (int) $this->state->get($ipKey, 0);
      $globalDayUsed = (int) $this->state->get($globalDayKey, 0);
      $globalMonthUsed = (int) $this->state->get($globalMonthKey, 0);

      if ($ipUsed >= $ipDailyLimit) {
        return FALSE;
      }
      if ($globalDayUsed >= $globalDailyLimit) {
        return FALSE;
      }
      if ($globalMonthUsed >= $globalMonthlyLimit) {
        return FALSE;
      }

      return TRUE;
    }
    catch (\Throwable $e) {
      // Fail-open + Log: State-Ausfall darf den Chat nicht hart abschalten.
      $this->logger->error('Chat-Budget isAllowed fehlgeschlagen (fail-open): @msg', ['@msg' => $e->getMessage()]);
      return TRUE;
    }
  }

  /**
   * Increments the token counter for a client.
   */
  public function increment(string $clientKey, int $tokens): void {
    try {
      $date = date('Ymd');
      $month = date('Ym');

      $hash = $this->hashKey($clientKey);
      $ipKey = 'aeo_chat_budget_' . $date . '_' . $hash;
      $globalDayKey = 'aeo_chat_budget_global_' . $date;
      $globalMonthKey = 'aeo_chat_budget_month_' . $month;

      $this->state->set($ipKey, (int) $this->state->get($ipKey, 0) + $tokens);
      $this->state->set($globalDayKey, (int) $this->state->get($globalDayKey, 0) + $tokens);
      $this->state->set($globalMonthKey, (int) $this->state->get($globalMonthKey, 0) + $tokens);
    }
    catch (\Throwable $e) {
      // Log-only: Inkrement darf nach erfolgreichem LLM-Call keinen 500 ausloesen.
      $this->logger->error('Chat-Budget increment fehlgeschlagen: @msg', ['@msg' => $e->getMessage()]);
    }
  }

  /**
   * Returns current usage statistics.
   */
  public function getUsage(): array {
    $config = $this->configFactory->get('aeo_hub.settings');
    $globalDailyLimit = (int) ($config->get('chat_budget_global_daily') ?: 100000);
    $globalMonthlyLimit = (int) ($config->get('chat_budget_global_monthly') ?: 1000000);

    $date = date('Ymd');
    $month = date('Ym');

    $globalDayKey = 'aeo_chat_budget_global_' . $date;
    $globalMonthKey = 'aeo_chat_budget_month_' . $month;

    return [
      'today' => (int) $this->state->get($globalDayKey, 0),
      'today_limit' => $globalDailyLimit,
      'month' => (int) $this->state->get($globalMonthKey, 0),
      'month_limit' => $globalMonthlyLimit,
    ];
  }

}
