<?php
/**
 * Deployer-Rezept für AEO Hub V2 (Drupal 11).
 *
 * Architektur: Capistrano-Muster (Deployer v8).
 * Build: auf dem GitHub Runner (composer install, kein Composer auf W4Y).
 * Upload: rsync --no-links in frisches releases/<ts>.
 * Switch: mv -T (atomar, erkannt durch use_atomic_symlink).
 * Server: World4You Shared Hosting, PHP-CLI 8.5 unter ~/bin/php.
 * Deploy-Pfad: ~/web/_deploy (CGI-Jail-Grenze = ~/web).
 *
 * Plan-Referenz: PLAN_RELEASE_ARCHITEKTUR_2026-10-26.md §§2,3,5,9,12.
 *
 * AUFRUF DURCH CI (GitHub Actions):
 *   dep deploy production -o build_path=../build
 *   (build_path ist der Pfad zum lokal gebauten Tree inkl. vendor/)
 */

namespace Deployer;

require 'recipe/common.php';

// ─── HOST ────────────────────────────────────────────────────────────────────

host('production')
    ->set('hostname', 'www94.world4you.com')
    ->set('remote_user', 'ftp9715480')
    ->set('deploy_path', '~/web/_deploy')
    ->set('bin/php', '~/bin/php');

// ─── PROJEKT ─────────────────────────────────────────────────────────────────

set('application', 'aeo-hub-v2');
set('repository', ''); // kein Git-Clone remote — Build kommt vom Runner
set('default_stage', 'production');

// ─── SHARED (Symlinks aus shared/ ins Release) ───────────────────────────────

set('shared_dirs', [
    'watercrafthub/pub',
    // Teamer-Bewerbungen: persistent ueber Deploys hinweg (data/ ist gitignored,
    // ein frisches Release wuerde Eintraege sonst verlieren).
    'watercrafthub/teamer-anmeldung/data',
]);

set('shared_files', [
    'watercrafthub/sites/default/settings.php',
    'watercrafthub/sites/default/services.yml',
    'watercrafthub/sites/default/.env',
]);

// ─── WRITABLE ────────────────────────────────────────────────────────────────

set('writable_mode', 'chmod');
set('writable_dirs', []); // alles Schreibbare liegt in shared/

// ─── SYMLINK (atomar via mv -T) ──────────────────────────────────────────────

set('use_atomic_symlink', true);

// ─── RETENTION ───────────────────────────────────────────────────────────────

// 3 Releases = current + 2 Rollback-Kandidaten (Quota-Vorfall 2026-12-12:
// 5 x 363 MB Standing-Kosten waren zuviel fuer das W4Y-Webspace-Kontingent).
set('keep_releases', 3);
// Dump-Rotation (G7): eigener Retentionswert, damit die Kopplung an
// keep_releases sichtbar ist (Audit-Fund R5: vorher hartcodiert tail -n +11).
// 5 statt 10 (Quota-Vorfall 2026-12-12): 5 x 42 MB Standing reichen als
// Rollback-Punkte; die Dailies liegen zudem offsite (w4y-daily-pull).
set('keep_dumps', 5);
// Dump-Gate: kleinere Dumps gelten als abgeschnitten (PROD: ca. 42 MB).
set('dump_min_bytes', 5 * 1024 * 1024);
// Nach einem Rollback HTTP-Proben fahren (nur die SIM schaltet das ab).
set('rollback_probe', true);

// Release-Name = Timestamp (Deployer-Default waere der Zaehler "1", "2", ...)
set('release_name', date('Ymd_His'));
// ACHTUNG (Root Cause 02.11.2026, pid/seq-Instrumentierung bewiesen): after('deploy:success')-Hooks
// laufen in einem EIGENEN dep-Prozess mit frischem Rezept-Load. Load-Time-State (set()/GLOBALS)
// steht dort nicht zur Verfügung. Startzeit/Flags daher als DATEIEN unter sys_get_temp_dir().

// ═══════════════════════════════════════════════════════════════════════════════
// TASK-OVERRIDES
// ═══════════════════════════════════════════════════════════════════════════════

// ─── deploy:vendors = NO-OP ──────────────────────────────────────────────────
// Kein Composer auf dem Server; vendor/ kommt aus dem Runner-Build.

task('deploy:vendors', function () {
    writeln('deploy:vendors: NO-OP — vendor/ ist im Runner-Build enthalten.');
});

// ─── deploy:update_code = rsync aus Runner-Build ─────────────────────────────
// Flags: -rlptD --no-links (rekursiv, Links erhalten, Perms/Times, Devices,
// keine Symlinks auflösen). build_path wird per -o build_path=... gesetzt.

task('deploy:update_code', function () {
    $buildPath = get('build_path');
    if (!$buildPath || !is_dir($buildPath)) {
        throw new \RuntimeException(
            "build_path '{$buildPath}' nicht gesetzt oder kein Verzeichnis. "
            . "Aufruf: dep deploy -o build_path=../build"
        );
    }

    $releasePath = get('release_path');
    $host = currentHost();
    $user = $host->getRemoteUser();
    $hostname = $host->getHostname();
    $port = $host->getPort() ?: 22;

    // R1: Repo-Root OHNE web/ → releases/<ts>/ (Composer-Root).
    // Mapping wie prod-deploy.sh Z.9 (bewiesen): web/ ist das Docroot und
    // wird als watercrafthub/ abgebildet (R2, siehe unten).
    runLocally(
        "rsync -rlptD --no-links -e 'ssh -p {$port}' "
        . "--exclude 'web/' --exclude '.git/' --exclude '.github/' --exclude '*.log' "
        // P27: Allowlist — nur Laufzeit-Bestandteile, alles andere bleibt draussen.
        . "--include '/composer.json' --include '/composer.lock' --include '/vendor/***' "
        . "--include '/config/***' --include '/drush/***' --include '/recipes/***' "
        . "--include '/patches/***' --exclude '*' "
        . escapeshellarg("{$buildPath}/")
        . " "
        . escapeshellarg("{$user}@{$hostname}:{$releasePath}/")
    );
    // R2: Repo web/ → releases/<ts>/watercrafthub/ (Docroot).
    // Config-Trio + pub/ NICHT hochladen: deploy:shared verlinkt sie aus shared/.
    runLocally(
        "rsync -rlptD --no-links -e 'ssh -p {$port}' "
        . "--exclude 'pub/' --exclude 'teamer-anmeldung/data/' --exclude 'sites/default/settings.php' "
        . "--exclude 'sites/default/services.yml' --exclude 'sites/default/.env' "
        . escapeshellarg("{$buildPath}/web/")
        . " "
        . escapeshellarg("{$user}@{$hostname}:{$releasePath}/watercrafthub/")
    );
    // WICHTIG: Eltern-Symlink web -> watercrafthub im Release (Server-Konvention)!
    // Composers Autoloader referenziert web/core/... (Repo-Layout) — ohne den
    // Symlink faellt drush mit "Failed opening required .../web/core/..." tot.
    run("export PATH=\"\$HOME/bin:\$PATH\" PHP_INI_SCAN_DIR=\"\$HOME/.cl.selector:/opt/alt/php85/link/conf\"; cd {$releasePath} && ln -sfn watercrafthub web");
})->desc('Rsync Runner-Build → remote releases/<ts>');

