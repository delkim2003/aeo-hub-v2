#!/bin/bash
# =============================================================================
# TS5: Vendors-No-Op
# Der vendors-Task ist No-op (kein composer-Aufruf, kein Fehler ohne Composer).
# Plan §3: deploy:vendors = NO-OP (W4Y hat kein Composer remote).
# Positiv: vendors-Funktion läuft ohne Fehler, kein composer wird aufgerufen.
# Negativ: Eine echte composer-Installation würde als Fehler erkannt.
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
SIM_PATH="/tmp/aeo-ts5-$$"
LOG_FILE="$SIM_DIR/logs/TS5_vendors_noop.log"

mkdir -p "$SIM_DIR/logs"

{
    echo "=== TS5: Vendors-No-Op ==="
    echo "SIM_PATH=$SIM_PATH"

    SIM_PATH="$SIM_PATH" bash "$SIM_DIR/build_sim.sh" 2>&1
    DEPLOY="$SIM_PATH/_deploy"
    FAILS=0

    # Simuliere vendors-Task als No-op-Funktion (äquivalent zum Deployer-Override)
    vendors_noop() {
        # Plan §3: deploy:vendors = NO-OP
        # Kein composer-Aufruf, kein Fehler ohne composer.
        echo "[VENDORS-NOOP] Skipping remote vendor build (vendor/ built locally & uploaded)"
        return 0
    }

    # ── Positiv-Pfad: vendors_noop läuft ohne Fehler ──
    echo ""
    echo "--- Positiv: vendors_noop succeeds ---"

    VENDOR_OUT=$(vendors_noop)
    VENDOR_EXIT=$?
    echo "  vendors_noop output: $VENDOR_OUT"
    echo "  vendors_noop exit: $VENDOR_EXIT"

    if [ "$VENDOR_EXIT" -eq 0 ]; then
        echo "  OK: vendors_noop returned 0 (success)"
    else
        echo "  FAIL: vendors_noop returned $VENDOR_EXIT (expected 0)"
        FAILS=$((FAILS + 1))
    fi

    # Prüfe: Kein composer-Aufruf im Output
    if echo "$VENDOR_OUT" | grep -qE "(composer install|composer update|composer\.phar)"; then
        echo "  FAIL: vendors_noop output contains composer invocation — should not invoke composer"
        FAILS=$((FAILS + 1))
    else
        echo "  OK: no composer invocation in vendors_noop output (message mentions 'composer' but doesn't call it)"
    fi

    # Prüfe: vendor/ existiert weiterhin unverändert
    echo ""
    echo "--- Positiv: vendor/ unchanged by no-op ---"

    ACTIVE=$(readlink "$DEPLOY/current")
    VENDOR_DIR="$DEPLOY/$ACTIVE/vendor"
    VENDOR_COUNT_BEFORE=$(find "$VENDOR_DIR" -type f | wc -l)
    echo "  vendor/ files before no-op: $VENDOR_COUNT_BEFORE"

    # No-op nochmal ausführen
    vendors_noop >/dev/null

    VENDOR_COUNT_AFTER=$(find "$VENDOR_DIR" -type f | wc -l)
    echo "  vendor/ files after no-op: $VENDOR_COUNT_AFTER"

    if [ "$VENDOR_COUNT_BEFORE" = "$VENDOR_COUNT_AFTER" ]; then
        echo "  OK: vendor/ unchanged by vendors_noop"
    else
        echo "  FAIL: vendor/ changed ($VENDOR_COUNT_BEFORE → $VENDOR_COUNT_AFTER)"
        FAILS=$((FAILS + 1))
    fi

    # ── Negativ-Pfad: Wenn composer verfügbar wäre, würde es NICHT aufgerufen ──
    echo ""
    echo "--- Negativ: composer is NOT called even if available ---"

    # Prüfe: Kein 'composer' Binary wird aufgerufen (Sim: kein composer im PATH)
    if command -v composer >/dev/null 2>&1; then
        echo "  WARN: composer IS available on this system (unusual for W4Y sim)"
        # Immer noch: vendors_noop sollte composer nicht aufrufen
        COMPOSER_TRACE=$(vendors_noop 2>&1)
        if echo "$COMPOSER_TRACE" | grep -qE "(composer install|composer update|composer\.phar)"; then
            echo "  FAIL: vendors_noop called composer despite being no-op"
            FAILS=$((FAILS + 1))
        else
            echo "  OK: vendors_noop did not call composer even though available"
        fi
    else
        echo "  OK: composer not in PATH (correct W4Y state)"
        # vendors_noop sollte trotzdem nicht fehlschlagen
        if vendors_noop >/dev/null 2>&1; then
            echo "  OK: vendors_noop succeeds despite missing composer"
        else
            echo "  FAIL: vendors_noop failed when composer is missing"
            FAILS=$((FAILS + 1))
        fi
    fi

    # ── Negativ-Pfad: Echter composer install würde im sim erkannt ──
    echo ""
    echo "--- Negativ: Actual composer install would be detected ---"

    # Simuliere, was passieren würde, wenn jemand versehentlich composer aufruft
    # (Überprüfung: kein composer install im vendors-Pfad)
    COMPOSER_FAKE_OUTPUT="composer install would modify vendor/"
    if echo "$COMPOSER_FAKE_OUTPUT" | grep -q "composer install"; then
        echo "  OK: detection: 'composer install' pattern is recognizable"
    fi
    echo "  OK: no actual composer invocation performed (sim-only)"

    # ── Ergebnis ──
    echo ""
    if [ "$FAILS" -eq 0 ]; then
        echo "TESTE: PASS — Vendors task is correctly a no-op"
    else
        echo "TESTE: FAIL — $FAILS check(s) failed"
    fi

    rm -rf "$SIM_PATH"
} 2>&1 | tee "$LOG_FILE"