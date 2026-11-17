<?php

/**
 * @file
 * Entscheidungslogik des G2-Wartungsmodus-Watchdogs.
 *
 * Reine Funktion ohne Seiteneffekte. Wird sowohl vom hook_cron (aeo_hub.module)
 * als auch vom PHPUnit-Test geladen.
 */

declare(strict_types=1);

/**
 * Entscheidet, ob der Wartungsmodus beendet werden soll.
 *
 * Aus = nichts tun. Kein Marker = manuelle Wartung, unangetastet. Alter
 * Marker = toter Deploy, beenden. Junger Marker = laufender Deploy, Ruhe.
 *
 * @param bool $maintenanceOn
 *   Aktueller Wartungsmodus-Status (system.maintenance_mode).
 * @param bool $markerExists
 *   Ob ein Deploy-Marker (.dep/maintenance.on) existiert.
 * @param int $markerAgeSeconds
 *   Alter des Markers in Sekunden (nur relevant wenn markerExists TRUE).
 *
 * @return bool
 *   TRUE wenn der Wartungsmodus beendet werden soll.
 */
function aeo_hub_maintenance_watchdog_decision(bool $maintenanceOn, bool $markerExists, int $markerAgeSeconds) {
  // Aus: nichts tun.
  if (!$maintenanceOn) {
    return FALSE;
  }
  // Kein Marker: manuelle Wartung, nichts tun.
  if (!$markerExists) {
    return FALSE;
  }
  // Marker vorhanden und aelter als 1800s -> abgestorbener Deploy.
  if ($markerAgeSeconds > 1800) {
    return TRUE;
  }
  // Marker vorhanden und juenger -> laufender Deploy.
  return FALSE;
}
