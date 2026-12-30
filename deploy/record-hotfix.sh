#!/usr/bin/env bash
# =============================================================================
# record-hotfix.sh — Erfasst manuelle scp/rsync-Hotfixes in der Patch-Historie
# (aeo_deploy_log).
#
# WARUM: patch:record laeuft NUR bei Pipeline-Deploys (gh workflow deploy).
# Manuelle Hotfixes (scp direkt auf PROD) liessen bisher keine Spur in der
# Patch-Historie — Luecke, siehe PATCH-2026-12-23-001..005 (Nachtraege).
#
# AUFRUF:
#   deploy/record-hotfix.sh PATCH-2026-12-23-006 8967611 "buttons use hub accent"
#
# Argumente:
#   $1  Patch-Nummer  (PATCH-YYYY-MM-DD-NNN)
#   $2  Git-Commit    (kurzer oder langer SHA)
#   $3  Kurzbeschreibung (OHNE Leerzeichen oder in Anfuehrungszeichen!)
#
# HINWEIS Shell-Quote-Falle: $3 mit Leerzeichen NUR in "..." uebergeben,
# sonst splittet die Shell das Argument (adh:record sieht dann 'offset' o.ae.).
# =============================================================================
set -euo pipefail

PATCH="${1:?Patch-Nummer fehlt (PATCH-YYYY-MM-DD-NNN)}"
COMMIT="${2:?Git-Commit fehlt}"
NOTE="${3:?Kurzbeschreibung fehlt}"

# SSH-Ziel + Drush-Env (identisch zu deploy.php / gen_uli.sh)
# Host-Key: kein Known-Hosts-File im Repo. Gilt das lokale ~/.ssh/known_hosts;
# fehlt der Eintrag, bricht ssh ab (Key pruefen und einmalig eintragen).
SSH_KEY="$HOME/.ssh/hermes_deploy_rsa"
SSH_HOST="ftp9715480@www94.world4you.com"
REMOTE_ROOT="/home/.sites/660/site9715480/web/_deploy/current"

# NOTE: in Anfuehrungszeichen fuer remote, Leerzeichen erlaubt.
# Ausgabe erst sammeln: ein ssh-/drush-Fehler bricht via set -e sichtbar ab.
if ! OUT="$(ssh -i "$SSH_KEY" -o ConnectTimeout=15 -o StrictHostKeyChecking=yes "$SSH_HOST" \
  "export PATH=\"\$HOME/bin:\$PATH\" PHP_INI_SCAN_DIR=\"\$HOME/.cl.selector:/opt/alt/php85/link/conf\"; \
   cd $REMOTE_ROOT && ~/bin/php -d memory_limit=512M vendor/drush/drush/drush.php adl:record \
     --patch=$PATCH --status=deployed --commit=$COMMIT --by=watercraftagent \
     --note=\"$NOTE\" 2>&1")"; then
  printf '%s\n' "$OUT" >&2
  echo "FEHLER: adl:record auf PROD fehlgeschlagen." >&2
  exit 1
fi
# Nur Anzeige-Filter: kein Treffer ist kein Fehler.
printf '%s\n' "$OUT" | grep -iE 'gespeichert|error|fail' || true

echo "Fertig. Read-Back:"
OUT="$(ssh -i "$SSH_KEY" -o ConnectTimeout=15 -o StrictHostKeyChecking=yes "$SSH_HOST" \
  "export PATH=\"\$HOME/bin:\$PATH\" PHP_INI_SCAN_DIR=\"\$HOME/.cl.selector:/opt/alt/php85/link/conf\"; \
   cd $REMOTE_ROOT && ~/bin/php -d memory_limit=512M vendor/drush/drush/drush.php sqlq \
     \"SELECT patch_number, git_commit FROM aeo_deploy_log ORDER BY id DESC LIMIT 1\"")"
# stderr bleibt sichtbar; der Filter entfernt nur SSH-Hinweise aus stdout.
printf '%s\n' "$OUT" | grep -vE 'quantum|decrypt|openssh|upgraded|WARNING' || true
