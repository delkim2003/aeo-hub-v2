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
| T13 | probe-expectations.txt vs prod-deploy.sh | Erwartungsdatei stimmt mit Proben-Logik überein | grep-Abgleich |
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
| T33 | updatedb-Abbruch (P9) | Rollback, Wartungsmodus bleibt an | maintenance.hold + kein maintenance_mode 0 |
| T34 | Rollback nach Config-Drift (P7) | Rueckimport nur ohne DB-Updates | config:import-Aufrufe je Release |

## Zusatz-Regeln
- SIM=1: KEIN ssh, kein Netz. Lauf gegen `sim/remote/` per RSYNC_TARGET.
- Nach jedem Test: Sim-Baum neu aufbauen (Zustand isoliert), ausser Tests mit mehreren Laeufen.
- Jedes Log endet mit `RESULT: PASS|FAIL — <Beweiszeile>`.
