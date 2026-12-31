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
DEPPHP=deploy/deployer/deploy.php
FAIL=0

# ===== Alte Checks: probe-expectations.txt vs prod-deploy.sh (still) =====
grep -q 'tackle\.\*: 200 301 302 403' "$EXP" || { echo "FAIL: tackle-Zeile in $EXP"; FAIL=1; }
grep -q '\*: 200 403' "$EXP" || { echo "FAIL: Default-Zeile in $EXP"; FAIL=1; }
grep -Eq 'tackle\.\*\) EXPECT_OK=\(200 301 302 403\)' "$DEP" || { echo "FAIL: prod-deploy.sh tackle-Erwartung weicht ab"; FAIL=1; }
grep -Eq '\*\)[[:space:]]+EXPECT_OK=\(200 403\)' "$DEP" || { echo "FAIL: prod-deploy.sh Default-Erwartung weicht ab"; FAIL=1; }

# ===== Aktive Pipeline: deploy.php liest Pfade/Marker aus der Datei =====
grep -q "probe-expectations.txt" "$DEPPHP" \
  || { echo "FAIL: deploy.php referenziert nicht probe-expectations.txt"; FAIL=1; }

grep -q "preg_match.*path" "$DEPPHP" \
  || { echo "FAIL: deploy.php hat keine path-Extraktion aus probe-expectations.txt"; FAIL=1; }

# Pfad/Marker-Paare in der Datei prüfen
PATH_CNT=$(grep -c '^path ' "$EXP" 2>/dev/null || echo 0)
MARKER_CNT=$(grep -c '^marker ' "$EXP" 2>/dev/null || echo 0)
if [ "$PATH_CNT" -eq 0 ] || [ "$PATH_CNT" -ne "$MARKER_CNT" ]; then
  echo "FAIL: $EXP: $PATH_CNT paths, $MARKER_CNT markers (müssen >0 und gleich)"
  FAIL=1
fi

# P42: Render-Proben inkl. Mindestzahl (4 Pfade x 3 Hubs)
for p in /de /produkte /produkte/alle /sitemap.xml; do
  grep -q "^render $p " "$EXP" || { echo "FAIL: $EXP: render $p fehlt"; FAIL=1; }
done
grep -q '^render_min 12$' "$EXP" || { echo "FAIL: $EXP: render_min 12 fehlt"; FAIL=1; }

# Prüfe: kein hardcodiertes $paths = ['/de', ...] Array-Literal mehr
if grep -A2 '^\s*\$paths\s*=\s*\[' "$DEPPHP" 2>/dev/null | grep -q "'/de'"; then
  echo "FAIL: deploy.php hat noch hardcodierte Pfad-Liste (\$paths = [...])"
  FAIL=1
fi

# ===== Gesamtergebnis =====
if [ "$FAIL" = "0" ]; then
  echo "OK: $EXP path/marker: $PATH_CNT Paare"
  echo "RESULT: PASS — probe-expectations.txt == prod-deploy.sh + deploy.php konsistent"
else
  echo "RESULT: FAIL — Inkonsistenzen zwischen Datei und aktiver/alter Pipeline"
fi
} 2>&1 | tee "$LOG_FILE"