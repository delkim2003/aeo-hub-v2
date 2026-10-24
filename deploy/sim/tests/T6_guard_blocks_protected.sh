#!/bin/bash
# T6: Planned deletion hits protected paths → Guard blocks, exit 12
# Uses GUARD_TEST_MODE=1 — replaces guard test file with .ssh/ + www deletion entries
set -euo pipefail
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
SIM_PATH="/tmp/aeo-sim-t6-$$"
LOG_FILE="$SIM_DIR/logs/T6_guard_blocks_protected.log"
mkdir -p "$SIM_DIR/logs"
{
    echo "=== T6: Guard blocks protected-path deletions (exit 12) ==="
    SIM_PATH="$SIM_PATH" bash "$SIM_DIR/build_sim.sh" 2>&1
    SRC_DIR="$SIM_DIR/src"

    # Replace the guard test file with one containing .ssh/, backups/, www deletions
    cat > "$SRC_DIR/deploy/guard-test-r1-dryrun.txt" << 'CEOF'
sending incremental file list
./
composer.json
vendor/autoload.php
vendor/bin/drush
deleting .ssh/authorized_keys
deleting .ssh/config
deleting .ssh/
deleting backups/old_backup.txt
deleting backups/
deleting www
deleting some_old_file.txt
deleting vendor/old-package/readme.md
sent 12345 bytes  received 67 bytes  24824.00 bytes/sec
total size is 12345678  speedup is 994.55
CEOF

    DEPLOY_EXIT=0
    SIM=1 SIM_PATH="$SIM_PATH" GUARD_TEST_MODE=1 BACKUP_MIN_FILES=1 \
        bash "$SRC_DIR/deploy/prod-deploy.sh" 2>&1 || DEPLOY_EXIT=$?

    if [ "$DEPLOY_EXIT" = "12" ]; then
        echo "RESULT: PASS — Guard blocked with exit 12 (protected paths .ssh, backups, www hit)"
    else
        echo "RESULT: FAIL — Expected exit 12, got $DEPLOY_EXIT"
    fi
} 2>&1 | tee "$LOG_FILE"
