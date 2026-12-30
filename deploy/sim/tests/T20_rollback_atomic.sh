#!/bin/bash
# =============================================================================
# T20: rollback schaltet atomar auf das per Anker-Datei gemerkte vorige Release
#      und setzt den BAD_RELEASE-Marker.
# Beweis: current zeigt nach dem Rollback auf rel_base (aus PREVIOUS_RELEASE),
#         rel_new/BAD_RELEASE existiert.
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
REPO_ROOT="$(cd "$SIM_DIR/../.." && pwd)"
DEP_PATH="/tmp/aeo-dep-sim-t20-$$"
LOG_FILE="$SIM_DIR/logs/T20_rollback_atomic.log"
DEP_BIN="$REPO_ROOT/tools/vendor/bin/dep"
WRAPPER="$SIM_DIR/deployer/sim_wrapper.php"

mkdir -p "$SIM_DIR/logs"

{
    echo "=== T20: rollback — atomarer Switch + BAD_RELEASE ==="

    # Fixture bauen
    rm -rf "$DEP_PATH"
    mkdir -p "$DEP_PATH/bin"
    mkdir -p "$DEP_PATH/web/_deploy/releases/rel_base/vendor"
    mkdir -p "$DEP_PATH/web/_deploy/releases/rel_base/watercrafthub/sites/default"
    mkdir -p "$DEP_PATH/web/_deploy/releases/rel_new/vendor"
    mkdir -p "$DEP_PATH/web/_deploy/releases/rel_new/watercrafthub/sites/default"
    mkdir -p "$DEP_PATH/web/_deploy/.dep"

    # bin/php stub (muss state:set, cr etc. beantworten)
    cat > "$DEP_PATH/bin/php" << 'STUB'
#!/bin/bash
case "$*" in
    *state:get*) echo 0; exit 0 ;;
    *state:set*) echo "[SIM] drush state:set -- success"; exit 0 ;;
    *cr*)        echo "[SIM] drush cr -- success"; exit 0 ;;
    *sql:query*) echo "0"; exit 0 ;;
    *config:import*) echo "[SIM] drush config:import -- success"; exit 0 ;;
    *updatedb:status*) echo "No database updates required"; exit 0 ;;
    *updatedb*) echo "[SIM] drush updatedb -- success"; exit 0 ;;
    *) echo "[SIM-STUB] php $*"; exit 0 ;;
esac
STUB
    chmod +x "$DEP_PATH/bin/php"

    echo '<?php // base' > "$DEP_PATH/web/_deploy/releases/rel_base/index.php"
    echo '<?php // new'  > "$DEP_PATH/web/_deploy/releases/rel_new/index.php"
    echo 'rel_base' > "$DEP_PATH/web/_deploy/PREVIOUS_RELEASE"
    ln -sfn releases/rel_new "$DEP_PATH/web/_deploy/current"

    echo "Before: current -> $(readlink "$DEP_PATH/web/_deploy/current")"

    HOME="$DEP_PATH" $DEP_BIN rollback -f "$WRAPPER" sim -o deploy_path="$DEP_PATH/web/_deploy" 2>&1 || true
    DEPLOY_EXIT=$?

    AFTER_LINK=$(readlink "$DEP_PATH/web/_deploy/current" 2>/dev/null || echo "MISSING")
    echo "After: current -> $AFTER_LINK"
    BAD_RELEASE=$(cat "$DEP_PATH/web/_deploy/releases/rel_new/BAD_RELEASE" 2>/dev/null || echo "NONE")
    echo "BAD_RELEASE marker: $BAD_RELEASE"

    if [ "$AFTER_LINK" = "releases/rel_base" ] && [ "$BAD_RELEASE" = "BAD_RELEASE" ]; then
        echo "RESULT: PASS — T20: rollback schaltete auf rel_base, BAD_RELEASE gesetzt (Exit=$DEPLOY_EXIT)"
    else
        echo "RESULT: FAIL — T20: current=$AFTER_LINK (erw: releases/rel_base), BAD=$BAD_RELEASE (erw: BAD_RELEASE), Exit=$DEPLOY_EXIT"
    fi
} 2>&1 | tee "$LOG_FILE"