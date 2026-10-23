<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

/**
 * Defines the lock service interface for Shopify imports.
 */
interface ShopifyLockServiceInterface {

  /**
   * Acquires a lock for a Shopify product.
   */
  public function acquire(string $shopifyId, int $timeout = 30): bool;

  /**
   * Releases a lock for a Shopify product.
   */
  public function release(string $shopifyId): void;

  /**
   * Waits for a lock on a Shopify product.
   */
  public function wait(string $shopifyId): bool;

}