// ─── deploy:shared_check — Shared-Files muessen existieren (Audit-Fund R6) ───
// Deployers deploy:shared legt fehlende shared_files als LEERE Dateien an und
// verlinkt sie — settings.php/.env als 0-Byte-Datei = Drupal-Absturz ohne
// Fehlermeldung. Harte Pruefung VOR dem Verlinken.
task('deploy:shared_check', function () {
    $sharedPath = get('deploy_path') . '/shared';
    $missing = [];
    foreach ((array) get('shared_files', []) as $file) {
        if (!test("[ -s {$sharedPath}/{$file} ]")) {
            $missing[] = $file;
        }
    }
    if ($missing) {
        throw new \RuntimeException(
            'SHARED-FILE(s) fehlen oder sind leer in ' . $sharedPath . ': ' . implode(', ', $missing)
            . ' — vor dem ersten Deploy manuell anlegen (Betriebsdaten, nicht Repo-Inhalt).'
        );
    }
    writeln('deploy:shared_check — alle shared_files vorhanden und nicht-leer.');
})->desc('Shared-Files duerfen nicht fehlen/leer sein bevor deploy:shared sie verlinkt');
before('deploy:shared', 'deploy:shared_check');

// ─── deploy:cleanup — zählt nur Releases mit vendor/ ─────────────────────────

task('deploy:cleanup', function () {
    $releasesList = get('releases_list');
    $keep = (int) get('keep_releases');

    // Dump-Rotation (G7): nur die letzten 5 ~/backup_web_pre_*.sql behalten.
    // (Fallback 10 war stale — set('keep_dumps', 5) bei Z.67 ist die Quelle.)
    $dumps = run("ls -t ~/backup_web_pre_*.sql 2>/dev/null | tail -n +" . ((int) get('keep_dumps', 5) + 1) . " || true");
    foreach (array_filter(explode("\n", trim($dumps))) as $old) {
        run("rm -f " . escapeshellarg(trim($old)));
    writeln("Cleanup: Alt-Dump gelöscht (" . basename(trim($old)) . ").");
    }

    if (count($releasesList) <= $keep) {
    writeln("Cleanup: {$keep} oder weniger Releases — nichts zu löschen.");
        return;
    }

    // Filter: nur Releases mit vendor/ zählen als "komplett".
    $complete = [];
    foreach ($releasesList as $release) {
        if (test("[ -d {{deploy_path}}/releases/{$release}/vendor ]")) {
            $complete[] = $release;
        }
    }

    $toDelete = array_slice($complete, $keep);
    foreach ($toDelete as $release) {
        // Best-effort: Cleanup darf einen ansonsten erfolgreichen Deploy nie
        // zu Fall bringen (rm scheiterte an 555-härtung in alten Releases).
        run("chmod -R u+w {{deploy_path}}/releases/{$release} 2>/dev/null || true; rm -rf {{deploy_path}}/releases/{$release} 2>/dev/null || true");
    writeln("Cleanup: release/{$release} gelöscht (best-effort).");
    }

    $skipped = count($releasesList) - count($complete);
    if ($skipped > 0) {
    writeln("Cleanup: {$skipped} unvollständige Release(s) übersprungen (kein vendor/).");
    }
})->desc('Cleanup: löscht nur Releases mit vendor/');

// ═══════════════════════════════════════════════════════════════════════════════
// CUSTOM TASKS
// ═══════════════════════════════════════════════════════════════════════════════

// ─── dump:pre (G7 Dump-Gate) ─────────────────────────────────────────────────
// Frischer DB-Dump VOR dem Switch. Scheitert der Dump ODER ist er leer,
// wird VOR dem Switch abgebrochen (kein Release ohne Rückfallebene).
task('dump:pre', function () {
    $deployPath = get('deploy_path');
    $ts = date('Ymd_His');
    $file = "backup_web_pre_{$ts}.sql";
    run("export PATH=\"\$HOME/bin:\$PATH\" PHP_INI_SCAN_DIR=\"\$HOME/.cl.selector:/opt/alt/php85/link/conf\"; cd {$deployPath}/current && ~/bin/php -d memory_limit=512M vendor/drush/drush/drush.php sql:dump --result-file=~/{$file}");
    $bytes = run("stat -c %s ~/{$file} 2>/dev/null || echo 0");
    $minBytes = max(1, (int) get('dump_min_bytes'));
    if ((int) trim($bytes) < $minBytes) {
        throw new \RuntimeException("Dump-Gate: ~/{$file} ist leer oder fehlt bzw. zu klein ({$bytes} Bytes, Minimum {$minBytes}) — Abbruch VOR dem Switch.");
    }
    // mysqldump/mariadb-dump schreiben die Abschlusszeile nur bei vollstaendigem Lauf.
    if (!preg_match('/^-- Dump completed/m', run("tail -n 5 ~/{$file}"))) {
        throw new \RuntimeException("Dump-Gate: ~/{$file} ohne Abschlusszeile '-- Dump completed' (abgeschnitten) — Abbruch VOR dem Switch.");
    }
    writeln("Dump-Gate OK: ~/{$file} ({$bytes} Bytes)");
})->desc('G7: DB-Dump vor Switch, Abbruch bei leerem Dump');

// ─── vendor:postcheck ────────────────────────────────────────────────────────
// Prüft VOR maintenance:on, ob vendor/ im Release existiert. Ohne vendor/
// wird abgebrochen, BEVOR der Wartungsmodus aktiv ist.

task('vendor:postcheck', function () {
    $releasePath = get('release_path');
    if (!test("[ -d {$releasePath}/vendor ]")) {
        throw new \RuntimeException(
            "VENDOR-POSTCHECK FEHLGESCHLAGEN: {$releasePath}/vendor existiert nicht. "
            . "Deploy abgebrochen VOR Wartungsmodus."
        );
    }
    writeln("vendor:postcheck OK — vendor/ vorhanden.");
})->desc('Prüft vendor/ vor maintenance:on');

// ─── maintenance:on ──────────────────────────────────────────────────────────

task('maintenance:on', function () {
    run("export PATH=\"\$HOME/bin:\$PATH\" PHP_INI_SCAN_DIR=\"\$HOME/.cl.selector:/opt/alt/php85/link/conf\"; cd {{release_path}} && ~/bin/php -d memory_limit=512M vendor/drush/drush/drush.php state:set system.maintenance_mode 1");
    run("date +%s > {{deploy_path}}/.dep/maintenance.on");
    writeln("maintenance:on — Wartungsmodus aktiv (Marker gesetzt).");
})->desc('Wartungsmodus AN');

// ─── maintenance:off ─────────────────────────────────────────────────────────

