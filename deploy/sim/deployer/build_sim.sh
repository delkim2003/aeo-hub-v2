#!/bin/bash
# =============================================================================
# build_sim.sh — Baut Fixture-Baum für Deployer-8-SIM-Tests (Capistrano-Muster)
# Aufruf: DEP_PATH=/tmp/aeo-dep-sim-XXXXX bash build_sim.sh
# Setzt DEP_PATH auf den gewünschten deploy_path (ohne trailing /web/_deploy).
# Der Fixture-Baum wird unter $DEP_PATH/web/_deploy/ aufgebaut.
# =============================================================================
set -euo pipefail

DEP_PATH="${DEP_PATH:-/tmp/aeo-dep-sim}"
echo "=== build_sim.sh (Deployer) ==="
echo "DEP_PATH: $DEP_PATH"

# ---------------------------------------------------------------------------
# 1. Fixture aufraeumen und DEPLOY_PATH-Struktur anlegen
# ---------------------------------------------------------------------------
rm -rf "$DEP_PATH"
mkdir -p "$DEP_PATH/bin"
mkdir -p "$DEP_PATH/web/_deploy/releases"
mkdir -p "$DEP_PATH/web/_deploy/shared/watercrafthub/sites/default"
mkdir -p "$DEP_PATH/web/_deploy/shared/watercrafthub/pub"
mkdir -p "$DEP_PATH/web/_deploy/.dep"
mkdir -p "$DEP_PATH/deploy"

# ---------------------------------------------------------------------------
# 2. Shared-Dateien (alle nicht-leer = Normalfall)
# ---------------------------------------------------------------------------
echo '<?php // settings.php SIM' > "$DEP_PATH/web/_deploy/shared/watercrafthub/sites/default/settings.php"
echo 'parameters: {}' > "$DEP_PATH/web/_deploy/shared/watercrafthub/sites/default/services.yml"
echo 'DB_PASSWORD=sim_secret' > "$DEP_PATH/web/_deploy/shared/watercrafthub/sites/default/.env"
echo 'pub content' > "$DEP_PATH/web/_deploy/shared/watercrafthub/pub/placeholder.txt"

# ---------------------------------------------------------------------------
# 3. Erstes Release (rel_base) — dient als PREVIOUS_RELEASE
# ---------------------------------------------------------------------------
mkdir -p "$DEP_PATH/web/_deploy/releases/rel_base/vendor"
mkdir -p "$DEP_PATH/web/_deploy/releases/rel_base/watercrafthub/sites/default"
mkdir -p "$DEP_PATH/web/_deploy/releases/rel_base/watercrafthub/vendor/drush/drush"
echo '<?php // vendor autoload' > "$DEP_PATH/web/_deploy/releases/rel_base/vendor/autoload.php"
echo '<?php // index' > "$DEP_PATH/web/_deploy/releases/rel_base/watercrafthub/index.php"
ln -sfn watercrafthub "$DEP_PATH/web/_deploy/releases/rel_base/web"

# ---------------------------------------------------------------------------
# 4. Zweites Release (rel_new) — Ziel des Deploy-Switches
# ---------------------------------------------------------------------------
mkdir -p "$DEP_PATH/web/_deploy/releases/rel_new/vendor"
mkdir -p "$DEP_PATH/web/_deploy/releases/rel_new/watercrafthub/sites/default"
mkdir -p "$DEP_PATH/web/_deploy/releases/rel_new/watercrafthub/vendor/drush/drush"
echo '<?php // vendor autoload v2' > "$DEP_PATH/web/_deploy/releases/rel_new/vendor/autoload.php"
echo '<?php // index v2' > "$DEP_PATH/web/_deploy/releases/rel_new/watercrafthub/index.php"
ln -sfn watercrafthub "$DEP_PATH/web/_deploy/releases/rel_new/web"

# ---------------------------------------------------------------------------
# 5. current -> rel_base (Default: aktives Release ist das alte)
# ---------------------------------------------------------------------------
ln -sfn releases/rel_base "$DEP_PATH/web/_deploy/current"

# ---------------------------------------------------------------------------
# 6. PREVIOUS_RELEASE (für Rollback)
# ---------------------------------------------------------------------------
echo 'rel_base' > "$DEP_PATH/web/_deploy/PREVIOUS_RELEASE"

# ---------------------------------------------------------------------------
# 7. revisions.log
# ---------------------------------------------------------------------------
echo "SIM init | rel_base (current)" > "$DEP_PATH/web/_deploy/revisions.log"

# ---------------------------------------------------------------------------
# 8. DB-Dump (für dump:pre / G7)
# ---------------------------------------------------------------------------
echo '-- SIM dump stub' > "$DEP_PATH/backup_web_pre_sim.sql"

# ---------------------------------------------------------------------------
# 9. deploy/probe-expectations.txt (für T25)
# ---------------------------------------------------------------------------
if [ ! -f "$DEP_PATH/deploy/probe-expectations.txt" ]; then
cat > "$DEP_PATH/deploy/probe-expectations.txt" << 'EXPEOF'
# probe-expectations.txt — SIM
path /de
marker SIM-STUB
path /en
marker SIM-STUB
www.watercraft-fishing.com: 200
*: 200 403
EXPEOF
fi

