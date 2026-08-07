<?php

declare(strict_types=1);

namespace Drupal\aeo_multihub\Service;

use Drupal\node\NodeInterface;

/**
 * Interface for the Product-Hub mapper service.
 */
interface ProductHubMapperInterface {

  /**
   * Maps a product node to a Hub based on category_mapping rules.
   *
   * @param \Drupal\node\NodeInterface $product
   *   The product node to map.
   * @param bool $force
   *   If TRUE, re-evaluates even if field_hub_reference is already set.
   *
   * @return string|null
   *   Die gematchte Hub-ID (string) oder NULL, wenn kein Treffer.
   */
  public function mapProduct(NodeInterface $product, bool $force = FALSE): ?string;

}