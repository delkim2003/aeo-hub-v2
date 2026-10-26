#!/bin/bash
# =============================================================================
# build_sim.sh — Baut Simulator-Fixture für Release-Architektur (Capistrano-Muster)
# Aufruf: SIM_PATH=/tmp/aeo-sim-XXX FIXTURE_BASE=/tmp/aeo-fixture-XXX bash build_sim.sh
#
# Struktur (Plan §2, §3):
#   SIM_PATH/
#     web/watercrafthub -> ../_deploy/current/watercrafthub   (docroot-Symlink)
#     web/web -> watercrafthub
#     _deploy/
#       releases/<ts>/    ← vollständige Release-Bäume
#       shared/           ← shared-Daten (pub/, settings.php, services.yml, .env)
#       current -> releases/<ts>
#
# FIXTURE_BASE liegt AUSSERHALB von SIM_PATH (Lektion aus T8).
# =============================================================================
set -euo pipefail

SIM_PATH="${SIM_PATH:-/tmp/aeo-releases-sim-$$}"
FIXTURE_BASE="${FIXTURE_BASE:-/tmp/aeo-releases-fixture-$$}"
SIM_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

# ── Konfigurierbare Schwellwerte ──────────────────────────────────────────
KEEP_RELEASES="${KEEP_RELEASES:-5}"
VENDOR_MIN_FILES="${VENDOR_MIN_FILES:-500}"

echo "=== build_sim.sh (releases-sim) ==="
echo "SIM_PATH:     $SIM_PATH"
echo "FIXTURE_BASE: $FIXTURE_BASE"
echo "KEEP_RELEASES: $KEEP_RELEASES"

# ---------------------------------------------------------------------------
# 1. Aufräumen
# ---------------------------------------------------------------------------
rm -rf "$SIM_PATH" "$FIXTURE_BASE"
mkdir -p "$SIM_PATH"
mkdir -p "$FIXTURE_BASE"

# Exportiere für nachfolgende Aufrufe
export SIM_PATH FIXTURE_BASE KEEP_RELEASES VENDOR_MIN_FILES

# ---------------------------------------------------------------------------
# 2. FIXTURE_BASE — Build-Source (ausserhalb des Deploy-Ziels)
# ---------------------------------------------------------------------------
mkdir -p "$FIXTURE_BASE/build/watercrafthub/sites/default"
mkdir -p "$FIXTURE_BASE/build/vendor"

# Simulierter Build: watercrafthub/
echo '<?php // RELEASE index.php v1' > "$FIXTURE_BASE/build/watercrafthub/index.php"
echo 'Deny from all' > "$FIXTURE_BASE/build/watercrafthub/.htaccess"
echo 'default.settings base' > "$FIXTURE_BASE/build/watercrafthub/sites/default/default.settings.php"

# Simulierter Build: vendor/ (600+ Dateien)
echo '<?php // autoload' > "$FIXTURE_BASE/build/vendor/autoload.php"
for i in $(seq 1 650); do
    echo "vendor stub $i" > "$FIXTURE_BASE/build/vendor/stub_$i.php"
done

# Build-Version 2 (für Switch-Tests — unterscheidbarer Inhalt)
mkdir -p "$FIXTURE_BASE/build_v2/watercrafthub/sites/default"
mkdir -p "$FIXTURE_BASE/build_v2/vendor"
echo '<?php // RELEASE index.php v2 — NEWER' > "$FIXTURE_BASE/build_v2/watercrafthub/index.php"
echo 'Deny from all' > "$FIXTURE_BASE/build_v2/watercrafthub/.htaccess"
echo 'default.settings v2' > "$FIXTURE_BASE/build_v2/watercrafthub/sites/default/default.settings.php"
echo '<?php // autoload v2' > "$FIXTURE_BASE/build_v2/vendor/autoload.php"
for i in $(seq 1 650); do
    echo "vendor stub $i v2" > "$FIXTURE_BASE/build_v2/vendor/stub_$i.php"
done

echo "FIXTURE_BASE OK: $(find "$FIXTURE_BASE" -type f | wc -l) files"

# ---------------------------------------------------------------------------
# 3. SIM_PATH — Ziel-Struktur (_deploy/ + web/)
# ---------------------------------------------------------------------------

# 3a. shared/ — persistente Daten (niemals im Release, nur als Symlink-Ziel)
mkdir -p "$SIM_PATH/_deploy/shared/watercrafthub/pub"
mkdir -p "$SIM_PATH/_deploy/shared/watercrafthub/sites/default"

