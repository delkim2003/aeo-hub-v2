#!/bin/bash
# check-settings-drift.sh (PATCH-2026-11-23-002)
# Vergleicht die LIVE-settings.php der PROD (Symlink -> _deploy/shared/.../settings.php,
# ueberlebt alle Releases, chmod 444) gegen das Repo-Template deploy/settings.prod.redacted.php.
# Secrets werden lokal redigiert (Temp 0600 + shred) — sie wandern nie ins Repo.
# Exit 0 = kein Drift, Exit 1 = Drift (Diff oben).
set -euo pipefail
cd "$(dirname "$0")/.."

KEY="$HOME/.ssh/hermes_deploy_rsa"
HOST="ftp9715480@www94.world4you.com"
TMP=$(mktemp /tmp/settings_live.XXXXXX)
chmod 600 "$TMP"
trap 'shred -u "$TMP" "${TMP}.redacted" 2>/dev/null || rm -f "$TMP" "${TMP}.redacted"' EXIT

ssh -o IdentitiesOnly=yes -o BatchMode=yes -i "$KEY" "$HOST" \
  'cd ~/web && cat "$(readlink -f web/sites/default/settings.php)"' 2>/dev/null > "$TMP"

python3 deploy/redact_settings.py "$TMP" "${TMP}.redacted"

if diff -u deploy/settings.prod.redacted.php "${TMP}.redacted"; then
  echo "SETTINGS-DRIFT: KEINE (live == deploy/settings.prod.redacted.php, redigiert)"
else
  echo "SETTINGS-DRIFT: GEFUNDEN — Diff oben. Nach Pruefung Template in Git nachziehen."
  exit 1
fi
