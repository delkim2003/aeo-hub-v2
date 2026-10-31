<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

use Drupal\node\NodeInterface;
use Drupal\taxonomy\Entity\Term;

/**
 * Defines the JSON-LD generator interface.
 */
interface JsonLdGeneratorInterface {

  /**
   * Generates product JSON-LD for a node.
   */
  public function generateProductJsonLd(NodeInterface $node): array;

  /**
   * Generates site-wide JSON-LD data.
   */
  public function generateSiteJsonLd(): array;

  /**
   * Generates article JSON-LD for a node.
   */
  public function generateArticleJsonLd(NodeInterface $node): array;

  /**
   * Generates FAQPage JSON-LD for a node.
   */
  public function generateFaqPageJsonLd(NodeInterface $node): array;

  /**
   * Generates FAQPage JSON-LD listing all published FAQ nodes.
   *
   * @return array<string, mixed>
   *   The FAQPage JSON-LD structure.
   */
  public function generateFaqListingJsonLd(): array;

  /**
   * Generates Person JSON-LD for a node.
   */
  public function generatePersonJsonLd(NodeInterface $node): array;

  /**
   * Generates BreadcrumbList JSON-LD.
   */
  public function generateBreadcrumbList(): array;

  /**
   * Generates all JSON-LD for a node.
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
