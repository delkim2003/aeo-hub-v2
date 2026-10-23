<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

/**
 * Defines the chat budget service interface.
 */
interface ChatBudgetServiceInterface {

  /**
   * Checks if a client is allowed to send a message.
   */
  public function isAllowed(string $clientKey): bool;

  /**
   * Increments the token usage for a client.
   */
  public function increment(string $clientKey, int $tokens): void;

  /**
   * Returns current usage statistics.
   *
   * @return array{today: int, today_limit: int, month: int, month_limit: int}
   *   The usage data.
   */
  public function getUsage(): array;

}
