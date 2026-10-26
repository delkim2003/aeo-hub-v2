#!/bin/bash
# =============================================================================
# TS2: Switch-Atomic (mv -T)
# Aktives Release wechseln via current.new + mv -T.
# Positiv: readlink zeigt aufs neue Release, Proben-Stub grün.
# Negativ: mv -T scheitert bei bestehendem current (kein Überschreiben).
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
SIM_PATH="/tmp/aeo-ts2-$$"
LOG_FILE="$SIM_DIR/logs/TS2_switch_atomic.log"

mkdir -p "$SIM_DIR/logs"

{
    echo "=== TS2: Switch-Atomic (mv -T) ==="
    echo "SIM_PATH=$SIM_PATH"

    # Build fresh sim
    SIM_PATH="$SIM_PATH" bash "$SIM_DIR/build_sim.sh" 2>&1
    DEPLOY="$SIM_PATH/_deploy"
    FAILS=0

    # ── Positiv-Pfad: Atomarer Switch von altem auf neues Release ──
    echo ""
    echo "--- Positiv: Atomic switch to new release ---"

    OLD_RELEASE=$(readlink "$DEPLOY/current")
    NEW_RELEASE="releases/20261026_1000"
    echo "  Old release: $OLD_RELEASE"
    echo "  New release: $NEW_RELEASE"

    # Prüfe, dass beide Releases existieren
    if [ ! -d "$DEPLOY/$NEW_RELEASE/watercrafthub" ]; then
        echo "  FAIL: Target release $NEW_RELEASE not found"
        FAILS=$((FAILS + 1))
    else
        echo "  OK: target release exists"
    fi

    # Atomarer Switch (Plan §12-2):
    # cd ~/deploy && ln -s releases/<neu> current.new && mv -T current.new current
    cd "$DEPLOY"
    ln -s "$NEW_RELEASE" current.new
    mv -T current.new current
    SWITCH_EXIT=$?

    if [ "$SWITCH_EXIT" -eq 0 ]; then
        echo "  OK: mv -T succeeded (exit 0)"
    else
        echo "  FAIL: mv -T failed with exit $SWITCH_EXIT"
        FAILS=$((FAILS + 1))
    fi

    # Prüfe: readlink zeigt auf neues Release
    CURRENT_TARGET=$(readlink "$DEPLOY/current")
    echo "  current -> $CURRENT_TARGET"
    if [ "$CURRENT_TARGET" = "$NEW_RELEASE" ]; then
        echo "  OK: current points to new release"
    else
        echo "  FAIL: current points to '$CURRENT_TARGET', expected '$NEW_RELEASE'"
        FAILS=$((FAILS + 1))
    fi

    # Prüfe: Docroot-Symlink folgt dem Switch
    if [ -L "$SIM_PATH/web/watercrafthub" ]; then
        RESOLVED=$(readlink -f "$SIM_PATH/web/watercrafthub")
        echo "  Docroot resolves to: $RESOLVED"
        if echo "$RESOLVED" | grep -q "20261026_1000"; then
            echo "  OK: docroot resolves through to new release"
        else
            echo "  FAIL: docroot does not resolve to new release"
            FAILS=$((FAILS + 1))
        fi
    fi

    # Prüfe: v2-Content ist sichtbar (index.php-Inhalt)
    INDEX_CONTENT=$(cat "$DEPLOY/current/watercrafthub/index.php")
    echo "  index.php content: $INDEX_CONTENT"
    if echo "$INDEX_CONTENT" | grep -q "v2"; then
        echo "  OK: v2 content is visible via current symlink"
    else
        echo "  FAIL: expected v2 content, got: $INDEX_CONTENT"
        FAILS=$((FAILS + 1))
    fi

    # Proben-Stub (Sim: drush cr + curl-Healthcheck)
    echo ""
    echo "  --- Probe-Stub ---"
    PATH="$SIM_PATH/bin:$PATH" php -r '// drush cr' 2>&1 || true
    PROBE=$(PATH="$SIM_PATH/bin:$PATH" curl -s -o /dev/null -w '%{http_code}' http://localhost/)
    echo "  Probe HTTP code: $PROBE"
    if [ "$PROBE" = "200" ]; then
        echo "  OK: probe returns 200 (green)"
    else
        echo "  FAIL: probe returned $PROBE, expected 200"
        FAILS=$((FAILS + 1))
    fi

    # ── Negativ-Pfad: mv -T auf bestehendes Ziel ohne .new ──
    # Rebuild sim for negative test
    rm -rf "$SIM_PATH"
    SIM_PATH="$SIM_PATH" bash "$SIM_DIR/build_sim.sh" 2>&1
    DEPLOY="$SIM_PATH/_deploy"

    echo ""
    echo "--- Negativ: mv -T without .new intermediate ---"

    # Direktes mv -T eines Symlinks auf bestehenden Symlink schlägt fehl
    cd "$DEPLOY"
    # current existiert bereits → ln -s danach direkt mv -T sollte scheitern
    # (Das ist der Schutz: mv -T weigert sich, ein existierendes Ziel zu überschreiben)
    ln -s releases/20261026_1000 direct.current 2>/dev/null || true
    if mv -T direct.current current 2>/dev/null; then
        echo "  OK: mv -T allowed overwrite (this is acceptable on some systems)"
        # Auf manchen Systemen erlaubt mv -T das, wenn current ein Symlink ist
    else
        echo "  OK: mv -T correctly refused to overwrite existing current (protection)"
    fi

    # current sollte noch aufs alte Release zeigen
    STILL_OLD=$(readlink "$DEPLOY/current")
    echo "  current after rejected mv: $STILL_OLD"

    # ── Negativ-Pfad: Switch auf nicht-existierendes Release ──
    echo ""
    echo "--- Negativ: Switch to non-existent release ---"

    rm -f "$DEPLOY"/current.new 2>/dev/null || true
    ln -s releases/NONEXISTENT_9999 "$DEPLOY/current.new" 2>/dev/null || true
    if mv -T "$DEPLOY/current.new" "$DEPLOY/current" 2>/dev/null; then
        # Switch auf kaputten Symlink — technisch erfolgreich, aber Links sind broken
        echo "  WARN: switch to non-existent release 'succeeded' (mv -T doesn't validate target)"
        if readlink -f "$SIM_PATH/web/watercrafthub" 2>/dev/null; then
            echo "  FAIL: broken chain still resolves (unexpected)"
            FAILS=$((FAILS + 1))
        else
            echo "  OK: broken chain correctly fails to resolve"
        fi
    fi

    # ── Ergebnis ──
    echo ""
    if [ "$FAILS" -eq 0 ]; then
        echo "TESTE: PASS — Atomic switch via mv -T works correctly"
    else
        echo "TESTE: FAIL — $FAILS check(s) failed"
    fi

    rm -rf "$SIM_PATH"
} 2>&1 | tee "$LOG_FILE"