task('maintenance:off', function () {
    // Read-Back-Version (Vorfall 20.12.2026: state:set ohne Pruefung liess den
    // Wartungsmodus still an -> Proben sahen 503 -> falsches Rollback). Versucht
    // bis 3x und liest den Zustand zurueck; nur bei '0' ist der Task erledigt.
    maintenance_off_verified(get('deploy_path'));
})->desc('Wartungsmodus AUS (verifiziert, mit Read-Back)');

// ─── drush:deploy ────────────────────────────────────────────────────────────
// Führt drush deploy aus (updb + cim + cr).

task('drush:deploy', function () {
    cd('{{deploy_path}}/current');
    $php = 'export PATH="$HOME/bin:$PATH" PHP_INI_SCAN_DIR="$HOME/.cl.selector:/opt/alt/php85/link/conf"; ~/bin/php -d memory_limit=512M vendor/drush/drush/drush.php';
    // DREI direkte Aufrufe statt 'drush deploy': das Meta-Command spawnt Subprozesse
    // ueber #!/usr/bin/env php -> System-PHP 7.2 -> Parse-Error in symfony/string.
    // Ausgaben IMMER ins Log schreiben (Vorfall 16.11.2026: geschluckte updb-Ausgabe
    // liess einen stillen No-Op-Update-Lauf unentdeckt). Drush loggt nach STDERR —
    // 2>&1 ist Pflicht, sonst liefert run() leeren STDOUT und die Assertion feuert falsch.
    // P9: maintenance.hold = updatedb angefangen, aber nicht bewiesen fertig.
    // P7: rollback_cim = Release ohne DB-Updates, alte Config darf zurueck.
    // Beides als Server-Datei: ueberlebt Prozesswechsel und Runner-Abbruch.
    $holdFile = '{{deploy_path}}/.dep/maintenance.hold';
    $cimFile = '{{deploy_path}}/.dep/rollback_cim';
    run("rm -f {$cimFile}");
    $before = run("$php updatedb:status 2>&1");
    $pending = stripos($before, 'No database updates required') === false && stripos($before, 'keine Datenbank-Aktualisierungen') === false;
    $heldBefore = test("[ -f {$holdFile} ]");
    if ($pending) {
        run("touch {$holdFile}");
    }
    writeln('updb: ' . run("$php updatedb --yes --no-cache-clear 2>&1"));
    $status = run("$php updatedb:status 2>&1");
    writeln('updb-status: ' . $status);
    // Assertion: nach updb duerfen KEINE offenen Updates vorliegen. Ein abgebrochenes
    // oder halbes Update bleibt pending -> RuntimeException -> deploy:failed ->
    // Auto-Rollback. Stille No-Op-Markierungen faengt nur die Post-Condition im Hook
    // selbst (siehe AGENTS.md, Daten-Update-Hooks).
    if (stripos($status, 'No database updates required') === false && stripos($status, 'keine Datenbank-Aktualisierungen') === false) {
        throw new \RuntimeException("updatedb:status meldet offene Updates nach dem Lauf: $status");
    }
    if ($pending && !$heldBefore) {
        run("rm -f {$holdFile}");
    }
    // ── Config-Import (Weg B, Experten-Audit 22.12.2026): KEIN Auto-Sync mehr.
    // VOR jedem Deploy muss `drush cex` auf PROD gelaufen und ins Repo committed
    // sein (Pre-Deploy-Schritt im RUNBOOK) — dann ist config/sync = DB-Stand und
    // dieser Import ist ein No-Op. Ein Drift wird NUR als Warning geloggt; der
    // Import faehrt mit dem REPO-Stand fort (UI-Aenderung geht verloren wenn der
    // cex fehlt — deshalb ist er Pflichtschritt, kein Automatismus). Den harten
    // Abbruch bei Drift macht config:drift_check VOR dem Switch (Audit-Fund R2).
    if (config_status_drift($php) !== []) {
        writeln('::warning::config: Drift vor config:import erkannt — UI-Aenderungen wuerden mit dem Repo-Stand ueberschrieben. drush cex auf PROD ausfuehren + committen (RUNBOOK Pre-Deploy)! Import faehrt mit REPO-Stand fort.');
    }
    if (!$pending) {
        run("basename \"$(readlink -f {{deploy_path}}/current)\" > {$cimFile}");
    }
    writeln('config:import: ' . run("$php config:import --yes 2>&1"));
    $postList = config_status_drift($php);
    $postStatus = $postList === null ? 'config:status nicht auswertbar' : implode(', ', array_keys($postList));
    writeln('config:post-status: ' . ($postStatus === '' ? 'synchron' : $postStatus));
    // Assertion: nach dem Import muss Config synchron sein. Notaus per
    // DEPLOY_IGNORE_CONFIG_DRIFT=1 (z.B. bekannte Phanto-Driften durch
    // schema-fremde Felder, siehe Commit 7fb3c96) — wird prominent geloggt.
    $postDrift = $postList !== [];
    if ($postDrift && getenv('DEPLOY_IGNORE_CONFIG_DRIFT') !== '1') {
        throw new \RuntimeException("config:status meldet nach config:import noch Abweichungen: $postStatus");
    }
    if ($postDrift) {
        writeln('::warning::config: Post-cim-Assertion per DEPLOY_IGNORE_CONFIG_DRIFT=1 umgangen — Abweichungen manuell pruefen!');
    }
    writeln('cr: ' . run("$php cr 2>&1"));
    writeln("drush:deploy abgeschlossen (updatedb + config:import + cr, Status-Assertion OK).");
})->desc('DB-Update + Config-Import + Cache-Rebuild (direkte Aufrufe)');

// ─── probe:post ──────────────────────────────────────────────────────────────
// Proben per curl vom RUNNER aus gegen deploy/probe-expectations.txt.
// Läuft NACH drush:deploy, VOR maintenance:off.

