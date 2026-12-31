# RUNBOOK — AEO Hub V2 (Capistrano-Pipeline)

Operateur-Handbuch für die Release-Pipeline (`deploy-releases.yml` + `deploy/deployer/deploy.php`).
Stand 30.12.2026. **Einzige Quelle** für Deploy und Betrieb; `README.md` und
`deploy/deployer/DEPLOYER.md` verweisen hierher.
PROD: PHP-CLI 8.5 (`~/bin/php`), MariaDB 10.11.

## Pre-Deploy-Checkliste (VOR jedem Deploy)

0. **Config-Export (PFLICHT seit Weg B, 22.12.2026):** `drush cex` auf PROD ausführen
   und die geänderten `config/sync/*.yml` ins Repo committen + pushen. Sonst überschreibt
   `config:import` beim Deploy UI-Änderungen mit dem Repo-Stand. `config:drift_check` bricht
   VOR dem Switch ab, wenn der `cex` fehlt — er erkennt aber NICHT, ob der Export auch
   committed wurde.
1. CI des Deploy-SHA **grün** (G0 blockt sonst) — kein „pushen und in der CI reparieren".
2. Settings-Drift: `bash deploy/check-settings-drift.sh` muss „KEINE" melden.
   Bei Drift: Template `deploy/settings.prod.redacted.php` nachziehen, committen, CI abwarten.
   PROD `settings.php` ist Symlink auf `shared/…/settings.php` (chmod 444) — nie überschreiben!
3. Quota-Kontrolle (Quota-Vorfall 12.12.2026): max **3 Releases** + max **5 DB-Dumps**.
   `ls -dt ~/web/_deploy/releases/*/ | wc -l` und `ls ~/backup_web_pre_*.sql | wc -l` —
   bei Überbelegung vorab aufräumen (nur lokal gesicherte Dumps löschen!).
4. Deployer-Lock: `test -f ~/web/_deploy/.dep/deploy.lock` → bei Stale-Lock `rm -f` (nur ohne laufenden dep-Prozess).
5. Shared-Files prüfen (G5): `shared/watercrafthub/sites/default/{settings.php,services.yml,.env}` existieren + nicht leer.
6. SSH-Weg: direkt (`ftp9715480@www94.world4you.com`) — bei Timeout Fallback Jump-Host `carp24`
   (`ProxyCommand ssh -p 2222 philipp@46.225.98.79 nc %h %p`, DEPLOY_KNOWN_HOSTS in GitHub Secrets).
7. DB-Dump manuell ziehen (zusätzlich zum Pipeline-G7): `drush sql:dump --result-file=~/backup_web_pre_$(date +%Y%m%d_%H%M%S).sql`.

## Normal-Deploy

1. CI des Commits muss GRÜN sein (G0 blockt sonst).
2. GitHub → Actions → "Deploy Release (Capistrano)" → Run workflow, Feld `confirm` = `deploy`.
   Nur `master` wird akzeptiert (G1b).
3. Ablauf im Lauf verfolgen: G1 SHA-Log → G0 CI-Gate → Build → rsync → `drush:deploy`
   (updb + Assertion + cim + cr) → `probe:post` → Cleanup. Grün = alle Proben bestanden.

## Deploy per Kette (`deploy/deploy_chain_full.sh`)

Dieselbe Pipeline, vom DEV-Server aus in einem Lauf: `bash deploy/deploy_chain_full.sh`
(Repo-Pfad und SSH-Key sind im Skript fest eingetragen). Vorher committen; das Skript pusht selbst.

1. `config:status` auf PROD muss „No differences“ melden (3 Versuche), sonst Abbruch vor dem Push.
2. `git push`, dann auf den CI-Lauf dieses SHA warten (muss grün sein).
3. `deploy-releases.yml` mit `confirm=deploy` starten und auf das Ergebnis warten
   (Ablauf im Lauf: `deploy/deployer/deploy.php`).
4. Live-Smoke auf `www`: `/teamer-anmeldung/` und `/user/login` = 200, `/teamer/challenges`
   und `/teamer/credits` = 403.
5. Watchdog-Fehler (severity <= 3) der letzten 30 Minuten: nur Warnung, kein Abbruch.

## Rollback

- **Automatisch** (bei jedem Fehlschlag): `rollback`-Task schaltet atomar auf den
  gemerkten Stand (`PREVIOUS_RELEASE`-Datei neben dem Symlink) zurück, setzt
  `BAD_RELEASE`-Marker in das gescheiterte Release, räumt die Lock-Datei (auch bei
  Teilfehlern), schaltet Wartungsmodus aus.
- **Manuell:** `tools/vendor/bin/dep rollback production -f deploy/deployer/deploy.php`
  (lokal aus dem Repo-Root; braucht SSH-Zugang).
