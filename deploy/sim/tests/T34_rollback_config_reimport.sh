#!/bin/bash
# =============================================================================
# T34 (P7): Config-Rueckimport beim Rollback.
# Fall A: keine DB-Updates -> nach dem Switch wird die alte Config importiert.
# Fall B: DB-Updates gelaufen -> KEIN Rueckimport, nur Warnung.
# Ausloeser des Rollbacks: config:status meldet nach config:import Drift.
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
REPO_ROOT="$(cd "$SIM_DIR/../.." && pwd)"
LOG_FILE="$SIM_DIR/logs/T34_rollback_config_reimport.log"

mkdir -p "$SIM_DIR/logs"

# $1 = Fixture-Pfad, $2 = 1: ein DB-Update ist vor dem Lauf offen.
run_case() {
    local dep_path="$1" deploy="$1/web/_deploy"
    DEP_PATH="$dep_path" bash "$SIM_DIR/deployer/build_sim.sh"
    ln -sfn releases/rel_new "$deploy/current"
    [ "$2" = "1" ] && touch "$dep_path/pending"

    cat > "$dep_path/bin/php" << 'STUB'
#!/bin/bash
# config:import wird mit dem aktiven Release protokolliert.
case "$*" in
    *updatedb:status*) if [ -f "$HOME/pending" ]; then echo "Total pending updates: 1"; else echo "No database updates required"; fi ;;
    *updatedb*)        rm -f "$HOME/pending"; echo "[SIM] ok" ;;
    *config:status*)   if [ -f "$HOME/imported" ]; then echo '{"system.site":{"state":"Different"}}'; else echo "[]"; fi ;;
    *config:import*)   touch "$HOME/imported"; basename "$(pwd -P)" >> "$HOME/cim.log"; echo "[SIM] ok" ;;
    *state:get*)       echo 0 ;;
    *)                 echo "[SIM] ok" ;;
esac
STUB
    chmod +x "$dep_path/bin/php"

    HOME="$dep_path" "$REPO_ROOT/tools/vendor/bin/dep" drush:deploy -f "$SIM_DIR/deployer/sim_wrapper.php" sim \
        -o deploy_path="$deploy" 2>&1 || true
}

{
    echo "=== T34: Config-Rueckimport beim Rollback ==="
    A="/tmp/aeo-dep-sim-t34a-$$"
    B="/tmp/aeo-dep-sim-t34b-$$"
    echo "--- Fall A: ohne DB-Updates ---"
    run_case "$A" 0
    echo "--- Fall B: mit DB-Updates ---"
    run_case "$B" 1

    A_CIM=$(tr '\n' ' ' < "$A/cim.log")
    B_CIM=$(tr '\n' ' ' < "$B/cim.log")

    if [ "$A_CIM" = "rel_new rel_base " ] && [ "$B_CIM" = "rel_new " ]; then
        echo "RESULT: PASS — T34: ohne Updates Rueckimport in rel_base, mit Updates keiner"
    else
        echo "RESULT: FAIL — T34: A='$A_CIM' (erw 'rel_new rel_base '), B='$B_CIM' (erw 'rel_new ')"
    fi
    rm -rf "$A" "$B"
} 2>&1 | tee "$LOG_FILE"
