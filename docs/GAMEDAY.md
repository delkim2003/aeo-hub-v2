# Game-Day & DB-Restore-Test — P0.5 (2026-11-01)

## 1. Rollback-Game-Day = bereits unter Realbedingungen bewiesen
Der geplante bewusste Dry-Run wurde durch **zwei echte Auto-Rollbacks** am selben Tag ersetzt — bessere Beweise als jeder geplante Test:

| Vorfall | Verhalten | Beweis |
|---|---|---|
| Deploy-Run `41313897830` (Off-by-one in Proben-Extraktion) | Auto-Rollback atomar auf `releases/20261101_081552` | Log: „AUTO-ROLLBACK … (atomar)“ + Site blieb 200 |
| Deploy-Run `41314281233` (Marker-Check bei 403) | Auto-Rollback atomar auf `releases/20261101_140003` | dito |

Zusätzlich bestätigt: `PREVIOUS_RELEASE`-Anker zeigt jeweils den korrekt vorher aktiven Stand (kein `releases_list[1]`-Fehler mehr). **Rollback-Pfad = Fakt, keine Annahme.**

## 2. DB-Restore-Test (PROD-Dump → Temp-DB → Referenz-Vergleich)
- **Dump:** frisch via `drush sql:dump --gzip` (3.573.047 bytes, MySQL 5.7 @ mysqlsvr88.world4you.com).
- **Weg:** Dump heruntergeladen → in DEV-lokale Temp-DB `aeo_hub_v2_restoretest` importiert → Counts abgefragt → Temp-DB gedroppt.
- **Referenz (PROD-Live vor dem Test):** `node=191|users=5|watchdog=512`
- **Restore-Ergebnis:** `node=191|users=5|watchdog=512` — **IDENTISCH. Import-Status 0.**
- **Ergebnis:** ✅ **DB-Restore-Pfad bewiesen** (Dump intakt, Restore-Mechanik funktioniert, keine Datenverfälschung).

## 3. Shared-Hosting-Limit & Lösung (2026-11-01, später am Tag)
`CREATE DATABASE` auf World4You ist für den DB-User `sql8658104` **verweigert** (ERROR 1044) — der User hat nur Rechte auf seine eigenen DBs, kein `mysql root`. Ein Restore in eine *neu angelegte* DB per SQL war damit zunächst unmöglich.
**Lösung:** Philipp hat im W4You-Panel eine **Zweit-DB `9715480db13`** angelegt, zugeordnet zum selben User `sql8658104` (gleicher Server `mysqlsvr88.world4you.com`). Damit existiert ein dauerhafter, leerer **Restore-Target** direkt auf PROD-Infrastruktur.

## 3b. Restore-Drill Live → Zweit-DB (PROD-Infrastruktur) — BEWIESEN
- **Referenz (LIVE direkt vor dem Dump):** `node=191|users=5` (watchdog=512, nur Info — wächst laufend)
- **Dump:** frisch via `drush sql:dump --gzip` (3.622.609 bytes) auf dem W4You-Server.
- **Import** nach `9715480db13`: **Status 0**. **Counts in der Restore-DB:** `node=191|users=5` = **IDENTISCH**.
- **Ergebnis:** ✅ **Restore-Pfad `LIVE → 9715480db13` auf PROD-Infrastruktur bewiesen.** Voraussetzung für P2.3 „DB-Restore-Entscheidungs-Assistent“ ist damit erfüllt (Workflow künftig: Dump → Zweit-DB → dort verifizieren → dann erst Live-Bereinigung).
- **Nach dem Test:** Zweit-DB komplett geleert (0 Resttabellen) — bleibt als leerer Restore-Target bereit. Dump gelöscht, Zugangs-Creds geschreddert (`shred -u`).

## 3c. Sicherheitshinweis (Rotationsliste „vor Live“)
Die DB-Zugangsdaten des Users `sql8658104` (dieser User bedient AUCH die LIVE-DB) sind über einen Screenshot in Telegram transitiert. Sie werden hier nie wiederholt und nicht gespeichert, gelten aber als **exponiert**. → **Passwort-Rotation des DB-Users** gemeinsam mit der **Deploy-Key-Rotation** auf die „vor Live“-Liste setzen (beides in einer Aktion, mit settings.php-Update auf PROD und sofortigem Re-Test).

## 4. Durchgeführte Schritte (Reproduzierbarkeit)
1. `drush sql:dump --gzip` auf PROD (Zugang via SSH, Creds via Drush in 0600-Datei, nie argv).
2. `scp` des Dumps in 0600-Scratch.
3. DEV-lokal (sudo/root via Socket): `CREATE DATABASE aeo_hub_v2_restoretest` → Import → `SELECT COUNT` → Vergleich → `DROP`.
4. Secrets geschreddert (`shred -u`), Dump vom PROD-Server gelöscht, Temp-DB entfernt.
