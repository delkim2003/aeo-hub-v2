# RUNBOOK — AEO Hub V2 (Capistrano-Pipeline)

Operateur-Handbuch für die Release-Pipeline (`deploy-releases.yml` + `deploy/deployer/deploy.php`).
Stand 16.11.2026.

## Normal-Deploy

1. CI des Commits muss GRÜN sein (G0 blockt sonst).
2. GitHub → Actions → "Deploy Release (Capistrano)" → Run workflow, Feld `confirm` = `deploy`.
   Nur `master` wird akzeptiert (G1b).
3. Ablauf im Lauf verfolgen: G1 SHA-Log → G0 CI-Gate → Build → rsync → `drush:deploy`
   (updb + Assertion + cim + cr) → `probe:post` → Cleanup. Grün = alle Proben bestanden.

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
- **Destructive Updates** (Spalten entfernen, Typ-Wechsel) + sichtbare SQL-Fehler: dann pre-Deploy-Dump manuell einspielen. Der laufende `deploy:failed`/`rollback`-Output zeigt das passende Kommando mit der neuesten `~/backup_web_pre_*.sql`.
- **Auto-Restore ist bewusst kein Default:** im Wartungsfenster geschriebene Daten (Shopify-Webhooks, Cron) würden mit dem Dump überschrieben. Restore = bewusste Einzelentscheidung.

## Notfall: Wartungsmodus hängt (R4-Fund G2)

Stirbt der Deploy-Prozess zwischen `maintenance:on` und `maintenance:off` (Runner-Abbruch, ssh-Timeout), bleibt PROD im Wartungsmodus (503). Erkennung: Run-Watcher meldet den fehlgeschlagenen Run (≤10 Min). Sofort-Maßnahme per SSH:

```
W=$(readlink -f ~/web/_deploy/current)
~/bin/php "$W/vendor/drush/drush/drush.php" state:set system.maintenance_mode 0
```

## Proben & Spezifikation

- Erwartungen (Pfade, Content-Marker, Hub-Codes): `deploy/probe-expectations.txt` — **Single Source**.
  Änderungen dort wirken direkt auf `probe:post`; Konsistenz sichert `deploy/sim/tests/T13`.
- Proben laufen VOM RUNNER (GitHub) gegen PROD; 403 = Beta-Gate (by Design, anonym).

## Audit-Log

Jeder Lauf (Erfolg, Rollback, Failure) schreibt eine Zeile nach
`~/web/_deploy/revisions.log` (Status `deployed` / `rolled_back` / `failed`, SHA, Dauer).
