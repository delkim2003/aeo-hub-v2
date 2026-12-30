#!/bin/bash
# maintenance-watchdog.sh (G2, R4-Fund) — Weltweit installiert nach
# ~/bin/maintenance-watchdog.sh auf www94.world4you.com (PATCH-2026-11-17-001).
#
# Beendet einen HAENGENGEBLIEBENEN Wartungsmodus (z.B. Runner-Crash zwischen
# maintenance:on und maintenance:off). Laeuft alle 5 Min via crontab.
# Konservativ: laufende Deploys (deploy.lock < 30 Min) werden NICHT angefasst.
set -u

W=$(readlink -f "$HOME/web/_deploy/current" 2>/dev/null || true)
[ -n "$W" ] && [ -d "$W" ] || exit 0

DRUSH="$HOME/bin/php -d memory_limit=512M $W/vendor/drush/drush/drush.php"

# Wartungsmodus robust auslesen (state:get-Format ist instabil; LEBENDBEWEIS
# 17.11.2026: Drupal speichert den Wert hier als i:1; (int), nicht b:1; (bool)!
# Beide Formate matchen, sonst feuert der Watchdog nie.)
VAL=$($DRUSH sqlq "SELECT value FROM key_value WHERE collection='state' AND name='system.maintenance_mode'" 2>/dev/null | tr -d '\r\n' || true)
case "$VAL" in
  *b:1*|*i:1*) : ;;
  *) exit 0 ;;   # aus oder unbekannt -> nichts zu tun
esac

# P9: updatedb abgebrochen (DB halb migriert) -> Wartungsmodus ist Absicht.
[ -f "$HOME/web/_deploy/.dep/maintenance.hold" ] && exit 0

# Lock-Alters-Check: frischer Deploy laeuft -> Finger weg.
LOCK="$HOME/web/_deploy/.dep/deploy.lock"
NOW=$(date +%s)
AGE="kein Lock"
if [ -f "$LOCK" ]; then
  MT=$(stat -c %Y "$LOCK" 2>/dev/null || echo "$NOW")
  AGE=$(( NOW - MT ))
  if [ "$AGE" -lt 1800 ]; then
    exit 0   # Deploy laeuft noch (unter 30 Min)
  fi
fi

$DRUSH state:set system.maintenance_mode 0 >/dev/null 2>&1
echo "$(date -u +%FT%TZ) G2-Watchdog: Wartungsmodus automatisch beendet (Lock-Alter: ${AGE}s)"
