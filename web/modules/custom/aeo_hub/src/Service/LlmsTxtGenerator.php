<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

use Drupal\aeo_multihub\Service\HubResolverInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Url;

/**
 *
 */
final class LlmsTxtGenerator implements LlmsTxtGeneratorInterface {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly HubResolverInterface $hubResolver,
  ) {}

  /**
   *
   */
  public function generate(): string {
    $hubId = $this->hubResolver->getHubId();
    $hubName = $this->hubResolver->getHubName() ?: 'Default Hub';

    // Prefer footer_company_name for the title (matches visible site branding).
    $storage = $this->entityTypeManager->getStorage('aeo_hub');
    $hubs = $storage->loadByProperties(['hub_id' => $hubId]);
    $hub = !empty($hubs) ? reset($hubs) : NULL;
    /** @var \Drupal\aeo_multihub\Entity\Hub|null $hub */
    if ($hub && $hub->hasField('footer_company_name') && !$hub->get('footer_company_name')->isEmpty()) {
      $hubName = $hub->get('footer_company_name')->value;
    }
    elseif ($hub && $hub->hasField('hub_name') && !$hub->get('hub_name')->isEmpty()) {
      $hubName = $hub->get('hub_name')->value;
    }

    $lines = [];
    $lines[] = '# ' . $hubName . ' — llms.txt';
    $lines[] = '> AI-ready index for ' . $hubName;
    $lines[] = '';

    $lines[] = '## Structured Data';
    $lines[] = '- All pages include Schema.org JSON-LD (application/ld+json) in the HTML head.';
    $lines[] = '- Per-node JSON-LD: /jsonld/node/{nid} — site-wide graph: /jsonld.';
    $lines[] = '- Types exposed: Organization, WebSite, Product, BlogPosting, FAQPage, Offer, WebPage.';
    $lines[] = '';

    $lines[] = '## Core Pages';
    foreach ($this->getCorePages() as $page) {
      $lines[] = '- [' . $page['title'] . '](' . $page['url'] . ')';
    }
    $lines[] = '';

    $lines[] = '## Recent Blog Posts';
    $blogs = $this->getLatestNodes('blog', $hubId);
    if (empty($blogs)) {
      $lines[] = '_(No blog posts yet)_';
    }
    else {
      foreach ($blogs as $blog) {
        $lines[] = '- [' . $blog['title'] . '](' . $blog['url'] . ') — ' . $blog['description'];
      }
    }
    $lines[] = '';

    $lines[] = '## Products';
    $products = $this->getLatestNodes('product', $hubId);
    if (empty($products)) {
      $lines[] = '_(No products yet)_';
    }
    else {
      foreach ($products as $product) {
        $line = '- [' . $product['title'] . '](' . $product['url'] . ')';
        if ($product['price'] !== '' && $product['price'] !== '0.00') {
          $line .= ' — price: ' . $product['price'] . ' €';
        }
        $lines[] = $line;
      }
    }

    return implode("\n", $lines) . "\n";
  }

  /**
   * @return array<int, array{title: string, url: string}>
   */
  private function getCorePages(): array {
    $pages = [];

    $corePaths = [
      ['title' => 'Home', 'path' => '/'],
      ['title' => 'Blog', 'path' => '/blog'],
      ['title' => 'Produkte', 'path' => '/produkte'],
      ['title' => 'FAQ', 'path' => '/faq'],
      ['title' => 'Kontakt', 'path' => '/contact'],
    ];

    foreach ($corePaths as $page) {
      $pages[] = [
        'title' => $page['title'],
        'url' => Url::fromUserInput($page['path'], ['absolute' => TRUE])->toString(),
      ];
    }

    return $pages;
  }

  /**
   * @return array<int, array{title: string, url: string, description: string, price: string}>
   */
  private function getLatestNodes(string $type, string $hubId): array {
    $items = [];

    try {
      $query = $this->entityTypeManager->getStorage('node')->getQuery();
      $query->condition('type', $type)
        ->condition('status', 1)
        ->sort('created', 'DESC')
        ->range(0, 10)
        // Public llms.txt endpoint: list published nodes regardless of the
        // current user's permissions (AI crawlers must see all content).
        ->accessCheck(FALSE);

      if ($hubId !== 'default') {
        $query->condition('field_hub_reference', $hubId);
      }
      else {
        // Default-Hub: nur Nodes ohne Hub-Referenz ODER mit 'default'-Referenz.
        $or = $query->orConditionGroup();
        $or->notExists('field_hub_reference');
        $or->condition('field_hub_reference', 'default');
        $query->condition($or);
      }

      $nids = $query->execute();

      if (empty($nids)) {
        return $items;
      }

      $nodes = $this->entityTypeManager->getStorage('node')->loadMultiple($nids);

      /** @var \Drupal\node\NodeInterface $node */
      foreach ($nodes as $node) {
        $url = $node->toUrl('canonical', ['absolute' => TRUE])->toString();

        $description = '';
        if ($node->hasField('body') && !$node->get('body')->isEmpty()) {
          $bodyValue = $node->get('body')->getValue();
          $raw = strip_tags($bodyValue[0]['value'] ?? '');
          $description = mb_strlen($raw) > 150
            ? mb_substr($raw, 0, 147) . '...'
            : $raw;
        }

        $price = '';
        if ($type === 'product' && $node->hasField('field_shopify_price') && !$node->get('field_shopify_price')->isEmpty()) {
          $price = $node->get('field_shopify_price')->value;
        }

        $items[] = [
          'title' => $node->getTitle(),
          'url' => $url,
          'description' => $description,
          'price' => $price,
        ];
      }
    }
    catch (\Throwable) {
    }

    return $items;
  }

}
