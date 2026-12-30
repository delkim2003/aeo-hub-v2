#!/bin/bash
# =============================================================================
# T22: deploy:failed räumt die Lock-Datei, entfernt das partielle Release und
#      schaltet current auf den Anker zurueck (R3-Fund F7 erweitert).
#      Hinweis (R4-Fund V4): SIM_CRASH_CR wird hier NICHT gesetzt — dieser Test
#      prueft die try/finally-Lock-Raeumung im Nicht-aktiv-Pfad; der cr-Crash
#      selbst wird ueber build_sim.sh's Stub-Pattern abgebildet (F2).
# Beweis: deploy.lock existiert nach deploy:failed nicht mehr.
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
REPO_ROOT="$(cd "$SIM_DIR/../.." && pwd)"
DEP_PATH="/tmp/aeo-dep-sim-t22-$$"
LOG_FILE="$SIM_DIR/logs/T22_deploy_failed_lock_cleanup.log"
DEP_BIN="$REPO_ROOT/tools/vendor/bin/dep"
WRAPPER="$SIM_DIR/deployer/sim_wrapper.php"

mkdir -p "$SIM_DIR/logs"

{
    echo "=== T22: deploy:failed — Lock-Räumung trotz drush-Fehlschlag ==="

    # Fixture: current -> rel_base, release (Symlink) -> releases/rel_new (nicht aktiv)
    rm -rf "$DEP_PATH"
    mkdir -p "$DEP_PATH/bin"
    mkdir -p "$DEP_PATH/web/_deploy/releases/rel_base/vendor"
    mkdir -p "$DEP_PATH/web/_deploy/releases/rel_base/watercrafthub/sites/default"
    mkdir -p "$DEP_PATH/web/_deploy/releases/rel_new/vendor"
    mkdir -p "$DEP_PATH/web/_deploy/releases/rel_new/watercrafthub/sites/default"
    mkdir -p "$DEP_PATH/web/_deploy/.dep"

    # bin/php stub — state:set und andere drush-Befehle
    cat > "$DEP_PATH/bin/php" << 'STUB'
#!/bin/bash
case "$*" in
    *state:get*) echo 0; exit 0 ;;
    *state:set*) echo "[SIM] drush state:set -- success"; exit 0 ;;
    *cr*)        echo "[SIM] drush cr -- FAILED (SIM_CRASH_CR=1)" >&2; exit 1 ;;
    *sql:query*) echo "0"; exit 0 ;;
    *) echo "[SIM-STUB] php $*"; exit 0 ;;
esac
STUB
    chmod +x "$DEP_PATH/bin/php"

    # release-Symlink (wird von deploy:release erzeugt — für release_path)
    ln -sfn releases/rel_new "$DEP_PATH/web/_deploy/release"
    touch "$DEP_PATH/web/_deploy/.dep/deploy.lock"
    echo 'rel_base' > "$DEP_PATH/web/_deploy/PREVIOUS_RELEASE"
    ln -sfn releases/rel_base "$DEP_PATH/web/_deploy/current"

    echo "Lock before: $(test -f "$DEP_PATH/web/_deploy/.dep/deploy.lock" && echo EXISTS || echo ABSENT)"
    echo "release -> $(readlink "$DEP_PATH/web/_deploy/release" 2>/dev/null || echo MISSING)"

    echo 1 > "$DEP_PATH/dep_exit"
    if HOME="$DEP_PATH" $DEP_BIN deploy:failed -f "$WRAPPER" sim \
        -o deploy_path="$DEP_PATH/web/_deploy" 2>&1; then
        echo 0 > "$DEP_PATH/dep_exit"
    fi
    DEPLOY_EXIT=$(cat "$DEP_PATH/dep_exit")

    LOCK_AFTER=0
    [ -f "$DEP_PATH/web/_deploy/.dep/deploy.lock" ] && LOCK_AFTER=1 || true
    echo "Lock after: $([ "$LOCK_AFTER" = "1" ] && echo EXISTS || echo CLEANED)"

    # Soll-Verhalten (R3-Fund F7, per Lauf-Log bewiesen): deploy:failed
    # ENTFERNT das partielle Release (rel_new), schaltet current auf den
    # Anker (rel_base) zurueck UND raeumt den Lock trotz drush-Crash (try/finally).
    REL_NEW_EXISTS=0
    [ -d "$DEP_PATH/web/_deploy/releases/rel_new" ] && REL_NEW_EXISTS=1 || true
    echo "releases/rel_new: $([ "$REL_NEW_EXISTS" = "1" ] && echo EXISTS || echo DELETED_SOLL)"
    CURRENT_TARGET=$(readlink "$DEP_PATH/web/_deploy/current" 2>/dev/null || echo NONE)
    echo "current -> $CURRENT_TARGET (soll releases/rel_base)"

    if [ "$LOCK_AFTER" = "0" ] && [ "$REL_NEW_EXISTS" = "0" ] && [ "$CURRENT_TARGET" = "releases/rel_base" ]; then
        echo "RESULT: PASS — T22: Lock geloescht trotz SIM_CRASH_CR=1, partielles rel_new entfernt, current auf rel_base (Exit=$DEPLOY_EXIT)"
    else
        echo "RESULT: FAIL — T22: LOCK_AFTER=$LOCK_AFTER (erw 0), REL_NEW_EXISTS=$REL_NEW_EXISTS (erw 0), CURRENT=$CURRENT_TARGET (erw releases/rel_base)"
    fi
} 2>&1 | tee "$LOG_FILE"