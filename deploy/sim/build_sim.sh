#!/bin/bash
# =============================================================================
# build_sim.sh — Baut frischen Simulator-Baum (Ziel + Fixture-Quelle)
# Aufruf: SIM_PATH=/tmp/aeo-sim-test-XXX bash build_sim.sh
# =============================================================================
set -euo pipefail

SIM_PATH="${SIM_PATH:-/tmp/aeo-hub-sim}"
REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
SIM_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SRC_DIR="$SIM_DIR/src"

echo "=== build_sim.sh ==="
echo "SIM_PATH: $SIM_PATH"
echo "REPO_ROOT: $REPO_ROOT"
echo "SRC_DIR: $SRC_DIR"

# ---------------------------------------------------------------------------
# 1. Ziel-Baum aufräumen und neu anlegen
# ---------------------------------------------------------------------------
rm -rf "$SIM_PATH"
mkdir -p "$SIM_PATH"

# 1a. Composer-Root-Dateien
echo "composer.json stub" > "$SIM_PATH/composer.json"
echo "composer.lock stub" > "$SIM_PATH/composer.lock"

# 1b. vendor/ mit 600+ Dateien (Post-Check erwartet >= 500)
mkdir -p "$SIM_PATH/vendor"
echo '<?php // autoload stub' > "$SIM_PATH/vendor/autoload.php"
for i in $(seq 1 600); do
    echo "stub $i" > "$SIM_PATH/vendor/stub_$i.php"
done
# Extra-Datei die nur am Ziel existiert (für T4: testet Löschung)
echo "EXTRA FILE — only on target, should be deleted by T4" > "$SIM_PATH/vendor/extra_to_delete.php"

# 1c. Docroot watercrafthub/
mkdir -p "$SIM_PATH/watercrafthub/sites/default/files"
mkdir -p "$SIM_PATH/watercrafthub/pub/css"
mkdir -p "$SIM_PATH/watercrafthub/pub/js"
mkdir -p "$SIM_PATH/watercrafthub/pub/styles"
mkdir -p "$SIM_PATH/watercrafthub/pub/translations"
mkdir -p "$SIM_PATH/watercrafthub/pub/languages"
# Upload-Dateien in pub/ (PROD-Only — überleben via Exclude)
echo "upload 1" > "$SIM_PATH/watercrafthub/pub/file1.txt"
echo "upload 2" > "$SIM_PATH/watercrafthub/pub/file2.txt"
# Volatile Dateien (dürfen schrumpfen ohne Alarm)
echo "css file" > "$SIM_PATH/watercrafthub/pub/css/agg.css"
echo "js file" > "$SIM_PATH/watercrafthub/pub/js/agg.js"
echo "target index.php" > "$SIM_PATH/watercrafthub/index.php"
echo "target core lib" > "$SIM_PATH/watercrafthub/core_lib.php"
echo "target module readme" > "$SIM_PATH/watercrafthub/module_readme.txt"
mkdir -p "$SIM_PATH/watercrafthub/sites/default"
# .env — das kritische Secret (für T1, T2, T6, T8)
echo 'DB_PASSWORD=supersecret_on_target' > "$SIM_PATH/watercrafthub/sites/default/.env"
echo '<?php // target settings' > "$SIM_PATH/watercrafthub/sites/default/settings.php"
echo 'target services' > "$SIM_PATH/watercrafthub/sites/default/services.yml"
echo 'target default.settings' > "$SIM_PATH/watercrafthub/sites/default/default.settings.php"
echo 'target upload content' > "$SIM_PATH/watercrafthub/sites/default/files/some_upload.txt"
# Extra-Datei im Docroot die nur am Ziel existiert (für T5: testet Löschung)
echo "EXTRA DOCROOT FILE — only on target, should be deleted by T5" > "$SIM_PATH/watercrafthub/extra_docroot_file.php"

# 1d. Symlinks (W4Y-Autoload-Trick)
ln -s watercrafthub "$SIM_PATH/web"
ln -s web "$SIM_PATH/www"
ln -s web "$SIM_PATH/www94.site181098.web02.robhost.net"