task('probe:post', function () {
    // Nur die SIM setzt probe_stub: keine Netz-Aufrufe (CI erreicht PROD nicht).
    if (get('probe_stub', false)) {
        writeln('[SIM] probe:post uebersprungen/gestubbt');
        return;
    }

    $expectationsFile = 'deploy/probe-expectations.txt';

    if (!file_exists($expectationsFile)) {
        throw new \RuntimeException("{$expectationsFile} nicht gefunden.");
    }

    // Feste Domain-Liste (alle Hubs)
    $domains = [
        'https://www.watercraft-fishing.com',
        'https://boilies.watercraft-fishing.com',
        'https://tackle.watercraft-fishing.com',
        'https://schnuere.watercraft-fishing.com',
    ];

    // Pfade, Marker und Regeln aus probe-expectations.txt lesen
    $paths = [];
    $markers = [];
    $rules = [];
    $public = [];
    $render = [];
    $renderMin = 0;
    $real200 = 0;
    $lines = file($expectationsFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') {
            continue;
        }
        // Format: path /de
        if (preg_match('/^path\s+(.+)$/', $line, $m)) {
            $paths[] = trim($m[1]);
            continue;
        }
        // Format: marker <main (gehört zum zuletzt gelesenen path).
        // Mehrere Marker pro Pfad erlaubt (alle müssen im Body vorkommen).
        if (preg_match('/^marker\s+(.+)$/', $line, $m)) {
            if (count($paths) === 0) {
                throw new \RuntimeException("{$expectationsFile}: marker-Zeile ohne vorherige path-Zeile");
            }
            $markers[ $paths[count($paths)-1] ][] = trim($m[1]);
            continue;
        }
        // Format: public /user/login (Beta-frei: auf allen Hubs zwingend 200)
        if (preg_match('/^public\s+(.+)$/', $line, $m)) {
            $public[trim($m[1])] = true;
            continue;
        }
        // Format: render /de <main (Rendering per Drush, hinter dem Beta-Gate)
        if (preg_match('/^render\s+(\S+)\s+(.+)$/', $line, $m)) {
            $render[$m[1]][] = trim($m[2]);
            continue;
        }
        if (preg_match('/^render_min\s+(\d+)$/', $line, $m)) {
            $renderMin = (int) $m[1];
            continue;
        }
        // Regel-Format: <hub-pattern>: <erlaubte Codes>
        if (preg_match('/^([^:]+):\s*(.+)$/', $line, $m)) {
            $rules[] = [
                'glob' => trim($m[1]),
                'codes' => array_map('trim', explode(' ', $m[2])),
            ];
        }
    }

    if (empty($paths)) {
        throw new \RuntimeException("{$expectationsFile}: keine path-Zeilen gefunden.");
    }
    if (empty($rules)) {
        throw new \RuntimeException("{$expectationsFile}: keine Regeln gefunden.");
    }
    foreach ($paths as $p) {
        if (!isset($markers[$p])) {
            throw new \RuntimeException("{$expectationsFile}: kein Content-Marker für Pfad '{$p}'.");
        }
    }

    // Jede Domain gegen alle Pfade proben
    foreach ($domains as $domain) {
        $hostname = parse_url($domain, PHP_URL_HOST);

        // Passende Regel finden (erster Match gewinnt)
        $allowedCodes = null;
        foreach ($rules as $rule) {
            if (fnmatch($rule['glob'], $hostname)) {
                $allowedCodes = $rule['codes'];
                break;
            }
        }

        if ($allowedCodes === null) {
        throw new \RuntimeException("Keine Regel für Hostname: {$hostname}");
        }

        foreach ($paths as $path) {
            $url = $domain . $path;
            // Bis zu 3 Versuche: transienter Netzfehler (curl exit 56 → http_code 000)
            // soll keinen ganzen Deploy-Lauf in den Auto-Rollback schicken
            // (Skill cicd-pipelines: Remote-Aufrufe brauchen 2+ Versuche).
            $out = '';
            for ($attempt = 1; $attempt <= 3; $attempt++) {
                // runLocally() wirft bei curl-exit != 0, bevor $code je gesetzt
                // wird — der Fang ist Voraussetzung fuer den Retry.
                try {
                    // -L folgt Redirects (R4-Fund G4): eine 301/302-SCHLEIFE
                    // laesst curl an max-redirs scheitern (Exit 47) statt als
                    // 'Beta-Gate OK' durchzurutschen; der Marker-Check greift
                    // dann auf dem Redirect-ZIEL bei finalem 200.
                    $out = runLocally("curl -s -L --max-redirs 5 -m 20 -w '\n---HTTP:%{http_code}' " . escapeshellarg($url));
                }
                catch (\Throwable) {
                    $out = '';
                }
                $sep = strrpos($out, '---HTTP:');
                $body = ($sep === false) ? '' : substr($out, 0, $sep);
                $code = ($sep === false) ? '000' : trim(substr($out, $sep + 8));
                // Transient = 000 (Netzfehler) ODER 5xx (Wartungsmodus-Lag/FPM-Busy
                // direkt nach maintenance:off — Vorfall 26.11.2026: HTTP 503 eine
                // Sekunde nach Wartungs-Aus liess den ganzen Deploy in den
                // Auto-Rollback laufen, obwohl das Release gesund war).
                // Persistente 5xx fallen weiterhin durch: erst nach 3 Versuchen.
                $transient = ($code === '' || $code === '000'
                    || (strlen($code) === 3 && $code[0] === '5'));
                if (!$transient) {
                    break;
                }
                writeln("Probe: transienter Fehler (HTTP {$code}) auf {$url}, Versuch {$attempt}/3");
                sleep(3);
            }
            $expected = isset($public[$path]) ? ['200'] : $allowedCodes;
            if (!in_array($code, $expected, true)) {
                throw new \RuntimeException(
                    "PROBE FEHLGESCHLAGEN: {$url} → HTTP {$code}"
                    . " (erwartet: " . implode(',', $expected) . ", 3 Versuche)"
                );
            }
            // Content-Marker NUR bei HTTP 200: 403 = Beta-Gate (by Design),
            // dort liefert der Body die Login-Seite ohne Inhalts-Marker.
            if ($code === '200') {
                if (!isset($markers[$path])) {
                    throw new \RuntimeException("KEIN CONTENT-MARKER DEFINIERT für Pfad: {$path}");
                }
                foreach ($markers[$path] as $marker) {
                    if (strpos($body, $marker) === false) {
                        throw new \RuntimeException("CONTENT-MARKER FEHLT: {$url} → erwartet '{$marker}' im Body (HTTP {$code})");
                    }
                }
                $real200++;
                writeln("Probe OK: {$url} → HTTP {$code} (Marker '" . implode("', '", $markers[$path]) . "')");
            }
            else {
                writeln("Probe OK: {$url} → HTTP {$code} (Beta-Gate, kein Marker-Check)");
            }
        }
    }
    // P5: nur 403 beweist nichts — Mindestzahl echter 200er mit Marker.
    $min200 = count($domains) * max(1, count($public));
    if ($real200 < $min200) {
        throw new \RuntimeException("PROBE FEHLGESCHLAGEN: nur {$real200} echte 200er mit Marker-Check, Minimum {$min200}.");
    }
    // P42: anonym sind die Inhaltsseiten 403; deshalb auf dem Server rendern.
    probe_render($domains, $render, $renderMin);
    writeln("probe:post — alle Proben bestanden (" . count($domains) * count($paths) . " Checks).");
})->desc('HTTP-Proben vom Runner aus');

// ─── watchdog:pre / watchdog:post (Watchdog-Diff) ────────────────────────────
task('watchdog:pre', function () {
    cd('{{deploy_path}}/current');
    $count = trim(run("export PATH=\"\$HOME/bin:\$PATH\" PHP_INI_SCAN_DIR=\"\$HOME/.cl.selector:/opt/alt/php85/link/conf\"; ~/bin/php -d memory_limit=512M vendor/drush/drush/drush.php sqlq 'SELECT COUNT(*) FROM watchdog WHERE severity <= 3'"));
    set('wd_error_before', (int) $count);
    writeln("watchdog:pre — {$count} Watchdog-Eintraege severity<=3 (Emergency..Error, inkl. php-Typ) vor dem Deploy.");
})->desc('Zaehler php-Errors VOR dem Deploy');

