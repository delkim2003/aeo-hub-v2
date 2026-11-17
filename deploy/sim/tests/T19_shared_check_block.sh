#!/bin/bash
# =============================================================================
# T19: deploy:shared_check blockiert bei leerer/shared-Datei, passiert wenn alle
#      shared-Files vorhanden und nicht-leer sind.
# Negativpfad: shared/.env ist 0 Byte → Exception
# Positivpfad:  Alle shared-Dateien vollständig → OK
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
REPO_ROOT="$(cd "$SIM_DIR/../.." && pwd)"
DEP_PATH="/tmp/aeo-dep-sim-t19-$$"
LOG_FILE="$SIM_DIR/logs/T19_shared_check_block.log"
DEP_BIN="$REPO_ROOT/tools/vendor/bin/dep"
WRAPPER="$SIM_DIR/deployer/sim_wrapper.php"

mkdir -p "$SIM_DIR/logs"

{
    echo "=== T19: deploy:shared_check — shared-Datei fehlt/leer (Negativ) ==="

    # Setup: Fixture mit leerer .env-Datei
    rm -rf "$DEP_PATH"
    mkdir -p "$DEP_PATH/bin"
    mkdir -p "$DEP_PATH/web/_deploy/shared/watercrafthub/sites/default"
    echo '<?php // settings.php' > "$DEP_PATH/web/_deploy/shared/watercrafthub/sites/default/settings.php"
    echo 'parameters: {}' > "$DEP_PATH/web/_deploy/shared/watercrafthub/sites/default/services.yml"
    : > "$DEP_PATH/web/_deploy/shared/watercrafthub/sites/default/.env"   # LEER!
    NEG_OUT=$($DEP_BIN deploy:shared_check -f "$WRAPPER" sim -o deploy_path="$DEP_PATH/web/_deploy" 2>&1) && DEPLOY_EXIT=0 || DEPLOY_EXIT=$?
    echo "Exit code: $DEPLOY_EXIT"
    echo "$NEG_OUT" | tail -3
    # F6: nicht nur Exit != 0 — die Meldung muss die LEERE Datei benennen,
    # sonst waere auch ein ganz anderer Fehler (Pfad/Rechte) durchgelaufen.
    NEG_REASON=0
    echo "$NEG_OUT" | grep -q "\.env" && NEG_REASON=1
    NEG_PASS=0
    if [ "$DEPLOY_EXIT" != "0" ] && [ "$NEG_REASON" = "1" ]; then
        # Blockiert wie erwartet
        mkdir -p "$DEP_PATH/web/_deploy/shared/watercrafthub/sites/default"
        echo 'DB_PASSWORD=sim_secret' > "$DEP_PATH/web/_deploy/shared/watercrafthub/sites/default/.env"
        echo "=== T19: deploy:shared_check — alle shared-Files OK (Positiv) ==="
        $DEP_BIN deploy:shared_check -f "$WRAPPER" sim -o deploy_path="$DEP_PATH/web/_deploy" 2>&1 && POS_EXIT=0 || POS_EXIT=$?
        echo "Positiv exit code: $POS_EXIT"
        if [ "$POS_EXIT" = "0" ]; then
            NEG_PASS=1
        fi
    fi

    if [ "$NEG_PASS" = "1" ]; then
        echo "RESULT: PASS — T19: shared_check blockierte bei leerem .env (Exit=$DEPLOY_EXIT), passiert bei vollständigen (Exit=0)"
    else
        echo "RESULT: FAIL — T19: Negativ blockierte nicht (Exit=$DEPLOY_EXIT) oder Positiv schlug fehl (Exit=${POS_EXIT:-?})"
    fi
} 2>&1 | tee "$LOG_FILE"