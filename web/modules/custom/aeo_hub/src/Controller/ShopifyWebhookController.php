<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Controller;

use Drupal\Core\Controller\ControllerBase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

final class ShopifyWebhookController extends ControllerBase {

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

    $topic = $request->headers->get('X-Shopify-Topic', '');

    if (!str_starts_with($topic, 'products/')) {
      \Drupal::logger('aeo_hub')->info('Ignored webhook topic @topic', ['@topic' => $topic]);
      return new JsonResponse(['status' => 'received'], 202);
    }

    $payload = $request->getContent();
    $data = json_decode($payload, TRUE, 512, JSON_THROW_ON_ERROR);

    switch ($topic) {
      case 'products/create':
      case 'products/update':
        $shopifyId = $data['id'] ?? NULL;
        if ($shopifyId) {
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
        break;

      case 'products/delete':
        $shopifyId = $data['id'] ?? NULL;
        if ($shopifyId) {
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
        break;
    }

    return new JsonResponse(['status' => 'received'], 202);
  }

}