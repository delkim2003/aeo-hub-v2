# DEPLOY_GATES.md — AEO Hub V2 Deploy-Gates

Kompakte Übersicht der Deploy-Pipeline-Gates. Stand 16.11.2026 (Pipeline-Audit).

**Aktive Pipeline:** `.github/workflows/deploy-releases.yml` + Deployer-Rezept
`deploy/deployer/deploy.php` (Capistrano-Muster: unveränderliche `releases/<ts>`
+ atomarer `current`-Symlink via `mv -T` + `shared/`).
**Deaktiviert:** `deploy/prod-deploy.sh` / `deploy/prod-rollback.sh` (Alt-Pipeline,
rsync-in-place) — brechen ohne `SIM=1` hart ab, existieren nur noch als
Simulator-Basis für die Test-Suite T1–T32.

## Gate-Übersicht (AKTIVE Pipeline)

| Gate | Name | Zweck | Implementiert in | Beweis |
|------|------|-------|------------------|--------|
| G0 | CI-Quality-Gate | CI (Static + Tests + Gitleaks) des zu deployenden SHAs muss grün sein — sonst kein Deploy | `deploy-releases.yml` (Step "G0: CI-Quality-Gate", prüft `ci.yml`-Run per API) | 16.11.2026 eingebaut (Audit-Fund R7) |
| G1 | SHA-Log | Zu deployenden Commit + Release-Timestamp sichtbar machen (Logging) | `deploy-releases.yml` (Step "G1 SHA-Log") | – (reiner Log-Step) |
| G1b | Freigabe-Guards | Nur exakter Bestätigungstext `deploy` UND nur `master` deployet | `deploy-releases.yml` (`if:` auf dem Deploy-Job) | Negativbeweis: `confirm=absichtlich-falsch` → Job `skipped` |
| G4 | Concurrency | Nur ein Deployment gleichzeitig, laufendes nie abbrechen | `deploy-releases.yml` (`concurrency: group: deploy-production`) | – (Workflow-Level) |
| G5 | Shared-File-Gate | `shared_files` (settings.php, services.yml, .env) müssen existieren und nicht-leer sein — sonst kein Verlinken (verhindert 0-Byte-Still-Korruption) | `deploy.php` (`deploy:shared_check`, before `deploy:shared`) | 16.11.2026 (Audit-Fund R6) |
| G6 | Proben + Content-Marker | Nach dem Deploy: HTTP-Status UND Content-Marker je Pfad gegen die Spezifikation; FAIL → Auto-Rollback | `deploy.php` (`probe:post`), Spezifikation: `deploy/probe-expectations.txt` (Single Source für Pfade + Marker) | T13 (Konsistenz-Test) |
| G7 | Dump-Gate | DB-Backup vor dem Switch (dump:pre); Dump-Rotation via `keep_dumps` | `deploy.php` (`dump:pre`, `deploy:cleanup`) | – |
| G8 | Auto-Rollback | Jeder Fehlschlag (fail-Hooks auf drush:deploy/probe:post) → Rollback auf PREVIOUS_RELEASE-Anker, BAD_RELEASE-Marker, Lock-Räumung auch bei Teilfehlern (try/finally) | `deploy.php` (`rollback`, `deploy:failed`) | Rollback-Kette live bewiesen (16.11.2026) |
| G9 | DB-Update-Assertion | Nach `updatedb` dürfen KEINE offenen Updates mehr vorliegen — abgebrochene/halbe Updates stoppen den Deploy | `deploy.php` (`drush:deploy`, `updatedb:status`-Assertion) | 16.11.2026 (Vorfall No-Op-Update) |
| – | Watchdog-Diff | Neue Watchdog-Einträge (severity ≤ 3 = Emergency..Error, inkl. php-Typ) seit Deploy → Warning-Annotation (bewusst KEIN Rollback) | `deploy.php` (`watchdog:pre/post`) | – |

## Alt-Pipeline-Simulator (T1–T32)

Die Suite `deploy/sim/run_all.sh` testet weiterhin die Gates der deaktivierten
Alt-Pipeline (nur mit `SIM=1` ausführbar): G2 DB-Pendenz (T15), G3 Upload-Integrität
(T16), G5 kritische Dateien (T17), G6 Deletion-Guard (T6/T10), G7 Dump-Gate (T8),
G8 ERR-Trap-Rollback (T9) — plus Idempotenz/Überlebenstests (T1–T5, T11–T14, T18).
Alle SIM-Hooks sind per Default aus (`SIM_*` unset = Produktionsverhalten unverändert).

**Test-Nachweis:** Gesamte Suite muss grün sein (aktuell 35/35 (T1–T32, inkl. Deployer-Sim T19–T32)). Jeder Test loggt
nach `deploy/sim/logs/T<N>.log` mit `RESULT: PASS|FAIL — <Beweis>`.

## Konventionen

- **Single Source**: Proben-Erwartungen ausschließlich `deploy/probe-expectations.txt`;
  CI-Schritte ausschließlich `ci.yml`; Deploy-Logik ausschließlich `deploy.php`.
- **Keine PHP-/Drupal-Änderungen** durch das Gate-Paket — reines Workflow + Shell + Tests + Doku.
- **Shell**: `bash -n` muss sauber sein, `$HOME` statt `~`, Kontrollfluss direkt;
  Auswerte-Gates shell-unabhängig (erst sammeln, dann auswerten — pipefail-Falle!).
- **Kein Commit, kein Push, kein Deploy** im Arbeits-Branch.
