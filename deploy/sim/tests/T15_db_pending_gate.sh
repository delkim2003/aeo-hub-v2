#!/bin/bash
# =============================================================================
# T15: G2 DB-Pendenz-Gate — blockiert bei offenen DB-Updates vor dem Transfer
# Negativpfad: SIM_UPDB_PENDING=1 → Abbruch mit Exit 13, Ziel unverändert
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
SIM_PATH="/tmp/aeo-sim-t15-$$"
LOG_FILE="$SIM_DIR/logs/T15_db_pending_gate.log"

mkdir -p "$SIM_DIR/logs"

{
    echo "=== T15: G2 DB-Pendenz-Gate (SIM_UPDB_PENDING=1) ==="
    SIM_PATH="$SIM_PATH" bash "$SIM_DIR/build_sim.sh" 2>&1
    SRC_DIR="$SIM_DIR/src"

    # Capture MD5 fingerprint of target before deploy
    TAR_HASH_BEFORE=$(cd "$SIM_PATH" && find . -type f -exec md5sum {} \; | sort | md5sum)
    echo "Target hash before: ${TAR_HASH_BEFORE:0:16}..."

    DEPLOY_EXIT=0
    PATH="$SIM_PATH/bin:$PATH" \
        SIM=1 SIM_PATH="$SIM_PATH" SIM_UPDB_PENDING=1 BACKUP_MIN_FILES=1 \
        bash "$SRC_DIR/deploy/prod-deploy.sh" 2>&1 || DEPLOY_EXIT=$?
    echo "Deploy exit code: $DEPLOY_EXIT"

    TAR_HASH_AFTER=$(cd "$SIM_PATH" && find . -type f -exec md5sum {} \; | sort | md5sum)

    if echo "$LOG_FILE" > /dev/null && grep -qi "G2 DB-PENDENZ-GATE.*Offene DB-Updates" "$LOG_FILE" 2>/dev/null; then
        GATE_MSG=1
    else
        GATE_MSG=0
    fi

    if [ "$TAR_HASH_BEFORE" = "$TAR_HASH_AFTER" ]; then
        UNCHANGED=1
    else
        UNCHANGED=0
    fi

    if [ "$GATE_MSG" = "1" ] && [ "$UNCHANGED" = "1" ] && [ "$DEPLOY_EXIT" != "0" ]; then
        echo "RESULT: PASS — G2 DB-Pendenz-Gate blockierte (SIM_UPDB_PENDING=1), Exit=$DEPLOY_EXIT, Ziel unverändert"
    elif [ "$GATE_MSG" = "1" ] && [ "$UNCHANGED" = "0" ]; then
        echo "RESULT: FAIL — G2 Gate-Meldung erschien, aber Ziel wurde verändert"
    elif [ "$DEPLOY_EXIT" = "0" ]; then
        echo "RESULT: FAIL — G2 Gate hat NICHT geblockt (Exit=0, SIM_UPDB_PENDING=1)"
    else
        echo "RESULT: FAIL — G2 Gate-Meldung nicht gefunden (Exit=$DEPLOY_EXIT)"
    fi
} 2>&1 | tee "$LOG_FILE"