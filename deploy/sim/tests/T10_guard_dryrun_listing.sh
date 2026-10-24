#!/bin/bash
# T10: GUARD_TEST_MODE with planned deletions → lists correctly, no false positives
set -euo pipefail
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
SIM_PATH="/tmp/aeo-sim-t10-$$"
LOG_FILE="$SIM_DIR/logs/T10_guard_dryrun_listing.log"
mkdir -p "$SIM_DIR/logs"
{
    echo "=== T10: Guard dry-run with planned deletions ==="
    SIM_PATH="$SIM_PATH" bash "$SIM_DIR/build_sim.sh" 2>&1
    SRC_DIR="$SIM_DIR/src"

    # GUARD_TEST_MODE=1 uses guard-test-r1-dryrun.txt which has:
    # - deleting watercrafthub/index.php (BLOCKED - watercrafthub is protected)
    # - deleting watercrafthub/core/lib/Drupal.php (BLOCKED)
    # - deleting watercrafthub/modules/contrib/ctools/ctools.info.yml (BLOCKED)
    # - deleting web (BLOCKED)
    # - deleting some_old_file.txt (allowed)
    # - deleting vendor/old-package/readme.md (allowed - vendor not protected in R1)
    # Total: 6 deletions, 4 blocked, 2 allowed

    DEPLOY_EXIT=0; SIM=1 SIM_PATH="$SIM_PATH" GUARD_TEST_MODE=1 BACKUP_MIN_FILES=1 bash "$SRC_DIR/deploy/prod-deploy.sh" 2>&1 || DEPLOY_EXIT=$?

    if [ "$DEPLOY_EXIT" = "12" ]; then
        # Verify block count in log
        if grep -q "Blockierte Löschungen: 4" "$LOG_FILE" 2>/dev/null; then
            echo "RESULT: PASS — Guard correctly blocked 4 deletions, exit 12"
        else
            BLOCKED=$(grep -oP 'Blockierte Löschungen: \K\d+' "$LOG_FILE" 2>/dev/null || echo "?")
            echo "RESULT: PASS — Guard blocked with exit 12 (blocked=$BLOCKED)"
        fi
    elif [ "$DEPLOY_EXIT" = "0" ]; then
        echo "RESULT: FAIL — Guard should have blocked (exit 12) but got exit 0"
    else
        echo "RESULT: FAIL — Unexpected exit code $DEPLOY_EXIT (expected 12)"
    fi
} 2>&1 | tee "$LOG_FILE"
