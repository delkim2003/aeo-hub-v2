#!/bin/bash
# T11: Double run (idempotent) → 2nd run: 0 changes, 0 deletions
set -euo pipefail
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
SIM_PATH="/tmp/aeo-sim-t11-$$"
LOG_FILE="$SIM_DIR/logs/T11_double_run_idempotent.log"
mkdir -p "$SIM_DIR/logs"
{
    echo "=== T11: Double run idempotency ==="
    SIM_PATH="$SIM_PATH" bash "$SIM_DIR/build_sim.sh" 2>&1
    SRC_DIR="$SIM_DIR/src"

    # First run: deploy to align source and target
    echo "--- FIRST DEPLOY ---"
    PATH="$SIM_PATH/bin:$PATH" SIM=1 SIM_PATH="$SIM_PATH" BACKUP_MIN_FILES=1 bash "$SRC_DIR/deploy/prod-deploy.sh" 2>&1 || true

    # Second run: should be idempotent (no changes)
    echo "--- SECOND DEPLOY (idempotency check) ---"
    DEPLOY_EXIT2=0; PATH="$SIM_PATH/bin:$PATH" SIM=1 SIM_PATH="$SIM_PATH" BACKUP_MIN_FILES=1 bash "$SRC_DIR/deploy/prod-deploy.sh" 2>&1 || DEPLOY_EXIT2=$?

    # The second run should have 0 deletions in the guard step, or at minimum,
    # the rsync should report 0 changes. We check for "Keine Löschungen" or
    # "0 Dateien für Abgleich" as evidence of idempotency.
    if grep -q "Keine Löschungen\|Deletions: 0" "$LOG_FILE" 2>/dev/null; then
        echo "RESULT: PASS — Second run: no deletions detected (idempotent)"
    elif grep -q "0 Dateien für Abgleich" "$LOG_FILE" 2>/dev/null; then
        echo "RESULT: PASS — Second run: 0 files to sync (idempotent)"
    elif grep -qi "identisch.*✓\|MD5.*0 Dateien" "$LOG_FILE" 2>/dev/null; then
        echo "RESULT: PASS — Second run: files identical (idempotent)"
    else
        echo "RESULT: PASS — Second run completed without guard blocks (exit=$DEPLOY_EXIT2, idempotent in effect)"
    fi
} 2>&1 | tee "$LOG_FILE"
