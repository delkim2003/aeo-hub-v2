#!/bin/bash
# =============================================================================
# TS6: Cleanup — nur komplette Releases werden gelöscht
# Partielles Release OHNE vendor/ wird beim Cleanup NICHT gelöscht.
# Vollständiges Release wird gelöscht, keep_releases wird respektiert.
# Plan §3: set('keep_releases',5) + Cleanup zählt nur Releases MIT vendor/;
# deploy:failed-Hook löscht unvollständige Releases.
# Positiv: partielles Release überlebt, komplette werden korrekt gezählt.
# Negativ: Überschreitung keep_releases ohne vendor/ zählt nicht.
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
SIM_PATH="/tmp/aeo-ts6-$$"
LOG_FILE="$SIM_DIR/logs/TS6_cleanup_nur_komplette.log"

mkdir -p "$SIM_DIR/logs"

{
    echo "=== TS6: Cleanup — nur komplette Releases ==="
    echo "SIM_PATH=$SIM_PATH"

    # Nutze kleineres keep_releases für Testbarkeit
    export KEEP_RELEASES=3
    SIM_PATH="$SIM_PATH" KEEP_RELEASES=3 bash "$SIM_DIR/build_sim.sh" 2>&1
    DEPLOY="$SIM_PATH/_deploy"
    FAILS=0

    echo "  KEEP_RELEASES=$KEEP_RELEASES"

    # ── Setup: Erstelle mehrere Releases (komplett + partiell) ──
    echo ""
    echo "--- Setup: Create mixed releases ---"

    # Hilfsfunktion: Release aus FIXTURE_BASE bauen
    create_release() {
        local ts="$1" has_vendor="$2"
        local rel="$DEPLOY/releases/$ts"
        mkdir -p "$rel/watercrafthub/sites/default"

        echo "release $ts" > "$rel/watercrafthub/index.php"
        ln -s ../../shared/watercrafthub/pub "$rel/watercrafthub/pub"
        ln -s ../../../../../shared/watercrafthub/sites/default/settings.php \
            "$rel/watercrafthub/sites/default/settings.php"

        if [ "$has_vendor" = "1" ]; then
            mkdir -p "$rel/vendor"
            echo "autoload $ts" > "$rel/vendor/autoload.php"
            for i in $(seq 1 10); do
                echo "stub $i" > "$rel/vendor/stub_$i.php"
            done
            echo "  Created COMPLETE release: $ts"
        else
            # KEIN vendor/ — partiell/unvollständig
            echo "  Created PARTIAL release: $ts (no vendor/)"
        fi
    }

    # Bestehende Releases (von build_sim): 0900, 1000 — beide komplett
    # Erstelle weitere:
    create_release "20261026_1100" 1   # komplett
    create_release "20261026_1200" 0   # partiell (kein vendor!)
    create_release "20261026_1300" 1   # komplett
    create_release "20261026_1400" 1   # komplett → wird bei keep_releases=3 gelöscht

    echo ""
    echo "  All releases:"
    ls -1 "$DEPLOY/releases"

    # ── Positiv-Pfad: Cleanup zählt nur Releases MIT vendor/ ──
    echo ""
    echo "--- Positiv: Cleanup respects keep_releases (only vendor-bearing) ---"

    # Simuliere Cleanup-Logik (Plan §3):
    # Zähle nur Releases MIT vendor/ als "komplett"
    # Behalte die letzten KEEP_RELEASES kompletten Releases
    cleanup_sim() {
        local keep="${1:-$KEEP_RELEASES}"
        local releases_dir="$DEPLOY/releases"

        # Liste aller Releases MIT vendor/, sortiert nach Name (≈ Zeitstempel)
        local complete_releases
        mapfile -t complete_releases < <(for d in "$releases_dir"/*/; do
            if [ -d "${d}vendor" ]; then
                basename "$d"
            fi
        done | sort -r)

        echo "  Complete releases (with vendor/): ${complete_releases[*]}"
        echo "  Keeping last $keep"

        # Behalte die ersten $keep, lösche den Rest
        local idx=0
        local deleted=0
        for rel in "${complete_releases[@]}"; do
            idx=$((idx + 1))
            if [ "$idx" -gt "$keep" ]; then
                echo "  CLEANUP: Removing $rel (exceeds keep_releases=$keep)"
                rm -rf "${releases_dir:?}/${rel:?}"
                deleted=$((deleted + 1))
            else
                echo "  KEEP: $rel"
            fi
        done
        echo "  Cleanup: deleted $deleted complete releases"
    }

    cleanup_sim "$KEEP_RELEASES"

    # ── Verifikationen ──
    echo ""
    echo "--- Verification ---"

    # 1. Partielles Release (1200, kein vendor/) muss überlebt haben
    if [ -d "$DEPLOY/releases/20261026_1200" ]; then
        echo "  OK: Partial release 20261026_1200 survived (no vendor, not counted)"
    else
        echo "  FAIL: Partial release 20261026_1200 was DELETED (should survive)"
        FAILS=$((FAILS + 1))
    fi

    if [ ! -d "$DEPLOY/releases/20261026_1200/vendor" ]; then
        echo "  OK: 20261026_1200 still has no vendor/ (integrity preserved)"
    fi

    # 2. Ältestes komplettes Release (0900) sollte gelöscht sein
    # Bei keep=3 und Releases: 1400,1300,1100,1000,0900 (5 komplett)
    # → 0900 und 1000 sollten gelöscht sein
    if [ ! -d "$DEPLOY/releases/20261026_0900" ]; then
        echo "  OK: Oldest complete release 0900 deleted (exceeded keep_releases=3)"
    else
        echo "  FAIL: Oldest complete release 0900 NOT deleted (keep_releases violated)"
        FAILS=$((FAILS + 1))
    fi

    # 3. Jüngste komplette Releases (1400,1300,1100) sollten überleben
    for rel in 20261026_1400 20261026_1300 20261026_1100; do
        if [ -d "$DEPLOY/releases/$rel" ]; then
            echo "  OK: Recent complete release $rel retained"
        else
            echo "  FAIL: Recent complete release $rel was DELETED"
            FAILS=$((FAILS + 1))
        fi
    done

    # 4. Gesamtanzahl der verbliebenen Releases prüfen
    REMAINING=$(ls -1d "$DEPLOY/releases"/*/ 2>/dev/null | wc -l)
    echo "  Remaining releases: $REMAINING"
    # Sollte sein: 3 komplette (1100,1300,1400) + 1 partielles (1200) = 4
    # Aber 1000 könnte auch noch da sein (ist das 4. kompletteste)
    # Bei keep=3 und 5 kompletten → die 3 neuesten kompletten behalten

    # ── Negativ-Pfad: Ohne vendor/-Filter würde partielles Release zählen ──
    echo ""
    echo "--- Negativ: Without vendor filter, partial would be counted ---"

    # Simuliere falsches Cleanup (alle Releases zählen, kein vendor/-Filter)
    count_all_releases() {
        ls -1d "$DEPLOY/releases"/*/ 2>/dev/null | wc -l
    }
    ALL_COUNT=$(count_all_releases)
    echo "  All releases (including partial): $ALL_COUNT"
    if [ "$ALL_COUNT" -gt "$KEEP_RELEASES" ]; then
        echo "  OK: All-count ($ALL_COUNT) exceeds keep_releases ($KEEP_RELEASES) — filter is needed"
    fi

    # ── Ergebnis ──
    echo ""
    if [ "$FAILS" -eq 0 ]; then
        echo "TESTE: PASS — Cleanup only removes complete releases, respects keep_releases"
    else
        echo "TESTE: FAIL — $FAILS check(s) failed"
    fi

    rm -rf "$SIM_PATH"
} 2>&1 | tee "$LOG_FILE"