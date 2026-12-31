#!/bin/bash
# =============================================================================
# T18: Vendor-Postcheck Negativpfad — Rollback bei kaputtem vendor/
# Nach build_sim wird autoload.php entfernt → Vendor-Postcheck scheitert
# (test -f autoload.php → false → echo 0 → vendor_count=0 < 500)
# → do_rollback wird aufgerufen, Exit != 0
# Beweis: Logzeile 'ROLLBACK ausgelöst: vendor/ nach R1 unvollständig'
# Self-contained: eigener build_sim-Aufruf, SIM-Ziel danach nicht weiterverwenden.
#
# Vendor-Fixture-Finding: build_sim.sh (Zeilen 28-35) erzeugt vendor/ mit:
#   - autoload.php (Stub)
#   - 600 stub_N.php Dateien (seq 1 600)
#   - extra_to_delete.php (nur am Ziel, wird durch rsync --delete entfernt)
#   → ~602 Dateien initial, 601 nach R1 (extra_to_delete.php wird gelöscht)
#   → Vendor-Postcheck (≥500 + autoload.php) passiert im Normalfall.
#   Die Suite T1-T17 ist grün, weil build_sim.sh diese Bedingung erfüllt.
#   Dieser Test (T18) sabotiert die Fixture gezielt zum Negativtest.
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
REPO_ROOT="$(cd "$SIM_DIR/../.." && pwd)"
SIM_PATH="/tmp/aeo-sim-t18-$$"
LOG_FILE="$SIM_DIR/logs/T18_vendor_postcheck.log"

mkdir -p "$SIM_DIR/logs"

{
    cd "$REPO_ROOT"
    echo "=== T18: Vendor-Postcheck Negativpfad (autoload.php entfernt) ==="
    SIM_PATH="$SIM_PATH" bash "$SIM_DIR/build_sim.sh" 2>&1
    SRC_DIR="$SIM_DIR/src"

    # Sabotage: autoload.php aus SOURCE und TARGET vendor/ entfernen.
    # Nur das Target zu manipulieren reicht nicht: rsync R1 kopiert
    # autoload.php aus dem Source-Fixture (sim/src/vendor/) zurück.
    # Wir müssen BEIDE Instanzen entfernen, damit der Postcheck scheitert.
    rm -f "$SRC_DIR/vendor/autoload.php"
    rm -f "$SIM_PATH/vendor/autoload.php"
    echo "SABOTAGE: vendor/autoload.php aus Source + Target entfernt — Vendor-Postcheck muss scheitern"

    DEPLOY_EXIT=0
    # shellcheck disable=SC2097,SC2098 # SIM_PATH ist bereits gesetzt, Wert identisch
    PATH="$SIM_PATH/bin:$PATH" \
        SIM=1 SIM_PATH="$SIM_PATH" BACKUP_MIN_FILES=1 \
        bash "$SRC_DIR/deploy/prod-deploy.sh" 2>&1 || DEPLOY_EXIT=$?
    echo "Deploy exit code: $DEPLOY_EXIT"

    VENDOR_POSTCHECK=0
    if grep -qi "ROLLBACK ausgelöst.*vendor.*unvollständig" "$LOG_FILE" 2>/dev/null; then
        VENDOR_POSTCHECK=1
    fi

    if [ "$VENDOR_POSTCHECK" = "1" ] && [ "$DEPLOY_EXIT" != "0" ]; then
        echo "RESULT: PASS — T18: Vendor-Postcheck löste Rollback aus (autoload.php fehlt, Exit=$DEPLOY_EXIT)"
        echo "SUMMARY-5X-Extended T18: PASS — Vendor-Postcheck Negativ: fehlendes autoload.php → Rollback"
    elif [ "$DEPLOY_EXIT" = "0" ]; then
        echo "RESULT: FAIL — T18: Vendor-Postcheck hat NICHT geblockt (Exit=0, obwohl autoload.php fehlt)"
        echo "SUMMARY-5X-Extended T18: FAIL — Postcheck ließ Deploy durch trotz fehlendem autoload.php"
    else
        echo "RESULT: FAIL — T18: Rollback-Meldung 'vendor.*unvollständig' nicht gefunden (Exit=$DEPLOY_EXIT)"
        echo "SUMMARY-5X-Extended T18: FAIL — Beweiszeile fehlt im Log"
    fi
} 2>&1 | tee "$LOG_FILE"

# Cleanup: SIM-Ziel verwerfen (Self-contained-Test)
rm -rf "$SIM_PATH" 2>/dev/null || true