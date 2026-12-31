#!/bin/bash
# =============================================================================
# T32: deploy:record_previous — Fallback-Pfade laut deploy.php (NACHlesen!).
#   deploy.php Zeile 484-491:
#     if [ -L $currentLink ]; then readlink -f $currentLink; fi
#     Wenn $link leer → NO_PREVIOUS_RELEASE, sonst basename($link)
#   Pfad 1: Kein current-Symlink → Platzhalter NO_PREVIOUS_RELEASE
#   Pfad 2: current-Symlink existiert → basename des Symlink-Ziels
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
REPO_ROOT="$(cd "$SIM_DIR/../.." && pwd)"
DEP_PATH="/tmp/aeo-dep-sim-t32-$$"
LOG_FILE="$SIM_DIR/logs/T32_record_previous_fallback.log"
DEP_BIN="$REPO_ROOT/tools/vendor/bin/dep"
WRAPPER="$SIM_DIR/deployer/sim_wrapper.php"

mkdir -p "$SIM_DIR/logs"

{
    echo "=== T32: deploy:record_previous — Fallback-Pfade (laut deploy.php Zeilen 484-491) ==="

    # ─── PFAD 1: Kein current-Symlink → NO_PREVIOUS_RELEASE ─────────────────
    echo "=== PFAD 1: Kein current-Symlink ==="
    NOLINK="$DEP_PATH/nolink"
    rm -rf "$NOLINK"
    mkdir -p "$NOLINK/bin" "$NOLINK/web/_deploy/releases/rel_base/vendor" \
             "$NOLINK/web/_deploy/releases/rel_new/vendor" "$NOLINK/web/_deploy/.dep"

    # release-Symlink fuer release_path (wird von deploy:record_previous
    # nicht benoetigt, aber dep erwartet ihn)
    ln -sfn releases/rel_new "$NOLINK/web/_deploy/release"
    # KEIN current-Symlink — deploy:record_previous muss Platzhalter schreiben

    echo "Before: current=$(test -L "$NOLINK/web/_deploy/current" && readlink "$NOLINK/web/_deploy/current" || echo MISSING)"

    set +e
    HOME="$NOLINK" "$DEP_BIN" deploy:record_previous -f "$WRAPPER" sim \
        -o deploy_path="$NOLINK/web/_deploy" 2>&1
    rc=$?
    echo "NL_EXIT=$rc"
    echo "$rc" > "$DEP_PATH/t32_nl_exit"
    set -e
    PREV=$(cat "$NOLINK/web/_deploy/PREVIOUS_RELEASE" 2>/dev/null || echo "MISSING")
    echo "NL_PREV=$PREV"
    echo "$PREV" > "$DEP_PATH/t32_nl_prev"

    # ─── PFAD 2: current-Symlink existiert → basename des Ziels ─────────────
    echo "=== PFAD 2: current-Symlink existiert (zeigt auf rel_base) ==="
    LINKOK="$DEP_PATH/linkok"
    rm -rf "$LINKOK"
    mkdir -p "$LINKOK/bin" "$LINKOK/web/_deploy/releases/rel_base/vendor" \
             "$LINKOK/web/_deploy/releases/rel_new/vendor" "$LINKOK/web/_deploy/.dep"

    ln -sfn releases/rel_new "$LINKOK/web/_deploy/release"
    ln -sfn releases/rel_base "$LINKOK/web/_deploy/current"

    echo "Before: current=$(readlink "$LINKOK/web/_deploy/current")"

    set +e
    HOME="$LINKOK" "$DEP_BIN" deploy:record_previous -f "$WRAPPER" sim \
        -o deploy_path="$LINKOK/web/_deploy" 2>&1
    rc=$?
    echo "LK_EXIT=$rc"
    echo "$rc" > "$DEP_PATH/t32_lk_exit"
    set -e
    PREV2=$(cat "$LINKOK/web/_deploy/PREVIOUS_RELEASE" 2>/dev/null || echo "MISSING")
    echo "LK_PREV=$PREV2"
    echo "$PREV2" > "$DEP_PATH/t32_lk_prev"

} 2>&1 | tee "$LOG_FILE"

# ——— Assertionen NACH dem Pipeline-Lauf (scope-safe) ———
NL_EXIT=$(cat "$DEP_PATH/t32_nl_exit" 2>/dev/null || echo 1)
LK_EXIT=$(cat "$DEP_PATH/t32_lk_exit" 2>/dev/null || echo 1)
NL_PREV=$(cat "$DEP_PATH/t32_nl_prev" 2>/dev/null || echo "MISSING")
LK_PREV=$(cat "$DEP_PATH/t32_lk_prev" 2>/dev/null || echo "MISSING")

{
    echo "NL: Exit=$NL_EXIT PREV='$NL_PREV' (erw=NO_PREVIOUS_RELEASE)"
    echo "LK: Exit=$LK_EXIT PREV='$LK_PREV' (erw=rel_base)"
    if [ "$NL_EXIT" = "0" ] && [ "$NL_PREV" = "NO_PREVIOUS_RELEASE" ] && \
       [ "$LK_EXIT" = "0" ] && [ "$LK_PREV" = "rel_base" ]; then
        echo "RESULT: PASS — T32: kein current→NO_PREVIOUS_RELEASE, current→rel_base→basename rel_base"
    else
        echo "RESULT: FAIL — T32: NL_EXIT=$NL_EXIT NL_PREV=$NL_PREV (soll NO_PREVIOUS_RELEASE) LK_EXIT=$LK_EXIT LK_PREV=$LK_PREV (soll rel_base)"
    fi
} | tee -a "$LOG_FILE"

rm -rf "$DEP_PATH"