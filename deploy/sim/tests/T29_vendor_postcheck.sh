#!/bin/bash
# =============================================================================
# T29: vendor:postcheck — Negativ: vendor/ fehlt im Release → Exception.
#                Positiv: vendor/ vorhanden → passiert.
# Beide Pfade pruefen den exit code und die Fehlermeldung.
# HINWEIS: vendor:postcheck ruft KEIN php auf (nur test -d), darum
# kein php-Stub-Beweis noetig.
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
REPO_ROOT="$(cd "$SIM_DIR/../.." && pwd)"
DEP_PATH="/tmp/aeo-dep-sim-t29-$$"
LOG_FILE="$SIM_DIR/logs/T29_vendor_postcheck.log"
DEP_BIN="$REPO_ROOT/tools/vendor/bin/dep"
WRAPPER="$SIM_DIR/deployer/sim_wrapper.php"

mkdir -p "$SIM_DIR/logs"

{
    echo "=== T29: vendor:postcheck — vendor/ fehlt vs. vorhanden ==="

    # ─── NEGATIV: vendor/ im release_path NICHT vorhanden ───────────────────
    echo "=== NEGATIV: Kein vendor/ ==="
    NEG="$DEP_PATH/neg"
    rm -rf "$NEG"
    mkdir -p "$NEG/bin" "$NEG/web/_deploy/releases/rel_base/vendor" \
             "$NEG/web/_deploy/releases/rel_new" "$NEG/web/_deploy/.dep"
    # bewusst KEIN vendor/ unter rel_new — der Postcheck muss scheitern

    ln -sfn releases/rel_new "$NEG/web/_deploy/release"
    ln -sfn releases/rel_base "$NEG/web/_deploy/current"

    echo "--- NEG: vendor:postcheck (vendor/ fehlt) ---"
    set +e
    HOME="$NEG" "$DEP_BIN" vendor:postcheck -f "$WRAPPER" sim \
        -o deploy_path="$NEG/web/_deploy" 2>&1
    NEG_EXIT=$?
    set -e
    echo "NEG_EXIT=$NEG_EXIT"
    echo "$NEG_EXIT" > "$DEP_PATH/t29_neg_exit"

    # ─── POSITIV: vendor/ im release_path vorhanden ─────────────────────────
    echo "=== POSITIV: Mit vendor/ ==="
    POS="$DEP_PATH/pos"
    rm -rf "$POS"
    mkdir -p "$POS/bin" "$POS/web/_deploy/releases/rel_base/vendor" \
             "$POS/web/_deploy/releases/rel_new/vendor" "$POS/web/_deploy/.dep"

    ln -sfn releases/rel_new "$POS/web/_deploy/release"
    ln -sfn releases/rel_base "$POS/web/_deploy/current"

    echo "--- POS: vendor:postcheck (vendor/ vorhanden) ---"
    set +e
    HOME="$POS" "$DEP_BIN" vendor:postcheck -f "$WRAPPER" sim \
        -o deploy_path="$POS/web/_deploy" 2>&1
    POS_EXIT=$?
    set -e
    echo "POS_EXIT=$POS_EXIT"
    echo "$POS_EXIT" > "$DEP_PATH/t29_pos_exit"

} 2>&1 | tee "$LOG_FILE"

# ——— Assertionen NACH dem Pipeline-Lauf ———
NEG_EXIT=$(cat "$DEP_PATH/t29_neg_exit" 2>/dev/null || echo 1)
POS_EXIT=$(cat "$DEP_PATH/t29_pos_exit" 2>/dev/null || echo 1)
NEG_MSG=$(grep -c "VENDOR-POSTCHECK FEHLGESCHLAGEN\|vendor.*existiert nicht" "$LOG_FILE" 2>/dev/null || true)
POS_OK=$(grep -c "vendor:postcheck OK\|vendor/ vorhanden" "$LOG_FILE" 2>/dev/null || true)

{
    echo "NegExit=$NEG_EXIT (soll!=0) PosExit=$POS_EXIT (soll=0) | NegMsg=$NEG_MSG (soll>=1) PosOK=$POS_OK (soll>=1)"
    if [ "$NEG_EXIT" != "0" ] && [ "$POS_EXIT" = "0" ] && [ "$NEG_MSG" -ge 1 ] && [ "$POS_OK" -ge 1 ]; then
        echo "RESULT: PASS — T29: Negativ blockiert (Exit=$NEG_EXIT, Msg=ja), Positiv passiert (Exit=$POS_EXIT, OK=ja)"
    else
        echo "RESULT: FAIL — T29: NegExit=$NEG_EXIT PosExit=$POS_EXIT NegMsg=$NEG_MSG PosOK=$POS_OK"
    fi
} | tee -a "$LOG_FILE"

rm -rf "$DEP_PATH"