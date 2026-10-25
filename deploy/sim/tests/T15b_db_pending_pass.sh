#!/bin/bash
# =============================================================================
# T15b: G2 DB-Pendenz-Gate — passiert, wenn keine offenen DB-Updates
# Positivpfad: SIM_UPDB_PENDING unset (default 0) → Gate passiert, Transfer läuft
# Beweis: Logzeile 'Keine offenen Updates' + Exit 0, kein Rollback
# Vendor-Fixture: build_sim.sh erzeugt vendor/ mit 600+ Dateien + autoload.php,
#   daher passiert der Vendor-Postcheck nach R1 ohne Weiteres.
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
REPO_ROOT="$(cd "$SIM_DIR/../.." && pwd)"
SIM_PATH="/tmp/aeo-sim-t15b-$$"
LOG_FILE="$SIM_DIR/logs/T15b_db_pending_pass.log"

mkdir -p "$SIM_DIR/logs"

{
    cd "$REPO_ROOT"
    echo "=== T15b: G2 DB-Pendenz-Gate passiert (SIM_UPDB_PENDING unset) ==="
    SIM_PATH="$SIM_PATH" bash "$SIM_DIR/build_sim.sh" 2>&1
    SRC_DIR="$SIM_DIR/src"

    DEPLOY_EXIT=0
    PATH="$SIM_PATH/bin:$PATH" \
        SIM=1 SIM_PATH="$SIM_PATH" BACKUP_MIN_FILES=1 \
        bash "$SRC_DIR/deploy/prod-deploy.sh" 2>&1 || DEPLOY_EXIT=$?
    echo "Deploy exit code: $DEPLOY_EXIT"

    GATE_OK=0
    if grep -qi "Keine offenen Updates" "$LOG_FILE" 2>/dev/null; then
        GATE_OK=1
    fi

    ROLLBACK=0
    if grep -qi "ROLLBACK ausgelöst" "$LOG_FILE" 2>/dev/null; then
        ROLLBACK=1
    fi

    if [ "$GATE_OK" = "1" ] && [ "$ROLLBACK" = "0" ] && [ "$DEPLOY_EXIT" = "0" ]; then
        echo "RESULT: PASS — T15b: G2 passiert (Keine offenen Updates), Exit=0, kein Rollback"
        echo "SUMMARY-5X-Extended T15b: PASS — G2 DB-Pendenz-Gate positiv: SIM_UPDB_PENDING unset → Gate grün, Deploy läuft durch"
    elif [ "$ROLLBACK" = "1" ]; then
        echo "RESULT: FAIL — T15b: Rollback wurde ausgelöst (unerwartet)"
        echo "SUMMARY-5X-Extended T15b: FAIL — unerwarteter Rollback"
    elif [ "$DEPLOY_EXIT" != "0" ]; then
        echo "RESULT: FAIL — T15b: Deploy endete mit Exit=$DEPLOY_EXIT (erwartet 0)"
        echo "SUMMARY-5X-Extended T15b: FAIL — Deploy schlug fehl"
    else
        echo "RESULT: FAIL — T15b: G2 Gate-Meldung 'Keine offenen Updates' nicht gefunden"
        echo "SUMMARY-5X-Extended T15b: FAIL — Gate-Beweiszeile fehlt im Log"
    fi
} 2>&1 | tee "$LOG_FILE"