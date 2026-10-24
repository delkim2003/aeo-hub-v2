#!/bin/bash
# T9: ERR_SIMULATE=1 → trap triggers auto-rollback → target = original state
set -euo pipefail
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
SIM_PATH="/tmp/aeo-sim-t9-$$"
LOG_FILE="$SIM_DIR/logs/T9_err_simulate_rollback.log"
mkdir -p "$SIM_DIR/logs"
{
    echo "=== T9: ERR_SIMULATE triggers auto-rollback ==="
    SIM_PATH="$SIM_PATH" bash "$SIM_DIR/build_sim.sh" 2>&1
    SRC_DIR="$SIM_DIR/src"

    # Hash of target before deploy
    TAR_HASH_BEFORE=$(cd "$SIM_PATH" && find . -type f -exec md5sum {} \; | sort | md5sum)

    DEPLOY_EXIT=0; SIM=1 SIM_PATH="$SIM_PATH" ERR_SIMULATE=1 BACKUP_MIN_FILES=1 bash "$SRC_DIR/deploy/prod-deploy.sh" 2>&1 || DEPLOY_EXIT=$?

    TAR_HASH_AFTER=$(cd "$SIM_PATH" && find . -type f -exec md5sum {} \; | sort | md5sum)

    if grep -qi "ERR_SIMULATE.*do_rollback.*aufgerufen\|korrekt aufgerufen\|Simulation erfolgreich" "$LOG_FILE" 2>/dev/null; then
        ROLLBACK_OK=1
    else
        ROLLBACK_OK=0
    fi

    if [ "$TAR_HASH_BEFORE" = "$TAR_HASH_AFTER" ] && [ "$ROLLBACK_OK" = "1" ]; then
        echo "RESULT: PASS — ERR-trap triggered rollback correctly, target unchanged (hash: ${TAR_HASH_BEFORE:0:16}...)"
    elif [ "$TAR_HASH_BEFORE" != "$TAR_HASH_AFTER" ]; then
        echo "RESULT: FAIL — target was modified (before: ${TAR_HASH_BEFORE:0:16}, after: ${TAR_HASH_AFTER:0:16})"
    else
        echo "RESULT: FAIL — rollback not properly triggered (no ERR_SIMULATE message in log)"
    fi
} 2>&1 | tee "$LOG_FILE"
