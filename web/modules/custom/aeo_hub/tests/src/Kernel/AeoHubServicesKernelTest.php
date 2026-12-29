<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_hub\Kernel;

use Drupal\KernelTests\KernelTestBase;

/**
 * Kernel-Smoke: Services des aeo_hub-Moduls (P0.4 Expertenrunde).
 */
final class AeoHubServicesKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'file', 'image', 'link', 'block_content', 'dblog', 'media', 'ai', 'aeo_multihub', 'aeo_sov', 'aeo_hub',
  ];

  /**
   * Die Generator-Services sind registriert.
   */
  public function testGeneratorServicesDeclared(): void {
    $this->assertTrue($this->container->has('aeo_hub.jsonld_generator'));
    $this->assertTrue($this->container->has('aeo_hub.sitemap_generator'));
    $this->assertTrue($this->container->has('aeo_hub.llms_txt_generator'));
  }

}
