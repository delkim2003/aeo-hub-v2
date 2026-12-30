#!/bin/bash
# =============================================================================
# T26: state:set-Crash (SIM_CRASH_STATE=1) — R3-Fund F9.
# Wartungsmodus-Schaltung (maintenance:on/off) ist fuer Rollback und
# deploy:failed zentral; der Stub-Modus SIM_CRASH_STATE existierte, wurde aber
# von keinem Test genutzt. Soll-Verhalten: schlaegt state:set waehrend
# maintenance:on fehl, muss deploy:failed den Wartungsmodus TROTZDEM
# ausschalten (tolerantes state:set 0 || true) UND den Lock raeumen.
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
REPO_ROOT="$(cd "$SIM_DIR/../.." && pwd)"
DEP_PATH="/tmp/aeo-dep-sim-t26-$$"
LOG_FILE="$SIM_DIR/logs/T26_state_crash.log"
DEP_BIN="$REPO_ROOT/tools/vendor/bin/dep"
WRAPPER="$SIM_DIR/deployer/sim_wrapper.php"

mkdir -p "$SIM_DIR/logs"

{
    echo "=== T26: state:set-Crash in maintenance:on -> deploy:failed raeumt auf ==="

    rm -rf "$DEP_PATH"
    mkdir -p "$DEP_PATH/bin" "$DEP_PATH/web/_deploy/.dep" \
             "$DEP_PATH/web/_deploy/releases/rel_base/vendor" \
             "$DEP_PATH/web/_deploy/releases/rel_new/vendor" \
             "$DEP_PATH/web/_deploy/shared/watercrafthub/sites/default"

    # drush-Stub mit SIM_CRASH_STATE: state:set schlaegt fehl, alles andere ok.
    # Protokolliert jeden state:set-Aufruf in einer Spur-Datei (Beweis, dass
    # deploy:failed den Wartungsmodus-Ausschaltversuch tatsaechlich startete).
    cat > "$DEP_PATH/bin/php" << STUB
#!/bin/bash
echo "\$*" >> "$DEP_PATH/state_calls"
case "\$*" in
    *state:set*)
        if [ "\${SIM_CRASH_STATE:-0}" = "1" ] && echo "\$*" | grep -qv "maintenance_mode 0"; then
            echo "[SIM] state:set -- FAILED (SIM_CRASH_STATE=1)" >&2
            exit 1
        fi
        echo "[SIM] state:set -- success"
        exit 0 ;;
    *state:get*) echo 0; exit 0 ;;
    *updatedb:status*) echo "[success] No database updates required." >&2; exit 0 ;;
    *sqlq*) echo "0"; exit 0 ;;
    *) echo "[SIM-STUB] ok" >&2; exit 0 ;;
esac
STUB
    chmod +x "$DEP_PATH/bin/php"

    echo '<?php // index' > "$DEP_PATH/web/_deploy/releases/rel_new/index.php"
    ln -sfn releases/rel_base "$DEP_PATH/web/_deploy/current"
    ln -sfn releases/rel_new "$DEP_PATH/web/_deploy/release"
    echo 'rel_base' > "$DEP_PATH/web/_deploy/PREVIOUS_RELEASE"
    touch "$DEP_PATH/web/_deploy/.dep/deploy.lock"

    # 1) maintenance:on mit Crash -> Task muss fehlschlagen
    echo 0 > "$DEP_PATH/run_exit"
    if ! HOME="$DEP_PATH" SIM_CRASH_STATE=1 $DEP_BIN maintenance:on -f "$WRAPPER" sim \
        -o deploy_path="$DEP_PATH/web/_deploy" 2>&1; then
        echo 1 > "$DEP_PATH/run_exit"
    fi
    echo "maintenance:on Exit=$(cat "$DEP_PATH/run_exit") (soll 1)"

    # 2) deploy:failed muss trotzdem aufräumen (Lock + Wartungsmodus aus)
    HOME="$DEP_PATH" SIM_CRASH_STATE=1 $DEP_BIN deploy:failed -f "$WRAPPER" sim \
        -o deploy_path="$DEP_PATH/web/_deploy" 2>&1 || true

    echo "--- state:set-Aufrufe ---"
    cat "$DEP_PATH/state_calls" 2>/dev/null || echo "(keine)"
} 2>&1 | tee "$LOG_FILE"

# --- Assertionen NACH dem Lauf (keine tee-Race) ---
RUN_EXIT=$(cat "$DEP_PATH/run_exit" 2>/dev/null || echo 1)
LOCK_AFTER=1
if [ ! -f "$DEP_PATH/web/_deploy/.dep/deploy.lock" ]; then LOCK_AFTER=0; fi
# deploy:failed muss den Ausschaltversuch gestartet haben (maintenance_mode 0)
MAINT_OFF_TRY=0
if grep -q "maintenance_mode 0" "$DEP_PATH/state_calls" 2>/dev/null; then MAINT_OFF_TRY=1; fi
{
    echo "Lock=$LOCK_AFTER (soll 0) | maintenance-off versucht=$MAINT_OFF_TRY (soll 1) | RUN_EXIT=$RUN_EXIT (soll != 0)"
    if [ "$RUN_EXIT" != "0" ] && [ "$LOCK_AFTER" = "0" ] && [ "$MAINT_OFF_TRY" = "1" ]; then
        echo "RESULT: PASS — T26: state:set-Crash bricht maintenance:on ab, deploy:failed raeumt Lock + setzt Wartungsmodus tolerant aus"
    else
        echo "RESULT: FAIL — T26: RUN_EXIT=$RUN_EXIT LOCK_AFTER=$LOCK_AFTER MAINT_OFF_TRY=$MAINT_OFF_TRY"
    fi
} | tee -a "$LOG_FILE"

rm -rf "$DEP_PATH"
