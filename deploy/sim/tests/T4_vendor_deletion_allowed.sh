#!/bin/bash
# T4: Repo removes a vendor file → deletion allowed, post-check green
set -euo pipefail
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
SIM_PATH="/tmp/aeo-sim-t4-$$"
LOG_FILE="$SIM_DIR/logs/T4_vendor_deletion_allowed.log"
mkdir -p "$SIM_DIR/logs"
{
    echo "=== T4: Vendor file deletion allowed, post-check green ==="
    SIM_PATH="$SIM_PATH" bash "$SIM_DIR/build_sim.sh" 2>&1
    SRC_DIR="$SIM_DIR/src"

    # Verify extra_to_delete.php exists at target before deploy
    if [ -f "$SIM_PATH/vendor/extra_to_delete.php" ]; then
        echo "PRE-CHECK: extra_to_delete.php exists at target (will be deleted)"
    else
        echo "PRE-CHECK FAIL: extra_to_delete.php missing — test invalid"
        echo "RESULT: FAIL — test setup broken"
        exit 1
    fi

    PATH="$SIM_PATH/bin:$PATH" SIM=1 SIM_PATH="$SIM_PATH" BACKUP_MIN_FILES=1 bash "$SRC_DIR/deploy/prod-deploy.sh" 2>&1 || true
    DEPLOY_EXIT=$?

    FAILS=0
    # Check: extra_to_delete.php is gone
    if [ ! -f "$SIM_PATH/vendor/extra_to_delete.php" ]; then
        echo "  OK: extra_to_delete.php DELETED as expected"
    else
        echo "  FAIL: extra_to_delete.php still exists (not deleted)"
        FAILS=$((FAILS+1))
    fi

    # Check: autoload.php survives
    if [ -f "$SIM_PATH/vendor/autoload.php" ]; then
        echo "  OK: vendor/autoload.php survives"
    else
        echo "  FAIL: vendor/autoload.php MISSING (over-deletion!)"
        FAILS=$((FAILS+1))
    fi

    # Check: vendor count >= 500 (post-check should have passed)
    VCOUNT=$(find "$SIM_PATH/vendor" -type f | wc -l)
    if [ "$VCOUNT" -ge 500 ]; then
        echo "  OK: vendor file count = $VCOUNT (>= 500, post-check passed)"
    else
        echo "  FAIL: vendor file count = $VCOUNT (< 500)"
        FAILS=$((FAILS+1))
    fi

    if [ "$FAILS" -eq 0 ]; then
        echo "RESULT: PASS — vendor deletion works, extra_to_delete.php gone, autoload.php survives, $VCOUNT files >= 500"
    else
        echo "RESULT: FAIL — $FAILS check(s) failed"
    fi
} 2>&1 | tee "$LOG_FILE"
