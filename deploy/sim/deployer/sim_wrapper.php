<?php
/**
 * SIM-Wrapper für Deployer-8-Tests.
 *
 * Bindet das produktive Rezept deploy.php ein und definiert einen lokalen
 * Host 'sim', auf dem alle run()-Aufrufe lokal ausgeführt werden (kein SSH).
 * Die deploy_path-Option wird per -o deploy_path=... gesetzt (dynamisch pro Test).
 *
 * Aufruf:
 *   HOME=<fixture> tools/vendor/bin/dep TASK -f deploy/sim/deployer/sim_wrapper.php sim -o deploy_path=<path>
 */
namespace Deployer;

require __DIR__ . '/../../deployer/deploy.php';

localhost('sim')
    ->set('hostname', 'localhost')
    ->set('remote_user', '')
    ->set('bin/php', '~/bin/php')
    // Kein Netz in der SIM, Stub-Dumps sind winzig.
    ->set('rollback_probe', false)
    ->set('dump_min_bytes', 1);