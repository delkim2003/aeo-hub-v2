#!/bin/bash
# T8: Backup has 0-byte dump → DUMP-GATE blocks BEFORE transfer
set -euo pipefail
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
SIM_PATH="/tmp/aeo-sim-t8-$$"
LOG_FILE="$SIM_DIR/logs/T8_bad_dump_gate.log"
mkdir -p "$SIM_DIR/logs"
{
    echo "=== T8: DUMP-GATE blocks on 0-byte dump ==="
    SIM_PATH="$SIM_PATH" bash "$SIM_DIR/build_sim.sh" 2>&1
    SRC_DIR="$SIM_DIR/src"

    # Capture MD5 fingerprint of target before deploy
    TAR_HASH_BEFORE=$(cd "$SIM_PATH" && find . -type f -exec md5sum {} \; | sort | md5sum)

    DEPLOY_EXIT=0; SIM=1 SIM_PATH="$SIM_PATH" SIM_DUMP_BAD=1 BACKUP_MIN_FILES=1 bash "$SRC_DIR/deploy/prod-deploy.sh" 2>&1 || DEPLOY_EXIT=$?

    TAR_HASH_AFTER=$(cd "$SIM_PATH" && find . -type f -exec md5sum {} \; | sort | md5sum)

    if grep -qi "DUMP-GATE.*FEHLGESCHLAGEN\|DUMP-GATE.*failed\|zu klein\|0 Bytes" "$LOG_FILE" 2>/dev/null; then
        GATE_MSG=1
    else
        GATE_MSG=0
    fi

    if [ "$TAR_HASH_BEFORE" = "$TAR_HASH_AFTER" ]; then
        UNCHANGED=1
    else
        UNCHANGED=0
    fi

    if [ "$GATE_MSG" = "1" ] && [ "$UNCHANGED" = "1" ]; then
        echo "RESULT: PASS — DUMP-GATE blocked (0-byte dump), target unchanged (hash: ${TAR_HASH_BEFORE:0:16}...)"
    elif [ "$GATE_MSG" = "1" ]; then
        echo "RESULT: FAIL — DUMP-GATE triggered but target was modified (before: ${TAR_HASH_BEFORE:0:16}, after: ${TAR_HASH_AFTER:0:16})"
    else
        echo "RESULT: FAIL — DUMP-GATE did NOT trigger (expected block message, got exit $DEPLOY_EXIT)"
    fi
} 2>&1 | tee "$LOG_FILE"
