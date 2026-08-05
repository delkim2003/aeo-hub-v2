<?php

declare(strict_types=1);

namespace Drupal\aeo_multihub\Plugin\views\cache;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\views\Plugin\views\cache\Tag;

/**
 * Tag-based Views caching, varied by subdomain (url.site).
 *
 * Der Standard-TagCache hat KEINE Cache-Contexts im Result-Key
 * (alterCacheMetadata ist leer) — dadurch teilen sich alle Subdomains
 * denselben Views-Result-Cache, und der ERSTE Host gewinnt. Dieses Plugin
 * hängt 'url.site' an die Cache-Metadaten, sodass generateResultsKey() und
 * der Render-Cache pro Subdomain trennen (Befund Hub-Test B).
 *
 * @ViewsCache(
 *   id = "aeo_hub_hub_tag",
 *   title = @Translation("AEO Hub Tag (url.site)"),
 *   help = @Translation("Tag-based caching, varied by subdomain (url.site)."),
 * )
 */
final class HubTag extends Tag {

  /**
   * {@inheritdoc}
   */
  public function alterCacheMetadata(CacheableMetadata $cache_metadata): void {
    parent::alterCacheMetadata($cache_metadata);
    $cache_metadata->addCacheContexts(['url.site']);
  }

}
