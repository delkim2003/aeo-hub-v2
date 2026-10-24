#!/bin/bash
# T12: Symlink web (exclude without slash) → not replaced/deleted
set -euo pipefail
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
SIM_PATH="/tmp/aeo-sim-t12-$$"
LOG_FILE="$SIM_DIR/logs/T12_symlink_web_exclude.log"
mkdir -p "$SIM_DIR/logs"
{
    echo "=== T12: Symlink 'web' not replaced or deleted ==="
    SIM_PATH="$SIM_PATH" bash "$SIM_DIR/build_sim.sh" 2>&1
    SRC_DIR="$SIM_DIR/src"

    # Record symlink target before deploy
    WEB_TGT_BEFORE=$(readlink "$SIM_PATH/web")
    echo "PRE-CHECK: web -> $WEB_TGT_BEFORE"

    PATH="$SIM_PATH/bin:$PATH" SIM=1 SIM_PATH="$SIM_PATH" BACKUP_MIN_FILES=1 bash "$SRC_DIR/deploy/prod-deploy.sh" 2>&1 || true

    if [ -L "$SIM_PATH/web" ]; then
        WEB_TGT_AFTER=$(readlink "$SIM_PATH/web")
        if [ "$WEB_TGT_BEFORE" = "$WEB_TGT_AFTER" ]; then
            echo "RESULT: PASS — Symlink 'web' intact, target unchanged ($WEB_TGT_BEFORE)"
        else
            echo "RESULT: FAIL — Symlink 'web' target changed: $WEB_TGT_BEFORE → $WEB_TGT_AFTER"
        fi
    elif [ -d "$SIM_PATH/web" ]; then
        echo "RESULT: FAIL — 'web' was converted from symlink to directory (destroyed!)"
    else
        echo "RESULT: FAIL — 'web' is missing"
    fi
} 2>&1 | tee "$LOG_FILE"
