<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

/**
 *
 */
interface SitemapGeneratorInterface {

  /**
   *
   */
  public function generate(): string;

}
