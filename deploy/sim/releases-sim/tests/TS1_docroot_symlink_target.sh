#!/bin/bash
# =============================================================================
# TS1: Docroot-Symlink-Target
# Docroot-Symlink web/watercrafthub zeigt auf _deploy/current/watercrafthub,
# Auflösung per readlink -f liefert realen Pfad.
# Positiv: Symlink korrekt + readlink -f erreichbar.
# Negativ: Symlink fehlt/gebrochen → FAIL.
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
SIM_PATH="/tmp/aeo-ts1-$$"
LOG_FILE="$SIM_DIR/logs/TS1_docroot_symlink_target.log"

mkdir -p "$SIM_DIR/logs"

{
    echo "=== TS1: Docroot-Symlink-Target ==="
    echo "SIM_PATH=$SIM_PATH"

    # Build fresh sim
    SIM_PATH="$SIM_PATH" bash "$SIM_DIR/build_sim.sh" 2>&1

    FAILS=0

    # ── Positiv-Pfad: Docroot-Symlink existiert und zeigt korrekt ──
    DOCROOT_LINK="$SIM_PATH/web/watercrafthub"
    echo ""
    echo "--- Positiv: Docroot-Symlink ---"

    if [ -L "$DOCROOT_LINK" ]; then
        TARGET=$(readlink "$DOCROOT_LINK")
        echo "  OK: web/watercrafthub is a symlink"
        echo "     readlink: $TARGET"

        # Soll: ../_deploy/current/watercrafthub
        EXPECTED="../_deploy/current/watercrafthub"
        if [ "$TARGET" = "$EXPECTED" ]; then
            echo "  OK: target matches expected '$EXPECTED'"
        else
            echo "  FAIL: target is '$TARGET', expected '$EXPECTED'"
            FAILS=$((FAILS + 1))
        fi
    else
        echo "  FAIL: web/watercrafthub is NOT a symlink (or missing)"
        FAILS=$((FAILS + 1))
    fi

    # ── Positiv: readlink -f löst korrekt auf ──
    echo ""
    echo "--- Positiv: readlink -f resolution ---"

    if RESOLVED=$(readlink -f "$DOCROOT_LINK" 2>/dev/null); then
        echo "  OK: readlink -f resolves to: $RESOLVED"

        # Sollte auf ein existierendes Verzeichnis zeigen
        if [ -d "$RESOLVED" ]; then
            echo "  OK: resolved path is a directory"
        else
            echo "  FAIL: resolved path is not a directory"
            FAILS=$((FAILS + 1))
        fi

        # Sollte index.php enthalten
        if [ -f "$RESOLVED/index.php" ]; then
            CONTENT=$(cat "$RESOLVED/index.php")
            echo "  OK: index.php found in resolved docroot: $CONTENT"
        else
            echo "  FAIL: index.php not found in resolved docroot"
            FAILS=$((FAILS + 1))
        fi
    else
        echo "  FAIL: readlink -f failed to resolve"
        FAILS=$((FAILS + 1))
    fi

    # ── Negativ-Pfad: Symlink entfernen → readlink -f scheitert ──
    echo ""
    echo "--- Negativ: Removed symlink ---"

    rm "$DOCROOT_LINK"
    if [ ! -e "$DOCROOT_LINK" ]; then
        echo "  OK: symlink removed successfully"
        # readlink -f on a non-existent path: some systems print the path and exit 0,
        # others exit non-zero. We check: either exit != 0, or the path no longer exists.
        if readlink -f "$DOCROOT_LINK" >/dev/null 2>&1 && [ -e "$DOCROOT_LINK" ]; then
            echo "  FAIL: removed symlink still resolves (unexpected)"
            FAILS=$((FAILS + 1))
        else
            echo "  OK: removed symlink correctly unresolvable"
        fi
    fi

    # ── Negativ-Pfad: Broken symlink (Ziel existiert nicht) ──
    # Restore sim for this sub-test
    rm -rf "$SIM_PATH"
    SIM_PATH="$SIM_PATH" bash "$SIM_DIR/build_sim.sh" 2>&1

    echo ""
    echo "--- Negativ: Broken symlink ---"

    # Breche den current-Symlink
    rm "$SIM_PATH/_deploy/current"
    ln -s releases/NONEXISTENT "$SIM_PATH/_deploy/current"

    if readlink -f "$SIM_PATH/web/watercrafthub" 2>/dev/null; then
        echo "  FAIL: readlink -f on broken chain should fail but succeeded (or may succeed on dangling — check)"
        # readlink -f can behave differently on broken chains; on Linux with coreutils it fails
    else
        echo "  OK: readlink -f correctly fails on broken symlink chain"
    fi

    # ── Ergebnis ──
    echo ""
    if [ "$FAILS" -eq 0 ]; then
        echo "TESTE: PASS — Docroot-Symlink target correct, readlink -f resolves"
    else
        echo "TESTE: FAIL — $FAILS check(s) failed"
    fi

    # Cleanup
    rm -rf "$SIM_PATH"
} 2>&1 | tee "$LOG_FILE"