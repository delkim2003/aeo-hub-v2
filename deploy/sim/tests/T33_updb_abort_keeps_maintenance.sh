#!/bin/bash
# =============================================================================
# T33 (P9): updatedb bricht ab (Update bleibt offen) -> Rollback schaltet
#      zurueck, Wartungsmodus BLEIBT an, maintenance.hold bleibt liegen.
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
REPO_ROOT="$(cd "$SIM_DIR/../.." && pwd)"
DEP_PATH="/tmp/aeo-dep-sim-t33-$$"
LOG_FILE="$SIM_DIR/logs/T33_updb_abort_keeps_maintenance.log"
DEPLOY="$DEP_PATH/web/_deploy"

mkdir -p "$SIM_DIR/logs"

{
    echo "=== T33: updatedb-Abbruch — Wartungsmodus bleibt an ==="
    DEP_PATH="$DEP_PATH" bash "$SIM_DIR/deployer/build_sim.sh"
    ln -sfn releases/rel_new "$DEPLOY/current"

    cat > "$DEP_PATH/bin/php" << 'STUB'
#!/bin/bash
echo "$*" >> "$HOME/calls.log"
case "$*" in
    *updatedb:status*) echo "Total pending updates: 1" ;;
    *config:status*)   echo "[]" ;;
    *state:get*)       echo 0 ;;
    *)                 echo "[SIM] ok" ;;
esac
STUB
    chmod +x "$DEP_PATH/bin/php"

    EXIT=0
    HOME="$DEP_PATH" "$REPO_ROOT/tools/vendor/bin/dep" drush:deploy -f "$SIM_DIR/deployer/sim_wrapper.php" sim \
        -o deploy_path="$DEPLOY" 2>&1 || EXIT=$?

    LINK=$(readlink "$DEPLOY/current")
    HOLD=$([ -f "$DEPLOY/.dep/maintenance.hold" ] && echo 1 || echo 0)
    OFF=$(grep -c "state:set system.maintenance_mode 0" "$DEP_PATH/calls.log" || true)
    CIM=$(grep -c "config:import" "$DEP_PATH/calls.log" || true)

    if [ "$EXIT" != "0" ] && [ "$LINK" = "releases/rel_base" ] && [ "$HOLD" = "1" ] && [ "$OFF" = "0" ] && [ "$CIM" = "0" ]; then
        echo "RESULT: PASS — T33: Rollback auf rel_base, maintenance.hold vorhanden, kein maintenance_mode 0, kein config:import"
    else
        echo "RESULT: FAIL — T33: Exit=$EXIT, current=$LINK, hold=$HOLD, off=$OFF, cim=$CIM"
    fi
    rm -rf "$DEP_PATH"
} 2>&1 | tee "$LOG_FILE"
