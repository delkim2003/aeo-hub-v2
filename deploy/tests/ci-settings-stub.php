<?php

/**
 * @file
 * Analyse-/CI-Stub statt echter settings.php (P1.4 Psalm-Setup).
 *
 * Der mortenson-Psalm-Autoloader bootstrapped Drupal (PsalmDrupalKernel::
 * compileContainer) und braucht dabei eine definierte default-DB-Verbindung.
 * Ohne settings.php (gitignored, deploy-only) wirft Drupal
 * ConnectionNotDefinedException. Dieser Stub definiert eine leere
 * SQLite-Memory-Verbindung — reine Analyse, keine echten Daten.
 */

$databases['default']['default'] = [
  'driver' => 'sqlite',
  'database' => ':memory:',
  'prefix' => '',
];
