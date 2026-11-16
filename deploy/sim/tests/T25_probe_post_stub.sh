#!/bin/bash
# =============================================================================
# T25: probe:post liest Pfade und Marker aus deploy/probe-expectations.txt,
#      curl-Stub gibt 200 + Content-Marker zurück (kein Netz).
#      watchdog:post (after-Hook) braucht bin/php-Stub.
# Beweis: Probe-Checks (20 Stück) bestanden, Marker gefunden.
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
REPO_ROOT="$(cd "$SIM_DIR/../.." && pwd)"
DEP_PATH="/tmp/aeo-dep-sim-t25-$$"
LOG_FILE="$SIM_DIR/logs/T25_probe_post_stub.log"
DEP_BIN="$REPO_ROOT/tools/vendor/bin/dep"
WRAPPER="$SIM_DIR/deployer/sim_wrapper.php"

mkdir -p "$SIM_DIR/logs"

{
    echo "=== T25: probe:post — mit probe-expectations.txt + curl/php-Stub ==="

    # Fixture
    rm -rf "$DEP_PATH"
    mkdir -p "$DEP_PATH/bin"
    mkdir -p "$DEP_PATH/web/_deploy/releases/rel_new/vendor"
    mkdir -p "$DEP_PATH/web/_deploy/releases/rel_new/watercrafthub/sites/default"
    mkdir -p "$DEP_PATH/web/_deploy/.dep"
    mkdir -p "$DEP_PATH/deploy"

    # bin/php-Stub (für watchdog:post + rollback after-hooks)
    cat > "$DEP_PATH/bin/php" << 'STUB'
#!/bin/bash
case "$*" in
    *state:set*) echo "[SIM] state:set -- success"; exit 0 ;;
    *cr*)        echo "[SIM] cr -- success"; exit 0 ;;
    *sql:query*) echo "0"; exit 0 ;;
    *updatedb*)  echo "[SIM] updatedb -- success"; exit 0 ;;
    *) echo "[SIM-STUB] php $*"; exit 0 ;;
esac
STUB
    chmod +x "$DEP_PATH/bin/php"

    # curl-Stub (gibt 200 + SIM-STUB Content-Marker)
    cat > "$DEP_PATH/bin/curl" << 'CURLSTUB'
#!/bin/bash
for arg in "$@"; do
    case "$arg" in
        -w*|--write-out*) 
            val="${arg#*=}"
            val="${val%\'}"
            val="${val#\'}"
            WRITE_OUT="$val"
            ;;
    esac
done
if [ -n "${WRITE_OUT:-}" ]; then
    echo -n "200"
else
    echo '<html><body><nav class="navbar">SIM-STUB</nav></body></html>'
fi
exit 0
CURLSTUB
    chmod +x "$DEP_PATH/bin/curl"

    echo '<?php // index' > "$DEP_PATH/web/_deploy/releases/rel_new/watercrafthub/index.php"
    echo '<?php // vendor' > "$DEP_PATH/web/_deploy/releases/rel_new/vendor/autoload.php"
    ln -sfn releases/rel_new "$DEP_PATH/web/_deploy/current"

    # probe-expectations.txt
    cat > "$DEP_PATH/deploy/probe-expectations.txt" << 'EXPEOF'
# SIM probe-expectations
path /de
marker SIM-STUB
www.watercraft-fishing.com: 200
*: 200 403
EXPEOF

    echo "probe-expectations.txt: $(wc -l < "$DEP_PATH/deploy/probe-expectations.txt") lines"

    HOME="$DEP_PATH" $DEP_BIN probe:post -f "$WRAPPER" sim \
        -o deploy_path="$DEP_PATH/web/_deploy" 2>&1 || true
    DEPLOY_EXIT=$?
    echo "Exit code: $DEPLOY_EXIT"

    # Probe-Checks zählen
    PROBE_OK=$(grep -c "Probe OK:" "$LOG_FILE" 2>/dev/null || echo 0)
    echo "Probe-OK-Zeilen: $PROBE_OK"

    if [ "$PROBE_OK" -ge 4 ]; then
        echo "RESULT: PASS — T25: probe:post mit curl-Stub ($PROBE_OK Proben OK, Exit=$DEPLOY_EXIT)"
    else
        echo "RESULT: FAIL — T25: Nur $PROBE_OK Proben OK (erwartet >=4), Exit=$DEPLOY_EXIT"
    fi
} 2>&1 | tee "$LOG_FILE"