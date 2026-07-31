<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\node\NodeInterface;

final class JsonLdGenerator implements JsonLdGeneratorInterface {

  public function __construct(
    private readonly LoggerChannelFactoryInterface $loggerFactory,
  ) {}

  public function generateProductJsonLd(NodeInterface $node): array {
    if ($node->bundle() !== 'product') {
      return [];
    }

    try {
      $canonicalUrl = $node->toUrl('canonical', ['absolute' => TRUE])->toString();

      $body = '';
      if ($node->hasField('body') && !$node->get('body')->isEmpty()) {
        $bodyValue = $node->get('body')->getValue();
        $body = strip_tags($bodyValue[0]['value'] ?? '');
      }

      $imageUrl = '';
      if (!$node->get('field_shopify_image_url')->isEmpty()) {
        $imageUrl = $node->get('field_shopify_image_url')->value;
      }

      $shopifyId = '';
      if (!$node->get('field_shopify_id')->isEmpty()) {
        $shopifyId = $node->get('field_shopify_id')->value;
      }

      $vendor = '';
      if (!$node->get('field_shopify_vendor')->isEmpty()) {
        $vendor = $node->get('field_shopify_vendor')->value;
      }

      $price = '';
      if (!$node->get('field_shopify_price')->isEmpty()) {
        $price = $node->get('field_shopify_price')->value;
      }

      $status = '';
      if (!$node->get('field_shopify_status')->isEmpty()) {
        $status = $node->get('field_shopify_status')->value;
      }

      $availability = (strtolower($status) === 'active')
        ? 'https://schema.org/InStock'
        : 'https://schema.org/OutOfStock';

      $jsonLd = [
        '@context' => 'https://schema.org',
        '@type' => 'Product',
        'name' => $node->getTitle(),
        'description' => $body,
        'image' => $imageUrl,
        'sku' => $shopifyId,
        'offers' => [
          '@type' => 'Offer',
          'price' => $price,
          'priceCurrency' => 'EUR',
          'availability' => $availability,
          'url' => $canonicalUrl,
        ],
      ];

      if ($vendor !== '') {
        $jsonLd['brand'] = [
          '@type' => 'Brand',
          'name' => $vendor,
        ];
      }

      if ($node->hasField('field_aggregate_rating') && !$node->get('field_aggregate_rating')->isEmpty()) {
        $jsonLd['aggregateRating'] = [
          '@type' => 'AggregateRating',
          '@note' => 'STUB – field exists, value pending review',
        ];
      }

      $jsonLd['shippingDetails'] = [
        '@type' => 'OfferShippingDetails',
        '@note' => 'STUB – shipping details pending',
      ];

      return $jsonLd;
    }
    catch (\Throwable $e) {
      $this->loggerFactory->get('aeo_hub')->error('JSON-LD Product generation failed for node @nid: @message', [
        '@nid' => $node->id(),
        '@message' => $e->getMessage(),
      ]);
      return [];
    }
  }

  public function generateSiteJsonLd(): array {
    try {
      return [
        '@context' => 'https://schema.org',
        '@graph' => [],
      ];
    }
    catch (\Throwable $e) {
      $this->loggerFactory->get('aeo_hub')->error('JSON-LD Site generation failed: @message', [
        '@message' => $e->getMessage(),
      ]);
      return [];
    }
  }

}
