<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

use Drupal\node\NodeInterface;
use Drupal\taxonomy\Entity\Term;

/**
 *
 */
interface JsonLdGeneratorInterface {

  /**
   *
   */
  public function generateProductJsonLd(NodeInterface $node): array;

  /**
   *
   */
  public function generateSiteJsonLd(): array;

  /**
   *
   */
  public function generateArticleJsonLd(NodeInterface $node): array;

  /**
   *
   */
  public function generateFaqPageJsonLd(NodeInterface $node): array;

  /**
   *
   */
  public function generatePersonJsonLd(NodeInterface $node): array;

  /**
   *
   */
  public function generateBreadcrumbList(): array;

  /**
   *
   */
  public function generateForNode(NodeInterface $node): string;

  /**
   * Generates CollectionPage + BreadcrumbList JSON-LD for a taxonomy term page.
   *
   * @param \Drupal\taxonomy\Entity\Term $term
   *   The taxonomy term entity.
   * @param array $blog_items
   *   Array of blog node data, each with keys: title, url, datePublished.
   *
   * @return array
   *   JSON-LD graph array.
   */
  public function generateTermJsonLd(Term $term, array $blog_items): array;

}
