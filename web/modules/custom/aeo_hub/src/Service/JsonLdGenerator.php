<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

use Drupal\aeo_multihub\Service\HubResolverInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;

final class JsonLdGenerator implements JsonLdGeneratorInterface {

  public function __construct(
    private readonly LoggerChannelFactoryInterface $loggerFactory,
    private readonly HubResolverInterface $hubResolver,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly FileUrlGeneratorInterface $fileUrlGenerator,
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
      $hubId = $this->hubResolver->getHubId();

      $hub = $this->hubResolver->getHubEntity();
      // Fallback: load default hub directly via entity storage
      if (!$hub) {
        $hubs = $this->entityTypeManager->getStorage('aeo_hub')->loadByProperties(['hub_id' => $hubId]);
        $hub = !empty($hubs) ? reset($hubs) : NULL;
      }
      if (!$hub) {
        return [
          '@context' => 'https://schema.org',
          '@graph' => [],
        ];
      }

      $hubName = '';
      if ($hub->hasField('hub_name') && !$hub->get('hub_name')->isEmpty()) {
        $hubName = $hub->get('hub_name')->value;
      }

      $canonicalUrl = Url::fromRoute('<front>', [], ['absolute' => TRUE])->toString();

      $logoUrl = '';
      if ($hub->hasField('logo_path') && !$hub->get('logo_path')->isEmpty()) {
        $media = $hub->get('logo_path')->entity;
        if ($media && $media->hasField('field_media_image') && !$media->get('field_media_image')->isEmpty()) {
          $file = $media->get('field_media_image')->entity;
          if ($file) {
            $logoUrl = $this->fileUrlGenerator->generateAbsoluteString($file->getFileUri());
          }
        }
      }

      $socialFields = [
        'social_facebook',
        'social_instagram',
        'social_youtube',
        'social_linkedin',
        'social_tiktok',
        'social_twitter',
      ];

      $sameAs = [];
      foreach ($socialFields as $fieldName) {
        if ($hub->hasField($fieldName) && !$hub->get($fieldName)->isEmpty()) {
          $value = $hub->get($fieldName)->value;
          if ($value !== NULL && $value !== '') {
            $sameAs[] = $value;
          }
        }
      }

      $graph = [];
      $organization = [
        '@type' => 'Organization',
        'name' => $hubName,
        'url' => $canonicalUrl,
      ];

      if ($logoUrl !== '') {
        $organization['logo'] = $logoUrl;
      }

      if ($sameAs !== []) {
        $organization['sameAs'] = $sameAs;
      }

      $graph[] = $organization;

      $graph[] = [
        '@type' => 'WebSite',
        'name' => $hubName,
        'url' => $canonicalUrl,
        'potentialAction' => [
          '@type' => 'SearchAction',
          'target' => $canonicalUrl . 'search?q={search_term}',
          'query-input' => 'required name=search_term',
        ],
      ];

      return [
        '@context' => 'https://schema.org',
        '@graph' => $graph,
      ];
    }
    catch (\Throwable $e) {
      $this->loggerFactory->get('aeo_hub')->error('JSON-LD Site generation failed: @message', [
        '@message' => $e->getMessage(),
      ]);
      return [
        '@context' => 'https://schema.org',
        '@graph' => [],
      ];
    }
  }

}
