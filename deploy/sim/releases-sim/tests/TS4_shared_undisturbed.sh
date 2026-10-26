#!/bin/bash
# =============================================================================
# TS4: Shared-Undisturbed
# Nach einem Deploy-Wechsel existiert pub/, settings.php, services.yml, .env
# in shared/ unverändert (mtime/hash stabil). Upload-Datei in shared/pub
# überlebt den Wechsel.
# Positiv: Alle shared-Dateien nach Switch identisch zur Baseline.
# Negativ: Veränderte shared-Dateien werden erkannt.
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
SIM_PATH="/tmp/aeo-ts4-$$"
LOG_FILE="$SIM_DIR/logs/TS4_shared_undisturbed.log"

mkdir -p "$SIM_DIR/logs"

{
    echo "=== TS4: Shared-Undisturbed ==="
    echo "SIM_PATH=$SIM_PATH"

    SIM_PATH="$SIM_PATH" bash "$SIM_DIR/build_sim.sh" 2>&1
    DEPLOY="$SIM_PATH/_deploy"
    SHARED="$DEPLOY/shared"
    FAILS=0

    # ── Baseline vor Switch sichern ──
    echo ""
    echo "--- Baseline: Snapshot shared/ before switch ---"

    declare -A BASELINE_MTIME
    declare -A BASELINE_MD5

    SHARED_FILES=(
        "watercrafthub/pub/upload_file.txt"
        "watercrafthub/pub/hero.jpg"
        "watercrafthub/sites/default/settings.php"
        "watercrafthub/sites/default/services.yml"
        "watercrafthub/sites/default/.env"
    )

    for f in "${SHARED_FILES[@]}"; do
        FULL="$SHARED/$f"
        if [ -f "$FULL" ]; then
            BASELINE_MTIME[$f]=$(stat -c '%Y' "$FULL")
            BASELINE_MD5[$f]=$(md5sum "$FULL" | cut -d' ' -f1)
            echo "  BASELINE $f: mtime=${BASELINE_MTIME[$f]} md5=${BASELINE_MD5[$f]}"
        else
            echo "  FAIL: baseline file missing: $f"
            FAILS=$((FAILS + 1))
        fi
    done

    # ── Positiv-Pfad: Switch → shared unverändert ──
    echo ""
    echo "--- Positiv: After deploy switch, shared unchanged ---"

    # Switch auf neues Release
    cd "$DEPLOY"
    ln -s releases/20261026_1000 current.new && mv -T current.new current
    echo "  Switched to: $(readlink current)"

    # Vergleiche alle shared-Dateien mit Baseline
    for f in "${SHARED_FILES[@]}"; do
        FULL="$SHARED/$f"
        CURRENT_MTIME=$(stat -c '%Y' "$FULL")
        CURRENT_MD5=$(md5sum "$FULL" | cut -d' ' -f1)

        if [ "${BASELINE_MTIME[$f]}" = "$CURRENT_MTIME" ]; then
            echo "  OK: $f mtime unchanged (${BASELINE_MTIME[$f]})"
        else
            echo "  FAIL: $f mtime CHANGED: was ${BASELINE_MTIME[$f]}, now $CURRENT_MTIME"
            FAILS=$((FAILS + 1))
        fi

        if [ "${BASELINE_MD5[$f]}" = "$CURRENT_MD5" ]; then
            echo "  OK: $f md5 unchanged (${BASELINE_MD5[$f]})"
        else
            echo "  FAIL: $f md5 CHANGED: was ${BASELINE_MD5[$f]}, now $CURRENT_MD5"
            FAILS=$((FAILS + 1))
        fi
    done

    # Upload-Datei explizit prüfen
    UPLOAD="$SHARED/watercrafthub/pub/upload_file.txt"
    if [ -f "$UPLOAD" ]; then
        CONTENT=$(cat "$UPLOAD")
        echo "  OK: upload_file.txt content: '$CONTENT'"
    else
        echo "  FAIL: upload_file.txt MISSING after switch"
        FAILS=$((FAILS + 1))
    fi

    # ── Negativ-Pfad: Veränderte shared-Datei wird erkannt ──
    echo ""
    echo "--- Negativ: Modified shared file detected ---"

    # Modifiziere eine shared-Datei manuell (simuliert Korruption)
    echo "corrupted!" > "$SHARED/watercrafthub/sites/default/settings.php"
    NEW_MD5=$(md5sum "$SHARED/watercrafthub/sites/default/settings.php" | cut -d' ' -f1)

    if [ "${BASELINE_MD5[watercrafthub/sites/default/settings.php]}" = "$NEW_MD5" ]; then
        echo "  FAIL: corrupted file was NOT detected as changed"
        FAILS=$((FAILS + 1))
    else
        echo "  OK: corrupted settings.php correctly detected (md5 mismatch:"
        echo "      baseline=${BASELINE_MD5[watercrafthub/sites/default/settings.php]}"
        echo "      corrupted=$NEW_MD5)"
    fi

    # ── Ergebnis ──
    echo ""
    if [ "$FAILS" -eq 0 ]; then
        echo "TESTE: PASS — Shared files survive deploy switch undisturbed"
    else
        echo "TESTE: FAIL — $FAILS check(s) failed"
    fi

    rm -rf "$SIM_PATH"
} 2>&1 | tee "$LOG_FILE"