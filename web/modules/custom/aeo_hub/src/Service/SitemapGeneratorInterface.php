<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

/**
 * Generates sitemaps for the AEO Hub.
 */
interface SitemapGeneratorInterface {

  /**
   * Generates the sitemap data.
   */
  public function generate(): string;

}
