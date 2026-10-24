#!/bin/bash
# =============================================================================
# T1: Deploy mit .env am Ziel, .env nicht im Repo → .env überlebt
# Regressionstest für Vorfall 24.10. (rsync --delete löschte .env)
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
REPO_ROOT="$(cd "$SIM_DIR/../.." && pwd)"
SIM_PATH="/tmp/aeo-sim-t1-$$"
LOG_FILE="$SIM_DIR/logs/T1_env_survives.log"

mkdir -p "$SIM_DIR/logs"

{
    echo "=== T1: .env survives deploy (Regression 24.10.) ==="
    echo "SIM_PATH=$SIM_PATH"

    # Build fresh sim
    SIM_PATH="$SIM_PATH" bash "$SIM_DIR/build_sim.sh" 2>&1
    SRC_DIR="$SIM_DIR/src"

    # Verify .env exists before deploy
    if [ -f "$SIM_PATH/watercrafthub/sites/default/.env" ]; then
        echo "PRE-CHECK: .env exists at target ✓"
    else
        echo "PRE-CHECK FAIL: .env missing at target!"
        echo "RESULT: FAIL — .env missing before deploy (build_sim.sh error)"
        exit 1
    fi

    # Run deploy in SIM mode
    echo "Running: SIM=1 SIM_PATH=$SIM_PATH bash $SRC_DIR/deploy/prod-deploy.sh"
    DEPLOY_EXIT=0; PATH="$SIM_PATH/bin:$PATH" SIM=1 SIM_PATH="$SIM_PATH" BACKUP_MIN_FILES=1 bash "$SRC_DIR/deploy/prod-deploy.sh" 2>&1 || DEPLOY_EXIT=$?
    echo "Deploy exit code: $DEPLOY_EXIT"

    # Check .env survived
    if [ -f "$SIM_PATH/watercrafthub/sites/default/.env" ]; then
        ENV_CONTENT=$(cat "$SIM_PATH/watercrafthub/sites/default/.env")
        echo "POST-CHECK: .env EXISTS: $ENV_CONTENT"
        echo "RESULT: PASS — .env survived deploy at $SIM_PATH/watercrafthub/sites/default/.env"
    else
        echo "POST-CHECK FAIL: .env is MISSING after deploy!"
        echo "RESULT: FAIL — .env was deleted by deploy (REGRESSION!)"
    fi
} 2>&1 | tee "$LOG_FILE"