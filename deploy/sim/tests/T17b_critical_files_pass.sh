#!/bin/bash
# =============================================================================
# T17b: G5 Post-Deploy-Check — passiert, wenn alle kritischen Dateien da sind
# Positivpfad: SIM_CRITICAL_MISSING unset (default 0) → Post-Check grün
# Beweis: Logzeile 'Alle kritischen Dateien vorhanden' + Exit 0, kein Rollback
# Vendor-Fixture: build_sim.sh erzeugt vendor/ mit 600+ Dateien + autoload.php,
#   daher passiert der Vendor-Postcheck nach R1 ohne Weiteres.
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
REPO_ROOT="$(cd "$SIM_DIR/../.." && pwd)"
SIM_PATH="/tmp/aeo-sim-t17b-$$"
LOG_FILE="$SIM_DIR/logs/T17b_critical_files_pass.log"

mkdir -p "$SIM_DIR/logs"

{
    cd "$REPO_ROOT"
    echo "=== T17b: G5 Post-Deploy-Check passiert (SIM_CRITICAL_MISSING unset) ==="
    SIM_PATH="$SIM_PATH" bash "$SIM_DIR/build_sim.sh" 2>&1
    SRC_DIR="$SIM_DIR/src"

    DEPLOY_EXIT=0
    PATH="$SIM_PATH/bin:$PATH" \
        SIM=1 SIM_PATH="$SIM_PATH" BACKUP_MIN_FILES=1 \
        bash "$SRC_DIR/deploy/prod-deploy.sh" 2>&1 || DEPLOY_EXIT=$?
    echo "Deploy exit code: $DEPLOY_EXIT"

    POST_OK=0
    if grep -qi "Alle kritischen Dateien vorhanden" "$LOG_FILE" 2>/dev/null; then
        POST_OK=1
    fi

    ROLLBACK=0
    if grep -qi "ROLLBACK ausgelöst" "$LOG_FILE" 2>/dev/null; then
        ROLLBACK=1
    fi

    if [ "$POST_OK" = "1" ] && [ "$ROLLBACK" = "0" ] && [ "$DEPLOY_EXIT" = "0" ]; then
        echo "RESULT: PASS — T17b: G5 Post-Deploy-Check passiert (alle kritischen Dateien da), Exit=0, kein Rollback"
        echo "SUMMARY-5X-Extended T17b: PASS — G5 Post-Deploy-Check positiv: SIM_CRITICAL_MISSING unset → Check grün, Deploy läuft durch"
    elif [ "$ROLLBACK" = "1" ]; then
        echo "RESULT: FAIL — T17b: Rollback wurde ausgelöst (unerwartet)"
        echo "SUMMARY-5X-Extended T17b: FAIL — unerwarteter Rollback"
    elif [ "$DEPLOY_EXIT" != "0" ]; then
        echo "RESULT: FAIL — T17b: Deploy endete mit Exit=$DEPLOY_EXIT (erwartet 0)"
        echo "SUMMARY-5X-Extended T17b: FAIL — Deploy schlug fehl"
    else
        echo "RESULT: FAIL — T17b: Post-Deploy-Check 'Alle kritischen Dateien vorhanden' nicht gefunden"
        echo "SUMMARY-5X-Extended T17b: FAIL — G5-Beweiszeile fehlt im Log"
    fi
} 2>&1 | tee "$LOG_FILE"