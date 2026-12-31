#!/bin/bash
# PATCH-2026-11-17-001 [PATCH] — G2: Wartungsmodus-Watchdog auf PROD
# Target: cron + ~/bin (www94.world4you.com)
# Risk: LOW | Rollback: crontab-Zeile entfernen + ~/bin/maintenance-watchdog.sh loeschen
# Downtime: keine
set -euo pipefail

PATCH_ID="PATCH-2026-11-17-001"
echo "=== APPLYING: $PATCH_ID ==="
echo "Timestamp: $(date -u +%Y-%m-%dT%H:%M:%SZ)"

echo "--- Pre-check ---"
[ -d "$HOME/web/_deploy" ] || { echo "FEHLER: ~/web/_deploy fehlt"; exit 1; }
command -v crontab >/dev/null || { echo "FEHLER: kein crontab"; exit 1; }

echo "--- Backup ---"
mkdir -p "$HOME/backups"
crontab -l > "$HOME/backups/crontab.$(date +%Y%m%d_%H%M%S).bak" 2>/dev/null || true
echo "crontab gesichert nach ~/backups/"

echo "--- Apply ---"
cp "$HOME/bin/maintenance-watchdog.sh" "$HOME/bin/maintenance-watchdog.sh.bak.$(date +%Y%m%d_%H%M%S)" 2>/dev/null || true
chmod 700 "$HOME/bin/maintenance-watchdog.sh"

# Idempotente Crontab-Zeile (kein Duplikat bei Re-Run)
if grep -q 'maintenance-watchdog.sh' < <(crontab -l 2>/dev/null); then
  echo "crontab-Zeile existiert bereits"
else
  ( crontab -l 2>/dev/null; echo '*/5 * * * * $HOME/bin/maintenance-watchdog.sh >> $HOME/logs/maintenance-watchdog.log 2>&1' ) | crontab -
  echo "crontab-Zeile installiert"
fi
mkdir -p "$HOME/logs"

echo "--- Verify ---"
crontab -l | grep 'maintenance-watchdog.sh'
"$HOME/bin/maintenance-watchdog.sh" && echo "Watchdog-Dry-Run OK (Wartungsmodus aus -> nichts zu tun)"
echo "=== PATCH $PATCH_ID COMPLETE ==="
