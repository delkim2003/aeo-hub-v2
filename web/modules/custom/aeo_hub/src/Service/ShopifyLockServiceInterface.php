<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

/**
 *
 */
interface ShopifyLockServiceInterface {

  /**
   *
   */
  public function acquire(string $shopifyId, int $timeout = 30): bool;

  /**
   *
   */
  public function release(string $shopifyId): void;

  /**
   *
   */
  public function wait(string $shopifyId): bool;

}
