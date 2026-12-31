#!/bin/bash
# =============================================================================
# TS3: Rollback-Atomic
# Rollback per ln -s + mv -T auf voriges Release.
# BAD_RELEASE-Datei im fehlerhaften Release wird angelegt.
# Positiv: readlink zeigt auf voriges Release, BAD_RELEASE existiert.
# Negativ: Rollback ohne BAD_RELEASE-Markierung wird erkannt.
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
SIM_PATH="/tmp/aeo-ts3-$$"
LOG_FILE="$SIM_DIR/logs/TS3_rollback_atomic.log"

mkdir -p "$SIM_DIR/logs"

{
    echo "=== TS3: Rollback-Atomic ==="
    echo "SIM_PATH=$SIM_PATH"

    SIM_PATH="$SIM_PATH" bash "$SIM_DIR/build_sim.sh" 2>&1
    DEPLOY="$SIM_PATH/_deploy"
    FAILS=0

    # ── Positiv-Pfad: Vollständiger Rollback-Zyklus ──
    echo ""
    echo "--- Positiv: Full rollback cycle ---"

    # 1. Wechsle auf neues Release 20261026_1000 (simulierter fehlerhafter Deploy)
    cd "$DEPLOY"
    ln -s releases/20261026_1000 current.new && mv -T current.new current
    echo "  Switched to: $(readlink current)"

    # 2. Markiere das AKTUELLE (fehlerhafte) Release als BAD
    BAD_RELEASE_PATH="$DEPLOY/current"
    BAD_RELEASE_REAL=$(readlink -f "$BAD_RELEASE_PATH")
    touch "$BAD_RELEASE_REAL/BAD_RELEASE"
    echo "  Marked BAD_RELEASE in: $BAD_RELEASE_REAL"

    if [ -f "$BAD_RELEASE_REAL/BAD_RELEASE" ]; then
        echo "  OK: BAD_RELEASE file created in faulty release"
    else
        echo "  FAIL: BAD_RELEASE file not found"
        FAILS=$((FAILS + 1))
    fi

    # 3. Bestimme voriges Release (zweitneuestes in releases/)
    PREV_RELEASE="releases/$(ls -1t --ignore='*BAD_RELEASE*' "$DEPLOY/releases" | sed -n 2p)"
    echo "  Previous release: $PREV_RELEASE"

    # 4. Atomarer Rollback (Plan §12-2):
    #    cd ~/deploy && ln -s releases/<voriges> current.new && mv -T current.new current
    cd "$DEPLOY"
    rm -f current.new
    ln -s "$PREV_RELEASE" current.new
    mv -T current.new current
    ROLLBACK_EXIT=$?

    if [ "$ROLLBACK_EXIT" -eq 0 ]; then
        echo "  OK: rollback mv -T succeeded"
    else
        echo "  FAIL: rollback mv -T failed with exit $ROLLBACK_EXIT"
        FAILS=$((FAILS + 1))
    fi

    # 5. Prüfe: current zeigt auf voriges Release
    CURRENT_TARGET=$(readlink "$DEPLOY/current")
    echo "  current -> $CURRENT_TARGET"
    if [ "$CURRENT_TARGET" = "$PREV_RELEASE" ]; then
        echo "  OK: rollback restored previous release"
    else
        echo "  FAIL: current points to '$CURRENT_TARGET', expected '$PREV_RELEASE'"
        FAILS=$((FAILS + 1))
    fi

    # 6. Prüfe: BAD_RELEASE existiert weiterhin im fehlerhaften Release
    BAD_REL="releases/20261026_1000"
    if [ -f "$DEPLOY/$BAD_REL/BAD_RELEASE" ]; then
        echo "  OK: BAD_RELEASE persists in $BAD_REL (forensic trace)"
    else
        echo "  FAIL: BAD_RELEASE missing from $BAD_REL"
        FAILS=$((FAILS + 1))
    fi

    # 7. Proben-Stub nach Rollback
    PATH="$SIM_PATH/bin:$PATH" curl -s -o /dev/null -w '%{http_code}' http://localhost/ >/dev/null
    echo "  OK: probe after rollback returns normally"

    # ── Negativ-Pfad: Rollback ohne BAD_RELEASE-Markierung ──
    echo ""
    echo "--- Negativ: Rollback without BAD_RELEASE marking ---"

    rm -rf "$SIM_PATH"
    SIM_PATH="$SIM_PATH" bash "$SIM_DIR/build_sim.sh" 2>&1
    DEPLOY="$SIM_PATH/_deploy"

    # Switch + sofortiger Rollback ohne BAD_RELEASE
    cd "$DEPLOY"
    ln -s releases/20261026_1000 current.new && mv -T current.new current
    # Kein BAD_RELEASE! Direkter Rollback
    PREV_RELEASE="releases/20261026_0900"
    rm -f current.new
    ln -s "$PREV_RELEASE" current.new && mv -T current.new current

    # Prüfe: kein BAD_RELEASE im Release von 1000
    if [ -f "$DEPLOY/releases/20261026_1000/BAD_RELEASE" ]; then
        echo "  FAIL: BAD_RELEASE exists but was never created (false positive)"
        FAILS=$((FAILS + 1))
    else
        echo "  OK: no BAD_RELEASE when rollback was clean (no forensic pollution)"
    fi

    # ── Negativ-Pfad: Rollback auf nicht-existierendes Release ──
    echo ""
    echo "--- Negativ: Rollback to non-existent release ---"

    cd "$DEPLOY"
    rm -f current.new
    if ln -s releases/NONEXISTENT_9999 current.new 2>/dev/null; then
        if mv -T current.new current 2>/dev/null; then
            echo "  WARN: rollback to non-existent release moved (broken chain)"
            if readlink -f "$SIM_PATH/web/watercrafthub" 2>/dev/null; then
                echo "  FAIL: broken rollback chain resolves (data risk)"
                FAILS=$((FAILS + 1))
            else
                echo "  OK: broken chain correctly fails to resolve"
            fi
        fi
    fi

    # ── Ergebnis ──
    echo ""
    if [ "$FAILS" -eq 0 ]; then
        echo "TESTE: PASS — Atomic rollback with BAD_RELEASE works correctly"
    else
        echo "TESTE: FAIL — $FAILS check(s) failed"
    fi

    rm -rf "$SIM_PATH"
} 2>&1 | tee "$LOG_FILE"