task('watchdog:post', function () {
    cd('{{deploy_path}}/current');
    $count = trim(run("export PATH=\"\$HOME/bin:\$PATH\" PHP_INI_SCAN_DIR=\"\$HOME/.cl.selector:/opt/alt/php85/link/conf\"; ~/bin/php -d memory_limit=512M vendor/drush/drush/drush.php sqlq 'SELECT COUNT(*) FROM watchdog WHERE severity <= 3'"));
    $before = (int) get('wd_error_before', 0);
    $delta = ((int) $count) - $before;
    if ($delta > 0) {
    writeln("::warning::watchdog: {$delta} NEUE php-Errors seit Deploy (severity<=3: {$before} -> {$count}). Details: drush watchdog:show --type=php");
    writeln("watchdog:post — WARN: {$delta} neue Errors (kein Rollback).");
    } else {
    writeln("watchdog:post — OK: keine neuen php-Errors ({$count}).");
    }
})->desc('Vergleicht php-Errors NACH dem Deploy (WARN, kein Rollback)');

/**
 * R4-Fund G1: Rollback/Deploy-Failure tauschen CODE, nicht die DB.
 * Nach Schema-Updates (hook_update_N) kann alte Code-Version gegen neue DB
 * laufen — bei additiven Updates meist vertraeglich, bei Spalten-Loeschungen
 * nicht. Auto-Restore des pre-Deploy-Dumps ist bewusst KEIN Default (im
 * Wartungsfenster geschriebene Daten, z.B. Shopify-Webhooks/Cron, gingen
 * verloren) — deshalb zeigt diese Hinweis-Zeile den MANUELLEN Befehl.
 */
// ─── patch:record (Patchhistorie aeo_deploy_log) ──────────────────────────────
// Erfasst das Deploy automatisch als Patch-Eintrag (Admin: Berichte →
// Patchhistorie). Die Werte kommen als dep -o Optionen aus dem Workflow
// (deploy-releases.yml); die Patch-Nummer vergibt der Command automatisch.
task('patch:record', function () {
    $php = 'export PATH="$HOME/bin:$PATH" PHP_INI_SCAN_DIR="$HOME/.cl.selector:/opt/alt/php85/link/conf"; ~/bin/php -d memory_limit=512M vendor/drush/drush/drush.php';
    $files = (string) get('deploy_patch_files', '');
    $note = (string) get('deploy_patch_note', '');
    $sha = (string) get('deploy_sha', '');
    $actor = (string) get('deploy_actor', 'deploy-pipeline');
    $cmd = "{$php} adl:record --skip-duplicate --files=" . escapeshellarg($files)
        . ' --note=' . escapeshellarg($note)
        . ' --commit=' . escapeshellarg((string) substr($sha, 0, 8))
        . ' --by=' . escapeshellarg($actor);
    // Soft-Fail: die Erfassung ist informativ — ein Fehler (z.B. Modul noch
    // nicht installiert beim ERSTEN Deploy) darf NIEMALS den Deploy-Flow
    // abbrechen oder einen Rollback ausloesen (Sim T24 hat genau das gezeigt).
    try {
        // cd {{release_path}} ist PROD-Pflicht (der Command liegt im Release);
        // in der Sim existiert release_path in Einzel-Task-Tests nicht — dort
        // faengt der try/catch den Fehlschlag als Warning ab statt die Kette
        // zu brechen (Vorfall: Deploy 47064163327/47065268608).
        run("cd {{release_path}} && " . $cmd);
        writeln('patch:record — Patch in aeo_deploy_log erfasst.');
    }
    catch (\Throwable $e) {
        writeln('::warning::patch:record fehlgeschlagen (kein Rollback): ' . $e->getMessage());
    }
})->desc('Erfasst das Deploy automatisch in der Patchhistorie (aeo_deploy_log)');

function db_restore_hint(): void {
    // dump:pre erzeugt backup_web_pre_<Ymd_His>.sql. [0-9] haelt fremde Dumps wie
    // backup_web_pre_restore_* draussen: der IST-Dump aus dem Runbook waere sonst
    // der juengste Treffer und wuerde den kaputten Stand zurueckspielen (R3).
    $latestDump = trim((string) run("ls -t ~/backup_web_pre_[0-9]*.sql 2>/dev/null | head -1 || true"));
    $php = '~/bin/php vendor/drush/drush/drush.php';
    writeln("DB-HINWEIS: Code-Stand ALT, DB-Stand NEU (kein automatisches Restore).");
    if ($latestDump !== '') {
        writeln("DB-RESTORE nur bei sichtbarer Schema-Inkompatibilitaet (SQL-Fehler), manuell:");
        writeln("  Vorher IST-Stand sichern und Zeitstempel pruefen (deploy/deployer/runbook.md §5).");
        writeln('  cd ' . get('deploy_path') . "/current && {$php} sql:query --file={$latestDump} && {$php} cr");
    } else {
        writeln("KEIN pre-Deploy-Dump gefunden — DB-Restore nicht moeglich!");
    }
}

/**
 * Schaltet den Wartungsmodus aus und BEWEIST den Zustand per Read-Back.
 *
 * Vorfall 20.12.2026: Im DB-Sturm (Too many connections) scheiterte das
 * drush-Kommando; `|| true` verschluckte den Fehler still — der Wartungsmodus
 * blieb an (503 auf allen Hubs), obwohl der Failed-Pfad „erfolgreich" lief.
 * Deshalb: bis zu 3 Versuche, danach Read-Back und ::warning:: statt stiller
 * Annahme.
 */
function maintenance_off_verified(string $deployPath): void {
    $php = 'export PATH="$HOME/bin:$PATH" PHP_INI_SCAN_DIR="$HOME/.cl.selector:/opt/alt/php85/link/conf"; cd ' . $deployPath . '/current && ~/bin/php -d memory_limit=512M vendor/drush/drush/drush.php';
    for ($i = 1; $i <= 3; $i++) {
        run("$php state:set system.maintenance_mode 0 2>&1 | tail -1 || true");
        run("rm -f {$deployPath}/.dep/maintenance.on");
        $state = trim((string) run("$php state:get system.maintenance_mode 2>&1 | tail -1 || true"));
        if ($state === '0') {
            writeln("maintenance:off verifiziert (Read-Back = 0, Versuch {$i}).");
            return;
        }
        writeln("::warning::maintenance:off Read-Back = '{$state}' (Versuch {$i}) — erneut.");
        sleep(3);
    }
    writeln('::warning::maintenance:off NICHT verifiziert — Wartungsmodus manuell pruefen (drush state:set system.maintenance_mode 0)!');
}

