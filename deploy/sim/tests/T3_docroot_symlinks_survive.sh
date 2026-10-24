#!/bin/bash
# T3: Docroot + Symlinks present → none deleted (Regression 23.10.)
set -euo pipefail
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
SIM_PATH="/tmp/aeo-sim-t3-$$"
LOG_FILE="$SIM_DIR/logs/T3_docroot_symlinks_survive.log"
mkdir -p "$SIM_DIR/logs"
{
    echo "=== T3: Docroot + Symlinks survive (Regression 23.10.) ==="
    SIM_PATH="$SIM_PATH" bash "$SIM_DIR/build_sim.sh" 2>&1
    SRC_DIR="$SIM_DIR/src"
    PATH="$SIM_PATH/bin:$PATH" SIM=1 SIM_PATH="$SIM_PATH" BACKUP_MIN_FILES=1 bash "$SRC_DIR/deploy/prod-deploy.sh" 2>&1 || true
    FAILS=0
    # Docroot directory
    if [ -d "$SIM_PATH/watercrafthub" ]; then
        echo "  OK: watercrafthub/ exists (directory)"
    else
        echo "  FAIL: watercrafthub/ MISSING"
        FAILS=$((FAILS+1))
    fi
    # Symlinks
    for link in web www "www94.site181098.web02.robhost.net"; do
        if [ -L "$SIM_PATH/$link" ]; then
            tgt=$(readlink "$SIM_PATH/$link")
            echo "  OK: $link -> $tgt (symlink intact)"
        elif [ -e "$SIM_PATH/$link" ]; then
            echo "  FAIL: $link exists but is NOT a symlink (replaced!)"
            FAILS=$((FAILS+1))
        else
            echo "  FAIL: $link MISSING"
            FAILS=$((FAILS+1))
        fi
    done
    if [ "$FAILS" -eq 0 ]; then
        echo "RESULT: PASS — Docroot watercrafthub/ + all 3 symlinks survive deploy"
    else
        echo "RESULT: FAIL — $FAILS structural element(s) missing or damaged"
    fi
} 2>&1 | tee "$LOG_FILE"
