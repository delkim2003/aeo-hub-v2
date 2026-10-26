#!/bin/bash
# =============================================================================
# TS9: Eltern-Symlink web -> watercrafthub (Composer-Autoload-Invariante)
# Regel (Lauf 4, 26.10.2026): Composers Autoloader referenziert web/core/...
# relativ zum Release-Root. Das Release MUSS daher den Eltern-Symlink
# web -> watercrafthub tragen (update_code erzeugt ihn). Ohne Symlink stirbt
# drush mit "Failed opening required .../web/core/includes/bootstrap.inc".
# Positiv: web ist Symlink auf watercrafthub, Pfad web/<docroot-Datei> erreichbar.
# Negativ: Release OHNE web-Symlink -> web/core/-Pfad nicht erreichbar.
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
SIM_PATH="/tmp/aeo-ts9-$$"
LOG_FILE="$SIM_DIR/logs/TS9_web_parent_symlink.log"

mkdir -p "$SIM_DIR/logs"

{
    echo "=== TS9: Eltern-Symlink web -> watercrafthub ==="
    echo "SIM_PATH=$SIM_PATH"

    SIM_PATH="$SIM_PATH" bash "$SIM_DIR/build_sim.sh" 2>&1
    DEPLOY="$SIM_PATH/_deploy"
    FAILS=0

    # ── Positiv: aktives Release traegt web -> watercrafthub ──
    echo ""
    echo "--- Positiv: active release has web -> watercrafthub ---"

    ACTIVE=$(readlink "$DEPLOY/current")
    REL_A="$DEPLOY/$ACTIVE"
    echo "  Active release: $ACTIVE"

    if [ -L "$REL_A/web" ]; then
        WEB_TARGET=$(readlink "$REL_A/web")
        echo "  web -> $WEB_TARGET"
        if [ "$WEB_TARGET" = "watercrafthub" ]; then
            echo "  OK: Ziel = watercrafthub (relativ, korrekt)"
        else
            echo "  FAIL: web zeigt auf '$WEB_TARGET' statt watercrafthub"
            FAILS=$((FAILS + 1))
        fi
    else
        echo "  FAIL: web-Symlink fehlt im aktiven Release"
        FAILS=$((FAILS + 1))
    fi

    # ── Auflösung: web/-Pfad erreicht die Docroot-Dateien ──
    echo ""
    echo "--- Aufloesung: web/<datei> erreichbar (Autoload-Kanon) ---"

    if [ -e "$REL_A/web/index.php" ]; then
        echo "  OK: web/index.php erreichbar (Autoload web/core/... wuerde finden)"
    else
        echo "  FAIL: web/index.php NICHT erreichbar"
        FAILS=$((FAILS + 1))
    fi

    # ── Negativ: Release OHNE web-Symlink bricht (Lauf-4-Symptom) ──
    echo ""
    echo "--- Negativ: Release ohne web-Symlink bricht ---"

    BROKEN="$DEPLOY/releases/20261026_0900_broken"
    cp -a "$REL_A" "$BROKEN"
    rm -f "$BROKEN/web"
    if [ ! -e "$BROKEN/web/index.php" ]; then
        echo "  OK: ohne web-Symlink nicht erreichbar (Lauf-4-Symptom reproduziert)"
    else
        echo "  FAIL: web/index.php ohne Symlink erreichbar (Test-Struktur unplausibel)"
        FAILS=$((FAILS + 1))
    fi
    rm -rf "$BROKEN"

    # ── Switch-Resistenz: neues Release erbt dieselbe Invariante ──
    echo ""
    echo "--- Switch: neues Release traegt Invariante ebenfalls ---"

    REL2="$DEPLOY/releases/20261026_1000"
    if [ -L "$REL2/web" ] && [ -e "$REL2/web/index.php" ]; then
        echo "  OK: Release 20261026_1000 erfuellt dieselbe Invariante"
    else
        echo "  FAIL: Release 20261026_1000 ohne web-Symlink"
        FAILS=$((FAILS + 1))
    fi

    # ── Dokumentation der Regel ──
    echo ""
    echo "--- REGEL (Lauf 4): ---"
    echo "  Jedes Release braucht: ln -sfn watercrafthub <release>/web"
    echo "  (update_code erzeugt ihn automatisch; NIE Releases ohne dieses Symlink publishen)"

    # ── Ergebnis ──
    echo ""
    if [ "$FAILS" -eq 0 ]; then
        echo "TESTE: PASS — web -> watercrafthub Invariante erfuellt, Negativ reproduziert"
    else
        echo "TESTE: FAIL — $FAILS check(s) failed"
    fi

    rm -rf "$SIM_PATH"
} 2>&1 | tee "$LOG_FILE"
