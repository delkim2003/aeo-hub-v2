#!/bin/bash
# =============================================================================
# T31: Audit-Log — revisions.log nach deploy:failed.
# Der active-Pfad (current == release) wird genutzt, da dort audit_line
# das PREVIOUS_RELEASE direkt liest ('rolled_back' bei vorhandenem Anker,
# 'failed' ohne Anker) — kein sys_get_temp_dir()-Pfad noetig.
# Die Log-Datei muss existieren und den korrekten Status-Eintrag enthalten.
# ALLE assertion-pfade basieren auf $DEP_PATH (scope-safe nach {..}|tee).
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
REPO_ROOT="$(cd "$SIM_DIR/../.." && pwd)"
DEP_PATH="/tmp/aeo-dep-sim-t31-$$"
LOG_FILE="$SIM_DIR/logs/T31_audit_log.log"
DEP_BIN="$REPO_ROOT/tools/vendor/bin/dep"
WRAPPER="$SIM_DIR/deployer/sim_wrapper.php"

mkdir -p "$SIM_DIR/logs"

{
    echo "=== T31: Audit-Log — revisions.log nach deploy:failed ==="

    # ─── SCENARIO 1: rolled_back (current==release, PREVIOUS_RELEASE gesetzt) ─
    echo "=== SCENARIO 1: rolled_back (mit PREVIOUS_RELEASE) ==="
    mkdir -p "$DEP_PATH/rb/bin" "$DEP_PATH/rb/web/_deploy/releases/rel_base/vendor" \
             "$DEP_PATH/rb/web/_deploy/releases/rel_new/vendor" "$DEP_PATH/rb/web/_deploy/.dep"

    cat > "$DEP_PATH/rb/bin/php" << 'STUB'
#!/bin/bash
# Stub fuer Auto-Rollback-Befehle (BAD_RELEASE, symlink switch, cr, state:set)
echo USED > "$HOME/php_stub_used"
case "$*" in
    *state:get*) echo 0; exit 0 ;;
    *state:set*|*cr*|*cache:rebuild*) echo "[SIM] success"; exit 0 ;;
    *) echo "[SIM-STUB] php $*"; exit 0 ;;
esac
STUB
    chmod +x "$DEP_PATH/rb/bin/php"

    # Active path: current == release == rel_new
    ln -sfn releases/rel_new "$DEP_PATH/rb/web/_deploy/current"
    ln -sfn releases/rel_new "$DEP_PATH/rb/web/_deploy/release"
    echo 'rel_base' > "$DEP_PATH/rb/web/_deploy/PREVIOUS_RELEASE"
    touch "$DEP_PATH/rb/web/_deploy/.dep/deploy.lock"
    echo "SIM init | rel_base (current)" > "$DEP_PATH/rb/web/_deploy/revisions.log"

    echo "--- RB: deploy:failed (rolled_back erwartet) ---"
    set +e
    HOME="$DEP_PATH/rb" "$DEP_BIN" deploy:failed -f "$WRAPPER" sim \
        -o deploy_path="$DEP_PATH/rb/web/_deploy" 2>&1
    rc=$?
    echo "RB_EXIT=$rc"
    echo "$rc" > "$DEP_PATH/t31_rb_exit"
    set -e

    # ─── SCENARIO 2: failed (current==release, KEIN PREVIOUS_RELEASE) ─────────
    echo "=== SCENARIO 2: failed (ohne PREVIOUS_RELEASE) ==="
    mkdir -p "$DEP_PATH/fl/bin" "$DEP_PATH/fl/web/_deploy/releases/rel_base/vendor" \
             "$DEP_PATH/fl/web/_deploy/releases/rel_new/vendor" "$DEP_PATH/fl/web/_deploy/.dep"

    cat > "$DEP_PATH/fl/bin/php" << 'STUB'
#!/bin/bash
echo USED > "$HOME/php_stub_used"
case "$*" in
    *state:get*) echo 0; exit 0 ;;
    *state:set*|*cr*|*cache:rebuild*) echo "[SIM] success"; exit 0 ;;
    *) echo "[SIM-STUB] php $*"; exit 0 ;;
esac
STUB
    chmod +x "$DEP_PATH/fl/bin/php"

    # Active path: current == release == rel_new, aber KEIN PREVIOUS_RELEASE
    ln -sfn releases/rel_new "$DEP_PATH/fl/web/_deploy/current"
    ln -sfn releases/rel_new "$DEP_PATH/fl/web/_deploy/release"
    # KEIN PREVIOUS_RELEASE
    touch "$DEP_PATH/fl/web/_deploy/.dep/deploy.lock"
    echo "SIM init | rel_base (current)" > "$DEP_PATH/fl/web/_deploy/revisions.log"

    echo "--- FL: deploy:failed (failed erwartet) ---"
    set +e
    HOME="$DEP_PATH/fl" "$DEP_BIN" deploy:failed -f "$WRAPPER" sim \
        -o deploy_path="$DEP_PATH/fl/web/_deploy" 2>&1
    rc=$?
    echo "FL_EXIT=$rc"
    echo "$rc" > "$DEP_PATH/t31_fl_exit"
    set -e

    echo "--- RB revisions.log ---"
    cat "$DEP_PATH/rb/web/_deploy/revisions.log" 2>/dev/null || echo "(missing)"
    echo "--- FL revisions.log ---"
    cat "$DEP_PATH/fl/web/_deploy/revisions.log" 2>/dev/null || echo "(missing)"

} 2>&1 | tee "$LOG_FILE"

# ——— Assertionen NACH dem Pipeline-Lauf (scope-safe: $DEP_PATH global) ———
RB_ROLLED=$(grep -c "rolled_back" "$DEP_PATH/rb/web/_deploy/revisions.log" 2>/dev/null || true)
FL_FAILED=$(grep -c "failed" "$DEP_PATH/fl/web/_deploy/revisions.log" 2>/dev/null || true)
FL_ROLLED=$(grep -c "rolled_back" "$DEP_PATH/fl/web/_deploy/revisions.log" 2>/dev/null || true)
RB_LOG_OK=$(test -f "$DEP_PATH/rb/web/_deploy/revisions.log" && echo 1 || echo 0)
FL_LOG_OK=$(test -f "$DEP_PATH/fl/web/_deploy/revisions.log" && echo 1 || echo 0)
RB_EXIT=$(cat "$DEP_PATH/t31_rb_exit" 2>/dev/null || echo 1)
FL_EXIT=$(cat "$DEP_PATH/t31_fl_exit" 2>/dev/null || echo 1)

{
    echo "RB_rolled=$RB_ROLLED (soll>=1) RB_log=$RB_LOG_OK RB_exit=$RB_EXIT | FL_failed=$FL_FAILED (soll>=1) FL_rolled=$FL_ROLLED (soll=0) FL_log=$FL_LOG_OK FL_exit=$FL_EXIT"
    if [ "$RB_ROLLED" -ge 1 ] && [ "$RB_LOG_OK" = "1" ] && \
       [ "$FL_FAILED" -ge 1 ] && [ "$FL_ROLLED" = "0" ] && [ "$FL_LOG_OK" = "1" ]; then
        echo "RESULT: PASS — T31: rolled_back-Pfad schreibt 'rolled_back', failed-Pfad schreibt 'failed', revisions.log existiert"
    else
        echo "RESULT: FAIL — T31: RB_rolled=$RB_ROLLED RB_log=$RB_LOG_OK FL_failed=$FL_FAILED FL_rolled=$FL_ROLLED FL_log=$FL_LOG_OK"
    fi
} | tee -a "$LOG_FILE"

rm -rf "$DEP_PATH"