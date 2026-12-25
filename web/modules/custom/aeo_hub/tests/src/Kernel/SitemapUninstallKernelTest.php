<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_hub\Kernel;

use Drupal\Core\Extension\ModuleInstallerInterface;
use Drupal\KernelTests\KernelTestBase;
use Symfony\Component\Routing\Route;

/**
 * Update 8005: simple_sitemap ist weg, /sitemap.xml gehoert aeo_hub.
 *
 * @group aeo_hub
 */
final class SitemapUninstallKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'node', 'field', 'text', 'file', 'image', 'link',
    'block_content', 'dblog', 'media', 'ai', 'options', 'datetime', 'filter',
    'taxonomy', 'entity_reference_revisions', 'paragraphs', 'aeo_multihub',
    'aeo_sov', 'aeo_hub', 'simple_sitemap',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    foreach (['user', 'node', 'taxonomy_term', 'aeo_hub', 'paragraph', 'simple_sitemap', 'simple_sitemap_type'] as $type) {
      $this->installEntitySchema($type);
    }
    $this->installSchema('dblog', ['watchdog']);
    $this->installSchema('user', ['users_data']);
    $this->installSchema('simple_sitemap', ['simple_sitemap', 'simple_sitemap_entity_overrides']);
    $this->installConfig(['system', 'simple_sitemap']);
    $this->container->get('module_handler')->loadInclude('aeo_hub', 'install');
  }

  /**
   * Modul, Config, Tabellen und Routen verschwinden; zweiter Lauf ist No-op.
   */
  public function testUpdate8005UninstallsSimpleSitemap(): void {
    $this->assertTrue($this->isInCoreExtension());
    $this->assertNotEmpty(\Drupal::configFactory()->listAll('simple_sitemap.'));
    \Drupal::service('router.builder')->rebuild();
    $this->assertNotEmpty($this->simpleSitemapRoutes());

    $sandbox = [];
    $this->assertSame('simple_sitemap deinstalliert.', aeo_hub_update_8005($sandbox));
    $this->assertSame(1, $sandbox['#finished']);

    $this->assertFalse($this->isInCoreExtension());
    $this->assertFalse(\Drupal::moduleHandler()->moduleExists('simple_sitemap'));
    $this->assertSame([], \Drupal::configFactory()->listAll('simple_sitemap.'));
    $this->assertFalse(\Drupal::database()->schema()->tableExists('simple_sitemap'));

    \Drupal::service('router.builder')->rebuild();
    $this->assertSame([], $this->simpleSitemapRoutes());
    $owners = array_keys(array_filter(
      iterator_to_array(\Drupal::service('router.route_provider')->getAllRoutes()),
      static fn (Route $route): bool => $route->getPath() === '/sitemap.xml',
    ));
    $this->assertSame(['aeo_hub.sitemap'], $owners);
    $this->assertTrue(\Drupal::hasService('aeo_hub.sitemap_route_subscriber'));

    $sandbox = [];
    $this->assertSame('simple_sitemap war nicht installiert.', aeo_hub_update_8005($sandbox));
    $this->assertSame(1, $sandbox['#finished']);
  }

  /**
   * Bleibt das Modul aktiv, bricht der Hook ab statt still durchzulaufen.
   */
  public function testUpdate8005AbortsWhenModuleStaysInstalled(): void {
    $installer = $this->createStub(ModuleInstallerInterface::class);
    $installer->method('uninstall')->willReturn(FALSE);
    $this->container->set('module_installer', $installer);

    $sandbox = [];
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('update_8005: simple_sitemap ist weiterhin in core.extension aktiv.');
    aeo_hub_update_8005($sandbox);
  }

  /**
   * Liest core.extension direkt aus dem aktiven Storage.
   */
  private function isInCoreExtension(): bool {
    $extensions = \Drupal::service('config.storage')->read('core.extension');
    return isset($extensions['module']['simple_sitemap']);
  }

  /**
   * Namen aller Routen von simple_sitemap.
   *
   * @return string[]
   *   Die Routennamen.
   */
  private function simpleSitemapRoutes(): array {
    $names = array_keys(iterator_to_array(\Drupal::service('router.route_provider')->getAllRoutes()));
    return array_values(array_filter($names, static fn (string $name): bool => str_contains($name, 'simple_sitemap')));
  }

}
