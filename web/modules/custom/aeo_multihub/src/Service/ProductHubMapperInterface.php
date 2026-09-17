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

  /**
   * Determiniert den Hub (hub_id) für ein Produkt anhand der Mapping-Regeln, OHNE zu speichern.
   *
   * @param \Drupal\node\NodeInterface $product
   *   The product node to resolve.
   *
   * @return string|null
   *   hub_id oder null.
   */
  public function resolveProduct(NodeInterface $product): ?string;

  /**
   * Gibt den Chip-Wert des letzten resolveProduct-Aufrufs zurück.
   *
   * @return string|null
   *   Der gematchte Chip oder null.
   */
  public function getLastMatchedChip(): ?string;

}
