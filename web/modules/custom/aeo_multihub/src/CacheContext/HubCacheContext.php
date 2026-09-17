<?php

declare(strict_types=1);

namespace Drupal\aeo_multihub\CacheContext;

use Drupal\aeo_multihub\Service\HubResolverInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\Context\CacheContextInterface;

/**
 * Defines the 'hub' cache context.
 *
 * Cache context ID: 'hub'.
 * Used in render arrays as: '#cache' => ['contexts' => ['hub']]
 *
 * The context value is the machine name of the currently active hub,
 * or 'default' when no specific hub is matched.
 */
final class HubCacheContext implements CacheContextInterface {

  public function __construct(
    private readonly HubResolverInterface $hubResolver,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getLabel(): string {
    return (string) t('Hub');
  }

  /**
   * {@inheritdoc}
   */
  public function getContext(): string {
    return $this->hubResolver->getHubId();
  }

  /**
   * Returns cacheable metadata including the hub cache tag.
   *
   * Ensures that when Drupal's internal page cache keys vary by 'hub',
   * the corresponding hub cache tag is also attached so that editing a hub
   * entity invalidates all render cache entries for that hub.
   */
  public function getCacheableMetadata(): CacheableMetadata {
    return (new CacheableMetadata())
      ->setCacheTags([$this->hubResolver->getCacheTag()]);
  }

}
