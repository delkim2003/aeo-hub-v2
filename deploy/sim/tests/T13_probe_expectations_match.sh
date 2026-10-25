#!/bin/bash
# T13: probe-expectations.txt MUSS zur Proben-Logik in prod-deploy.sh passen.
# Audit 25.10.: an die Log-Konvention angepasst (| tee "$LOG_FILE") — run_all.sh
# wertet die Log-DATEI aus; ohne tee erschien der Test als "FAIL (no log)",
# obwohl er in Wahrheit gruen lief (Root Cause des "pre-existing T13 fail").
SIM_DIR="$(cd "$(dirname "$0")/.." && pwd)"
LOG_FILE="$SIM_DIR/logs/T13_probe_expectations_match.log"
mkdir -p "$SIM_DIR/logs"
{
cd "$(dirname "$0")/../../.." || exit 9
EXP=deploy/probe-expectations.txt
DEP=deploy/prod-deploy.sh
FAIL=0
grep -q 'tackle\.\*: 200 301 302 403' "$EXP" || { echo "FAIL: tackle-Zeile in $EXP"; FAIL=1; }
grep -q '\*: 200 403' "$EXP" || { echo "FAIL: Default-Zeile in $EXP"; FAIL=1; }
grep -Eq 'tackle\.\*\) EXPECT_OK=\(200 301 302 403\)' "$DEP" || { echo "FAIL: prod-deploy.sh tackle-Erwartung weicht ab"; FAIL=1; }
grep -Eq '\*\)[[:space:]]+EXPECT_OK=\(200 403\)' "$DEP" || { echo "FAIL: prod-deploy.sh Default-Erwartung weicht ab"; FAIL=1; }
if [ "$FAIL" = "0" ]; then
  echo "RESULT: PASS — probe-expectations.txt == prod-deploy.sh Proben-Logik"
else
  echo "RESULT: FAIL — Erwartungen weichen von prod-deploy.sh ab"
fi
} 2>&1 | tee "$LOG_FILE"
