<?php

/**
 * @file
 * CI-settings.php fuer den Config-Import-Job (P6): frische MariaDB 10.11.
 *
 * Nur fuer den Wegwerf-Service-Container der CI, keine echten Zugangsdaten.
 */

$databases['default']['default'] = [
  'driver' => 'mysql',
  'database' => 'drupal',
  'username' => 'root',
  'password' => 'root',
  'host' => '127.0.0.1',
  'port' => '3306',
  'prefix' => '',
  'isolation_level' => 'READ COMMITTED',
];
$settings['hash_salt'] = 'ci-only-not-a-secret';
$settings['config_sync_directory'] = '../config/sync';
