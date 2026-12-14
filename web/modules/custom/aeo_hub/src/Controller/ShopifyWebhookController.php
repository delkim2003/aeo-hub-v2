<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\Queue\QueueFactory;
use Drupal\aeo_hub\Service\ShopifyImportServiceInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Handles Shopify webhook requests.
 */
final class ShopifyWebhookController extends ControllerBase {

  public function __construct(
    private readonly ShopifyImportServiceInterface $shopifyImport,
    private readonly QueueFactory $queueFactory,
    private readonly FloodInterface $flood,
  ) {}

  /**
   * Creates a new controller instance.
   */
  public static function create(ContainerInterface $container): static {
    $instance = new static(
      $container->get('aeo_hub.shopify_import'),
      $container->get('queue'),
      $container->get('flood'),
    );
    $instance->setLoggerFactory($container->get('logger.factory'));
    $instance->entityTypeManager = $container->get('entity_type.manager');
    return $instance;
  }

  /**
   * Receives and processes a Shopify webhook.
   */
  public function receive(Request $request): JsonResponse {
    // Rate limiting: max 120 requests per minute per client IP.
    // High threshold to accommodate Shopify retries.
    $ip = $request->getClientIp();
    if (!$this->flood->isAllowed('aeo_shopify_webhook', 120, 60, $ip)) {
      return new JsonResponse(['error' => 'Too many requests'], 429);
    }
    $this->flood->register('aeo_shopify_webhook', 60, $ip);
    // Route restricted to POST via routing YAML; explicit guard for D11.4 method-check bypass.
    if (!$request->isMethod('POST')) {
      return new JsonResponse(['error' => 'Method not allowed'], 405);
    }
    $domain = $request->headers->get('X-Shopify-Shop-Domain');
    if (!$domain) {
      $this->getLogger('aeo_hub')->warning('Webhook received without X-Shopify-Shop-Domain header');
      return new JsonResponse(['error' => 'Missing X-Shopify-Shop-Domain header'], 400);
    }

    $query = $this->entityTypeManager->getStorage('aeo_hub')->getQuery()
      ->accessCheck(FALSE);
    $or = $query->orConditionGroup()
      ->condition('shopify_shop_domain', $domain)
      ->condition('shopify_domain', $domain);
    $hub_ids = $query->condition($or)->execute();
    $hubs = $this->entityTypeManager->getStorage('aeo_hub')->loadMultiple($hub_ids);
    if (empty($hubs)) {
      $this->getLogger('aeo_hub')->warning('No hub found for Shopify domain @domain', ['@domain' => $domain]);
      return new JsonResponse(['error' => 'Hub not found'], 404);
    }
    $hub = reset($hubs);
    // Bei Mehrfach-Treffer (gleiche Domain auf mehreren Hubs) IMMER den
    // default-Hub nehmen — der ProductHubMapper verteilt von dort auf Sub-Hubs.
    $hub = $hubs['default'] ?? $hub;
    /** @var \Drupal\Core\Entity\ContentEntityInterface $hub */

    $secret = $hub->get('shopify_api_secret')->value ?? '';
    if (!$secret) {
      $this->getLogger('aeo_hub')->warning('Hub @id has no Shopify API secret configured', ['@id' => $hub->id()]);
      return new JsonResponse(['error' => 'Webhook not configured'], 500);
    }

    $payload = $request->getContent();

    $hmacHeader = $request->headers->get('X-Shopify-Hmac-Sha256');
    if (!$hmacHeader) {
      $this->getLogger('aeo_hub')->warning('Webhook received without HMAC header for domain @domain', ['@domain' => $domain]);
      return new JsonResponse(['error' => 'Missing HMAC header'], 401);
    }

    $calculated = base64_encode(hash_hmac('sha256', $payload, $secret, TRUE));
    if (!hash_equals($calculated, $hmacHeader)) {
      $this->getLogger('aeo_hub')->warning('HMAC mismatch for Shopify domain @domain', ['@domain' => $domain]);
      return new JsonResponse(['error' => 'HMAC validation failed'], 401);
    }

    $topic = $request->headers->get('X-Shopify-Topic', '');
    if (!str_starts_with($topic, 'products/')) {
      $this->getLogger('aeo_hub')->info('Ignored webhook topic @topic', ['@topic' => $topic]);
      return new JsonResponse(['status' => 'received'], 202);
    }

    try {
      $data = json_decode($payload, TRUE, 512, JSON_THROW_ON_ERROR);
      $shopifyId = $data['id'] ?? NULL;
      if (!$shopifyId) {
        return new JsonResponse(['error' => 'Missing product ID'], 400);
      }

      if ($topic === 'products/create' || $topic === 'products/update') {
        $this->queueFactory->get('aeo_hub_shopify_import')->createItem([
          'product' => $data,
          'hub_id' => $hub->id(),
        ]);
        $this->getLogger('aeo_hub')->info('Enqueued Shopify product @shopify_id for import', [
          '@shopify_id' => $shopifyId,
        ]);
      }

      if ($topic === 'products/delete') {
        $this->shopifyImport->deleteProduct((int) $shopifyId);
        $this->getLogger('aeo_hub')->info('Deleted Shopify product @shopify_id', [
          '@shopify_id' => $shopifyId,
        ]);
      }

      return new JsonResponse(['status' => 'received'], 202);
    }
    catch (\JsonException $e) {
      return new JsonResponse(['error' => 'Invalid JSON payload'], 400);
    }
  }

}
