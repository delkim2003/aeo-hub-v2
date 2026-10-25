#!/bin/bash
# =============================================================================
# T14: Uploads in pub/ (file_public_path) überleben den Deploy
# Regressionstest für Vorfall 25.10. (rsync --delete löschte 389 Uploads aus pub/)
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
SIM_PATH="/tmp/aeo-sim-t14-$$"
LOG_FILE="$SIM_DIR/logs/T14_pub_uploads_survive.log"

mkdir -p "$SIM_DIR/logs"

{
    echo "=== T14: pub/ uploads survive deploy (Regression 25.10.) ==="
    SIM_PATH="$SIM_PATH" bash "$SIM_DIR/build_sim.sh" 2>&1
    SRC_DIR="$SIM_DIR/src"

    # PROD-Only-Upload anlegen (existiert NIE im Repo)
    mkdir -p "$SIM_PATH/watercrafthub/pub/pictures"
    echo "FAKE-JPEG-CONTENT" > "$SIM_PATH/watercrafthub/pub/pictures/upload_only.jpg"
    echo "PRE-CHECK: upload_only.jpg angelegt"

    DEPLOY_EXIT=0; PATH="$SIM_PATH/bin:$PATH" SIM=1 SIM_PATH="$SIM_PATH" BACKUP_MIN_FILES=1 bash "$SRC_DIR/deploy/prod-deploy.sh" 2>&1 || DEPLOY_EXIT=$?
    echo "Deploy exit code: $DEPLOY_EXIT"

    if [ -f "$SIM_PATH/watercrafthub/pub/pictures/upload_only.jpg" ]; then
        echo "RESULT: PASS — pub/pictures/upload_only.jpg hat den Deploy überlebt"
    else
        echo "RESULT: FAIL — Upload aus pub/ wurde gelöscht (REGRESSION 25.10.!)"
    fi
} 2>&1 | tee "$LOG_FILE"
