<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_hub\Kernel;

use Drupal\KernelTests\KernelTestBase;

/**
 * P35: hook_cron darf bei .dep/maintenance.hold die Wartung nicht beenden.
 *
 * @group aeo_hub
 */
final class MaintenanceHoldCronKernelTest extends KernelTestBase {

  /**
   * Deploy-Verzeichnis, das der Watchdog ab DRUPAL_ROOT findet.
   */
  private string $depDir;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    require_once $this->root . '/modules/custom/aeo_hub/aeo_hub.module';
    $dir = $this->root . '/.dep';
    // Nie ein echtes Deploy-Verzeichnis anfassen.
    $this->assertDirectoryDoesNotExist($dir);
    mkdir($dir);
    $this->depDir = $dir;
    // Marker weit aelter als 1800 s.
    file_put_contents($dir . '/maintenance.on', (string) (time() - 7200));
    $this->container->get('state')->set('system.maintenance_mode', TRUE);
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    if (isset($this->depDir)) {
      @unlink($this->depDir . '/maintenance.on');
      @unlink($this->depDir . '/maintenance.hold');
      rmdir($this->depDir);
    }
    parent::tearDown();
  }

  /**
   * Mit hold bleiben Wartungsmodus und Marker stehen.
   */
  public function testHoldKeepsMaintenanceMode(): void {
    touch($this->depDir . '/maintenance.hold');
    aeo_hub_cron();
    $this->assertTrue((bool) $this->container->get('state')->get('system.maintenance_mode'));
    $this->assertFileExists($this->depDir . '/maintenance.on');
  }

  /**
   * Gegenprobe: ohne hold beendet der Watchdog die Wartung.
   */
  public function testStaleMarkerWithoutHoldEndsMaintenance(): void {
    aeo_hub_cron();
    $this->assertFalse((bool) $this->container->get('state')->get('system.maintenance_mode'));
    $this->assertFileDoesNotExist($this->depDir . '/maintenance.on');
  }

}