# 1e. Server-Preserve-Ordner
mkdir -p "$SIM_PATH/backups"
mkdir -p "$SIM_PATH/stats"
mkdir -p "$SIM_PATH/imunify-antivirus"
mkdir -p "$SIM_PATH/.ssh"
echo "preserved backup file" > "$SIM_PATH/backups/old_backup.txt"
echo "preserved stats file" > "$SIM_PATH/stats/awstats.conf"
echo "preserved imunify file" > "$SIM_PATH/imunify-antivirus/av.db"
echo "preserved ssh key" > "$SIM_PATH/.ssh/authorized_keys"

# Extra-Datei die bei rsync --delete gelöscht würde (nicht geschützt, für T4/T5)
echo "loose file at target top" > "$SIM_PATH/some_loose_target_file.txt"

# ---------------------------------------------------------------------------
# 2. Fixture-Quelle (sim/src/) frisch aufbauen
# 2a. deploy/ aus dem echten Repo kopieren (testet IMMER den aktuellen Code)
# Achtung: sim/src/ liegt unter deploy/sim/src/ — rekursives Kopieren vermeiden
# Nur die relevanten Dateien kopieren (nicht sim/, nicht logs/, nicht temp-Dateien)
# ---------------------------------------------------------------------------
rm -rf "$SRC_DIR"
mkdir -p "$SRC_DIR/deploy"

cp "$REPO_ROOT/deploy/prod-deploy.sh" "$SRC_DIR/deploy/"
cp "$REPO_ROOT/deploy/prod-rollback.sh" "$SRC_DIR/deploy/"
cp "$REPO_ROOT/deploy/rsync-exclude.txt" "$SRC_DIR/deploy/"
cp "$REPO_ROOT/deploy/rsync-exclude-docroot.txt" "$SRC_DIR/deploy/"
cp "$REPO_ROOT/deploy/guard-test-r1-dryrun.txt" "$SRC_DIR/deploy/"
[ -f "$REPO_ROOT/deploy/README.md" ] && cp "$REPO_ROOT/deploy/README.md" "$SRC_DIR/deploy/"

# 2b. web/ Verzeichnis (minimale Fixture)
mkdir -p "$SRC_DIR/web/sites/default"
echo '<?php // source index' > "$SRC_DIR/web/index.php"
echo '.htaccess source' > "$SRC_DIR/web/.htaccess"
echo 'source core lib' > "$SRC_DIR/web/core_lib.php"
echo 'source module readme' > "$SRC_DIR/web/module_readme.txt"
echo 'source default.settings' > "$SRC_DIR/web/sites/default/default.settings.php"
# KEINE .env, settings.php, services.yml, files/ im Source — werden von Excludes geschützt

# 2c. composer.json, composer.lock
echo "composer.json source" > "$SRC_DIR/composer.json"
echo "composer.lock source" > "$SRC_DIR/composer.lock"

# 2d. vendor/ mit genau den gleichen Stub-Dateien wie im Ziel (MINUS extra_to_delete.php)
mkdir -p "$SRC_DIR/vendor"
echo '<?php // autoload stub' > "$SRC_DIR/vendor/autoload.php"
for i in $(seq 1 600); do
    echo "stub $i" > "$SRC_DIR/vendor/stub_$i.php"
done
# KEINE extra_to_delete.php im Source → wird bei --delete am Ziel gelöscht (T4)

# 2e. config/
mkdir -p "$SRC_DIR/config/sync"
echo 'core.extension.yml source' > "$SRC_DIR/config/sync/core.extension.yml"

# ---------------------------------------------------------------------------
# 2f. bin/ Stubs für drush/php/curl — auch im Source-Fixture (vermeidet rsync --delete)
mkdir -p "$SRC_DIR/bin"
cat > "$SRC_DIR/bin/php" << 'STUB_PHP_SRC'
#!/bin/bash
case "$*" in
    *"cache:rebuild"*) echo "[SIM-STUB] drush cache:rebuild — success"; exit 0 ;;
    *"status"*"--fields=bootstrap"*) echo "Bootstrap: Successful"; exit 0 ;;
    *) exit 0 ;;
