<?php

declare(strict_types=1);

namespace Drupal\aeo_multihub\CacheContext;

use Drupal\aeo_multihub\Service\HubResolverInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\Context\CacheContextInterface;

final class HubCacheContext implements CacheContextInterface {

  public function __construct(
    private readonly HubResolverInterface $hubResolver,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getLabel() {
    return t('Hub');
  }

  /**
   * {@inheritdoc}
   */
  public function getContext() {
    return $this->hubResolver->getHubId();
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheableMetadata() {
    $cacheable_metadata = new CacheableMetadata();
    $cacheable_metadata->setCacheTags([$this->hubResolver->getCacheTag()]);
    return $cacheable_metadata;
  }

}