#!/bin/bash
# =============================================================================
# run_all.sh — Führt alle Tests in tests/ aus und sammelt Logs
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
TESTS_DIR="$SCRIPT_DIR/tests"
LOGS_DIR="$SCRIPT_DIR/logs"

mkdir -p "$LOGS_DIR"

echo "=============================================="
echo "  AEO Hub V2 — SIM Deploy Test Suite"
echo "  $(date '+%Y-%m-%d %H:%M:%S')"
echo "=============================================="
echo ""

TOTAL=0
PASSED=0
FAILED=0
declare -a RESULTS=()
declare -a FAIL_LIST=()

for test_script in "$TESTS_DIR"/T*.sh; do
    if [ ! -f "$test_script" ]; then
        continue
    fi
    tname=$(basename "$test_script" .sh)
    TOTAL=$((TOTAL + 1))

    echo ""
    echo ">>> Running $tname ..."
    bash "$test_script" 2>&1 || true

    # Determine result from log
    LOGFILE="$LOGS_DIR/${tname}.log"
    if [ -f "$LOGFILE" ]; then
        result_line=$(grep "^RESULT:" "$LOGFILE" 2>/dev/null || echo "RESULT: FAIL — no RESULT line found")
        echo "   $result_line"
        if echo "$result_line" | grep -q "^RESULT: PASS"; then
            PASSED=$((PASSED + 1))
            RESULTS+=("$tname: PASS")
        else
            FAILED=$((FAILED + 1))
            RESULTS+=("$tname: FAIL")
            FAIL_LIST+=("$tname")
        fi
    else
        echo "   RESULT: FAIL — log file missing!"
        FAILED=$((FAILED + 1))
        RESULTS+=("$tname: FAIL (no log)")
        FAIL_LIST+=("$tname")
    fi
done

echo ""
echo "=============================================="
echo "  SUMMARY: $PASSED/$TOTAL passed, $FAILED failed"
echo "=============================================="
for r in "${RESULTS[@]}"; do
    echo "  $r"
done

if [ "$FAILED" -gt 0 ]; then
    echo ""
    echo "FAILED TESTS:"
    for f in "${FAIL_LIST[@]}"; do
        echo "  $f → $LOGS_DIR/${f}.log"
    done
fi

echo ""
echo "Logs directory: $LOGS_DIR"

# Fehlerhafte Tests muessen die Suite rot machen (Audit-Fund O3: vorher immer Exit 0).
[ "$FAILED" -eq 0 ]