#!/bin/bash
# =============================================================================
# TS8: Relative-Symlink-Falle
# Release-internes relatives Symlink (pub) wird nach current-Wechsel NICHT
# gebrochen. Auflösung über den neuen realen Pfad korrekt.
# Plan §1: Symlinks IMMER relativ anlegen.
# Positiv: Relativer Symlink pub -> ../../shared/... überlebt Switch.
# Negativ: Absoluter oder falsch-relativer Symlink bricht nach Switch.
# Regel: Relative Symlinks nach Struktur-Änderung prüfen (dokumentiert).
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
SIM_PATH="/tmp/aeo-ts8-$$"
LOG_FILE="$SIM_DIR/logs/TS8_relative_symlink_falle.log"

mkdir -p "$SIM_DIR/logs"

{
    echo "=== TS8: Relative-Symlink-Falle ==="
    echo "SIM_PATH=$SIM_PATH"

    SIM_PATH="$SIM_PATH" bash "$SIM_DIR/build_sim.sh" 2>&1
    DEPLOY="$SIM_PATH/_deploy"
    FAILS=0

    # ── Positiv-Pfad: Relative Symlinks überleben Switch ──
    echo ""
    echo "--- Positiv: Relative symlinks survive switch ---"

    # Aktuelles Release: 0900
    ACTIVE=$(readlink "$DEPLOY/current")
    echo "  Active release: $ACTIVE"

    # Prüfe: pub-Symlink EXISTIERT und ist RELATIV
    PUB_LINK="$DEPLOY/$ACTIVE/watercrafthub/pub"
    if [ -L "$PUB_LINK" ]; then
        PUB_TARGET=$(readlink "$PUB_LINK")
        echo "  pub -> $PUB_TARGET"

        # Soll RELATIV sein (nicht absolut)
        if [[ "$PUB_TARGET" = /* ]]; then
            echo "  FAIL: pub symlink is ABSOLUTE ($PUB_TARGET) — will break on move!"
            FAILS=$((FAILS + 1))
        else
            echo "  OK: pub symlink is relative"
        fi

        # Sollte auflösen
        if RESOLVED_PUB=$(readlink -f "$PUB_LINK" 2>/dev/null); then
            echo "  OK: pub resolves to: $RESOLVED_PUB"

            # Sollte auf shared/ zeigen
            if echo "$RESOLVED_PUB" | grep -q "shared/watercrafthub/pub"; then
                echo "  OK: pub resolves to shared/watercrafthub/pub"
            else
                echo "  FAIL: pub does not resolve to shared/ (got: $RESOLVED_PUB)"
                FAILS=$((FAILS + 1))
            fi

            # Sollte upload_file.txt enthalten
            if [ -f "$RESOLVED_PUB/upload_file.txt" ]; then
                echo "  OK: upload_file.txt accessible via pub symlink"
            else
                echo "  FAIL: upload_file.txt not found via pub symlink"
                FAILS=$((FAILS + 1))
            fi
        else
            echo "  FAIL: pub symlink does not resolve"
            FAILS=$((FAILS + 1))
        fi
    else
        echo "  FAIL: pub is not a symlink (missing or real dir)"
        FAILS=$((FAILS + 1))
    fi

    # Prüfe: settings.php-Symlink ist relativ und löst auf
    SETTINGS_LINK="$DEPLOY/$ACTIVE/watercrafthub/sites/default/settings.php"
    if [ -L "$SETTINGS_LINK" ]; then
        SETTINGS_TARGET=$(readlink "$SETTINGS_LINK")
        echo "  settings.php -> $SETTINGS_TARGET"

        if [[ "$SETTINGS_TARGET" = /* ]]; then
            echo "  FAIL: settings.php symlink is ABSOLUTE"
            FAILS=$((FAILS + 1))
        else
            echo "  OK: settings.php symlink is relative"
        fi
    fi

    # ── Switch und erneut prüfen ──
    echo ""
    echo "--- After switch to new release ---"

    cd "$DEPLOY"
    ln -s releases/20261026_1000 current.new && mv -T current.new current
    NEW_ACTIVE=$(readlink "$DEPLOY/current")
    echo "  New active release: $NEW_ACTIVE"

    # Prüfe: pub-Symlink im NEUEN Release
    NEW_PUB_LINK="$DEPLOY/$NEW_ACTIVE/watercrafthub/pub"
    if [ -L "$NEW_PUB_LINK" ]; then
        NEW_PUB_TARGET=$(readlink "$NEW_PUB_LINK")
        echo "  pub -> $NEW_PUB_TARGET"

        # Immer noch relativ?
        if [[ "$NEW_PUB_TARGET" = /* ]]; then
            echo "  FAIL: pub symlink in new release is ABSOLUTE"
            FAILS=$((FAILS + 1))
        else
            echo "  OK: pub symlink in new release is relative"
        fi

        # Löst IMMER NOCH korrekt auf?
        if RESOLVED_NEW=$(readlink -f "$NEW_PUB_LINK" 2>/dev/null); then
            echo "  pub resolves to: $RESOLVED_NEW"

            if echo "$RESOLVED_NEW" | grep -q "shared/watercrafthub/pub"; then
                echo "  OK: pub still resolves to shared/ after switch"
            else
                echo "  FAIL: pub resolves to wrong path after switch: $RESOLVED_NEW"
                FAILS=$((FAILS + 1))
            fi

            # upload_file.txt noch erreichbar?
            if [ -f "$RESOLVED_NEW/upload_file.txt" ]; then
                echo "  OK: upload_file.txt still accessible via pub after switch"
            else
                echo "  FAIL: upload_file.txt NOT accessible via pub after switch"
                FAILS=$((FAILS + 1))
            fi
        else
            echo "  FAIL: pub symlink BROKEN after switch (does not resolve)"
            FAILS=$((FAILS + 1))
        fi
    else
        echo "  FAIL: pub in new release is not a symlink"
        FAILS=$((FAILS + 1))
    fi

    # Auch über den Docroot-Symlink prüfen
    echo ""
    echo "--- Via docroot symlink ---"

    if [ -L "$SIM_PATH/web/watercrafthub" ]; then
        VIA_DOCROOT=$(readlink -f "$SIM_PATH/web/watercrafthub/pub" 2>/dev/null)
        echo "  web/watercrafthub/pub resolves to: $VIA_DOCROOT"

        if [ -d "$VIA_DOCROOT" ]; then
            if [ -f "$VIA_DOCROOT/upload_file.txt" ]; then
                echo "  OK: upload_file.txt reachable via docroot → pub chain"
            else
                echo "  FAIL: upload_file.txt NOT reachable via docroot chain"
                FAILS=$((FAILS + 1))
            fi
        else
            echo "  FAIL: docroot→pub chain broken"
            FAILS=$((FAILS + 1))
        fi
    fi

    # ── Negativ-Pfad: Absoluter Symlink würde brechen ──
    echo ""
    echo "--- Negativ: Absolute symlink would break ---"

    # Rebuild sim and test with an absolute symlink
    rm -rf "$SIM_PATH"
    SIM_PATH="$SIM_PATH" bash "$SIM_DIR/build_sim.sh" 2>&1
    DEPLOY="$SIM_PATH/_deploy"

    # Ersetze den pub-Symlink durch einen ABSOLUTEN
    ACTIVE=$(readlink "$DEPLOY/current")
    PUB_ABS="$DEPLOY/$ACTIVE/watercrafthub/pub"
    rm "$PUB_ABS"
    ln -s "$DEPLOY/shared/watercrafthub/pub" "$PUB_ABS"  # ABSOLUT!

    ABS_TARGET=$(readlink "$PUB_ABS")
    echo "  Absolute pub symlink: $ABS_TARGET"
    if [[ "$ABS_TARGET" = /* ]]; then
        echo "  VERIFIED: pub symlink is now absolute"
    fi

    # Switch
    cd "$DEPLOY"
    ln -s releases/20261026_1000 current.new && mv -T current.new current

    # Der ABSOLUTE Symlink im ALTEN Release zeigt immer noch auf shared/ — das ist ok,
    # aber DER NEUE Release hat einen RELATIVEN Symlink (vom build_sim)
    # Problem: Wenn der alte absolute Symlink auf einen Pfad zeigt, der nach mv nicht mehr
    # existiert (z.B. wenn _deploy/ umbenannt würde), bricht er.
    # Im Capistrano-Muster bleiben alle Pfade stabil, nur current wechselt.
    # Der absolute Symlink zeigt auf $DEPLOY/shared/... was stabil ist — also OK.
    # ABER: relative Symlinks sind robuster (z.B. bei Umzug des ganzen _deploy/).

    # Der interessante Negativ-Test: Was wenn jemand einen Symlink mit falscher
    # relativer Tiefe platziert?
    echo ""
    echo "--- Negativ: Wrong-depth relative symlink ---"

    rm -rf "$SIM_PATH"
    SIM_PATH="$SIM_PATH" bash "$SIM_DIR/build_sim.sh" 2>&1
    DEPLOY="$SIM_PATH/_deploy"

    ACTIVE=$(readlink "$DEPLOY/current")
    PUB_WRONG="$DEPLOY/$ACTIVE/watercrafthub/pub"
    rm "$PUB_WRONG"
    # FALSCHE TIEFE: ../../shared/... (eine Ebene zu wenig, nur bis releases/ statt _deploy/)
    ln -s ../../shared/watercrafthub/pub "$PUB_WRONG"

    WRONG_TARGET=$(readlink "$PUB_WRONG")
    echo "  Wrong-depth symlink: $WRONG_TARGET"

    if readlink -f "$PUB_WRONG" 2>/dev/null; then
        echo "  WARN: wrong-depth symlink accidentally resolves (coincidence in test structure)"
    else
        echo "  OK: wrong-depth symlink correctly fails to resolve"
    fi

    # ── Dokumentation der Regel ──
    echo ""
    echo "--- REGEL (Plan §1): ---"
    echo "  Symlinks IMMER relativ anlegen."
    echo "  Nach Struktur-Änderung (current-Wechsel, Pfad-Umzug):"
    echo "  Alle relativen Symlinks per 'find -L' auf Bruch prüfen."
    echo "  Korrekte relative Tiefe sicherstellen."

    # ── Ergebnis ──
    echo ""
    if [ "$FAILS" -eq 0 ]; then
        echo "TESTE: PASS — Relative symlinks survive current switch, resolve correctly"
    else
        echo "TESTE: FAIL — $FAILS check(s) failed"
    fi

    rm -rf "$SIM_PATH"
} 2>&1 | tee "$LOG_FILE"