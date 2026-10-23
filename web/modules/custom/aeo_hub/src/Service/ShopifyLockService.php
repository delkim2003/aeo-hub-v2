<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

use Drupal\Core\Lock\LockBackendInterface;

/**
 * Provides a lock service for Shopify imports.
 */
final class ShopifyLockService implements ShopifyLockServiceInterface {

  public function __construct(
    private readonly LockBackendInterface $lock,
  ) {}

  /**
   * Acquires a lock for a Shopify product.
   */
  public function acquire(string $shopifyId, int $timeout = 30): bool {
    return $this->lock->acquire('aeo_shopify_import:' . $shopifyId, (float) $timeout);
  }

  /**
   * Releases a lock for a Shopify product.
   */
  public function release(string $shopifyId): void {
    $this->lock->release('aeo_shopify_import:' . $shopifyId);
  }

  /**
   * Waits for a lock on a Shopify product.
   */
  public function wait(string $shopifyId): bool {
    return $this->lock->wait('aeo_shopify_import:' . $shopifyId);
  }

}