echo 'important upload v1' > "$SIM_PATH/_deploy/shared/watercrafthub/pub/upload_file.txt"
echo 'image data' > "$SIM_PATH/_deploy/shared/watercrafthub/pub/hero.jpg"
echo '<?php // PROD settings.php — NEVER from git' > "$SIM_PATH/_deploy/shared/watercrafthub/sites/default/settings.php"
echo '# PROD services.yml — NEVER from git' > "$SIM_PATH/_deploy/shared/watercrafthub/sites/default/services.yml"
echo 'DB_PASSWORD=prod_secret_xyz' > "$SIM_PATH/_deploy/shared/watercrafthub/sites/default/.env"

# Mtime/Hash-Baseline für TS4 speichern
SHARED_CHECKSUM="$SIM_PATH/_deploy/.shared_checksum"
cat > "$SHARED_CHECKSUM" << 'CKSUM_SCRIPT'
#!/bin/bash
# Speichert mtime+md5 der shared-Dateien für TS4 shared-undisturbed
SHARED="$1"
for f in "$SHARED"/watercrafthub/pub/upload_file.txt \
         "$SHARED"/watercrafthub/sites/default/settings.php \
         "$SHARED"/watercrafthub/sites/default/services.yml \
         "$SHARED"/watercrafthub/sites/default/.env; do
    echo "$(stat -c '%Y' "$f") $(md5sum "$f" | cut -d' ' -f1) $f"
done
CKSUM_SCRIPT
chmod +x "$SHARED_CHECKSUM"
bash "$SHARED_CHECKSUM" "$SIM_PATH/_deploy/shared" > "$SIM_PATH/_deploy/.shared_baseline.txt"

# 3b. Release 1: 20261026_0900 (initial, aktiv)
REL1="$SIM_PATH/_deploy/releases/20261026_0900"
mkdir -p "$REL1/watercrafthub/sites/default"
mkdir -p "$REL1/vendor"

# watercrafthub/ Dateien
cp "$FIXTURE_BASE/build/watercrafthub/index.php" "$REL1/watercrafthub/index.php"
cp "$FIXTURE_BASE/build/watercrafthub/.htaccess" "$REL1/watercrafthub/.htaccess"
cp "$FIXTURE_BASE/build/watercrafthub/sites/default/default.settings.php" "$REL1/watercrafthub/sites/default/default.settings.php"

# RELATIVE Symlinks zu shared/
# pub -> ../../../shared/watercrafthub/pub
# (releases/<ts>/watercrafthub/ → ../../../ = _deploy/)
ln -s ../../../shared/watercrafthub/pub "$REL1/watercrafthub/pub"
# Eltern-Symlink web -> watercrafthub (Composer-Autoload referenziert web/core/ — Lauf 4)
ln -sfn watercrafthub "$REL1/web"

# settings.php -> ../../../../../shared/watercrafthub/sites/default/settings.php
ln -s ../../../../../shared/watercrafthub/sites/default/settings.php \
    "$REL1/watercrafthub/sites/default/settings.php"
ln -s ../../../../../shared/watercrafthub/sites/default/services.yml \
    "$REL1/watercrafthub/sites/default/services.yml"
ln -s ../../../../../shared/watercrafthub/sites/default/.env \
    "$REL1/watercrafthub/sites/default/.env"

# vendor/
cp "$FIXTURE_BASE/build/vendor/autoload.php" "$REL1/vendor/autoload.php"
for i in $(seq 1 600); do
    cp "$FIXTURE_BASE/build/vendor/stub_$i.php" "$REL1/vendor/stub_$i.php"
done

# 3c. Release 2: 20261026_1000 (neuer, für Switch-Tests)
REL2="$SIM_PATH/_deploy/releases/20261026_1000"
mkdir -p "$REL2/watercrafthub/sites/default"
mkdir -p "$REL2/vendor"

cp "$FIXTURE_BASE/build_v2/watercrafthub/index.php" "$REL2/watercrafthub/index.php"
cp "$FIXTURE_BASE/build_v2/watercrafthub/.htaccess" "$REL2/watercrafthub/.htaccess"
cp "$FIXTURE_BASE/build_v2/watercrafthub/sites/default/default.settings.php" "$REL2/watercrafthub/sites/default/default.settings.php"

ln -s ../../../shared/watercrafthub/pub "$REL2/watercrafthub/pub"
# Eltern-Symlink web -> watercrafthub (Composer-Autoload-Invariante — Lauf 4)
ln -sfn watercrafthub "$REL2/web"
ln -s ../../../../../shared/watercrafthub/sites/default/settings.php \
    "$REL2/watercrafthub/sites/default/settings.php"
ln -s ../../../../../shared/watercrafthub/sites/default/services.yml \
    "$REL2/watercrafthub/sites/default/services.yml"