/**
 * config:status als JSON (P26); NULL = Antwort nicht auswertbar.
 */
function config_status_drift(string $php): ?array {
    $drift = json_decode(trim(run("$php config:status --format=json")), true);
    return is_array($drift) ? $drift : null;
}

/**
 * P7: ohne DB-Updates die Config des zurueckgerollten Release importieren.
 */
function rollback_config_restore(string $deployPath, string $badRelease): void {
    $marker = trim((string) run("cat {$deployPath}/.dep/rollback_cim 2>/dev/null || true"));
    if ($marker !== $badRelease) {
        writeln('::warning::Rollback: alte Config NICHT automatisch importiert (DB-Updates gelaufen oder Stand unbekannt) — Handgriff: deploy/RUNBOOK.md, Config nach Rollback.');
        return;
    }
    $php = 'export PATH="$HOME/bin:$PATH" PHP_INI_SCAN_DIR="$HOME/.cl.selector:/opt/alt/php85/link/conf"; cd ' . $deployPath . '/current && ~/bin/php -d memory_limit=512M vendor/drush/drush/drush.php';
    try {
        writeln('Rollback config:import: ' . run("$php config:import --yes 2>&1"));
        run("$php cr 2>&1");
    }
    catch (\Throwable $e) {
        writeln('::error::Rollback: config:import der alten Config fehlgeschlagen — Handgriff in deploy/RUNBOOK.md: ' . $e->getMessage());
    }
}

/**
 * P9: nach abgebrochenem updatedb bleibt der Wartungsmodus an (Alarm).
 */
function rollback_keep_maintenance(string $deployPath): bool {
    if (!test("[ -f {$deployPath}/.dep/maintenance.hold ]")) {
        return false;
    }
    run('export PATH="$HOME/bin:$PATH" PHP_INI_SCAN_DIR="$HOME/.cl.selector:/opt/alt/php85/link/conf"; cd ' . $deployPath . '/current && ~/bin/php -d memory_limit=512M vendor/drush/drush/drush.php state:set system.maintenance_mode 1 || true');
    writeln('::error::ALARM: updatedb abgebrochen — DB halb migriert. Wartungsmodus BLEIBT AN. Handeln: deploy/RUNBOOK.md, updatedb abgebrochen.');
    return true;
}

/**
 * P42: Inhaltsproben per drush/probe-render.php, Mindestzahl echter 200er.
 */
function probe_render(array $domains, array $render, int $min): void {
    if ($render === []) {
        return;
    }
    $current = get('deploy_path') . '/current';
    // Nur nach einem Rollback darf das Skript fehlen (Release vor P42).
    if (get('render_optional', false) && !test("[ -f {$current}/drush/probe-render.php ]")) {
        writeln('::warning::Rollback-Release ohne drush/probe-render.php — Render-Proben uebersprungen.');
        return;
    }
    $php = 'export PATH="$HOME/bin:$PATH" PHP_INI_SCAN_DIR="$HOME/.cl.selector:/opt/alt/php85/link/conf"; cd ' . $current . ' && ~/bin/php -d memory_limit=512M vendor/drush/drush/drush.php';
    $ok = 0;
    foreach ($domains as $domain) {
        // tackle leitet per 301 auf schnuere um, dort wird nichts gerendert.
        if (str_contains($domain, '//tackle.')) {
            continue;
        }
        foreach ($render as $path => $markers) {
            $out = (string) run("$php --uri=" . escapeshellarg($domain) . " php:script probe-render --script-path={$current}/drush -- " . escapeshellarg($path));
            $sep = strrpos($out, '---HTTP:');
            $code = $sep === false ? '000' : trim(substr($out, $sep + 8));
            if ($code !== '200') {
                throw new \RuntimeException("RENDER-PROBE FEHLGESCHLAGEN: {$domain}{$path} → HTTP {$code}");
            }
            foreach ($markers as $marker) {
                if (strpos(substr($out, 0, $sep), $marker) === false) {
                    throw new \RuntimeException("RENDER-MARKER FEHLT: {$domain}{$path} → erwartet '{$marker}'");
                }
            }
            $ok++;
            writeln("Render OK: {$domain}{$path} → HTTP 200");
        }
    }
    if ($ok < $min || $min < 1) {
        throw new \RuntimeException("RENDER-PROBE FEHLGESCHLAGEN: {$ok} echte 200er, render_min {$min} (muss >= 1 sein).");
    }
    writeln("Render-Proben: {$ok} echte 200er (Minimum {$min}).");
}

/**
 * P9: Proben nach dem Rollback; FALSE = Alarm.
 */
function rollback_probe(): bool {
    if (!get('rollback_probe')) {
        return true;
    }
    try {
        set('render_optional', true);
        invoke('probe:post');
        return true;
    }
    catch (\Throwable $e) {
        writeln('::error::ALARM: Proben NACH dem Rollback fehlgeschlagen: ' . $e->getMessage());
        return false;
    }
}

function audit_line(string $status): void {
    $path = get('deploy_path');
    $startFile = sys_get_temp_dir() . '/aeo_deploy_start';
    $start = is_file($startFile) ? (float) file_get_contents($startFile) : 0.0;
    $durTxt = $start > 0 ? ((int) round(microtime(true) - $start)) . 's' : '?s';
    $sha = trim((string) runLocally('git rev-parse --short HEAD 2>/dev/null || echo unknown'));
    $line = date('c') . ' | ' . $sha . ' | ' . $status . ' | ' . $durTxt;
    try {
        run("echo " . escapeshellarg($line) . " >> {$path}/revisions.log && tail -n 100 {$path}/revisions.log > {$path}/revisions.log.t && mv {$path}/revisions.log.t {$path}/revisions.log");
    } catch (\Throwable $e) {
    writeln("::warning::audit: revisions.log nicht beschreibbar (Deploy läuft weiter).");
        return;
    } finally {
        @unlink($startFile);
        @unlink(sys_get_temp_dir() . '/aeo_rolled_back');
    }
    writeln("audit: revisions.log → " . $line);
}

task('audit:markstart', function () {
    file_put_contents(sys_get_temp_dir() . '/aeo_deploy_start', (string) microtime(true));
})->desc('Deploy-Startzeit persistieren (Datei statt Speicher — Hook-Prozess-Wechsel)');
before('deploy', 'audit:markstart');

task('audit:log', function () {
    run('rm -f ' . get('deploy_path') . '/.dep/maintenance.hold');
    audit_line('success');
})->desc('P1.2: revisions.log-Zeile nach Erfolg');
after('deploy:success', 'audit:log');

// ═══════════════════════════════════════════════════════════════════════════════
// HOOKS (Wartungsmodus-Reihenfolge nach §9)
// ═══════════════════════════════════════════════════════════════════════════════

