<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

/**
 *
 */
interface ChatBudgetServiceInterface {

  /**
   *
   */
  public function isAllowed(string $clientKey): bool;

  /**
   *
   */
  public function increment(string $clientKey, int $tokens): void;

  /**
   * @return array{today: int, today_limit: int, month: int, month_limit: int}
   */
  public function getUsage(): array;

}
