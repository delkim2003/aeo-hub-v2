<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Plugin\QueueWorker;

use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Queue\QueueWorkerBase;
use Drupal\aeo_hub\Service\ShopifyImportServiceInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Processes Shopify product imports from the queue.
 *
 * @QueueWorker(
 *   id = "aeo_hub_shopify_import",
 *   title = "Shopify Import",
 *   cron = {"time" = 60}
 * )
 */
final class ShopifyImportWorker extends QueueWorkerBase implements ContainerFactoryPluginInterface {

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    private readonly ShopifyImportServiceInterface $shopifyImport,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * Processes a Shopify import queue item.
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('aeo_hub.shopify_import'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function processItem($data): void {
    $this->shopifyImport->importProduct($data['product'], $data['hub_id']);
  }

}