// WICHTIG: Deployer listet before-Hooks in umgekehrter Registrierungsreihenfolge.
// Gewuenschte AUSFUEHRUNG: vendor:postcheck -> dump:pre -> maintenance:on.
// Registrierung also umgekehrt (Beweis: dep tree deploy).
// 1. VOR Switch: Wartungsmodus AN
before('deploy:symlink', 'maintenance:on');
// 2. VOR Switch: Dump-Gate (G7) — frischer DB-Dump, MUSS >0 Bytes sein
before('deploy:symlink', 'dump:pre');
// 3. VOR Switch: vendor:postcheck (blockt VOR Wartungsmodus)
before('deploy:symlink', 'vendor:postcheck');

// 3. NACH Switch: drush deploy (updb + cim + cr)
after('deploy:symlink', 'drush:deploy');

// 4. NACH drush deploy: ERST Wartungsmodus AUS (sonst sehen die Proben 503!),
//    DANN HTTP-Proben gegen den echten User-Zustand.
after('drush:deploy', 'maintenance:off');
after('maintenance:off', 'probe:post');
after('probe:post', 'watchdog:post');
after('watchdog:post', 'patch:record');

// 5. NACH deploy:success (Ende des Default-Flows): Wartungsmodus AUS
//    ENTFERNT (22.12.2026): doppelter Aufruf — after('drush:deploy','maintenance:off')
//    laeuft bereits; der zweite war redundant und verdoppelte die Angriffsflaeche.

// ═══════════════════════════════════════════════════════════════════════════════
// ROLLBACK (override des Default-Tasks)
// ═══════════════════════════════════════════════════════════════════════════════

// Vor dem Switch den AKTIVEN Stand merken (echtes Rollback-Ziel).
// Registrations-UMKEHR: dieser Hook wird als letzter registriert → läuft zuerst.
task('deploy:record_previous', function () {
    $deployPath = get('deploy_path');
    $currentLink = get('current_path');
    // readlink tolerant: fehlt der Symlink (Erst-Deploy, Disaster Recovery),
    // schreiben wir NO_PREVIOUS_RELEASE als Platzhalter.
    // ACHTUNG: GNU readlink -f liefert bei fehlendem LETZTEN Pfadteil Exit 0 +
    // Pfad — deshalb explizit auf das Symlink-Attribut pruefen (Sim-Fund T23:
    // der reine readlink-Weg schrieb fälschlich 'current' statt des Platzhalters).
    $link = trim(run("if [ -L {$currentLink} ]; then readlink -f {$currentLink}; fi"));
    if (!$link) {
        $target = "NO_PREVIOUS_RELEASE";
        writeln("WARNUNG: {$currentLink} existiert nicht — PREVIOUS_RELEASE = NO_PREVIOUS_RELEASE (Erst-Deploy oder Disaster Recovery).");
    } else {
        $target = basename($link);
    }
    run("echo '{$target}' > {$deployPath}/PREVIOUS_RELEASE");
    writeln("Rollback-Anker gemerkt: PREVIOUS_RELEASE = {$target}");
})->desc('Merkt den vor dem Deploy aktiven Release-Stand');
before('deploy:symlink', 'deploy:record_previous');
before('deploy:symlink', 'watchdog:pre');

// ─── config:drift_check (Audit-Fund R2) ──────────────────────────────────────
// Vergleicht im noch AKTIVEN Release die DB-Config mit dessen config/sync.
// Drift = UI-Aenderung ohne `drush cex` — config:import wuerde sie ueberschreiben.
// Deshalb harter Abbruch VOR Wartungsmodus, Dump und Switch. JSON statt
// Text-Regex: jeder Status zaehlt (auch 'Only in sync dir'), und eine unlesbare
// Antwort bricht ebenfalls ab. Bewusst ohne Umgehung: `drush cex` behebt den Drift.
task('config:drift_check', function () {
    if (!test('[ -L {{current_path}} ]')) {
        writeln('config:drift_check — kein aktives Release (Erst-Deploy), uebersprungen.');
        return;
    }
    $out = run('export PATH="$HOME/bin:$PATH" PHP_INI_SCAN_DIR="$HOME/.cl.selector:/opt/alt/php85/link/conf"; cd {{current_path}} && ~/bin/php -d memory_limit=512M vendor/drush/drush/drush.php config:status --format=json');
    $drift = json_decode(trim($out), true);
    if (!is_array($drift)) {
        throw new \RuntimeException("CONFIG-DRIFT-CHECK: config:status nicht auswertbar — Abbruch VOR dem Switch. Ausgabe: {$out}");
    }
    if ($drift) {
        throw new \RuntimeException(
            'CONFIG-DRIFT im aktiven Release (' . count($drift) . '): ' . implode(', ', array_keys($drift))
            . ' — Abbruch VOR dem Switch. drush cex auf PROD ausfuehren, config/sync committen, neu deployen (RUNBOOK Pre-Deploy).'
        );
    }
    writeln('config:drift_check OK — DB-Config = config/sync des aktiven Release.');
})->desc('R2: Abbruch bei Config-Drift im aktiven Release');
// Zuletzt registriert → laeuft als erster Hook vor dem Switch.
before('deploy:symlink', 'config:drift_check');

