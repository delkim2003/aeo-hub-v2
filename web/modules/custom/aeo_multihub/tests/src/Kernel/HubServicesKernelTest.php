<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_multihub\Kernel;

use Drupal\KernelTests\KernelTestBase;

/**
 * Kernel-Smoke: Services des aeo_multihub-Moduls (P0.4 Expertenrunde).
 */
final class HubServicesKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'dblog', 'aeo_multihub'];

  /**
   * Der Cache-Context liefert den Standardwert.
   */
  public function testHubCacheContextService(): void {
    $ctx = $this->container->get('cache_context.hub');
    $this->assertSame('default', $ctx->getContext());
  }

  /**
   * Die Kern-Services sind registriert.
   */
  public function testCoreServicesPresent(): void {
    $this->assertTrue($this->container->has('aeo_multihub.hub_resolver'));
    $this->assertTrue($this->container->has('aeo_multihub.product_hub_mapper'));
    $this->assertTrue($this->container->has('cache_context.hub'));
  }

}
