<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_hub\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Unit tests for aeo_hub_maintenance_watchdog_decision().
 *
 * The decision logic: return TRUE only when maintenance is ON,
 * a deploy marker exists, AND the marker is older than 1800 seconds.
 * All other combinations return FALSE.
 */
final class MaintenanceWatchdogDecisionTest extends TestCase {

  /**
   * Load the pure function from the include file once.
   */
  public static function setUpBeforeClass(): void {
    require_once __DIR__ . '/../../../../aeo_hub/includes/maintenance_watchdog.inc';
  }

  /**
   * Maintenance OFF -> immer FALSE (keine Aktion).
   */
  public function testMaintenanceOffReturnsFalse(): void {
    $this->assertFalse(aeo_hub_maintenance_watchdog_decision(FALSE, TRUE, 3600));
    $this->assertFalse(aeo_hub_maintenance_watchdog_decision(FALSE, FALSE, 0));
    $this->assertFalse(aeo_hub_maintenance_watchdog_decision(FALSE, TRUE, 300));
  }

  /**
   * Maintenance ON, kein Marker -> FALSE (manuelle Wartung).
   */
  public function testNoMarkerReturnsFalse(): void {
    $this->assertFalse(aeo_hub_maintenance_watchdog_decision(TRUE, FALSE, 0));
    $this->assertFalse(aeo_hub_maintenance_watchdog_decision(TRUE, FALSE, 999999));
  }

  /**
   * Maintenance ON, Marker vorhanden, aelter 1800s -> TRUE (beenden).
   */
  public function testOldMarkerReturnsTrue(): void {
    $this->assertTrue(aeo_hub_maintenance_watchdog_decision(TRUE, TRUE, 1801));
    $this->assertTrue(aeo_hub_maintenance_watchdog_decision(TRUE, TRUE, 3600));
    $this->assertTrue(aeo_hub_maintenance_watchdog_decision(TRUE, TRUE, 86400));
  }

  /**
   * Maintenance ON, Marker vorhanden, juenger 1800s -> FALSE (laufender Deploy).
   */
  public function testRecentMarkerReturnsFalse(): void {
    $this->assertFalse(aeo_hub_maintenance_watchdog_decision(TRUE, TRUE, 0));
    $this->assertFalse(aeo_hub_maintenance_watchdog_decision(TRUE, TRUE, 300));
    $this->assertFalse(aeo_hub_maintenance_watchdog_decision(TRUE, TRUE, 1799));
    $this->assertFalse(aeo_hub_maintenance_watchdog_decision(TRUE, TRUE, 1800));
  }

  /**
   * Randfall: exact 1800 ist NICHT aelter -> FALSE.
   */
  public function testExactThresholdNotOlder(): void {
    // "aeller als 1800" bedeutet > 1800, nicht >=.
    $this->assertFalse(aeo_hub_maintenance_watchdog_decision(TRUE, TRUE, 1800));
  }

}
