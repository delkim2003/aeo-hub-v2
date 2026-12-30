#!/bin/bash
# =============================================================================
# T28: dump:pre — Negativ: 0-Byte-Dump-Datei wirft Exception.
#                Positiv: Dump mit Inhalt laeuft durch.
# Beide Pfade: run() fuer sql:dump ueber php-Stub, stat auf die
# erzeugte Datei prueft die Groesse. Negativ erzwingt 0-Byte-Dump.
# Assertions lesen Dateien aus $DEP_PATH (scope-sicher nach Pipeline).
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
REPO_ROOT="$(cd "$SIM_DIR/../.." && pwd)"
DEP_PATH="/tmp/aeo-dep-sim-t28-$$"
LOG_FILE="$SIM_DIR/logs/T28_dump_pre_zero_byte.log"
DEP_BIN="$REPO_ROOT/tools/vendor/bin/dep"
WRAPPER="$SIM_DIR/deployer/sim_wrapper.php"

mkdir -p "$SIM_DIR/logs"

{
    echo "=== T28: dump:pre — 0-Byte-Dump vs. Dump mit Inhalt ==="

    # ─── SCENARIO NEGATIV: SIM_DUMP_ZERO=1 ──────────────────────────────────
    echo "=== NEGATIV: Zero-Byte-Dump ==="
    NEG="$DEP_PATH/neg"
    rm -rf "$NEG"
    mkdir -p "$NEG/bin" "$NEG/web/_deploy/releases/rel_base/vendor" \
             "$NEG/web/_deploy/releases/rel_new/vendor" "$NEG/web/_deploy/.dep"

    cat > "$NEG/bin/php" << 'STUB'
#!/bin/bash
echo USED > "$HOME/dump_stub_used"
case "$*" in
    *sql:dump*)
        for arg in "$@"; do
            case "$arg" in --result-file=*)
                RF="${arg#--result-file=}"
                RF="${RF/#\~/$HOME}"
                mkdir -p "$(dirname "$RF")"
                if [ "${SIM_DUMP_ZERO:-0}" = "1" ]; then
                    : > "$RF"
                else
                    printf -- '-- SIM dump stub\n-- Dump completed\n' > "$RF"
                fi
                ;;
            esac
        done
        echo "[SIM] drush sql:dump -- success"
        exit 0 ;;
    *) echo "[SIM-STUB] php $*"; exit 0 ;;
esac
STUB
    chmod +x "$NEG/bin/php"
    ln -sfn releases/rel_base "$NEG/web/_deploy/current"
    ln -sfn releases/rel_new "$NEG/web/_deploy/release"

    echo "--- NEG: dump:pre mit SIM_DUMP_ZERO=1 ---"
    set +e
    HOME="$NEG" SIM_DUMP_ZERO=1 "$DEP_BIN" dump:pre -f "$WRAPPER" sim \
        -o deploy_path="$NEG/web/_deploy" 2>&1
    NEG_EXIT=$?
    set -e
    echo "NEG_EXIT=$NEG_EXIT"
    echo "NEG_STUB=$(test -f "$NEG/dump_stub_used" && echo 1 || echo 0)"
    echo "$NEG_EXIT" > "$DEP_PATH/t28_neg_exit"
    echo "$(test -f "$NEG/dump_stub_used" && echo 1 || echo 0)" > "$DEP_PATH/t28_neg_stub"
    NEG_DUMP=$(ls "$NEG"/backup_web_pre_*.sql 2>/dev/null | head -1)
    if [ -n "$NEG_DUMP" ]; then
        echo "NEG_DUMP_SIZE=$(stat -c %s "$NEG_DUMP" 2>/dev/null || echo 0)"
        echo "0" > "$DEP_PATH/t28_neg_dumpsize"
        stat -c %s "$NEG_DUMP" > "$DEP_PATH/t28_neg_dumpsize"
    else
        echo "NEG_DUMP_SIZE=NOFILE"
        echo "NOFILE" > "$DEP_PATH/t28_neg_dumpsize"
    fi

    # ─── SCENARIO POSITIV: SIM_DUMP_ZERO=0 ──────────────────────────────────
    echo "=== POSITIV: Dump mit Inhalt ==="
    POS="$DEP_PATH/pos"
    rm -rf "$POS"
    mkdir -p "$POS/bin" "$POS/web/_deploy/releases/rel_base/vendor" \
             "$POS/web/_deploy/releases/rel_new/vendor" "$POS/web/_deploy/.dep"

    cat > "$POS/bin/php" << 'STUB'