esac
STUB_PHP_SRC
chmod +x "$SRC_DIR/bin/php"
cat > "$SRC_DIR/bin/curl" << 'STUB_CURL_SRC'
#!/bin/bash
for arg in "$@"; do
    case "$arg" in
        -w*|--write-out*) WRITE_OUT="${arg#*=}"; WRITE_OUT="${WRITE_OUT#'}"; WRITE_OUT="${WRITE_OUT%'}" ;;
    esac
done
if [ -n "${WRITE_OUT:-}" ]; then echo -n "200"; else echo '<html><body><nav class="navbar">SIM</nav></body></html>'; fi
exit 0
STUB_CURL_SRC
chmod +x "$SRC_DIR/bin/curl"

# 3. Stub-Binaries im Sim-Baum (damit drush/php-Aufrufe nicht crashen)
# ---------------------------------------------------------------------------
mkdir -p "$SIM_PATH/bin"

cat > "$SIM_PATH/bin/php" << 'STUB_PHP'
#!/bin/bash
# Stub PHP für SIM-Tests — gibt passende Antworten für deploy-Checks
case "$*" in
    *"cache:rebuild"*)
        echo "[SIM-STUB] drush cache:rebuild — success"
        exit 0
        ;;
    *"status"*"--fields=bootstrap"*)
        echo "Bootstrap: Successful"
        exit 0
        ;;
    *"updatedb:status"*)
        if [ "${SIM_UPDB_PENDING:-0}" = "1" ]; then
            echo "  System module - 1 update pending"
            echo "  User module - 2 updates pending"
            echo "  Total pending updates: 3"
            exit 0
        else
            echo "No database updates required"
            exit 0
        fi
        ;;
    *"sql:dump"*)
        # Sollte nie aufgerufen werden (SIM erzeugt eigenen Stub-Dump)
        echo "[SIM-STUB] sql:dump — not expected"
        exit 1
        ;;
    *"sql:query"*)
        echo "[SIM-STUB] sql:query — success"
        exit 0
        ;;
    *)
        echo "[SIM-STUB] php called with: $*"
        exit 0
        ;;
esac
STUB_PHP
chmod +x "$SIM_PATH/bin/php"

# Drush-Stub im web/vendor/ (wird von cd ~/web && ~/bin/php vendor/drush/drush/drush.php aufgerufen)
mkdir -p "$SIM_PATH/watercrafthub/vendor/drush/drush"
cat > "$SIM_PATH/watercrafthub/vendor/drush/drush/drush.php" << 'STUB_DRUSH'
<?php
// Stub drush.php — wird nie direkt aufgerufen; ~/bin/php fängt die Aufrufe ab
echo "[SIM-STUB] drush.php loaded\n";
STUB_DRUSH

# Curl-Stub für Health-Probes (gibt HTTP 200 + Content-Marker zurück)
cat > "$SIM_PATH/bin/curl" << 'STUB_CURL'
#!/bin/bash
# Stub curl für SIM-Tests — gibt 200 + navbar-Marker zurück
# Dies verhindert echte HTTP-Calls in SIM-Mode
for arg in "$@"; do
    case "$arg" in
        -w*|--write-out*) WRITE_OUT="${arg#*=}"; WRITE_OUT="${WRITE_OUT#\'}"; WRITE_OUT="${WRITE_OUT%\'}" ;;
    esac
done
if [ -n "${WRITE_OUT:-}" ]; then
    echo -n "200"
else
    echo '<html><body><nav class="navbar">SIM STUB</nav></body></html>'
fi
exit 0
STUB_CURL
chmod +x "$SIM_PATH/bin/curl"

echo "=== build_sim.sh DONE ==="
echo "Target: $SIM_PATH ($(find "$SIM_PATH" -type f | wc -l) files)"
echo "Source: $SRC_DIR ($(find "$SRC_DIR" -type f | wc -l) files)"