ln -s ../../../../../shared/watercrafthub/sites/default/.env \
    "$REL2/watercrafthub/sites/default/.env"

cp "$FIXTURE_BASE/build_v2/vendor/autoload.php" "$REL2/vendor/autoload.php"
for i in $(seq 1 600); do
    cp "$FIXTURE_BASE/build_v2/vendor/stub_$i.php" "$REL2/vendor/stub_$i.php"
done

# 3d. current -> releases/20261026_0900 (aktiv)
ln -s releases/20261026_0900 "$SIM_PATH/_deploy/current"
ln -s releases/20261026_0900 "$SIM_PATH/_deploy/current.previous"

# 3e. web/ — Docroot-Symlinks
mkdir -p "$SIM_PATH/web"
ln -s ../_deploy/current/watercrafthub "$SIM_PATH/web/watercrafthub"
ln -s watercrafthub "$SIM_PATH/web/web"

# 3f. Phasen-Marker und Status-Dateien
echo "releases/20261026_0900" > "$SIM_PATH/_deploy/.active_release"

# ---------------------------------------------------------------------------
# 4. Bin-Stubs (curl, php, drush — kein Netzkontakt)
# ---------------------------------------------------------------------------
mkdir -p "$SIM_PATH/bin"

cat > "$SIM_PATH/bin/php" << 'STUB_PHP'
#!/bin/bash
# Stub PHP für SIM — fängt drush/php-Aufrufe ab, loggt für TS7
TRACE="${SIM_TRACE:-/dev/null}"
echo "$(date +%s) PHP: $*" >> "$TRACE"
case "$*" in
    *"cache:rebuild"*|*"cr"*)
        echo "[SIM] cache rebuilt OK"
        exit 0 ;;
    *"state:set system.maintenance_mode 1"*)
        echo "[SIM] maintenance_mode = 1 (ON)"
        echo "MAINTENANCE_ON" >> "$TRACE"
        exit 0 ;;
    *"state:set system.maintenance_mode 0"*)
        echo "[SIM] maintenance_mode = 0 (OFF)"
        echo "MAINTENANCE_OFF" >> "$TRACE"
        exit 0 ;;
    *"deploy"*|*"updb"*|*"cim"*)
        echo "[SIM] drush deploy completed"
        echo "DRUSH_DEPLOY" >> "$TRACE"
        exit 0 ;;
    *"updatedb:status"*)
        if [ "${SIM_UPDB_PENDING:-0}" = "1" ]; then
            echo "  System module - 1 update pending"
            echo "  User module - 2 updates pending"
            exit 0
        else
            echo "No database updates required"
            exit 0
        fi ;;
    *"status"*"bootstrap"*)
        echo "Bootstrap: Successful"
        exit 0 ;;
    *)
        echo "[SIM] php stub: $*"
        exit 0 ;;
esac
STUB_PHP
chmod +x "$SIM_PATH/bin/php"

cat > "$SIM_PATH/bin/curl" << 'STUB_CURL'
#!/bin/bash
# Stub curl — kein Netzkontakt, gibt HTTP 200 zurück
for arg in "$@"; do
    case "$arg" in
        -w*|--write-out*)
            WRITE_OUT="${arg#*=}"
            WRITE_OUT="${WRITE_OUT#\'}"
            WRITE_OUT="${WRITE_OUT%\'}" ;;
    esac
done
if [ -n "${WRITE_OUT:-}" ]; then
    echo -n "200"
else
    echo '<html><body><nav class="navbar">SIM</nav></body></html>'
fi
exit 0
STUB_CURL
chmod +x "$SIM_PATH/bin/curl"

# vendor/drush/drush/drush.php Stub (wird von bin/php geladen)
mkdir -p "$REL1/watercrafthub/vendor/drush/drush"
echo '<?php // drush stub' > "$REL1/watercrafthub/vendor/drush/drush/drush.php"
mkdir -p "$REL2/watercrafthub/vendor/drush/drush"
echo '<?php // drush stub v2' > "$REL2/watercrafthub/vendor/drush/drush/drush.php"

# ---------------------------------------------------------------------------
# 5. Trace-Datei für TS7 (Wartungsmodus-Reihenfolge)
# ---------------------------------------------------------------------------
: > "$SIM_PATH/_deploy/.trace"

echo "=== build_sim.sh DONE ==="
echo "SIM_PATH:     $SIM_PATH ($(find "$SIM_PATH" -type f -o -type l | wc -l) entries)"
echo "FIXTURE_BASE: $FIXTURE_BASE ($(find "$FIXTURE_BASE" -type f | wc -l) files)"
echo "Active release: $(readlink "$SIM_PATH/_deploy/current")"