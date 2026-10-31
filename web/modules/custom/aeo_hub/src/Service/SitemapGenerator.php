<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

use Drupal\aeo_multihub\Service\HubResolverInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\Core\Url;

/**
 * Generates XML sitemaps for the hub.
 */
final class SitemapGenerator implements SitemapGeneratorInterface {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly HubResolverInterface $hubResolver,
  ) {}

  /**
   * Generates the full sitemap XML string.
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

    // WAITING 302: Sitemap listet NUR Nodes der aktiven Hub-Heimat
    // (field_hub_reference), damit Sitemap == Canonical jeder Node.
    $hubId = $this->hubResolver->getHubId();

    $query = $this->entityTypeManager->getStorage('node')->getQuery();
    $query->condition('status', 1)
      ->sort('changed', 'DESC')
      // Public sitemap endpoint: list all published nodes regardless of the
      // current user's permissions (crawlers/anonymous users must see them).
      ->accessCheck(FALSE);
    $this->applyHubFilter($query, $hubId);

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

      // Sichtbarkeit = Single Source of Truth (aeo_multihub_entity_access).
      if (!$node->access('view')) {
        continue;
      }

      $type = $node->bundle();
      $urls[] = '  <url>'
        . '<loc>' . $node->toUrl('canonical', ['absolute' => TRUE])->toString() . '</loc>'
        . '<lastmod>' . gmdate('Y-m-d', (int) $node->getChangedTime()) . '</lastmod>'
        . '<changefreq>' . $this->getChangefreq($type) . '</changefreq>'
        . '<priority>' . $this->getPriority($type) . '</priority>'
        . '</url>';
    }

    // Taxonomy Terms aus 'tags': nur mit >= 2 publizierten Blog-Nodes.
    $term_storage = $this->entityTypeManager->getStorage('taxonomy_term');
    $term_query = $term_storage->getQuery();
    $term_query->condition('vid', 'tags')
      ->accessCheck(FALSE);
    $term_ids = $term_query->execute();

    if (!empty($term_ids)) {
      $terms = $term_storage->loadMultiple($term_ids);
      foreach ($terms as $term) {
        /** @var \Drupal\taxonomy\TermInterface $term */
        $tid = $term->id();
        // Count-Query und Lastmod-Query sind getrennte Query-Objekte
        // (count() mutiert die Query).
        $count_query = $this->entityTypeManager->getStorage('node')->getQuery()
          ->condition('type', 'blog')
          ->condition('status', 1)
          ->condition('field_tags', $tid)
          ->accessCheck(FALSE);
        $this->applyHubFilter($count_query, $hubId);
        $count = $count_query->count()->execute();

        if ($count < 2) {
          continue;
        }

        // Lastmod = max(changed) der getaggten Blog-Nodes.
        $tagged_query = $this->entityTypeManager->getStorage('node')->getQuery()
          ->condition('type', 'blog')
          ->condition('status', 1)
          ->condition('field_tags', $tid)
          ->sort('changed', 'DESC')
          ->range(0, 1)
          ->accessCheck(FALSE);
        $this->applyHubFilter($tagged_query, $hubId);
        $nids_tagged = $tagged_query->execute();

        if (!empty($nids_tagged)) {
          $latest_node = $this->entityTypeManager->getStorage('node')->load(reset($nids_tagged));
          $lastmod = $latest_node ? gmdate('Y-m-d', (int) $latest_node->getChangedTime()) : gmdate('Y-m-d', (int) $term->getChangedTime());
        }
        else {
          $lastmod = gmdate('Y-m-d', (int) $term->getChangedTime());
        }

        $urls[] = '  <url>'
          . '<loc>' . $term->toUrl('canonical', ['absolute' => TRUE])->toString() . '</loc>'
          . '<lastmod>' . $lastmod . '</lastmod>'
          . '<changefreq>' . $this->getChangefreq('taxonomy_term') . '</changefreq>'
          . '<priority>' . $this->getPriority('taxonomy_term') . '</priority>'
          . '</url>';
      }
    }

    return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
      . "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n"
      . implode("\n", $urls) . "\n"
      . "</urlset>\n";
  }

  /**
   * Filters a node query to the active hub's home assignment.
   *
   * Mirrors the canonical-heimat logic (WAITING 302):
   * - field_hub_reference.target_id == aktive Hub-ID, ODER
   * - Feld leer/NULL UND aktive Hub-ID == 'default'.
   *
   * @param \Drupal\Core\Entity\Query\QueryInterface $query
   *   The node query to filter.
   * @param string $hubId
   *   The active hub ID.
   */
  private function applyHubFilter(QueryInterface $query, string $hubId): void {
    if ($hubId === 'default') {
      $or = $query->orConditionGroup()
        ->condition('field_hub_reference', 'default')
        ->condition('field_hub_reference', NULL, 'IS NULL');
      $query->condition($or);
      return;
    }
    $query->condition('field_hub_reference', $hubId);
  }

  /**
   * Builds a sitemap URL entry.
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
   * Returns the priority for a content type.
   */
  private function getPriority(string $type): string {
    return match ($type) {
      'product' => '1.0',
      'blog', 'article' => '0.8',
      'page' => '0.7',
      'faq' => '0.6',
      'taxonomy_term' => '0.5',
      default => '0.5',
    };
  }

  /**
   * Returns the change frequency for a content type.
   */
  private function getChangefreq(string $type): string {
    return match ($type) {
      'blog', 'article' => 'weekly',
      'product' => 'monthly',
      'page' => 'yearly',
      'taxonomy_term' => 'weekly',
      default => 'weekly',
    };
  }

}
