#!/bin/bash
# =============================================================================
# T24: drush:deploy-Assertion wirft wenn updatedb:status noch offene Updates
#      meldet (SIM_UPDB_PENDING=1) und passiert bei sauberer Meldung.
# Negativ: SIM_UPDB_PENDING=1 → Exception "meldet offene Updates"
# Positiv: SIM_UPDB_PENDING=0 (default) → passiert
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
REPO_ROOT="$(cd "$SIM_DIR/../.." && pwd)"
DEP_PATH="/tmp/aeo-dep-sim-t24-$$"
LOG_FILE="$SIM_DIR/logs/T24_drush_deploy_assertion.log"
DEP_BIN="$REPO_ROOT/tools/vendor/bin/dep"
WRAPPER="$SIM_DIR/deployer/sim_wrapper.php"

mkdir -p "$SIM_DIR/logs"

{
    echo "=== T24: drush:deploy — Assertion bei offenen Updates ==="

    # Fixture mit bin/php-Stub
    rm -rf "$DEP_PATH"
    mkdir -p "$DEP_PATH/bin"
    mkdir -p "$DEP_PATH/web/_deploy/releases/rel_new/vendor"
    mkdir -p "$DEP_PATH/web/_deploy/releases/rel_new/watercrafthub/sites/default"
    mkdir -p "$DEP_PATH/web/_deploy/.dep"

    cat > "$DEP_PATH/bin/php" << 'STUB'
#!/bin/bash
ARGS="$*"
if echo "$ARGS" | grep -q "updatedb" && ! echo "$ARGS" | grep -q "status"; then echo "[SIM] drush updatedb -- success"; exit 0; fi
if echo "$ARGS" | grep -q "updatedb:status"; then
    if [ "${SIM_UPDB_PENDING:-0}" = "1" ]; then
        echo "  System module - 1 update pending"
        echo "  Total pending updates: 1"
    else
        echo "No database updates required"
    fi
    exit 0
fi
if echo "$ARGS" | grep -q "config:status"; then echo "[]"; exit 0; fi
if echo "$ARGS" | grep -q "config:import"; then echo "[SIM] config:import -- success"; exit 0; fi
if echo "$ARGS" | grep -q "cr"; then echo "[SIM] drush cr -- success"; exit 0; fi
if echo "$ARGS" | grep -q "state:get"; then echo "0"; exit 0; fi
if echo "$ARGS" | grep -q "state:set"; then echo "[SIM] state:set -- success"; exit 0; fi
if echo "$ARGS" | grep -q "sql:query"; then echo "0"; exit 0; fi
echo "[SIM-STUB] php $*"; exit 0
STUB
    chmod +x "$DEP_PATH/bin/php"

    ln -sfn releases/rel_new "$DEP_PATH/web/_deploy/current"

    echo "=== NEGATIV: SIM_UPDB_PENDING=1 ==="
    set +e
    HOME="$DEP_PATH" SIM_UPDB_PENDING=1 $DEP_BIN drush:deploy -f "$WRAPPER" sim \
        -o deploy_path="$DEP_PATH/web/_deploy" 2>&1
    NEG_EXIT=$?
    echo "NEG_EXIT=$NEG_EXIT"

    echo "=== POSITIV: SIM_UPDB_PENDING=0 (default) ==="
    HOME="$DEP_PATH" $DEP_BIN drush:deploy -f "$WRAPPER" sim \
        -o deploy_path="$DEP_PATH/web/_deploy" 2>&1
    POS_EXIT=$?
    set -e
    echo "POS_EXIT=$POS_EXIT"

    echo "$NEG_EXIT" > "$DEP_PATH/neg_exit"
    echo "$POS_EXIT" > "$DEP_PATH/pos_exit"
} 2>&1 | tee "$LOG_FILE"

# --- Assertionen NACH dem Pipeline-Lauf (keine tee-Race, R3-Fund F4) ---
NEG_EXIT=$(cat "$DEP_PATH/neg_exit" 2>/dev/null || echo 1)
POS_EXIT=$(cat "$DEP_PATH/pos_exit" 2>/dev/null || echo 1)
NEG_MSG=0
grep -qi "offene Updates\|meldet offene" "$LOG_FILE" 2>/dev/null && NEG_MSG=1 || true

# Negativ sollte fehlschlagen (offene Updates), Positiv sollte durchkommen
{
    if [ "$NEG_EXIT" != "0" ] && [ "$POS_EXIT" = "0" ] && [ "$NEG_MSG" = "1" ]; then
        echo "RESULT: PASS — T24: Negativ blockierte (Exit=$NEG_EXIT, offene Updates), Positiv passierte (Exit=0)"
    else
        echo "RESULT: FAIL — T24: Negativ=$NEG_EXIT (erw !=0), Positiv=$POS_EXIT (erw =0), NEG_MSG=$NEG_MSG"
    fi
} | tee -a "$LOG_FILE"