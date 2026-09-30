<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

use Drupal\aeo_multihub\Service\HubResolverInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Url;

/**
 *
 */
final class SitemapGenerator implements SitemapGeneratorInterface {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly HubResolverInterface $hubResolver,
  ) {}

  /**
   *
   */
  public function generate(): string {
    $urls = [];

    $urls[] = $this->buildOverviewUrl(
      Url::fromRoute('<front>', [], ['absolute' => TRUE])->toString(),
      '1.0',
      'daily'
    );
    // Blog-Übersicht ist die Frontpage (system.site page.front = /blog) und wird
    // bereits als <front>-URL gelistet. /de/blog redirectet auf /de — kein eigener Eintrag.
    $urls[] = $this->buildOverviewUrl(
      Url::fromUserInput('/produkte', ['absolute' => TRUE])->toString(),
      '0.8',
      'weekly'
    );

    $hubId = $this->hubResolver->getHubId();

    $query = $this->entityTypeManager->getStorage('node')->getQuery();
    $query->condition('status', 1)
      ->sort('changed', 'DESC')
      // Public sitemap endpoint: list all published nodes regardless of the
      // current user's permissions (crawlers/anonymous users must see them).
      ->accessCheck(FALSE);

    // Hub-Isolation: Auch der default-Hub filtert — sonst listet die sitemap
    // Nodes aller Hubs und bewirbt 403-URLs. Ohne Hub-Ref ODER eigener Hub.
    $or = $query->orConditionGroup();
    $or->notExists('field_hub_reference');
    $or->condition('field_hub_reference', $hubId);
    $query->condition($or);

    $nids = $query->execute();

    if (empty($nids)) {
      $nids = [];
    }

    $nodes = $this->entityTypeManager->getStorage('node')->loadMultiple($nids);

    foreach ($nodes as $node) {
      /** @var \Drupal\node\NodeInterface $node */
      if (!$node->isPublished()) {
        continue;
      }

      $type = $node->bundle();
      $urls[] = '  <url>'
        . '<loc>' . $node->toUrl('canonical', ['absolute' => TRUE])->toString() . '</loc>'
        . '<lastmod>' . date('Y-m-d', (int) $node->getChangedTime()) . '</lastmod>'
        . '<changefreq>' . $this->getChangefreq($type) . '</changefreq>'
        . '<priority>' . $this->getPriority($type) . '</priority>'
        . '</url>';
    }

    return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
      . "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n"
      . implode("\n", $urls) . "\n"
      . "</urlset>\n";
  }

  /**
   *
   */
  private function buildOverviewUrl(string $loc, string $priority, string $changefreq): string {
    return '  <url>'
      . '<loc>' . $loc . '</loc>'
      . '<lastmod>' . date('Y-m-d') . '</lastmod>'
      . '<changefreq>' . $changefreq . '</changefreq>'
      . '<priority>' . $priority . '</priority>'
      . '</url>';
  }

  /**
   *
   */
  private function getPriority(string $type): string {
    return match ($type) {
      'product' => '1.0',
      'blog', 'article' => '0.8',
      'page' => '0.7',
      'faq' => '0.6',
      default => '0.5',
    };
  }

  /**
   *
   */
  private function getChangefreq(string $type): string {
    return match ($type) {
      'blog', 'article' => 'weekly',
      'product' => 'monthly',
      'page' => 'yearly',
      default => 'weekly',
    };
  }

}
