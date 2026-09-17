<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

/**
 *
 */
interface ShopifyImportServiceInterface {

  /**
   *
   */
  public function importProduct(array $data, string $hubId): int;

  /**
   *
   */
  public function deleteProduct(int $shopifyId): void;

}
