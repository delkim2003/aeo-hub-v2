<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

use Drupal\aeo_multihub\Service\HubResolverInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;

final class SitemapGenerator implements SitemapGeneratorInterface {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly HubResolverInterface $hubResolver,
  ) {}

  public function generate(): string {
    $hubId = $this->hubResolver->getHubId();

    $query = $this->entityTypeManager->getStorage('node')->getQuery();
    $query->condition('status', 1)
      ->sort('changed', 'DESC')
      ->accessCheck(FALSE);

    if ($hubId !== 'default') {
      $query->condition('field_hub_reference', $hubId);
    }

    $nids = $query->execute();

    if (empty($nids)) {
      $nids = [];
    }

    $nodes = $this->entityTypeManager->getStorage('node')->loadMultiple($nids);

    $urls = [];

    foreach ($nodes as $node) {
      if (!$node->isPublished()) {
        continue;
      }

      $url = $node->toUrl('canonical', ['absolute' => TRUE])->toString();
      $lastmod = date('Y-m-d', (int) $node->getChangedTime());

      $urls[] = '  <url>'
        . '<loc>' . $url . '</loc>'
        . '<lastmod>' . $lastmod . '</lastmod>'
        . '</url>';
    }

    $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
      . "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n"
      . implode("\n", $urls) . "\n"
      . "</urlset>\n";

    return $xml;
  }

}