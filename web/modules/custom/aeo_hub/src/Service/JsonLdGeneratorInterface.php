<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

use Drupal\node\NodeInterface;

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

}
