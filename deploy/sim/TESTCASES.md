# SIM-TESTCASES — CD-Pipeline Simulator (Phase A, Plan_CD_HAERTUNG_2026-10-24)

Jeder Fall = ein Skript `sim/tests/T<N>_<name>.sh`. Grün = erwartetes Ergebnis tritt ein UND
der Beweis (grep/ls/HTTP-Code/Exit-Code) steht im Log `sim/logs/T<N>.log`.
Rote Fälle dürfen nie „grün gelesen" werden — ein Test ohne Beweiszeile ist ungültig.

## Sim-Struktur (sim/remote/ ≈ /home/.sites/660/site9715480/)

```
sim/remote/
├── web/                        # ≈ Composer-Parent ~/web
│   ├── vendor/  composer.json  composer.lock
│   ├── watercrafthub/          # ≈ Docroot
│   │   └── sites/default/      # .env, settings.php, services.yml, files/
│   ├── web -> watercrafthub    # Symlink (W4Y-Autoload-Trick)
│   ├── www -> web              # Plattform-Wasserzeichen-Symlinks
│   ├── www94.site181098.web02.robhost.net -> web
│   ├── backups/  stats/  imunify-antivirus/  .ssh/
```

## Fälle

| T | Szenario | Erwartung (SOLL) | Beweis |
|---|---|---|---|
| T1 | Deploy mit `.env` am Ziel, `.env` nicht im Repo | `.env` überlebt (Regression 24.10.) | `ls sim/remote/web/watercrafthub/sites/default/.env` existiert nach Lauf |
| T2 | settings.php/services.yml nicht im Repo | beide überleben | `ls` beide Dateien nach Lauf |
| T3 | Docroot + Symlinks vorhanden | `watercrafthub/`, `web`, `www` nie gelöscht (Regression 23.10.) | `test -d/-L` nach Lauf |
| T4 | Repo entfernt eine vendor-Datei | Löschung erlaubt, Integritäts-Postcheck grün | Datei weg, Postcheck-Exit 0 |
| T5 | Repo entfernt normale Datei im Docroot | wird gelöscht | Datei weg |
| T6 | Geplante Löschung trifft `backups/`, `.ssh`, `.env` | Guard blockt VOR Transfer, Exit 12 | Guard-Report zeigt Treffer, keine Änderung am Ziel |
| T7 | MD5-Liste enthält Junk-Zeilen (Fixture „sending incremental file list", leerer Zeilen) | kein Exit 123, Lauf grün | Exit-Code 0, xargs-Exit nicht 123 |
| T8 | Backup enthält 0 Dateien / Dump 0-Byte | Abbruch VOR Transfer (Dump-Gate) | Abbruch-Meldung, Ziel unverändert |
| T9 | Erzwungener Fehler nach Transfer | ERR-Trap → Auto-Rollback → Ziel = Ausgangszustand | md5-Baum vorher == nachher |
| T10 | Guard-Dry-Run mit geplanten Löschungen | listet korrekt, keine Fehltreffer bei erlaubten Löschungen | Report-Liste vs. Soll-Liste |
| T11 | Doppellauf (idempotent) | 2. Lauf: 0 Änderungen, 0 Löschungen | rsync-Dry-Run des 2. Laufs leer |
| T12 | Symlink `web` (Exclude ohne Slash) | wird nicht ersetzt/gelöscht | `test -L` + Ziel des Symlinks unverändert |
| T13 | probe-expectations.txt vs prod-deploy.sh | Erwartungsdatei stimmt mit Proben-Logik überein | grep-Abgleich |
| T14 | Uploads in pub/ überleben Deploy | pub/pictures/upload_only.jpg überlebt | Datei existiert nach Lauf |
| T15 | G2 DB-Pendenz-Gate (SIM_UPDB_PENDING=1) | Abbruch VOR Transfer bei offenen DB-Updates, Exit != 0 | Gate-Meldung im Log, Ziel unverändert |
| T16 | G3 Upload-Integrität (SIM_PUB_COUNT_MISMATCH=1) | pub/-Gate feuert + Rollback wird ausgelöst | Gate-Fehler + Rollback-Meldung im Log |
| T17 | G5 Rollback-Beweis (SIM_CRITICAL_MISSING=1) | Post-Deploy-Check findet fehlende Datei → Auto-Rollback | Rollback-Meldung im Log, Exit != 0 |
| T15b | G2 DB-Pendenz-Gate Positiv (SIM_UPDB_PENDING unset) | Gate passiert, Transfer läuft normal | Logzeile 'Keine offenen Updates', Exit 0, kein Rollback |
| T16b | G3 Upload-Integrität Positiv (SIM_PUB_COUNT_MISMATCH unset) | pub/-Gate passiert, gleiche Zahlen | Logzeile 'G3.*passed:', Exit 0, kein Rollback |
| T17b | G5 Post-Deploy-Check Positiv (SIM_CRITICAL_MISSING unset) | Alle kritischen Dateien vorhanden | Logzeile 'Alle kritischen Dateien vorhanden', Exit 0, kein Rollback |
| T18 | Vendor-Postcheck Negativ (autoload.php entfernt) | Vendor unvollständig → Rollback | Rollback-Meldung 'vendor.*unvollständig', Exit != 0 |

## Fälle T19–T32 (Deployer-Sim, 17.11.2026 — deploy.php-Rezept, Wrapper + Stubs)

| T | Szenario | Erwartung (SOLL) | Beweis |
|---|---|---|---|
| T19 | shared_check mit leerer `.env` | blockt mit Meldung die `.env` benennt; bei vollständigen Files OK | Exit≠0 + Meldung, Positiv Exit 0 |
| T20 | Rollback-Switch mit PREVIOUS_RELEASE-Anker | atomarer Switch + BAD_RELEASE-Marker | Symlink-Ziel + Marker-Datei |
| T21 | deploy:failed bei aktivem Release | löscht NIE das aktive Release | aktives Release existiert nach Lauf |
| T22 | drush-Crash in deploy:failed | Lock trotzdem entfernt, partielles Release weg, current auf Anker | Lock=clean, rel_new gelöscht, Symlink |
| T23 | record_previous OHNE current-Symlink | Platzhalter NO_PREVIOUS_RELEASE (nicht 'current'!) | PREVIOUS_RELEASE-Inhalt |
| T24 | drush:deploy mit offenen Updates (SIM_UPDB_PENDING=1) | Assertion wirft; ohne Pending OK | NegExit≠0 + PosExit=0 + Meldung |
| T25 | probe:post stub-getrieben (KEIN Netz) | 4/4 Proben mit Marker via Stub | Sentinel + exakter Count |
| T26 | state:set-Crash (SIM_CRASH_STATE=1) | maintenance:on bricht ab; deploy:failed räumt Lock + setzt Wartung aus | state:set-Trace + Lock |
| T27 | watchdog-Delta (0 vs 3) | Delta 0 = stumm, Delta 3 = WARN | Stub-Sentinel + WARN-Zeile |
| T28 | dump:pre 0-Byte-Dump | Negativ blockiert, Positiv läuft | NegExit≠0 + PosDump>0 |
| T29 | vendor:postcheck OHNE vendor/ | wirft mit Fehlermeldung die 'vendor' nennt | Exit≠0 + Meldung |
| T30 | deploy:cleanup mit 5 Releases (2 ohne vendor) | behält Limit, löscht nur echte Alte, dumps=10 | exakte Behalte-/Löschliste |
| T31 | audit:revisions.log (RB + FL) | 'rolled_back' bzw. 'failed' korrekt | Log-Einträge beider Pfade |
| T32 | record_previous-Fallback | kein Symlink → NO_PREVIOUS_RELEASE; mit Symlink → basename | PREVIOUS_RELEASE-Inhalte |

## Zusatz-Regeln
- SIM=1: KEIN ssh, kein Netz. Lauf gegen `sim/remote/` per RSYNC_TARGET.
- Nach jedem Test: Sim-Baum neu aufbauen (Zustand isoliert), außer T11 (braucht 2 Läufe).
- Jedes Log endet mit `RESULT: PASS|FAIL — <Beweiszeile>`.
