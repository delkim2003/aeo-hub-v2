#!/bin/bash
# T2: settings.php/services.yml not in repo → both survive
set -euo pipefail
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
SIM_PATH="/tmp/aeo-sim-t2-$$"
LOG_FILE="$SIM_DIR/logs/T2_settings_services_survive.log"
mkdir -p "$SIM_DIR/logs"
{
    echo "=== T2: settings.php + services.yml survive ==="
    SIM_PATH="$SIM_PATH" bash "$SIM_DIR/build_sim.sh" 2>&1
    SRC_DIR="$SIM_DIR/src"
    echo "Running deploy..."
    PATH="$SIM_PATH/bin:$PATH" SIM=1 SIM_PATH="$SIM_PATH" BACKUP_MIN_FILES=1 bash "$SRC_DIR/deploy/prod-deploy.sh" 2>&1 || true
    FAILS=0
    for f in settings.php services.yml; do
        fp="$SIM_PATH/watercrafthub/sites/default/$f"
        if [ -f "$fp" ]; then
            echo "  OK: $fp exists"
        else
            echo "  FAIL: $fp MISSING"
            FAILS=$((FAILS+1))
        fi
    done
    if [ "$FAILS" -eq 0 ]; then
        echo "RESULT: PASS — settings.php AND services.yml both survived deploy"
    else
        echo "RESULT: FAIL — $FAILS critical file(s) missing after deploy"
    fi
} 2>&1 | tee "$LOG_FILE"
