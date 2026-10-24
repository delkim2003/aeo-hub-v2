#!/bin/bash
# T5: Repo removes normal file in Docroot → it gets deleted
set -euo pipefail
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
SIM_PATH="/tmp/aeo-sim-t5-$$"
LOG_FILE="$SIM_DIR/logs/T5_docroot_file_deletion.log"
mkdir -p "$SIM_DIR/logs"
{
    echo "=== T5: Normal docroot file deletion ==="
    SIM_PATH="$SIM_PATH" bash "$SIM_DIR/build_sim.sh" 2>&1
    SRC_DIR="$SIM_DIR/src"

    # Verify extra_docroot_file.php exists at target
    if [ -f "$SIM_PATH/watercrafthub/extra_docroot_file.php" ]; then
        echo "PRE-CHECK: extra_docroot_file.php exists at target"
    else
        echo "PRE-CHECK FAIL: extra_docroot_file.php missing"
        echo "RESULT: FAIL — test setup broken"
        exit 1
    fi

    PATH="$SIM_PATH/bin:$PATH" SIM=1 SIM_PATH="$SIM_PATH" BACKUP_MIN_FILES=1 bash "$SRC_DIR/deploy/prod-deploy.sh" 2>&1 || true

    if [ ! -f "$SIM_PATH/watercrafthub/extra_docroot_file.php" ]; then
        echo "RESULT: PASS — extra_docroot_file.php was deleted (normal file deletion works)"
    else
        echo "RESULT: FAIL — extra_docroot_file.php still exists (not deleted)"
    fi
} 2>&1 | tee "$LOG_FILE"
