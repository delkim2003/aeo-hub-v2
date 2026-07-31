<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\aeo_hub\Service\ShopifyLockServiceInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

final class ShopifyWebhookController extends ControllerBase {

  public function __construct(
    private readonly ShopifyLockServiceInterface $shopifyLock,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('aeo_hub.shopify_lock'),
    );
  }

  public function receive(Request $request): JsonResponse {
    $domain = $request->headers->get('X-Shopify-Shop-Domain');
    if (!$domain) {
      \Drupal::logger('aeo_hub')->warning('Webhook received without X-Shopify-Shop-Domain header');
      return new JsonResponse(['error' => 'Missing X-Shopify-Shop-Domain header'], 400);
    }

    $hubs = \Drupal::entityTypeManager()->getStorage('aeo_hub')->loadByProperties(['shopify_domain' => $domain]);
    if (empty($hubs)) {
      \Drupal::logger('aeo_hub')->warning('No hub found for Shopify domain @domain', ['@domain' => $domain]);
      return new JsonResponse(['error' => 'Hub not found'], 404);
    }
    $hub = reset($hubs);

    $secret = $hub->get('shopify_api_secret')->value ?? '';
    if (!$secret) {
      \Drupal::logger('aeo_hub')->warning('Hub @id has no Shopify API secret configured', ['@id' => $hub->id()]);
      return new JsonResponse(['error' => 'Webhook not configured'], 500);
    }

    $payload = $request->getContent();

    $hmacHeader = $request->headers->get('X-Shopify-Hmac-Sha256');
    if (!$hmacHeader) {
      \Drupal::logger('aeo_hub')->warning('Webhook received without HMAC header for domain @domain', ['@domain' => $domain]);
      return new JsonResponse(['error' => 'Missing HMAC header'], 401);
    }

    $calculated = base64_encode(hash_hmac('sha256', $payload, $secret, true));
    if (!hash_equals($calculated, $hmacHeader)) {
      \Drupal::logger('aeo_hub')->warning('HMAC mismatch for Shopify domain @domain', ['@domain' => $domain]);
      return new JsonResponse(['error' => 'HMAC validation failed'], 401);
    }

    $topic = $request->headers->get('X-Shopify-Topic', '');
    if (!str_starts_with($topic, 'products/')) {
      \Drupal::logger('aeo_hub')->info('Ignored webhook topic @topic', ['@topic' => $topic]);
      return new JsonResponse(['status' => 'received'], 202);
    }

    $data = json_decode($payload, TRUE, 512, JSON_THROW_ON_ERROR);
    $shopifyId = $data['id'] ?? NULL;
    if (!$shopifyId) {
      return new JsonResponse(['error' => 'Missing product ID'], 400);
    }

    if (!$this->shopifyLock->acquire((string) $shopifyId)) {
      \Drupal::logger('aeo_hub')->warning('Lock conflict for Shopify product @shopify_id', [
        '@shopify_id' => $shopifyId,
      ]);
      return new JsonResponse(['error' => 'Conflict – product is already being processed'], 409);
    }

    try {
      if ($topic === 'products/create' || $topic === 'products/update') {
        $nodes = $this->entityTypeManager()->getStorage('node')->loadByProperties([
          'type' => 'product',
          'field_shopify_id' => $shopifyId,
        ]);
        if (!empty($nodes)) {
          $node = reset($nodes);
          \Drupal::logger('aeo_hub')->info('Shopify product update for @shopify_id, node @nid', [
            '@shopify_id' => $shopifyId,
            '@nid' => $node->id(),
          ]);
        }
        else {
          \Drupal::logger('aeo_hub')->info('Shopify product create for @shopify_id (new node)', [
            '@shopify_id' => $shopifyId,
          ]);
        }
      }

      if ($topic === 'products/delete') {
        $nodes = $this->entityTypeManager()->getStorage('node')->loadByProperties([
          'type' => 'product',
          'field_shopify_id' => $shopifyId,
        ]);
        if (!empty($nodes)) {
          $node = reset($nodes);
          \Drupal::logger('aeo_hub')->info('Shopify product delete for @shopify_id, node @nid', [
            '@shopify_id' => $shopifyId,
            '@nid' => $node->id(),
          ]);
        }
      }

      return new JsonResponse(['status' => 'received'], 202);
    }
    finally {
      $this->shopifyLock->release((string) $shopifyId);
    }
  }

}