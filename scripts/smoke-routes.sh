#!/usr/bin/env bash
# ============================================================
# AEO Hub V2 — SMOKE-TEST: alle öffentlichen Routen (Gate G3)
# Nutzung:  scripts/smoke-routes.sh [BASE_URL]
# Default:  http://100.93.250.103
# Exit:     0 = alle Routen OK, 1 = mind. eine Route fehlerhaft
# ============================================================
set -uo pipefail

BASE_URL="${1:-http://100.93.250.103}"
FAIL=0

ROUTES=(
  "/de"
  "/de/produkte"
  "/de/produkte/alle"
  "/de/faq"
  "/de/videos"
  "/de/autoren"
  "/de/contact"
  "/de/user/login"
  "/de/blog"
)

echo "── Smoke-Test gegen ${BASE_URL} ──"
for r in "${ROUTES[@]}"; do
  code=$(curl -sL -o /dev/null -w "%{http_code}" --max-time 8 "${BASE_URL}${r}")
  if [ "${code}" = "200" ] || [ "${code}" = "403" ]; then
    echo "  ✅ ${code}  ${r}"
  else
    echo "  ❌ ${code}  ${r}"
    FAIL=1
  fi
done

if [ "${FAIL}" -eq 0 ]; then
  echo "🟢 SMOKE OK — alle ${#ROUTES[@]} Routen erreichbar"
  exit 0
else
  echo "🔴 SMOKE FEHLGESCHLAGEN — Route(n) nicht OK, STOPP"
  exit 1
fi
