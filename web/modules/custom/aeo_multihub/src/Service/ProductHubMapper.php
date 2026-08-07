<?php

declare(strict_types=1);

namespace Drupal\aeo_multihub\Service;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\node\NodeInterface;

/**
 * Maps product nodes to Hub entities based on category_mapping rules.
 */
final class ProductHubMapper implements ProductHubMapperInterface {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly LoggerChannelFactoryInterface $loggerFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function mapProduct(NodeInterface $product, bool $force = FALSE): ?string {
    if (!$force && !$product->get('field_hub_reference')->isEmpty()) {
      return NULL;
    }

    $storage = $this->entityTypeManager->getStorage('aeo_hub');
    $hubs = $storage->loadMultiple();

    $candidates = [];
    foreach ($hubs as $hub) {
      if (!$hub->hasField('category_mapping') || $hub->get('category_mapping')->isEmpty()) {
        continue;
      }
      $hubId = $hub->id();
      if ($hubId !== NULL && $hubId !== '') {
        $candidates[$hubId] = $hub;
      }
    }
    ksort($candidates);

    $productType = $product->hasField('field_shopify_product_type')
      ? trim((string) ($product->get('field_shopify_product_type')->value ?? ''))
      : '';

    $tagsRaw = $product->hasField('field_shopify_tags')
      ? (string) ($product->get('field_shopify_tags')->value ?? '')
      : '';

    $productTags = $tagsRaw !== ''
      ? array_map('trim', explode(',', $tagsRaw))
      : [];

    $logger = $this->loggerFactory->get('aeo_hub');

    foreach ($candidates as $hubId => $hub) {
      $raw = $hub->get('category_mapping')->value;
      if (!\json_validate($raw)) {
        $logger->error('Invalid category_mapping JSON for hub @hub', ['@hub' => $hubId]);
        continue;
      }

      $mapping = \json_decode($raw, TRUE);
      if (!\is_array($mapping)) {
        continue;
      }

      $mappedProductTypes = isset($mapping['product_types']) && \is_array($mapping['product_types'])
        ? $mapping['product_types']
        : [];
      $mappedTags = isset($mapping['tags']) && \is_array($mapping['tags'])
        ? $mapping['tags']
        : [];

      if ($productType !== '') {
        foreach ($mappedProductTypes as $key) {
          if (\mb_strtolower((string) $key) === \mb_strtolower($productType)) {
            $product->set('field_hub_reference', $hubId);
            $product->set('field_category_chip', (string) $key);
            $product->save();
            return $hubId;
          }
        }
      }

      if ($productTags !== []) {
        foreach ($mappedTags as $key) {
          foreach ($productTags as $tag) {
            if (\preg_match('/\b' . \preg_quote((string) $key, '/') . '\b/i', $tag)) {
              $product->set('field_hub_reference', $hubId);
              $product->set('field_category_chip', (string) $key);
              $product->save();
              return $hubId;
            }
          }
        }
      }
    }

    $logger->notice('No hub match for product @id', ['@id' => $product->id()]);
    return NULL;
  }

}