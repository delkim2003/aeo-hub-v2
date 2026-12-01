<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\State\StateInterface;
use Drupal\aeo_multihub\Service\HubResolverInterface;
use Drupal\aeo_multihub\Service\ProductHubMapperInterface;

/**
 * Imports products from Shopify.
 */
final class ShopifyImportService implements ShopifyImportServiceInterface {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ShopifyLockServiceInterface $shopifyLock,
    private readonly HubResolverInterface $hubResolver,
    private readonly LoggerChannelFactoryInterface $loggerFactory,
    private readonly StateInterface $state,
    private readonly ProductHubMapperInterface $productHubMapper,
  ) {}

  /**
   * Imports a single product from Shopify.
   */
  public function importProduct(array $data, string $hubId): int {
    $shopifyId = (string) $data['id'];

    if (strtolower($data['status'] ?? '') !== 'active') {
      // Regel (Import-Pipeline): nicht aktive Produkte (draft/archived) duerfen
      // nicht auf dem Hub bleiben — der Alt-Node wuerde auf einen nicht
      // gelisteten Shop-Eintrag zeigen. Bestehenden Node entfernen wie im
      // B2B-/Unlisted-Zweig, statt nur zu skippen.
      $this->deleteProduct((int) $shopifyId);
      $this->loggerFactory->get('aeo_hub')->notice('Skipping non-active product @shopify_id (status: @status), existing node removed.', [
        '@shopify_id' => $shopifyId,
        '@status' => $data['status'] ?? 'unknown',
      ]);
      return 0;
    }

    // B2B-Schutzregel (Philipp 19.11.2026, absolut): Großhandelspreise/B2B-Inhalte
    // duerfen NIEMALS auf den Hub. B2B-Only-Produkte (Tag) und nicht gelistete
    // Produkte (published_at leer = nicht im Online Store) werden uebersprungen;
    // bestehende Nodes werden entfernt (z.B. nach Unpublish).
    $rawTags = $data['tags'] ?? [];
    $tagString = strtolower(is_array($rawTags) ? implode(',', $rawTags) : (string) $rawTags);
    if (str_contains($tagString, 'b2b-only') || ($data['published_at'] ?? '') === '') {
      $this->deleteProduct((int) $shopifyId);
      $this->loggerFactory->get('aeo_hub')->notice('Skipping B2B-only or unlisted product @shopify_id (never on hub).', [
        '@shopify_id' => $shopifyId,
      ]);
      return 0;
    }

    if (!$this->shopifyLock->acquire($shopifyId)) {
      $nodes = $this->entityTypeManager->getStorage('node')->loadByProperties([
        'type' => 'product',
        'field_shopify_id' => $shopifyId,
      ]);
      if (!empty($nodes)) {
        return (int) reset($nodes)->id();
      }
      return 0;
    }

    try {
      $nodes = $this->entityTypeManager->getStorage('node')->loadByProperties([
        'type' => 'product',
        'field_shopify_id' => $shopifyId,
      ]);

      if (!empty($nodes)) {
        /** @var \Drupal\node\NodeInterface $node */
        $node = reset($nodes);
      }
      else {
        /** @var \Drupal\node\NodeInterface $node */
        $node = $this->entityTypeManager->getStorage('node')->create([
          'type' => 'product',
        ]);
      }

      $node->set('title', $data['title'] ?? '');
      $node->set('field_shopify_id', $data['id'] ?? '');
      $node->set('field_shopify_handle', $data['handle'] ?? '');
      $node->set('field_shopify_vendor', $data['vendor'] ?? '');
      $node->set('field_shopify_product_type', $data['product_type'] ?? '');
      $node->set('field_shopify_price', $data['variants'][0]['price'] ?? '');
      $node->set('field_shopify_compare_at_price', $data['variants'][0]['compare_at_price'] ?? '');
      $node->set('field_shopify_status', $data['status'] ?? '');
      // Shopify REST liefert tags als Komma-String (nur GraphQL kennt Arrays).
      $tags = $data['tags'] ?? [];
      $node->set('field_shopify_tags', is_array($tags) ? implode(',', $tags) : (string) $tags);
      $node->set('field_shopify_updated_at', $data['updated_at'] ?? '');
      $node->set('field_shopify_image_url', $data['image']['src'] ?? '');
      $node->set('field_shopify_variants_json', json_encode($data['variants'] ?? [], JSON_THROW_ON_ERROR));
      $node->set('field_shopify_options_json', json_encode($data['options'] ?? [], JSON_THROW_ON_ERROR));
      $node->set('field_shopify_body_html', $data['body_html'] ?? '');
      $node->set('field_hub_reference', $hubId);

      $node->save();

      if ($hubId === 'default') {
        $mappedHubId = $this->productHubMapper->mapProduct($node, TRUE);
        if ($mappedHubId === NULL) {
          $this->loggerFactory->get('aeo_hub')->notice('Product @id remains in default hub (no sub-hub match).', [
            '@id' => $node->id(),
          ]);
        }
      }

      $this->state->set('aeo_hub.last_sync', time());

      return (int) $node->id();
    }
    finally {
      $this->shopifyLock->release($shopifyId);
    }
  }

  /**
   * Deletes a product from Shopify.
   */
  public function deleteProduct(int $shopifyId): void {
    $nodes = $this->entityTypeManager->getStorage('node')->loadByProperties([
      'type' => 'product',
      'field_shopify_id' => $shopifyId,
    ]);

    if (!empty($nodes)) {
      $node = reset($nodes);
      $node->delete();
    }
  }

}
