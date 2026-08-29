#!/usr/bin/env bash
# ============================================================
# AEO Hub V2 — QA-GATE G0–G3 (Endphasen-Pipeline)
#
# Läuft VOR JEDEM Commit / Build. Ein Roter Gate = STOPP.
#
#   G0  PRE-BUILD : Working Tree sauber (nur erlaubte Stitch-Ordner)
#                   + php -l auf geänderte .php
#   G2  POST-BUILD: drush cr + config:status synchron
#   G3  SMOKE     : alle öffentlichen Routen (smoke-routes.sh)
#
# Nutzung: scripts/qa-gate.sh [BASE_URL]
# Exit:    0 = GATES GRÜN, 1 = GATES ROT
# ============================================================
set -uo pipefail

PROJECT_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
WEB="${PROJECT_ROOT}/web"
DRUSH="${PROJECT_ROOT}/vendor/bin/drush"
BASE_URL="${1:-http://100.93.250.103}"
FAIL=0

pass() { echo "  ✅ $1"; }
fail() { echo "  ❌ $1"; FAIL=1; }

echo "═══════════ G0: PRE-BUILD (Working Tree) ═══════════"

# Untracked außerhalb der erlaubten Stitch-Design-Ordner = STOPP
UNTRACKED=$(cd "${PROJECT_ROOT}" && git status --porcelain | grep '^??' | grep -v '^?? 01_Design/stitch_watercraft/' || true)
if [ -n "${UNTRACKED}" ]; then
  fail "Untracked außerhalb 01_Design/stitch_watercraft/:"
  echo "${UNTRACKED}"
else
  pass "Working Tree sauber (nur erlaubte Stitch-Design-Ordner)"
fi

# PHP-Lint auf geänderte .php-Dateien
CHANGED_PHP=$(cd "${PROJECT_ROOT}" && git diff --name-only HEAD -- '*.php' | grep -v '^web/core/')
if [ -n "${CHANGED_PHP}" ]; then
  PHP_ERR=0
  while IFS= read -r f; do
    if ! php -l "${PROJECT_ROOT}/${f}" >/dev/null 2>&1; then
      fail "php -l FEHLER: ${f}"
      PHP_ERR=1
    fi
  done <<< "${CHANGED_PHP}"
  [ "${PHP_ERR}" -eq 0 ] && pass "php -l: $(echo "${CHANGED_PHP}" | grep -c .) geänderte Datei(en) OK"
else
  pass "Keine geänderten .php-Dateien"
fi

echo "═══════════ G2: POST-BUILD (Drupal-Status) ═══════════"

if [ -x "${DRUSH}" ]; then
  if "${DRUSH}" --root="${WEB}" cr >/dev/null 2>&1; then
    pass "drush cr"
  else
    fail "drush cr"
  fi
  CFG_DIFF=$("${DRUSH}" --root="${WEB}" config:status --format=string 2>/dev/null | grep -cE "Different|Missing" || true)
  if [ "${CFG_DIFF}" -gt 0 ]; then
    fail "config:status — ${CFG_DIFF} Abweichung(en) (Different/Missing)"
    "${DRUSH}" --root="${WEB}" config:status 2>/dev/null | head -10
  else
    pass "config:status: synchron"
  fi
else
  fail "drush nicht gefunden: ${DRUSH}"
fi

echo "═══════════ G3: SMOKE (alle Routen) ═══════════"

if bash "${PROJECT_ROOT}/scripts/smoke-routes.sh" "${BASE_URL}" >/tmp/aeo-smoke.out 2>&1; then
  pass "Smoke: alle Routen OK"
else
  fail "Smoke: Routen-Fehler — siehe /tmp/aeo-smoke.out"
  cat /tmp/aeo-smoke.out
fi

echo ""
echo "═══════════════════════════════════════════════"
if [ "${FAIL}" -eq 0 ]; then
  echo "🟢 GATES GRÜN — Commit/Build freigegeben"
  exit 0
else
  echo "🔴 GATES ROT — STOPP. Fix zuerst, dann Gates erneut."
  exit 1
fi
