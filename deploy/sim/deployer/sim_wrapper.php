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

// Deployer-Worker melden sich per HTTP beim Master auf localhost; dieser
// Verkehr darf nie ueber einen Proxy laufen (externe Ziele bleiben betroffen).
putenv('no_proxy=localhost,127.0.0.1');

localhost('sim')
    ->set('hostname', 'localhost')
    ->set('remote_user', '')
    ->set('bin/php', '~/bin/php')
    // Kein Netz in der SIM, Stub-Dumps sind winzig.
    ->set('rollback_probe', false)
    // T25 schaltet per -o probe_stub=0 zurueck (eigener curl-Stub).
    ->set('probe_stub', true)
    ->set('dump_min_bytes', 1);