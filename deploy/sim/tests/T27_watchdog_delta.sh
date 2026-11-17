#!/bin/bash
# =============================================================================
# T27: watchdog:pre/post Watchdog-Delta.
# SIM_WATCHDOG_DELTA=N steuert die neue Fehlerzahl im php-Stub.
# Delta=0: watchdog:post meldet "OK: keine neuen php-Errors".
# Delta=3: watchdog:post WARNT "WARN: 3 neue Errors".
# Stub-Verbrauch wird per Sentinel-Datei bewiesen.
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
REPO_ROOT="$(cd "$SIM_DIR/../.." && pwd)"
DEP_PATH="/tmp/aeo-dep-sim-t27-$$"
LOG_FILE="$SIM_DIR/logs/T27_watchdog_delta.log"
DEP_BIN="$REPO_ROOT/tools/vendor/bin/dep"
WRAPPER="$SIM_DIR/deployer/sim_wrapper.php"

mkdir -p "$SIM_DIR/logs"

{
    echo "=== T27: watchdog:pre/post — Watchdog-Delta ==="

    # ─── SCENARIO 1: DELTA=0 ────────────────────────────────────────────────
    echo "=== SCENARIO 1: DELTA=0 ==="
    D0="$DEP_PATH/d0"
    rm -rf "$D0"
    mkdir -p "$D0/bin" "$D0/web/_deploy/releases/rel_base/vendor" \
             "$D0/web/_deploy/releases/rel_new/vendor" "$D0/web/_deploy/.dep"

    cat > "$D0/bin/php" << 'STUB'
#!/bin/bash
# Watchdog-Stub: 1. sqlq-Ruf → 0 (watchdog:pre), 2. sqlq-Ruf → 0+DELTA
# Sentinel: wd_before existiert nach 1. Aufruf
BF="$HOME/wd_before"
case "$*" in
    *sqlq*|*sql:query*)
        B=$(cat "$BF" 2>/dev/null || echo "")
        if [ -z "$B" ]; then
            echo 0 > "$BF"
            echo 0
        else
            DELTA=${SIM_WATCHDOG_DELTA:-0}
            echo $((B + DELTA))
            echo "$((B + DELTA))" > "$BF.2"
        fi
        exit 0 ;;
    *state:set*) echo "[SIM] state:set -- success"; exit 0 ;;
    *) echo "[SIM-STUB] php $*"; exit 0 ;;
esac
STUB
    chmod +x "$D0/bin/php"
    ln -sfn releases/rel_base "$D0/web/_deploy/current"
    ln -sfn releases/rel_new "$D0/web/_deploy/release"
    echo 'rel_base' > "$D0/web/_deploy/PREVIOUS_RELEASE"

    echo "--- D0: pre ---"
    HOME="$D0" SIM_WATCHDOG_DELTA=0 "$DEP_BIN" watchdog:pre -f "$WRAPPER" sim \
        -o deploy_path="$D0/web/_deploy" 2>&1 || true
    echo "--- D0: post ---"
    HOME="$D0" SIM_WATCHDOG_DELTA=0 "$DEP_BIN" watchdog:post -f "$WRAPPER" sim \
        -o deploy_path="$D0/web/_deploy" 2>&1 || true
    echo "D0_SENTINEL=$(test -f "$D0/wd_before" && echo 1 || echo 0)"

    # ─── SCENARIO 2: DELTA=3 ────────────────────────────────────────────────
    echo "=== SCENARIO 2: DELTA=3 ==="
    D3="$DEP_PATH/d3"
    rm -rf "$D3"
    mkdir -p "$D3/bin" "$D3/web/_deploy/releases/rel_base/vendor" \
             "$D3/web/_deploy/releases/rel_new/vendor" "$D3/web/_deploy/.dep"

    cat > "$D3/bin/php" << 'STUB'
#!/bin/bash
BF="$HOME/wd_before"
case "$*" in
    *sqlq*|*sql:query*)
        B=$(cat "$BF" 2>/dev/null || echo "")
        if [ -z "$B" ]; then
            echo 0 > "$BF"
            echo 0
        else
            DELTA=${SIM_WATCHDOG_DELTA:-0}
            echo $((B + DELTA))
            echo "$((B + DELTA))" > "$BF.2"
        fi
        exit 0 ;;
    *state:set*) echo "[SIM] state:set -- success"; exit 0 ;;
    *) echo "[SIM-STUB] php $*"; exit 0 ;;
esac
STUB
    chmod +x "$D3/bin/php"
    ln -sfn releases/rel_base "$D3/web/_deploy/current"
    ln -sfn releases/rel_new "$D3/web/_deploy/release"
    echo 'rel_base' > "$D3/web/_deploy/PREVIOUS_RELEASE"

    echo "--- D3: pre ---"
    HOME="$D3" SIM_WATCHDOG_DELTA=3 "$DEP_BIN" watchdog:pre -f "$WRAPPER" sim \
        -o deploy_path="$D3/web/_deploy" 2>&1 || true
    echo "--- D3: post ---"
    HOME="$D3" SIM_WATCHDOG_DELTA=3 "$DEP_BIN" watchdog:post -f "$WRAPPER" sim \
        -o deploy_path="$D3/web/_deploy" 2>&1 || true
    echo "D3_SENTINEL=$(test -f "$D3/wd_before" && echo 1 || echo 0)"
    echo "D3_DELTA_OUT=$(cat "$D3/wd_before.2" 2>/dev/null || echo MISSING)"

} 2>&1 | tee "$LOG_FILE"

# ——— Assertionen NACH dem Pipeline-Lauf (keine tee-Race) ———
D0_OK=$(grep -c "OK: keine neuen php-Errors" "$LOG_FILE" 2>/dev/null || true)
D3_WARN=$(grep -c "WARN: 3 neue" "$LOG_FILE" 2>/dev/null || true)
D0_SENTINEL=$(grep "^D0_SENTINEL=1$" "$LOG_FILE" 2>/dev/null || echo "")
D3_SENTINEL=$(grep "^D3_SENTINEL=1$" "$LOG_FILE" 2>/dev/null || echo "")
D3_DELTA=$(grep "^D3_DELTA_OUT=3$" "$LOG_FILE" 2>/dev/null || echo "")

{
    echo "D0_OK=$D0_OK D3_WARN=$D3_WARN | D0_SENTINEL=$(test -n "$D0_SENTINEL" && echo JA || echo NEIN) D3_SENTINEL=$(test -n "$D3_SENTINEL" && echo JA || echo NEIN) D3_DELTA=$(test -n "$D3_DELTA" && echo 3 || echo MISSING)"
    if [ "$D0_OK" -ge 1 ] && [ "$D3_WARN" -ge 1 ] && [ -n "$D0_SENTINEL" ] && [ -n "$D3_SENTINEL" ] && [ -n "$D3_DELTA" ]; then
        echo "RESULT: PASS — T27: DELTA=0→OK, DELTA=3→WARN, Stub-Verbrauch bewiesen"
    else
        echo "RESULT: FAIL — T27: D0_OK=$D0_OK D3_WARN=$D3_WARN D0_SENTINEL=$(test -n "$D0_SENTINEL" && echo 1 || echo 0) D3_SENTINEL=$(test -n "$D3_SENTINEL" && echo 1 || echo 0) D3_DELTA=$D3_DELTA"
    fi
} | tee -a "$LOG_FILE"

rm -rf "$DEP_PATH"