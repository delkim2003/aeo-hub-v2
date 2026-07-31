<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Plugin\QueueWorker;

use Drupal\Core\Queue\QueueWorkerBase;

/**
 * Processes Shopify product imports from the queue.
 *
 * @QueueWorker(
 *   id = "aeo_hub_shopify_import",
 *   title = "Shopify Import",
 *   cron = {"time" = 60}
 * )
 */
final class ShopifyImportWorker extends QueueWorkerBase {

  /**
   * {@inheritdoc}
   */
  public function processItem($data): void {
    \Drupal::service('aeo_hub.shopify_import')->importProduct($data['product'], $data['hub_id']);
  }

}