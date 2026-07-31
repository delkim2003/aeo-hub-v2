<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

use Drupal\node\NodeInterface;

interface JsonLdGeneratorInterface {

  public function generateProductJsonLd(NodeInterface $node): array;

  public function generateSiteJsonLd(): array;

}
