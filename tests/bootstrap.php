<?php

declare(strict_types=1);

$autoloader = require_once __DIR__ . '/../vendor/autoload.php';
if ($autoloader === true) {
  $autoloader = \Composer\Autoload\ClassLoader::getRegisteredLoaders();
  $autoloader = reset($autoloader);
}

$autoloader->addPsr4('Drupal\\aeo_hub\\', __DIR__ . '/../web/modules/custom/aeo_hub/src');
$autoloader->addPsr4('Drupal\\aeo_analytics\\', __DIR__ . '/../web/modules/custom/aeo_analytics/src');
$autoloader->addPsr4('Drupal\\aeo_multihub\\', __DIR__ . '/../web/modules/custom/aeo_multihub/src');
$autoloader->addPsr4('Drupal\\Tests\\aeo_hub\\Unit\\', __DIR__ . '/../web/modules/custom/aeo_hub/tests/src/Unit');
$autoloader->addPsr4('Drupal\\Tests\\aeo_analytics\\Unit\\', __DIR__ . '/../web/modules/custom/aeo_analytics/tests/src/Unit');
$autoloader->addPsr4('Drupal\\Tests\\aeo_multihub\\Unit\\', __DIR__ . '/../web/modules/custom/aeo_multihub/tests/src/Unit');
$autoloader->addPsr4('Drupal\\Core\\', __DIR__ . '/../web/core/lib/Drupal/Core');
$autoloader->addPsr4('Drupal\\Component\\', __DIR__ . '/../web/core/lib/Drupal/Component');
$autoloader->addPsr4('Drupal\\KernelTests\\', __DIR__ . '/../web/core/tests/Drupal/KernelTests');
$autoloader->addPsr4('Drupal\\Tests\\', __DIR__ . '/../web/core/tests/Drupal/Tests');
$autoloader->addPsr4('Drupal\\TestTools\\', __DIR__ . '/../web/core/tests/Drupal/TestTools');
$autoloader->addPsr4('Drupal\\Tests\\aeo_hub\\Kernel\\', __DIR__ . '/../web/modules/custom/aeo_hub/tests/src/Kernel');
$autoloader->addPsr4('Drupal\\Tests\\aeo_multihub\\Kernel\\', __DIR__ . '/../web/modules/custom/aeo_multihub/tests/src/Kernel');
$autoloader->addPsr4('Drupal\\node\\', __DIR__ . '/../web/core/modules/node/src');
$autoloader->addPsr4('Drupal\\user\\', __DIR__ . '/../web/core/modules/user/src');

// SQLite-Test-DB vor dem Lauf anlegen: Drupals 11.5 SqliteConnection (PHP 8.4+)
// legt die Datei nicht selbst an -> 'unable to open database file' in der CI.
if (($db_url = getenv('SIMPLETEST_DB')) && str_starts_with($db_url, 'sqlite:')) {
  $db_path = (string) parse_url($db_url, PHP_URL_PATH);
  if ($db_path !== '' && !file_exists($db_path)) {
    $db_dir = dirname($db_path);
    if (!is_dir($db_dir)) {
      @mkdir($db_dir, 0777, TRUE);
    }
    @touch($db_path);
  }
}

if (!defined('DRUPAL_ROOT')) {
  define('DRUPAL_ROOT', realpath(__DIR__ . '/../web'));
}

require_once __DIR__ . '/../web/core/includes/bootstrap.inc';

$autoloader->addClassMap([
  'Drupal' => __DIR__ . '/../web/core/lib/Drupal.php',
  'Drupal\\Core\\DrupalKernel' => __DIR__ . '/../web/core/lib/Drupal/Core/DrupalKernel.php',
  'Drupal\\Core\\DrupalKernelInterface' => __DIR__ . '/../web/core/lib/Drupal/Core/DrupalKernelInterface.php',
]);
