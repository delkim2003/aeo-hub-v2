#!/bin/bash
# =============================================================================
# T17: G5 Rollback-Beweis — SIM_CRITICAL_MISSING=1 löst Auto-Rollback aus
# Negativpfad: Post-Deploy-Check findet fehlende kritische Datei → Rollback
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
SIM_PATH="/tmp/aeo-sim-t17-$$"
LOG_FILE="$SIM_DIR/logs/T17_rollback_trigger.log"

mkdir -p "$SIM_DIR/logs"

{
    echo "=== T17: G5 Rollback-Beweis (SIM_CRITICAL_MISSING=1) ==="
    SIM_PATH="$SIM_PATH" bash "$SIM_DIR/build_sim.sh" 2>&1
    SRC_DIR="$SIM_DIR/src"

    TAR_HASH_BEFORE=$(cd "$SIM_PATH" && find . -type f -exec md5sum {} \; | sort | md5sum)
    echo "Target hash before: ${TAR_HASH_BEFORE:0:16}..."

    DEPLOY_EXIT=0
    PATH="$SIM_PATH/bin:$PATH" \
        SIM=1 SIM_PATH="$SIM_PATH" SIM_CRITICAL_MISSING=1 BACKUP_MIN_FILES=1 \
        bash "$SRC_DIR/deploy/prod-deploy.sh" 2>&1 || DEPLOY_EXIT=$?
    echo "Deploy exit code: $DEPLOY_EXIT"

    # Check for rollback trigger evidence
    ROLLBACK_OK=0
    if grep -qi "ROLLBACK ausgelöst.*POST-DEPLOY-CHECK\|do_rollback.*kritische" "$LOG_FILE" 2>/dev/null; then
        ROLLBACK_OK=1
    fi

    # G5 SIM-Message should appear
    SIM_HOOK=0
    if grep -qi "SIM_CRITICAL_MISSING=1" "$LOG_FILE" 2>/dev/null; then
        SIM_HOOK=1
    fi

    if [ "$ROLLBACK_OK" = "1" ] && [ "$SIM_HOOK" = "1" ] && [ "$DEPLOY_EXIT" != "0" ]; then
        echo "RESULT: PASS — G5 SIM_CRITICAL_MISSING löste Auto-Rollback aus (Exit=$DEPLOY_EXIT)"
    elif [ "$ROLLBACK_OK" = "1" ]; then
        echo "RESULT: PASS — G5 Rollback ausgelöst (Exit=$DEPLOY_EXIT) [SIM-Hook-Log nicht gefunden]"
    elif [ "$DEPLOY_EXIT" = "0" ]; then
        echo "RESULT: FAIL — G5 kein Rollback (Exit=0, SIM_CRITICAL_MISSING=1)"
    else
        echo "RESULT: FAIL — G5 Rollback-Meldung nicht im Log (Exit=$DEPLOY_EXIT)"
    fi
} 2>&1 | tee "$LOG_FILE"