- **Notfall ohne Anker** („KEIN voriges Release!"):
  1. `ls -t ~/web/_deploy/releases/` — letztes Release OHNE `BAD_RELEASE`-Marker suchen.
  2. Atomar schalten: `cd ~/web/_deploy && ln -s releases/<gut> current.new && mv -T current.new current`
  3. `cd ~/web/_deploy/current && ~/bin/php -d memory_limit=512M vendor/drush/drush/drush.php cr`
  4. Proben von Hand: `/de` aller **vier** Hubs (www/boilies/tackle/schnuere) gegen `deploy/probe-expectations.txt` prüfen.

## Bekannte Zustände & Handgriffe

| Zustand | Bedeutung | Handlung |
|---------|-----------|----------|
| `.dep/deploy.lock` vorhanden, kein dep-Prozess | Lock-Remnant nach Abbruch (Kill/Timeout) | `rm -f ~/web/_deploy/.dep/deploy.lock` (NUR wenn kein `dep`-Prozess läuft!) |
| `BAD_RELEASE` in einem Release | Dieser Lauf ist fehlgeschlagen; Anker-Ziel wurde aktiviert | Release stehen lassen (Forensik), Rotation löscht es irgendwann |
| `PREVIOUS_RELEASE` = `NO_PREVIOUS_RELEASE` | Erst-Deploy oder Disaster Recovery (kein Symlink beim Start) | Kein automatisches Rollback-Ziel vorhanden — Notfall-Ablauf oben |
| Watchdog-Warning im Lauf | Neue severity≤3-Einträge seit Deploy | `drush watchdog:show --type=php` — bewusst KEIN Auto-Rollback, manuell bewerten |
| „SHARED-FILE(s) fehlen oder sind leer" | `shared/settings.php` / `services.yml` / `.env` fehlen | Dateien manuell in `~/web/_deploy/shared/…` anlegen (Betriebsdaten, nie aus dem Repo) |

## Manuelle Hotfixes in der Patch-Historie erfassen

Ausnahmefall, kein Deploy-Weg: Deploys laufen nur ueber die Pipeline. Das naechste Release
wird aus dem Repo gebaut, ein Hotfix muss also auch committet werden.

`patch:record` laeuft NUR bei Pipeline-Deploys (`gh workflow run deploy-releases.yml`).
Manuelle Hotfixes (scp direkt auf PROD) hinterlassen sonst **keine Spur** in
`aeo_deploy_log` (Luecke, siehe PATCH-2026-12-23-001..005 = manuelle Nachtraege).

Nach jedem manuellen scp/rsync-Hotfix daher **einmal** erfassen:

```bash
deploy/record-hotfix.sh PATCH-2026-12-23-006 8967611 "buttons use hub accent"
```

Das Skript ruft `drush adl:record` auf PROD auf und zeigt den Read-Back des
letzten Eintrags. Patch-Nummer fortlaufend je Tag vergeben (…-001, -002).
Shell-Quote-Falle: Beschreibung mit Leerzeichen nur in Anfuehrungszeichen.

## Erst-Deploy / Disaster Recovery

1. `~/web/_deploy/{releases,shared}` anlegen.
2. Shared-Dateien anlegen (Pfade relativ zu `shared/`, inkl. `watercrafthub/`-Prefix — R4-Fund D1):
   `shared/watercrafthub/sites/default/settings.php`, `shared/watercrafthub/sites/default/services.yml`,
   `shared/watercrafthub/sites/default/.env` (G5 gate prüft Existenz + Nicht-Leer vor dem Verlinken).
3. `shared/watercrafthub/pub/` anlegen (Upload-Verzeichnis).
4. Deploy wie oben starten.

## Rollback & DB (R4-Fund G1)

Ein Rollback (Auto via `deploy:failed` oder manuell via `dep rollback`) tauscht **nur den Code**. Die DB bleibt auf dem neuesten Stand:

- **Additive Schema-Updates** (neue Spalten/Tabellen via `hook_update_N`): alter Code gegen neue DB ist meist unkritisch — **kein Restore nötig**.
- **Destructive Updates** (Spalten entfernen, Typ-Wechsel) + sichtbare SQL-Fehler: dann pre-Deploy-Dump manuell einspielen. Der laufende `deploy:failed`/`rollback`-Output zeigt das passende Kommando mit dem neuesten Pipeline-Dump `~/backup_web_pre_<JJJJMMTT_HHMMSS>.sql`. Vorher den IST-Stand als `~/backup_web_ist_<ts>.sql` sichern (Ablauf: `deploy/deployer/runbook.md` §5).
- **Auto-Restore ist bewusst kein Default:** im Wartungsfenster geschriebene Daten (Shopify-Webhooks, Cron) würden mit dem Dump überschrieben. Restore = bewusste Einzelentscheidung.

### Config nach Rollback

Ohne DB-Updates importiert der Rollback die alte Config selbst. Mit DB-Updates, bei unbekanntem
Stand oder wenn der Import fehlschlaegt, blockiert `config:drift_check` den Fix-Deploy. Dann auf PROD:

```
cd ~/web/_deploy/current
~/bin/php vendor/drush/drush/drush.php config:status
~/bin/php vendor/drush/drush/drush.php config:import   # Liste vor dem Bestaetigen pruefen
~/bin/php vendor/drush/drush/drush.php cr
```

Achtung: Der Import ueberschreibt UI-Aenderungen seit dem Deploy und entfernt neu angelegte Felder
bzw. Module samt Daten. Vor einem manuellen `dep rollback` eines erfolgreichen Deploys zuerst
`config:status` pruefen.

### updatedb abgebrochen (Wartungsmodus bleibt an)

Marker `~/web/_deploy/.dep/maintenance.hold`: DB halb migriert, der Watchdog laesst den Wartungsmodus an.
Entweder den Fix deployen (ein erfolgreicher Deploy entfernt den Marker) oder den Dump des
ABGEBROCHENEN Laufs einspielen (nicht den eines spaeteren Versuchs, `deploy/deployer/runbook.md` §5)
und danach:

```
rm -f ~/web/_deploy/.dep/maintenance.hold
cd ~/web/_deploy/current && ~/bin/php vendor/drush/drush/drush.php state:set system.maintenance_mode 0
```

## Notfall: Wartungsmodus hängt (R4-Fund G2)

Vorher prüfen: existiert `.dep/maintenance.hold`, gilt der Abschnitt „updatedb abgebrochen“ oben.

Stirbt der Deploy-Prozess zwischen `maintenance:on` und `maintenance:off` (Runner-Abbruch, ssh-Timeout), bleibt PROD im Wartungsmodus (503). Erkennung: Run-Watcher meldet den fehlgeschlagenen Run (≤10 Min). Sofort-Maßnahme per SSH:

```
W=$(readlink -f ~/web/_deploy/current)
~/bin/php "$W/vendor/drush/drush/drush.php" state:set system.maintenance_mode 0
```

## Nightly/Plan-Laeufe

GitHub startet `schedule`-Workflows nur nach Verfuegbarkeit, nicht puenktlich. Gemessen
25.-31.12.2026: Start rund **7-9 Stunden nach** der Cron-Zeit.

| Workflow | Cron (UTC) | Manuell ausloesen |
|----------|-----------|-------------------|
| `drupal-security-review.yml` | taeglich 03:33 | `gh workflow run drupal-security-review.yml` |
| `dependency-audit.yml` | taeglich 04:17 | `gh workflow run dependency-audit.yml` |
| `scorecard.yml` | montags 05:30 | `gh workflow run scorecard.yml` |

- Ein am Morgen noch fehlender Lauf ist kein Fehler. Die Cron-Zeiten bleiben unveraendert.
- Run-Watcher/Heartbeat sichtet die Laeufe regelmaessig; Stand selbst pruefen mit
  `gh run list --event schedule --limit 10`.
- Wird ein Ergebnis zu einer festen Zeit gebraucht, den Workflow manuell ausloesen.

## Proben & Spezifikation

- Erwartungen (Pfade, Content-Marker, Hub-Codes): `deploy/probe-expectations.txt` — **Single Source**.
  Änderungen dort wirken direkt auf `probe:post`; Konsistenz sichert `deploy/sim/tests/T13`.
- Umfang: **9 `path`-Einträge × 4 Hubs = 36 Checks** (`/de` steht zweimal drin, dazu `/produkte
  /produkte/alle /llms.txt /robots.txt /sitemap.xml /teamer-anmeldung/ /user/login`).
- `/teamer-anmeldung/` und `/user/login` sind `public`: zwingend 200 auf allen Hubs. Insgesamt
  mindestens 8 echte 200er mit Marker-Check, sonst schlägt die Probe fehl.
- **Mehrere Marker pro Pfad** möglich (seit 22.12.2026) — alle müssen im Body vorkommen
  (z. B. `/de` → `<main` + `application/ld+json` = Content + JSON-LD-Generierung).
- Proben laufen VOM RUNNER (GitHub) gegen PROD; 403 = Beta-Gate (by Design, anonym).
  Marker-Check nur bei HTTP 200. Transiente 000/5xx: 3 Versuche (Vorfall 26.11.).

## Config: kein Auto-Sync

Der Deploy exportiert und pusht **keine** Config (Auto-Sync entfernt am 22.12.2026).
UI-Änderungen vor dem Deploy selbst exportieren und committen (Pre-Deploy-Checkliste, Schritt 0).

## Post-Deploy-Checks (nach grünem Lauf)

1. `revisions.log`: letzte Zeile muss `deployed` + SHA + Dauer zeigen.
2. Watchdog-Diff: `drush watchdog:show --type=php` — keine neuen severity≤3 (manuell bewerten, kein Auto-Rollback).
3. Quota-Nachkontrolle: Cleanup hat alten Release + Pre-Dump rotiert (max 3/5).
4. Wartungsmodus aus: `drush state:get system.maintenance_mode` → 0 (Read-Back! siehe Notfall unten).
5. Bei Core/Module-Updates zusätzlich: `drush updatedb:status` → 0 pending, Entity-ChangeList leer,
   body-/JSON-LD-Read-Back (siehe `deploy/post-deploy-seo-check.sh`).

## Audit-Log

Jeder Lauf (Erfolg, Rollback, Failure) schreibt eine Zeile nach
`~/web/_deploy/revisions.log` (Status `deployed` / `rolled_back` / `failed`, SHA, Dauer).
