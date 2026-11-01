<?php

declare(strict_types=1);

namespace Drupal\aeo_multihub\Controller;

use Drupal\Core\Controller\ControllerBase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Controller for collection (product type) pages.
 */
class CollectionController extends ControllerBase {

  /**
   * The hub resolver service.
   *
   * @var \Drupal\aeo_multihub\Service\HubResolverInterface
   */
  protected $hubResolver;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    $instance = parent::create($container);
    $instance->hubResolver = $container->get('aeo_multihub.hub_resolver');
    return $instance;
  }

  /**
   * Returns the active hub ID.
   */
  protected function loadHub(): string {
    return $this->hubResolver->getHubId();
  }

  /**
   * Renders the collection overview page.
   *
   * Groups published products of the current hub by field_shopify_product_type
   * and displays them as a card grid with product counts.
   */
  public function overview(): array {
    $hubId = $this->loadHub();

    $query = $this->entityTypeManager()->getStorage('node')->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', 'product')
      ->condition('status', 1);

    if ($hubId === 'default') {
      $or = $query->orConditionGroup()
        ->condition('field_hub_reference', 'default')
        ->condition('field_hub_reference', NULL, 'IS NULL');
      $query->condition($or);
    }
    else {
      $query->condition('field_hub_reference', $hubId);
    }

    $nids = $query->execute();
    $nodes = $nids ? $this->entityTypeManager()->getStorage('node')->loadMultiple($nids) : [];

    $grouped = [];
    foreach ($nodes as $node) {
      if ($node->hasField('field_shopify_product_type') && !$node->get('field_shopify_product_type')->isEmpty()) {
        $type = $node->get('field_shopify_product_type')->value;
      }
      else {
        continue;
      }

      $key = strtolower($type);
      if (!isset($grouped[$key])) {
        $grouped[$key] = [
          'title' => $type,
          'machine_name' => strtolower(preg_replace('/[^a-z0-9]+/i', '-', $type)),
          'count' => 0,
          'image_url' => '',
        ];
      }

      $grouped[$key]['count']++;

      if ($grouped[$key]['image_url'] === '' && $node->hasField('field_shopify_image_url') && !$node->get('field_shopify_image_url')->isEmpty()) {
        $grouped[$key]['image_url'] = $node->get('field_shopify_image_url')->value;
      }
    }

    $collections = array_values($grouped);

    return [
      '#theme' => 'aeo_collection_overview',
      '#collections' => $collections,
      '#cache' => [
        'keys' => ['aeo_collection_overview', $hubId],
        'contexts' => ['url.site', 'hub'],
      ],
    ];
  }

  /**
   * Renders the collection detail page for a specific product type.
   *
   * @param string $type
   *   The machine_name of the product type (sanitized slug).
   *
   * @throws \Symfony\Component\HttpKernel\Exception\NotFoundHttpException
   *   If the type parameter is invalid or no products match.
   */
  public function detail(string $type): array {
    if (!preg_match('/^[a-z0-9-]{1,64}$/', $type)) {
      throw new NotFoundHttpException();
    }

    $hubId = $this->loadHub();

    $query = $this->entityTypeManager()->getStorage('node')->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', 'product')
      ->condition('status', 1);

    if ($hubId === 'default') {
      $or = $query->orConditionGroup()
        ->condition('field_hub_reference', 'default')
        ->condition('field_hub_reference', NULL, 'IS NULL');
      $query->condition($or);
    }
    else {
      $query->condition('field_hub_reference', $hubId);
    }

    $nids = $query->execute();
    $nodes = $nids ? $this->entityTypeManager()->getStorage('node')->loadMultiple($nids) : [];

    $products = [];
    $title = '';

    foreach ($nodes as $node) {
      if ($node->hasField('field_shopify_product_type') && !$node->get('field_shopify_product_type')->isEmpty()) {
        $nodeType = $node->get('field_shopify_product_type')->value;
      }
      else {
        continue;
      }

      if (strtolower(preg_replace('/[^a-z0-9]+/i', '-', $nodeType)) !== $type) {
        continue;
      }

      if ($title === '') {
        $title = $nodeType;
      }

      $item = [
        'title' => $node->getTitle(),
        'url' => $node->toUrl()->toString(),
        'price' => '',
        'image_url' => '',
      ];

      if ($node->hasField('field_shopify_price') && !$node->get('field_shopify_price')->isEmpty()) {
        $item['price'] = $node->get('field_shopify_price')->value;
      }

      if ($node->hasField('field_shopify_image_url') && !$node->get('field_shopify_image_url')->isEmpty()) {
        $item['image_url'] = $node->get('field_shopify_image_url')->value;
      }

      $products[] = $item;
    }

    if (empty($products)) {
      throw new NotFoundHttpException();
    }

    return [
      '#theme' => 'aeo_collection_detail',
      '#title' => $title,
      '#products' => $products,
    ];
  }

}
