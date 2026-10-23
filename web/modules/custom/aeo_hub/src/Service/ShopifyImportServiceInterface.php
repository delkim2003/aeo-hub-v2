<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

/**
 * Defines the Shopify import service interface.
 */
interface ShopifyImportServiceInterface {

  /**
   * Imports a product from Shopify.
   */
  public function importProduct(array $data, string $hubId): int;

  /**
   * Deletes a product from Shopify.
   */
  public function deleteProduct(int $shopifyId): void;

}
