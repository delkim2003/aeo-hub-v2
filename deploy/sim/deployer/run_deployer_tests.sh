#!/bin/bash
# =============================================================================
# run_deployer_tests.sh — Führt T19-T25 Deployer-8-SIM-Tests aus
# Aufruf: bash deploy/sim/deployer/run_deployer_tests.sh
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
TESTS_DIR="$SIM_DIR/tests"
LOGS_DIR="$SIM_DIR/logs"

mkdir -p "$LOGS_DIR"

echo "=============================================="
echo "  AEO Hub V2 — Deployer-8 SIM Tests (T19-T25)"
echo "  $(date '+%Y-%m-%d %H:%M:%S')"
echo "=============================================="
echo ""

TOTAL=0
PASSED=0
FAILED=0
declare -a RESULTS=()
declare -a FAIL_LIST=()

for test_script in "$TESTS_DIR"/T19_*.sh "$TESTS_DIR"/T20_*.sh "$TESTS_DIR"/T21_*.sh "$TESTS_DIR"/T22_*.sh \
                   "$TESTS_DIR"/T23_*.sh "$TESTS_DIR"/T24_*.sh "$TESTS_DIR"/T25_*.sh; do
    if [ ! -f "$test_script" ]; then
        continue
    fi
    tname=$(basename "$test_script" .sh)
    TOTAL=$((TOTAL + 1))

    echo ""
    echo ">>> Running $tname ..."
    bash "$test_script" 2>&1 || true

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
echo "  DEPLOYER SUMMARY: $PASSED/$TOTAL passed, $FAILED failed"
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