task('rollback', function () {
    $flagFile = sys_get_temp_dir() . '/aeo_rolled_back';
    file_put_contents($flagFile, '1');
    $deployPath = get('deploy_path');
    $currentLink = get('current_path');

    // Aktuelles Release ermitteln
    $currentRelease = basename(run("readlink -f {$currentLink}"));

    // BAD_RELEASE im aktuellen Release markieren (wie Deployer-Default)
    run("echo 'BAD_RELEASE' > {$deployPath}/releases/{$currentRelease}/BAD_RELEASE");
    writeln("BAD_RELEASE marker in releases/{$currentRelease}");

    // Voriges Release: der beim Switch gemerkte Stand (PREVIOUS_RELEASE).
    // NICHT releases_list[1] — das zweitneueste Verzeichnis ist nicht der
    // vorher aktive Stand (bewiesen: Run 41278521105 rollte auf das Release
    // eines zuvor MISSLUNGENEN Laufs zurück statt auf den Alt-Stand).
    $previous = basename(run("cat {$deployPath}/PREVIOUS_RELEASE 2>/dev/null || true"));
    if (!$previous) {
        // Fail-safe: ohne Anker lieber zweitneuestes Release als gar kein Rollback.
        $releasesList = get('releases_list');
        $previous = $releasesList[1] ?? null;
    writeln("WARNUNG: PREVIOUS_RELEASE fehlt — Fallback auf releases_list[1] = " . ($previous ?? 'keins'));
    }
    if (!$previous || $previous === $currentRelease) {
        throw new \RuntimeException("Kein gültiges voriges Release für Rollback vorhanden.");
    }

    // Wartungsmodus AN auf aktuellem Release
    run("export PATH=\"\$HOME/bin:\$PATH\" PHP_INI_SCAN_DIR=\"\$HOME/.cl.selector:/opt/alt/php85/link/conf\"; cd {$deployPath}/current && ~/bin/php -d memory_limit=512M vendor/drush/drush/drush.php state:set system.maintenance_mode 1");
    writeln("Rollback: Wartungsmodus AN");

    // Prüfen ob das Ziel-Release existiert, bevor der Symlink geschaltet wird
    if (!test("[ -d {$deployPath}/releases/{$previous} ]")) {
        throw new \RuntimeException("Rollback-Ziel releases/{$previous} existiert nicht — Symlink-Switch abgebrochen.");
    }

    try {
        // Atomarer Switch: ln -s ... current.new && mv -T current.new current
        run("export PATH=\"\$HOME/bin:\$PATH\" PHP_INI_SCAN_DIR=\"\$HOME/.cl.selector:/opt/alt/php85/link/conf\"; cd {$deployPath} && ln -s releases/{$previous} current.new && mv -T current.new current");
        writeln("Rollback: Symlink atomar geschaltet → releases/{$previous}");

        // Cache-Rebuild auf zurückgerolltem Release
        run("export PATH=\"\$HOME/bin:\$PATH\" PHP_INI_SCAN_DIR=\"\$HOME/.cl.selector:/opt/alt/php85/link/conf\"; cd {$deployPath}/current && ~/bin/php -d memory_limit=512M vendor/drush/drush/drush.php cr");
        writeln("Rollback: Cache rebuild abgeschlossen");

        $held = rollback_keep_maintenance($deployPath);
        if (!$held) {
            rollback_config_restore($deployPath, $currentRelease);
            // Wartungsmodus AUS (mit Read-Back — kein stiller state:set wie frueher)
            maintenance_off_verified($deployPath);
            writeln("Rollback: Wartungsmodus AUS (maintenance_off_verified)");
        }
    } finally {
        // Lock auf jeden Fall entfernen — auch bei Fehlschlag der drush-Aufrufe
        run("rm -f {$deployPath}/.dep/deploy.lock");
    }
    db_restore_hint();
    if ($held || !rollback_probe()) {
        throw new \RuntimeException('Rollback geschaltet, aber ALARM: ' . ($held ? 'Wartungsmodus bleibt an (updatedb abgebrochen).' : 'Proben fehlgeschlagen.'));
    }
    writeln("Rollback abgeschlossen.");
})->desc('Rollback: atomarer Switch auf voriges Release + Wartungsmodus');

// ═══════════════════════════════════════════════════════════════════════════════
// FAILED-HOOK — löscht unvollständiges Release
// ═══════════════════════════════════════════════════════════════════════════════

fail('deploy', 'deploy:failed');
// Auto-Rollback: scheitert drush:deploy oder probe:post NACH dem Switch,
// wird SOFORT auf das vorige Release zurückgeschaltet (atomar).
fail('drush:deploy', 'rollback');
fail('probe:post', 'rollback');

task('deploy:failed', function () {
    $releasePath = get('release_path');
    $currentLink = get('current_path');
    $deployPath = get('deploy_path');
    // ZUERST prüfen: Ist das neue Release schon AKTIV (Switch war schon)?
    if (test("[ \"\$(readlink -f {$currentLink})\" = \"\$(readlink -f {$releasePath})\" ]")) {
        // Aktives Release NIEMALS löschen — rollback (fail-Hook) hat zurückgeschaltet;
        // nur aufräumen, falls noch aktiv (dann ist rollback selbst gescheitert).
        // INLINE-AUTO-ROLLBACK: fail()-Hooks feuern bei After-Hook-Fehlern NICHT
        // (bewiesen Run 40302285072) — deshalb wird hier garantiert zurueckgeschaltet.
        $previous = basename(run("cat {$deployPath}/PREVIOUS_RELEASE 2>/dev/null || true"));
        if (!$previous) {
            $releasesList = get('releases_list');
            $previous = $releasesList[1] ?? null;
            writeln("WARNUNG: PREVIOUS_RELEASE fehlt — Fallback auf releases_list[1] = " . ($previous ?? 'keins'));
        }
        // O12: NO_PREVIOUS_RELEASE oder ein geloeschtes Release nie verlinken
        // (gleiche Existenzpruefung wie im rollback-Task).
        if ($previous && !test("[ -d {$deployPath}/releases/{$previous} ]")) {
            writeln("WARNUNG: Rollback-Ziel releases/{$previous} existiert nicht — kein Symlink-Switch.");
            $previous = null;
        }
        if ($previous) {
            run("echo 'BAD_RELEASE' > {$releasePath}/BAD_RELEASE");
            run("cd {$deployPath} && ln -s releases/{$previous} current.new && mv -T current.new current");
            run("export PATH=\"\$HOME/bin:\$PATH\" PHP_INI_SCAN_DIR=\"\$HOME/.cl.selector:/opt/alt/php85/link/conf\"; cd {$deployPath}/current && ~/bin/php -d memory_limit=512M vendor/drush/drush/drush.php cr || true");
            writeln("deploy:failed — AUTO-ROLLBACK auf releases/{$previous} (atomar).");
        } else {
            writeln("deploy:failed — KEIN voriges Release! Manuelles Runbook noetig.");
        }
        $held = rollback_keep_maintenance($deployPath);
        if ($previous && !$held) {
            rollback_config_restore($deployPath, basename($releasePath));
        }
        db_restore_hint();
    // Wartungsmodus AUS + READ-BACK (Vorfall 20.12.2026: im DB-Sturm scheiterte
    // das drush-Kommando, `|| true` verschluckte es still — der Wartungsmodus
    // blieb an und alle Hubs lieferten 503, obwohl der Failed-Pfad „gelaufen"
    // war. Jetzt wird der Zustand zurueckgelesen und notfalls 2x wiederholt.
    if (!$held) {
        maintenance_off_verified($deployPath);
    }
        run("rm -f {$deployPath}/.dep/deploy.lock");
        if ($previous && !$held) {
            rollback_probe();
        }
        // Audit-Status aus dem TATSAECHLICHEN Verlauf, nicht aus einem nie
        // gesetzten Default (Audit-Fund R9): Inline-Rollback gelaufen = 'rolled_back'.
        audit_line($previous ? 'rolled_back' : 'failed');
        return;
    }
    // Sicherheitsnetz: Wartungsmodus AUS auf dem aktiven (alten) Release —
    // idempotent, falls maintenance:on lief, der Lauf aber vor deploy:success scheiterte.
    // Ausnahme P9: maintenance.hold — DB halb migriert, Wartungsmodus bleibt an.
    if (!rollback_keep_maintenance($deployPath)) {
        maintenance_off_verified($deployPath);
    }
        if (test("[ -d {$releasePath} ]")) {
        run("rm -rf {$releasePath}");
    writeln("deploy:failed — partielles Release entfernt: {$releasePath}");
    }
    // Lock auf jeden Fall entfernen.
    run("rm -f {$deployPath}/.dep/deploy.lock");
    audit_line(is_file(sys_get_temp_dir() . '/aeo_rolled_back') ? 'rolled_back' : 'failed');
})->desc('Cleanup nach Fehlschlag: partielles Release löschen (nie das aktive!)');
