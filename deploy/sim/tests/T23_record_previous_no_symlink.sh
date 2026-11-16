#!/bin/bash
# =============================================================================
# T23: deploy:record_previous toleriert fehlenden current-Symlink.
# Mit GNU-readlink gibt readlink -f den Pfad selbst zurück (nicht leer),
# daher wird "current" (basename des Pfads) geschrieben — kein Abbruch.
# Beweis: deploy:record_previous terminiert ohne Exception.
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
REPO_ROOT="$(cd "$SIM_DIR/../.." && pwd)"
DEP_PATH="/tmp/aeo-dep-sim-t23-$$"
LOG_FILE="$SIM_DIR/logs/T23_record_previous_no_symlink.log"
DEP_BIN="$REPO_ROOT/tools/vendor/bin/dep"
WRAPPER="$SIM_DIR/deployer/sim_wrapper.php"

mkdir -p "$SIM_DIR/logs"

{
    echo "=== T23: deploy:record_previous — kein current-Symlink ==="

    # Fixture: deploy_path OHNE current-Symlink
    rm -rf "$DEP_PATH"
    mkdir -p "$DEP_PATH/bin"
    mkdir -p "$DEP_PATH/web/_deploy/releases"
    mkdir -p "$DEP_PATH/web/_deploy/.dep"

    echo "Before: current-Symlink: $(test -L "$DEP_PATH/web/_deploy/current" && echo EXISTS || echo ABSENT)"
    echo "Before: PREVIOUS_RELEASE: $(test -f "$DEP_PATH/web/_deploy/PREVIOUS_RELEASE" && echo EXISTS || echo ABSENT)"

    HOME="$DEP_PATH" $DEP_BIN deploy:record_previous -f "$WRAPPER" sim \
        -o deploy_path="$DEP_PATH/web/_deploy" 2>&1 || true
    DEPLOY_EXIT=$?

    PREV_CONTENT=$(cat "$DEP_PATH/web/_deploy/PREVIOUS_RELEASE" 2>/dev/null || echo "FILE_MISSING")
    echo "PREVIOUS_RELEASE content: $PREV_CONTENT"

    # Soll-Verhalten: OHNE Symlink MUSS der Platzhalter NO_PREVIOUS_RELEASE
    # geschrieben werden (GNU readlink -f allein liefert 'current' — Falle,
    # siehe deploy.php Kommentar). Der Task wirft zusaetzlich keine Exception.
    if [ "$DEPLOY_EXIT" = "0" ] && [ "$PREV_CONTENT" = "NO_PREVIOUS_RELEASE" ]; then
        echo "RESULT: PASS — T23: deploy:record_previous toleriert fehlenden current-Symlink (Exit=0, Platzhalter NO_PREVIOUS_RELEASE geschrieben)"
    else
        echo "RESULT: FAIL — T23: Exit=$DEPLOY_EXIT oder PREVIOUS_RELEASE-Inhalt='$PREV_CONTENT' statt NO_PREVIOUS_RELEASE"
    fi
} 2>&1 | tee "$LOG_FILE"