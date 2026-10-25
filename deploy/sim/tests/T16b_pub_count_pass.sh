#!/bin/bash
# =============================================================================
# T16b: G3 Upload-Integrität — passiert, wenn pub/-Zahl vor/nach R2 gleich
# Positivpfad: SIM_PUB_COUNT_MISMATCH unset (default 0) → Gate grün
# Beweis: Logzeile 'G3.*passed:.*→' zeigt gleiche pub/-Zahlen, Exit 0,
#   KEIN 'ROLLBACK ausgelöst' im Log
# Vendor-Fixture: build_sim.sh erzeugt vendor/ mit 600+ Dateien + autoload.php,
#   daher passiert der Vendor-Postcheck nach R1 ohne Weiteres.
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
REPO_ROOT="$(cd "$SIM_DIR/../.." && pwd)"
SIM_PATH="/tmp/aeo-sim-t16b-$$"
LOG_FILE="$SIM_DIR/logs/T16b_pub_count_pass.log"

mkdir -p "$SIM_DIR/logs"

{
    cd "$REPO_ROOT"
    echo "=== T16b: G3 Upload-Integrität passiert (SIM_PUB_COUNT_MISMATCH unset) ==="
    SIM_PATH="$SIM_PATH" bash "$SIM_DIR/build_sim.sh" 2>&1
    SRC_DIR="$SIM_DIR/src"

    DEPLOY_EXIT=0
    PATH="$SIM_PATH/bin:$PATH" \
        SIM=1 SIM_PATH="$SIM_PATH" BACKUP_MIN_FILES=1 \
        bash "$SRC_DIR/deploy/prod-deploy.sh" 2>&1 || DEPLOY_EXIT=$?
    echo "Deploy exit code: $DEPLOY_EXIT"

    G3_PASS=0
    if grep -qi "G3.*passed:" "$LOG_FILE" 2>/dev/null; then
        G3_PASS=1
    fi

    ROLLBACK=0
    if grep -qi "ROLLBACK ausgelöst" "$LOG_FILE" 2>/dev/null; then
        ROLLBACK=1
    fi

    if [ "$G3_PASS" = "1" ] && [ "$ROLLBACK" = "0" ] && [ "$DEPLOY_EXIT" = "0" ]; then
        echo "RESULT: PASS — T16b: G3 passiert (pub/-Zahlen identisch), Exit=0, kein Rollback"
        echo "SUMMARY-5X-Extended T16b: PASS — G3 Upload-Integrität positiv: SIM_PUB_COUNT_MISMATCH unset → Gate grün, Deploy läuft durch"
    elif [ "$ROLLBACK" = "1" ]; then
        echo "RESULT: FAIL — T16b: Rollback wurde ausgelöst (unerwartet)"
        echo "SUMMARY-5X-Extended T16b: FAIL — unerwarteter Rollback"
    elif [ "$DEPLOY_EXIT" != "0" ]; then
        echo "RESULT: FAIL — T16b: Deploy endete mit Exit=$DEPLOY_EXIT (erwartet 0)"
        echo "SUMMARY-5X-Extended T16b: FAIL — Deploy schlug fehl"
    else
        echo "RESULT: FAIL — T16b: G3 Gate-Meldung 'passed:' nicht gefunden"
        echo "SUMMARY-5X-Extended T16b: FAIL — Gate-Beweiszeile fehlt im Log"
    fi
} 2>&1 | tee "$LOG_FILE"