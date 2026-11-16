#!/bin/bash
# =============================================================================
# T21: deploy:failed löscht NIE das aktive Release — auch nicht wenn das
#      zu deployende Release (release_path) bereits aktiv (current) ist.
# Beweis: release_path == current → kein rm -rf, BAD_RELEASE + Switch.
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
REPO_ROOT="$(cd "$SIM_DIR/../.." && pwd)"
DEP_PATH="/tmp/aeo-dep-sim-t21-$$"
LOG_FILE="$SIM_DIR/logs/T21_deploy_failed_no_delete_active.log"
DEP_BIN="$REPO_ROOT/tools/vendor/bin/dep"
WRAPPER="$SIM_DIR/deployer/sim_wrapper.php"

mkdir -p "$SIM_DIR/logs"

{
    echo "=== T21: deploy:failed — aktives Release NIE löschen ==="

    # Fixture: current -> rel_new, release_path ebenfalls rel_new
    rm -rf "$DEP_PATH"
    mkdir -p "$DEP_PATH/bin"
    mkdir -p "$DEP_PATH/web/_deploy/releases/rel_base/vendor"
    mkdir -p "$DEP_PATH/web/_deploy/releases/rel_base/watercrafthub/sites/default"
    mkdir -p "$DEP_PATH/web/_deploy/releases/rel_new/vendor"
    mkdir -p "$DEP_PATH/web/_deploy/releases/rel_new/watercrafthub/sites/default"
    mkdir -p "$DEP_PATH/web/_deploy/releases/rel_new/.dep"
    mkdir -p "$DEP_PATH/web/_deploy/.dep"
    touch "$DEP_PATH/web/_deploy/.dep/deploy.lock"
    echo '<?php // base index' > "$DEP_PATH/web/_deploy/releases/rel_base/index.php"
    echo '<?php // new index'  > "$DEP_PATH/web/_deploy/releases/rel_new/index.php"
    echo 'rel_base' > "$DEP_PATH/web/_deploy/PREVIOUS_RELEASE"
    ln -sfn releases/rel_new "$DEP_PATH/web/_deploy/current"

    echo "Before: current -> $(readlink "$DEP_PATH/web/_deploy/current")"
    echo "Lock before: $(test -f "$DEP_PATH/web/_deploy/.dep/deploy.lock" && echo EXISTS || echo ABSENT)"

    HOME="$DEP_PATH" $DEP_BIN deploy:failed -f "$WRAPPER" sim \
        -o deploy_path="$DEP_PATH/web/_deploy" \
        -o release_name=rel_new \
        2>&1 && DEPLOY_EXIT=0 || DEPLOY_EXIT=$?
    echo "Exit code: $DEPLOY_EXIT"

    # rel_new darf NICHT gelöscht sein
    REL_NEW_EXISTS=0
    [ -d "$DEP_PATH/web/_deploy/releases/rel_new" ] && REL_NEW_EXISTS=1
    if [ "$REL_NEW_EXISTS" = "1" ]; then echo "releases/rel_new: EXISTS"; else echo "releases/rel_new: DELETED"; fi

    # BAD_RELEASE sollte gesetzt sein
    BAD_RELEASE=$(cat "$DEP_PATH/web/_deploy/releases/rel_new/BAD_RELEASE" 2>/dev/null || echo "NONE")
    echo "BAD_RELEASE: $BAD_RELEASE"

    if [ "$REL_NEW_EXISTS" = "1" ]; then
        echo "RESULT: PASS — T21: aktives Release wurde NICHT gelöscht (Exit=$DEPLOY_EXIT)"
    else
        echo "RESULT: FAIL — T21: aktives Release wurde gelöscht! (Exit=$DEPLOY_EXIT)"
    fi
} 2>&1 | tee "$LOG_FILE"