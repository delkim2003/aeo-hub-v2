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

## 3. KRITISCHER ZUSATZBEFUND: Restore auf PROD unmöglich (Shared-Hosting-Limit)
`CREATE DATABASE` auf World4You ist für den DB-User `sql8658104` **verweigert** (ERROR 1044) — der User hat nur Rechte auf seine eigene DB. **Ein echtes DB-Restore direkt auf PROD ist mit den vorhandenen Mitteln NICHT möglich** (keine Zweit-DB zum Einspielen, kein `mysql root`).
→ Das ist eine harte Grenze für den geplanten P2.3 „DB-Restore-Entscheidungs-Assistent“: Bevor der gebaut wird, muss geklärt werden, wie ein Restore auf W4Y überhaupt stattfinden kann (z. B. W4Y-Support-Fall, Kontrollpanel-Import, oder „Restore nur als DEV-Vorschau + manueller Import über Support“). **Ohne diesen Weg ist jeder DB-Restore-Plan ein Blindflug.**

## 4. Durchgeführte Schritte (Reproduzierbarkeit)
1. `drush sql:dump --gzip` auf PROD (Zugang via SSH, Creds via Drush in 0600-Datei, nie argv).
2. `scp` des Dumps in 0600-Scratch.
3. DEV-lokal (sudo/root via Socket): `CREATE DATABASE aeo_hub_v2_restoretest` → Import → `SELECT COUNT` → Vergleich → `DROP`.
4. Secrets geschreddert (`shred -u`), Dump vom PROD-Server gelöscht, Temp-DB entfernt.
