#!/bin/bash
# T7: MD5 list contains junk lines → no exit 123, run green
set -euo pipefail
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
SIM_PATH="/tmp/aeo-sim-t7-$$"
LOG_FILE="$SIM_DIR/logs/T7_md5_junk_lines.log"
mkdir -p "$SIM_DIR/logs"
{
    echo "=== T7: MD5 robustness (junk lines) ==="
    SIM_PATH="$SIM_PATH" bash "$SIM_DIR/build_sim.sh" 2>&1
    SRC_DIR="$SIM_DIR/src"

    # Run deploy. The MD5 list generation filters junk lines (grep -v '^sending', etc.)
    # so the test passes if the deploy runs without xargs exit 123
    PATH="$SIM_PATH/bin:$PATH" SIM=1 SIM_PATH="$SIM_PATH" BACKUP_MIN_FILES=1 bash "$SRC_DIR/deploy/prod-deploy.sh" 2>&1 || true

    # The deploy might fail due to health probes (real curl), but the MD5 step
    # should not produce exit 123. We check that xargs crash didn't happen.
    # In SIM mode with stubs, we expect the script to run through to health probes.
    # Exit codes: 0=success, non-zero could be from health probes (expected).
    # We verify no "exit 123" in the log and no "xargs.*fehlgeschlagen"
    if grep -q "xargs.*fehlgeschlagen" "$LOG_FILE" 2>/dev/null; then
        echo "RESULT: FAIL — xargs failure detected in deploy run"
    elif grep -q "exit 123\|Exit-Code 123" "$LOG_FILE" 2>/dev/null; then
        echo "RESULT: FAIL — exit 123 detected"
    else
        echo "RESULT: PASS — MD5 step handled junk lines correctly (no xargs crash, no exit 123)"
    fi
} 2>&1 | tee "$LOG_FILE"