# ---------------------------------------------------------------------------
# 10. bin/php — drush-Stub (steuerbar per Umgebungsvariablen)
# ---------------------------------------------------------------------------
cat > "$DEP_PATH/bin/php" << 'STUB'
#!/bin/bash
# Deployer-SIM-Stub: fängt drush-Aufrufe ab
# Umgebungsvariablen:
#   SIM_UPDB_PENDING=1   → updatedb:status meldet offene Updates
#   SIM_CRASH_CR=1       → cr (cache:rebuild) schlägt fehl
#   SIM_CRASH_STATE=1    → state:set schlägt fehl
#   SIM_SQLDUMP_FAIL=1   → sql:dump schlägt fehl (Sim für dump:pre)
ARGS="$*"

# updatedb (ohne :status)
if echo "$ARGS" | grep -q "updatedb" && ! echo "$ARGS" | grep -q "status"; then
    echo "[SIM] drush updatedb -- success"
    exit 0
fi

# updatedb:status
if echo "$ARGS" | grep -q "updatedb:status"; then
    if [ "${SIM_UPDB_PENDING:-0}" = "1" ]; then
        echo "  System module - 1 update pending"
        echo "  User module - 2 updates pending"
        echo "  Total pending updates: 3"
    else
        echo "No database updates required"
    fi
    exit 0
fi

# config:status --format=json
if echo "$ARGS" | grep -q "config:status"; then
    echo "[]"
    exit 0
fi

# config:import
if echo "$ARGS" | grep -q "config:import"; then
    echo "[SIM] drush config:import -- success"
    exit 0
fi

# cache:rebuild / cr
if echo "$ARGS" | grep -qE "(cache:rebuild|\bcr\b)"; then
    if [ "${SIM_CRASH_CR:-0}" = "1" ]; then
        echo "[SIM] drush cr -- FAILED (SIM_CRASH_CR=1)" >&2
        exit 1
    fi
    echo "[SIM] drush cr -- success"
    exit 0
fi

# state:set
if echo "$ARGS" | grep -q "state:set"; then
    if [ "${SIM_CRASH_STATE:-0}" = "1" ]; then
        echo "[SIM] drush state:set -- FAILED (SIM_CRASH_STATE=1)" >&2
        exit 1
    fi
    echo "[SIM] drush state:set -- success"
    exit 0
fi

# sql:dump
if echo "$ARGS" | grep -q "sql:dump"; then
    if [ "${SIM_SQLDUMP_FAIL:-0}" = "1" ]; then
        echo "[SIM] drush sql:dump -- FAILED (SIM_SQLDUMP_FAIL=1)" >&2
        exit 1
    fi
    # Extract --result-file argument (Format: --result-file=~/file.sql)
    for arg in "$@"; do
        case "$arg" in
            --result-file=*)
                RF="${arg#--result-file=}"
                RF="${RF/#\~/$HOME}"
                mkdir -p "$(dirname "$RF")"
                printf -- '-- SIM dump stub\n-- Dump completed\n' > "$RF"
                ;;
        esac
    done
    echo "[SIM] drush sql:dump -- success"
    exit 0
fi

# sql:query (watchdog counter)
if echo "$ARGS" | grep -q "sql:query"; then
    echo "0"
    exit 0
fi

# status --fields=bootstrap (vendor:postcheck / bootstrap)
if echo "$ARGS" | grep -q "status.*bootstrap"; then
    echo "Bootstrap: Successful"
    exit 0
fi

# Fallback
echo "[SIM-STUB] php called with: $*"
exit 0
STUB
chmod +x "$DEP_PATH/bin/php"

# ---------------------------------------------------------------------------
# 11. drush.php — Dummy an erwarteter Position (wird nie direkt aufgerufen)
# ---------------------------------------------------------------------------
mkdir -p "$DEP_PATH/web/_deploy/releases/rel_new/watercrafthub/vendor/drush/drush"
cat > "$DEP_PATH/web/_deploy/releases/rel_new/watercrafthub/vendor/drush/drush/drush.php" << 'DRUSHEOF'
<?php
// SIM drush.php stub — wird nie direkt aufgerufen (~/bin/php fängt ab)
echo "[SIM] drush.php loaded\n";
DRUSHEOF

# Auch in rel_base:
mkdir -p "$DEP_PATH/web/_deploy/releases/rel_base/watercrafthub/vendor/drush/drush"
cp "$DEP_PATH/web/_deploy/releases/rel_new/watercrafthub/vendor/drush/drush/drush.php" \
   "$DEP_PATH/web/_deploy/releases/rel_base/watercrafthub/vendor/drush/drush/drush.php"

echo "=== build_sim.sh DONE ==="
echo "Deploy path: $DEP_PATH/web/_deploy"
echo "Files: $(find "$DEP_PATH" -type f | wc -l)"
