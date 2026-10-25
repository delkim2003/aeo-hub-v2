#!/bin/bash
# =============================================================================
# T16: G3 Upload-Integrität — pub/ Dateizahl-Gate mit Auto-Rollback
# Negativpfad: SIM_PUB_COUNT_MISMATCH=1 → Gate feuert + Rollback ausgelöst
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
SIM_PATH="/tmp/aeo-sim-t16-$$"
LOG_FILE="$SIM_DIR/logs/T16_pub_count_guard.log"

mkdir -p "$SIM_DIR/logs"

{
    echo "=== T16: G3 Upload-Integrität (SIM_PUB_COUNT_MISMATCH=1) ==="
    SIM_PATH="$SIM_PATH" bash "$SIM_DIR/build_sim.sh" 2>&1
    SRC_DIR="$SIM_DIR/src"

    TAR_HASH_BEFORE=$(cd "$SIM_PATH" && find . -type f -exec md5sum {} \; | sort | md5sum)
    echo "Target hash before: ${TAR_HASH_BEFORE:0:16}..."

    DEPLOY_EXIT=0
    PATH="$SIM_PATH/bin:$PATH" \
        SIM=1 SIM_PATH="$SIM_PATH" SIM_PUB_COUNT_MISMATCH=1 BACKUP_MIN_FILES=1 \
        bash "$SRC_DIR/deploy/prod-deploy.sh" 2>&1 || DEPLOY_EXIT=$?
    echo "Deploy exit code: $DEPLOY_EXIT"

    # Check for G3 gate failure + rollback evidence
    GATE_FAIL=0
    ROLLBACK_TRIGGERED=0

    if grep -qi "G3 UPLOAD-INTEGRITÄT FEHLGESCHLAGEN\|G3.*pub.*gesunken" "$LOG_FILE" 2>/dev/null; then
        GATE_FAIL=1
    fi
    if grep -qi "ROLLBACK ausgelöst.*G3\|do_rollback.*G3" "$LOG_FILE" 2>/dev/null; then
        ROLLBACK_TRIGGERED=1
    fi

    if [ "$GATE_FAIL" = "1" ] && [ "$ROLLBACK_TRIGGERED" = "1" ] && [ "$DEPLOY_EXIT" != "0" ]; then
        echo "RESULT: PASS — G3 pub/-Gate feuerte + Rollback ausgelöst (Exit=$DEPLOY_EXIT)"
    elif [ "$GATE_FAIL" = "1" ] && [ "$ROLLBACK_TRIGGERED" = "0" ]; then
        echo "RESULT: FAIL — G3 Gate feuerte aber KEIN Rollback ausgelöst"
    elif [ "$DEPLOY_EXIT" = "0" ]; then
        echo "RESULT: FAIL — G3 Gate hat NICHT geblockt (Exit=0)"
    else
        echo "RESULT: FAIL — G3 Gate-Meldung oder Rollback nicht gefunden (Exit=$DEPLOY_EXIT)"
    fi
} 2>&1 | tee "$LOG_FILE"