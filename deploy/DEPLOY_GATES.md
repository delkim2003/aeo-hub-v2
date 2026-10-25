# DEPLOY_GATES.md — AEO Hub V2 Deploy-Gates

Kompakte Übersicht der Deploy-Pipeline-Gates. Ein Deployment darf erst starten,
wenn alle Pre-Flight-Gates grün sind; Post-Flight-Gates lösen bei Fehlern
automatischen Rollback aus.

## Gate-Übersicht

| Gate | Name | Zweck | Implementiert in | SIM-Test |
|------|------|-------|------------------|----------|
| G0 | Quality-Gate | CI (PHPStan, PHPCS, PHPUnit) muss grün sein, bevor Deploy startet | `.github/workflows/deploy.yml` (Job `quality-gate` via `workflow_call` auf `ci.yml`) | – (Workflow-Logik, kein Shell-Test) |
| G1 | SHA-Log | Zu deployenden Commit sichtbar machen (kein Check — reines Logging) | `.github/workflows/deploy.yml` (Step "G1 SHA-Log") | – (reiner Log-Step) |
| G2 | DB-Pendenz | Prüft via `drush updatedb:status` ob offene DB-Updates existieren; Abbruch VOR dem ersten Transfer | `deploy/prod-deploy.sh` (Pre-Flight nach Vorbedingungen) | T15 (SIM_UPDB_PENDING=1) |
| G3 | Upload-Integrität | Zählt pub/-Dateien (ohne css/js/styles/translations/languages) vor/nach R2-Transfer; Rollback wenn post < pre | `deploy/prod-deploy.sh` (vor + nach Schritt 5) | T16 (SIM_PUB_COUNT_MISMATCH=1) |
| G4 | Concurrency | Nur ein Deployment gleichzeitig; laufendes Deploy nie abbrechen | `.github/workflows/deploy.yml` (`concurrency: group: production-deploy`) | – (Workflow-Level) |
| G5 | Auto-Rollback | Post-Deploy-Check kritischer Dateien; bei Fehlen → automatisches Rollback | `deploy/prod-deploy.sh` (Post-Deploy-Check) | T17 (SIM_CRITICAL_MISSING=1) |
| G6 | Deletion-Guard | Dry-Run VOR jedem Transfer: jede geplante Löschung gegen Schutzlisten (R1/R2) — ein Treffer = Abbruch OHNE Transfer | `deploy/prod-deploy.sh` (`run_deletion_guard`) | T6 (blockt geschützte Pfade), T10 (Dry-Run-Listing) |
| G7 | Dump-Gate | DB-Backup vor Transfer muss existieren und > MIN_DUMP_BYTES sein — sonst Abbruch | `deploy/prod-deploy.sh` (Pre-Transfer) | T8 (0-Byte-Dump → Abbruch) |
| G8 | ERR-/Signal-Trap-Rollback | Unerwarteter Fehler ODER SIGTERM/SIGINT/SIGHUP → Auto-Rollback, kein halber Zielzustand | `deploy/prod-deploy.sh` (`handle_err`, Traps) | T9 (ERR_SIMULATE → Rollback-Beweis) |

Hinweis (Audit 25.10., E2-F04/F05/F06): Die Positivpfade von G2/G3/G5 sind faktisch über
alle SIM-Läufe ohne Hooks abgedeckt (T1–T14 laufen vollständige Deploys durch); explizite
benannte Positiv-Assertions folgen als T15b/T16b/T17b.

## SIM-Env-Hooks

Alle Hooks sind per Default **aus** (unset = 0). Nur in SIM-Tests aktiv gesetzt.
Ohne Hooks ist das Produktionsverhalten exakt unverändert.

| Hook | Default | Effekt wenn =1 |
|------|---------|----------------|
| `SIM_UPDB_PENDING` | 0 | PHP-Stub meldet offene DB-Updates → G2 blockt |
| `SIM_PUB_COUNT_MISMATCH` | 0 | pub/-Zahl wird künstlich gesenkt → G3 feuert + Rollback |
| `SIM_CRITICAL_MISSING` | 0 | .env wird temporär versteckt → G5 Post-Check findet fehlende Datei → Rollback |

## Test-Nachweis

Gesamte SIM-Suite (`deploy/sim/run_all.sh`, T1–T17) muss grün sein.
Jeder Test loggt nach `deploy/sim/logs/T<N>.log` mit `RESULT: PASS|FAIL — <Beweis>`.

## Konventionen

- **Keine PHP-/Drupal-Änderungen** — das Gate-Paket ist reines Workflow + Shell + Tests + Doku.
- **Single Source**: CI-Schritte leben ausschließlich in `ci.yml`; `deploy.yml` ruft sie via `workflow_call`.
- **Shell**: `bash -n` muss sauber sein, `$HOME` statt `~`, Kontrollfluss direkt.
- **Kein Commit, kein Push, kein Deploy** im Arbeits-Branch.