#!/bin/bash
echo USED > "$HOME/dump_stub_used"
case "$*" in
    *sql:dump*)
        for arg in "$@"; do
            case "$arg" in --result-file=*)
                RF="${arg#--result-file=}"
                RF="${RF/#\~/$HOME}"
                mkdir -p "$(dirname "$RF")"
                if [ "${SIM_DUMP_ZERO:-0}" = "1" ]; then
                    : > "$RF"
                else
                    printf -- '-- SIM dump stub\n-- Dump completed\n' > "$RF"
                fi
                ;;
            esac
        done
        echo "[SIM] drush sql:dump -- success"
        exit 0 ;;
    *) echo "[SIM-STUB] php $*"; exit 0 ;;
esac
STUB
    chmod +x "$POS/bin/php"
    ln -sfn releases/rel_base "$POS/web/_deploy/current"
    ln -sfn releases/rel_new "$POS/web/_deploy/release"

    echo "--- POS: dump:pre mit SIM_DUMP_ZERO=0 ---"
    set +e
    HOME="$POS" SIM_DUMP_ZERO=0 "$DEP_BIN" dump:pre -f "$WRAPPER" sim \
        -o deploy_path="$POS/web/_deploy" 2>&1
    POS_EXIT=$?
    set -e
    echo "POS_EXIT=$POS_EXIT"
    echo "POS_STUB=$(test -f "$POS/dump_stub_used" && echo 1 || echo 0)"
    echo "$POS_EXIT" > "$DEP_PATH/t28_pos_exit"
    echo "$(test -f "$POS/dump_stub_used" && echo 1 || echo 0)" > "$DEP_PATH/t28_pos_stub"
    POS_DUMP=$(ls "$POS"/backup_web_pre_*.sql 2>/dev/null | head -1)
    if [ -n "$POS_DUMP" ]; then
        POS_SIZE=$(stat -c %s "$POS_DUMP" 2>/dev/null || echo 0)
        echo "POS_DUMP_SIZE=$POS_SIZE"
        echo "$POS_SIZE" > "$DEP_PATH/t28_pos_dumpsize"
    else
        echo "POS_DUMP_SIZE=NOFILE"
        echo "NOFILE" > "$DEP_PATH/t28_pos_dumpsize"
    fi

} 2>&1 | tee "$LOG_FILE"

# ——— Assertionen NACH dem Pipeline-Lauf (scope-safe ueber $DEP_PATH) ———
NEG_EXIT=$(cat "$DEP_PATH/t28_neg_exit" 2>/dev/null || echo 1)
POS_EXIT=$(cat "$DEP_PATH/t28_pos_exit" 2>/dev/null || echo 1)
NEG_STUB=$(cat "$DEP_PATH/t28_neg_stub" 2>/dev/null || echo 0)
POS_STUB=$(cat "$DEP_PATH/t28_pos_stub" 2>/dev/null || echo 0)
NEG_DUMP_SIZE=$(cat "$DEP_PATH/t28_neg_dumpsize" 2>/dev/null || echo "NOFILE")
POS_DUMP_SIZE=$(cat "$DEP_PATH/t28_pos_dumpsize" 2>/dev/null || echo "NOFILE")
NEG_GATE=$(grep -c "Dump-Gate.*leer oder fehlt\|Dump-Gate.*0 Bytes\|Dump-Gate.*Abbruch" "$LOG_FILE" 2>/dev/null || true)
POS_OK=$(grep -c "Dump-Gate OK" "$LOG_FILE" 2>/dev/null || true)

{
    echo "NegExit=$NEG_EXIT (soll!=0) PosExit=$POS_EXIT (soll=0) | NegGate=$NEG_GATE (soll>=1) PosOK=$POS_OK (soll>=1) | NegDumpSz=$NEG_DUMP_SIZE PosDumpSz=$POS_DUMP_SIZE | NegStub=$NEG_STUB PosStub=$POS_STUB"
    if [ "$NEG_EXIT" != "0" ] && [ "$POS_EXIT" = "0" ] && [ "$NEG_GATE" -ge 1 ] && [ "$POS_OK" -ge 1 ] && [ "$NEG_STUB" = "1" ] && [ "$POS_STUB" = "1" ] && [ "$NEG_DUMP_SIZE" = "0" ] && [ "$POS_DUMP_SIZE" -gt 0 ] 2>/dev/null; then
        echo "RESULT: PASS — T28: Negativ 0-Byte blockiert (Exit=$NEG_EXIT), Positiv laeuft durch (Exit=$POS_EXIT, Dump=${POS_DUMP_SIZE}B), Stubs verwendet"
    else
        echo "RESULT: FAIL — T28: NegExit=$NEG_EXIT PosExit=$POS_EXIT NegGate=$NEG_GATE PosOK=$POS_OK NegDumpSz=$NEG_DUMP_SIZE PosDumpSz=$POS_DUMP_SIZE NegStub=$NEG_STUB PosStub=$POS_STUB"
    fi
} | tee -a "$LOG_FILE"

rm -rf "$DEP_PATH"