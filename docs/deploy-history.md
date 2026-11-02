# Deploy-History & DORA-Baseline (P1.3)

**Stand:** 2026-11-02 · **Quelle:** GitHub-Actions-Run-Historie (`gh run list`), Auswertung einmalig · **Auftrag:** GESAMTPLAN P1.3 (Expertenrunde 2026-11-01)

## Datenbasis (ehrliche Abgrenzung)

Im GESAMTPLAN war eine **90-Tage-Auswertung** vorgesehen. Die Pipeline-Existenz begrenzt die reale Basis:

- Auswertbarer Zeitraum: **2026-10-23 bis 2026-11-01** (10 Kalendertage, 8 Tage mit Deploy-Aktivität) — davor existieren keine Workflow-Runs.
- 112 Workflow-Runs gesamt: 63 CI (50 grün / 13 rot), 45 Deploy, 4 OpenSSF Scorecard.
- Deploy-Versuche (auswertbar): **44** — der 45. Run (`skipped`) war der Guard-Negativbeweis (`confirm` absichtlich falsch) und zählt nicht als Versuch.

Alle Zahlen unten sind aus diesen 44 Runs berechnet; die „90 Tage" werden beim nächsten Quartals-Lauf erneut angestrebt (Datenbasis wächst automatisch).

## Die 3 Kennzahlen

### 1. Deployment Frequency
- **23 erfolgreiche Deploys in 8 aktiven Tagen ≈ 20 pro Woche** (38,5 Versuche/Woche).
- Aufteilung: Release-Pipeline (Capistrano) 16 Erfolge / 28 Versuche · alte rsync-Pipeline 7 / 16 (inzwischen deaktiviert).
- Einordnung: Die Frequenz ist durch die Aufbau-/Härtungstage künstlich hoch (23./26.10. + 01.11. = 26 der 44 Versuche). Steady-State nach dem Hardening (29.–30.10. + 01.11. nach 14:00 UTC): **9 Versuche, 9 erfolgreich (100 %)**.

### 2. Change-Failure-Rate (CFR)
- **21 von 44 Versuchen fehlgeschlagen = 47,7 %** (Capistrano 42,9 %, Alt-Pipeline 56,3 %).
- Tagesverteilung zeigt eindeutige Cluster statt gleichverteilter Fehler:

| Tag | Versuche | Fehler | Einordnung |
|-----|----------|--------|------------|
| 23.10. | 5 | 5 | Erstaufrichte der Alt-Pipeline (Setup) |
| 24.10. | 4 | 3 | Setup-Fortsetzung |
| 25.10. | 6 | 1 | fast sauber |
| 26.10. | 10 | 7 | Umstellung auf Release-Pipeline (Migrations-Tag) |
| 29.10. | 5 | 0 | sauber |
| 30.10. | 3 | 0 | sauber |
| 01.11. | 11 | 5 | Härtungstag (P0-Maßnahmen; inkl. 2 absichtlicher Rollback-Verifikationen + 2 Pipeline-Bugfixes) |

- Sicherheits-Einordnung (Expert C: „CFR = Security-Indikator“): Die fehlgeschlagenen Runs scheiterten **überwiegend in der Pipeline selbst** (Gate, Probe, Auto-Rollback) — der Fehler wurde also automatisch gefangen, bevor/nachdem Code live war. Belegt durch Auto-Rollback-Runs 41313897830 / 41314281233 (Rückschalt-Anker `PREVIOUS_RELEASE`, Live-Stand blieb konsistent). Ein „47,7 % kaputter Live-Stand“ wäre eine falsche Lesart; die Zahl misst Pipeline-Rot, nicht Produktions-Ausfälle.
- Ruhtage 25./29./30.10.: 1 Fehler aus 14 Versuchen = **7,1 %** — das ist die realistische Größenordnung im Betrieb.

### 3. Lead Time for Changes
- Definition hier: Commit-Datum der deployten SHA (committer date) → Start des Deploy-Runs.
- **Median ≈ 0 Minuten** (min 0 min · max 636 min = 10,6 h · n = 44, alle 43 SHAs konnten aufgelöst werden).
- Einordnung: Workflow = „commit → push → Klick-Freigabe“ — die Latenz ist die menschliche Freigabezeit, nicht die Pipeline-Laufzeit. Der Ausreißer (10,6 h) ist ein Deploy am Folgetag.

## Ergänzende Beobachtung (keine der 3 Kern-Kennzahlen)

- **Restore-Zeit:** Auto-Rollback schaltet innerhalb desselben Runs atomar zurück (Sekunden nach Fehlererkennung); `revisions.log` (P1.2) protokolliert künftig Status `rolled_back` direkt am Server. Eine echte MTTR-Messung setzt eine dokumentierte Incident-Definition voraus (Backlog P3).
- **DORA-Dashboard (P3):** Schwelle „20+ Datenpunkte“ ist mit 44 Deploy-Versuchen bereits erreicht — Umsetzung bleibt im Quartals-Backlog.

## Methodik (Reproduzierbarkeit)

```
gh run list --limit 200 --json databaseId,workflowName,event,conclusion,status,createdAt,headSha
```
- Deploy-Versuche = Runs der Workflows „Deploy Release (Capistrano)“ + „Deploy to Production“ mit `status=completed`, `conclusion != skipped`.
- Lead Time = `run.createdAt` − `git log -1 --format=%cI <headSha>`.
- Rohdaten-Snapshot: `cache/scratch/dora_runs.json` (Sessionspeicher, 112 Runs).
