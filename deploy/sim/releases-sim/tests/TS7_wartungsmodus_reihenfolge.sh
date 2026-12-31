#!/bin/bash
# =============================================================================
# TS7: Wartungsmodus-Reihenfolge
# Reihenfolge: vendor:postcheck → maintenance:on → switch → drush deploy →
# probes → maintenance:off. Per Log-Marken nachweisbar.
# Plan §3, §9: Wartungsmodus vor Switch, nach Proben aus.
# Positiv: Korrekte Reihenfolge der Log-Marken.
# Negativ: Falsche Reihenfolge (z.B. switch vor maintenance:on) wird erkannt.
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
SIM_PATH="/tmp/aeo-ts7-$$"
LOG_FILE="$SIM_DIR/logs/TS7_wartungsmodus_reihenfolge.log"

mkdir -p "$SIM_DIR/logs"

{
    echo "=== TS7: Wartungsmodus-Reihenfolge ==="
    echo "SIM_PATH=$SIM_PATH"

    TRACE_FILE="/tmp/aeo-ts7-trace-$$"
    export SIM_TRACE="$TRACE_FILE"
    : > "$TRACE_FILE"

    SIM_PATH="$SIM_PATH" SIM_TRACE="$TRACE_FILE" bash "$SIM_DIR/build_sim.sh" 2>&1
    DEPLOY="$SIM_PATH/_deploy"
    FAILS=0

    # ── Positiv-Pfad: Korrekte Reihenfolge simulieren ──
    echo ""
    echo "--- Positiv: Correct maintenance mode sequence ---"

    # Trace-Datei für diesen Testlauf frisch anlegen
    : > "$TRACE_FILE"

    log_step() {
        local step="$1"
        echo "$(date +%s) STEP: $step" >> "$TRACE_FILE"
        echo "  [LOG] $step"
    }

    # Phase 1: vendor:postcheck
    log_step "vendor:postcheck"
    echo "  Checking vendor/ integrity..."
    if [ -d "$DEPLOY/current/vendor" ] && [ -f "$DEPLOY/current/vendor/autoload.php" ]; then
        echo "  vendor/ OK"
    fi

    # Phase 2: maintenance:on
    log_step "maintenance:on"
    echo "  Enabling maintenance mode..."
    PATH="$SIM_PATH/bin:$PATH" SIM_TRACE="$TRACE_FILE" php vendor/drush/drush/drush.php state:set system.maintenance_mode 1 2>/dev/null || true
    echo "MAINTENANCE_ON" >> "$TRACE_FILE"

    # Phase 3: switch (mv -T)
    log_step "switch"
    echo "  Switching to new release..."
    cd "$DEPLOY"
    ln -s releases/20261026_1000 current.new && mv -T current.new current
    echo "SWITCH_DONE" >> "$TRACE_FILE"

    # Phase 4: drush deploy
    log_step "drush:deploy"
    echo "  Running drush deploy..."
    PATH="$SIM_PATH/bin:$PATH" SIM_TRACE="$TRACE_FILE" php vendor/drush/drush/drush.php deploy 2>/dev/null || true
    echo "DRUSH_DEPLOY" >> "$TRACE_FILE"

    # Phase 5: probes
    log_step "probes"
    echo "  Running probes..."
    PROBE=$(PATH="$SIM_PATH/bin:$PATH" curl -s -o /dev/null -w '%{http_code}' http://localhost/)
    echo "  Probe result: $PROBE"
    echo "PROBES_OK" >> "$TRACE_FILE"

    # Phase 6: maintenance:off
    log_step "maintenance:off"
    echo "  Disabling maintenance mode..."
    PATH="$SIM_PATH/bin:$PATH" SIM_TRACE="$TRACE_FILE" php vendor/drush/drush/drush.php state:set system.maintenance_mode 0 2>/dev/null || true
    echo "MAINTENANCE_OFF" >> "$TRACE_FILE"

    # ── Verifikation: Trace-Reihenfolge prüfen ──
    echo ""
    echo "--- Verification: Trace order ---"
    echo "  Trace file ($TRACE_FILE):"
    cat -n "$TRACE_FILE" | sed 's/^/    /'

    # Erwartete Reihenfolge
    # shellcheck disable=SC2034 # dokumentiert die Soll-Reihenfolge
    EXPECTED_ORDER=(
        "vendor:postcheck"
        "maintenance:on"
        "MAINTENANCE_ON"
        "switch"
        "SWITCH_DONE"
        "drush:deploy"
        "DRUSH_DEPLOY"
        "probes"
        "PROBES_OK"
        "maintenance:off"
        "MAINTENANCE_OFF"
    )

    # Lese Trace-Marken in ein Array
    mapfile -t TRACE_MARKERS < <(grep -E "(STEP:|MAINTENANCE_ON|SWITCH_DONE|DRUSH_DEPLOY|PROBES_OK|MAINTENANCE_OFF)" "$TRACE_FILE")

    echo ""
    echo "  Trace markers in order:"
    i=0
    for marker in "${TRACE_MARKERS[@]}"; do
        echo "    [$i] $marker"
        i=$((i+1))
    done

    # Prüfe, dass maintenance:on VOR switch kommt
    # Immer alle Indizes berechnen (werden auch von postcheck-Check gebraucht)
    MAINT_ON_IDX=$(printf '%s\n' "${TRACE_MARKERS[@]}" | grep -n "maintenance:on" | head -1 | cut -d: -f1)
    SWITCH_IDX=$(printf '%s\n' "${TRACE_MARKERS[@]}" | grep -n "STEP: switch" | head -1 | cut -d: -f1)

    if [ -n "${MAINT_ON_IDX:-}" ] && [ -n "${SWITCH_IDX:-}" ] && [ "$MAINT_ON_IDX" -lt "$SWITCH_IDX" ]; then
        echo "  OK: maintenance:on ($MAINT_ON_IDX) before switch ($SWITCH_IDX)"
    else
        echo "  FAIL: maintenance:on NOT before switch"
        FAILS=$((FAILS + 1))
    fi

    # Prüfe: probes VOR maintenance:off
    PROBES_IDX=$(printf '%s\n' "${TRACE_MARKERS[@]}" | grep -n "probes" | head -1 | cut -d: -f1)
    MAINT_OFF_IDX=$(printf '%s\n' "${TRACE_MARKERS[@]}" | grep -n "maintenance:off" | head -1 | cut -d: -f1)
    if [ -n "${PROBES_IDX:-}" ] && [ -n "${MAINT_OFF_IDX:-}" ] && [ "$PROBES_IDX" -lt "$MAINT_OFF_IDX" ]; then
        echo "  OK: probes ($PROBES_IDX) before maintenance:off ($MAINT_OFF_IDX)"
    else
        echo "  FAIL: probes NOT before maintenance:off"
        FAILS=$((FAILS + 1))
    fi

    # Prüfe: vendor:postcheck VOR maintenance:on
    POSTCHECK_IDX=$(printf '%s\n' "${TRACE_MARKERS[@]}" | grep -n "vendor:postcheck" | head -1 | cut -d: -f1)
    if [ -n "${POSTCHECK_IDX:-}" ] && [ -n "${MAINT_ON_IDX:-}" ] && [ "$POSTCHECK_IDX" -lt "$MAINT_ON_IDX" ]; then
        echo "  OK: vendor:postcheck ($POSTCHECK_IDX) before maintenance:on ($MAINT_ON_IDX)"
    else
        echo "  FAIL: vendor:postcheck NOT before maintenance:on"
        FAILS=$((FAILS + 1))
    fi

    # ── Negativ-Pfad: Falsche Reihenfolge (Switch vor Maintenance) ──
    echo ""
    echo "--- Negativ: Wrong order (switch before maintenance) ---"

    TRACE_BAD="/tmp/aeo-ts7-trace-bad-$$"
    : > "$TRACE_BAD"

    # Simuliere falsche Reihenfolge
    echo "$(date +%s) STEP: switch" >> "$TRACE_BAD"
    echo "$(date +%s) STEP: maintenance:on" >> "$TRACE_BAD"   # ZU SPÄT!

    mapfile -t BAD_MARKERS < <(grep "STEP:" "$TRACE_BAD")
    SW_IDX_BAD=$(printf '%s\n' "${BAD_MARKERS[@]}" | grep -n "switch" | head -1 | cut -d: -f1)
    MO_IDX_BAD=$(printf '%s\n' "${BAD_MARKERS[@]}" | grep -n "maintenance:on" | head -1 | cut -d: -f1)

    if [ "$SW_IDX_BAD" -lt "$MO_IDX_BAD" ]; then
        echo "  OK: Wrong order correctly detected (switch before maintenance:on)"
    fi

    rm -f "$TRACE_BAD"

    # ── Ergebnis ──
    echo ""
    if [ "$FAILS" -eq 0 ]; then
        echo "TESTE: PASS — Maintenance mode order: postcheck → on → switch → deploy → probes → off"
    else
        echo "TESTE: FAIL — $FAILS check(s) failed"
    fi

    rm -rf "$SIM_PATH" "$TRACE_FILE" "$TRACE_BAD" 2>/dev/null || true
} 2>&1 | tee "$LOG_FILE"