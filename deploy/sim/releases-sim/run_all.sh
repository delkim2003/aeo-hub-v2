#!/bin/bash
# =============================================================================
# run_all.sh — Führt alle TS1–TS8 Release-Tests aus und sammelt Logs
# Release-Architektur SIM-Testsuite (Capistrano-Muster, Plan §6)
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
TESTS_DIR="$SCRIPT_DIR/tests"
LOGS_DIR="$SCRIPT_DIR/logs"

mkdir -p "$LOGS_DIR"

echo "=============================================="
echo "  AEO Hub V2 — Release-Architektur SIM-Tests"
echo "  $(date '+%Y-%m-%d %H:%M:%S')"
echo "  Plan §6: TS1–TS8 (Capistrano-Muster)"
echo "=============================================="
echo ""

# Konfigurierbare Schwellwerte (defaults)
export KEEP_RELEASES="${KEEP_RELEASES:-5}"
export VENDOR_MIN_FILES="${VENDOR_MIN_FILES:-500}"
echo "KEEP_RELEASES=$KEEP_RELEASES  VENDOR_MIN_FILES=$VENDOR_MIN_FILES"
echo ""

TOTAL=0
PASSED=0
FAILED=0
declare -a RESULTS=()
declare -a FAIL_LIST=()

for test_script in "$TESTS_DIR"/TS*.sh; do
    if [ ! -f "$test_script" ]; then
        continue
    fi
    tname=$(basename "$test_script" .sh)
    TOTAL=$((TOTAL + 1))

    echo ""
    echo ">>> Running $tname ..."
    # Jeder Test erzeugt eigenen SIM_PATH (isoliert)
    bash "$test_script" 2>&1 || true

    # Ergebnis aus Log lesen
    LOGFILE="$LOGS_DIR/${tname}.log"
    if [ -f "$LOGFILE" ]; then
        result_line=$(grep -E "^(TESTE: PASS|TESTE: FAIL)" "$LOGFILE" 2>/dev/null | tail -1 || echo "TESTE: FAIL — no RESULT line found")
        echo "   $result_line"
        if echo "$result_line" | grep -q "^TESTE: PASS"; then
            PASSED=$((PASSED + 1))
            RESULTS+=("$tname: PASS")
        else
            FAILED=$((FAILED + 1))
            RESULTS+=("$tname: FAIL")
            FAIL_LIST+=("$tname")
        fi
    else
        echo "   TESTE: FAIL — log file missing!"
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