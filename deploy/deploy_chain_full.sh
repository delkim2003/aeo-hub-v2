#!/bin/bash
# Canonical copy - lives in repo per audit P17.
# Deploy-Kette aeo-hub-v2: PRE-CHECK config:status -> Push -> CI-Watch ->
# Deploy-Dispatch -> Deploy-Watch. Rekonstruiert 29.12.2026 (Scratch-Pruning
# hatte deploy_chain_durchgangc.sh geloescht - Kopie liegt jetzt im Skill).
set -e
cd /mnt/projekte/aeo-hub-v2
SSH="ssh -i /home/philipp/.ssh/hermes_deploy_rsa -o IdentitiesOnly=yes -o BatchMode=yes ftp9715480@www94.world4you.com"

echo "=== 1. PRE-CHECK config:status PROD ==="
R=""
for i in 1 2 3; do
  # drush schreibt [notice]-Meldungen auf STDERR - 2>&1 ist Pflicht, sonst leer.
  R=$($SSH 'cd ~/web/_deploy/current && ~/bin/php -d memory_limit=512M vendor/drush/drush/drush.php --root=$PWD/watercrafthub config:status' 2>&1) && break
  echo "PRE-CHECK-Versuch $i fehlgeschlagen, retry..."
  sleep 10
done
echo "$R" | tail -1
case "$R" in
  *"No differences"*) echo "PRE-CHECK OK" ;;
  *) echo "PRE-CHECK FEHLGESCHLAGEN. Rohausgabe:"; echo "$R"; exit 1 ;;
esac

echo "=== 2. PUSH ==="
git push
HEAD_SHA=$(git rev-parse HEAD)
echo "HEAD_SHA=$HEAD_SHA"

echo "=== 3. CI-RUN suchen ==="
CI_ID=""
for i in 1 2 3 4 5 6; do
  echo "Warte auf CI-Run ($i)..."
  CI_ID=$(gh run list --branch master --workflow=ci.yml --limit 3 --json databaseId,headSha --jq "[.[] | select(.headSha==\"$HEAD_SHA\")] | .[0].databaseId // empty")
  [ -n "$CI_ID" ] && break
  sleep 15
done
[ -n "$CI_ID" ] || { echo "KEIN CI-RUN GEFUNDEN"; exit 1; }
echo "CI_ID=$CI_ID"

echo "=== 4. CI warten ==="
gh run watch "$CI_ID" --exit-status --interval 30 >/dev/null 2>&1 || { echo "CI FAILED"; exit 1; }
echo "CI-Conclusion=success"

echo "=== 5. DEPLOY dispatch ==="
# Juengsten Deploy-Run dieses SHA VOR dem Dispatch merken, damit ein alter Lauf
# desselben Commits nicht als der neue gilt.
dep_run_for_sha() {
  gh run list --workflow=deploy-releases.yml --limit 10 --json databaseId,headSha --jq "[.[] | select(.headSha==\"$HEAD_SHA\")] | .[0].databaseId // empty"
}
OLD_DEP_ID=$(dep_run_for_sha)
gh workflow run deploy-releases.yml -f confirm=deploy
DEP_ID=""
for i in 1 2 3 4 5 6; do
  echo "Warte auf Deploy-Run ($i)..."
  sleep 15
  DEP_ID=$(dep_run_for_sha)
  [ -n "$DEP_ID" ] && [ "$DEP_ID" != "$OLD_DEP_ID" ] && break
  DEP_ID=""
done
[ -n "$DEP_ID" ] || { echo "KEIN DEPLOY-RUN FUER $HEAD_SHA GEFUNDEN"; exit 1; }
echo "DEP_ID=$DEP_ID"

echo "=== 6. DEPLOY warten ==="
gh run watch "$DEP_ID" --exit-status --interval 30 >/dev/null 2>&1 || { echo "DEPLOY FAILED"; exit 1; }
echo "DEPLOY-Conclusion=success"

echo "=== 7. LIVE-SMOKE (HTTP + Watchdog) ==="
for u in "/teamer-anmeldung/" "/user/login"; do
  c=$(curl -sL -o /dev/null -w "%{http_code}" --max-time 25 "https://www.watercraft-fishing.com$u") || true
  echo "$c $u"; [ "$c" = "200" ] || { echo "SMOKE FAILED: $u"; exit 1; }
done
for u in "/teamer/challenges" "/teamer/credits"; do
  c=$(curl -s -o /dev/null -w "%{http_code}" --max-time 25 "https://www.watercraft-fishing.com$u") || true
  echo "$c $u (403=Beta-Gate OK)"; [ "$c" = "403" ] || { echo "SMOKE FAILED: $u"; exit 1; }
done
E=$($SSH 'cd ~/web/_deploy/current && ~/bin/php -d memory_limit=512M vendor/drush/drush/drush.php --root=$PWD/watercrafthub ev "echo \Drupal::database()->query(\"SELECT COUNT(*) FROM watchdog WHERE severity <= 3 AND timestamp > UNIX_TIMESTAMP() - 1800\")->fetchField();"' 2>/dev/null | tail -1)
# Report only, kein Abbruch.
case "$E" in
  ''|*[!0-9]*) E="unbekannt"; echo "WARNUNG: Watchdog-Abfrage fehlgeschlagen" ;;
  0) ;;
  *) echo "WARNUNG: $E Watchdog-Fehler (severity <= 3) in den letzten 30 Minuten" ;;
esac
echo "watchdog_errors_30min=$E"
echo "KETTE ERFOLGREICH: CI=$CI_ID DEP=$DEP_ID SMOKE=OK watchdog_errors_30min=$E"
