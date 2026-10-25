# Lösch-Matrix (Phase B, PLAN_CD_HAERTUNG_2026-10-24)

Geprüft gegen den eingefrorenen Stand (Commit `8c00aeb`). Grundlage: zwei `rsync --delete`
Stellen in `deploy/prod-deploy.sh`:

- **R1** (Zeile 832): `$SOURCE_DIR/` → `${RSYNC_TARGET}/` — Excludes: `web`, `watercrafthub`, `rsync-exclude.txt`
- **R2** (Zeile 874): `$SOURCE_DIR/web/` → `${RSYNC_TARGET}/watercrafthub/` — Excludes: `rsync-exclude-docroot.txt`
- **Beweis:** Dry-Run-Kommandos (Guard, Zeilen 756/767) nutzen EXAKT dieselben Excludes
  wie die Transfers — der Guard prüft also das, was wirklich passiert.

## Matrix: PROD-only-Artefakt × Schutzmechanismus

| # | Artefakt (lebt NUR auf PROD) | Ebene | Schutz-1 (rsync-Exclude) | Schutz-2 (Deletion-Guard) | Schutz-3 (Post-Check) |
|---|---|---|---|---|---|
| 1 | `sites/default/.env` | Docroot | R2: `.env`, `.env.*` | `PROTECTED_PATHS_R2` | `CRITICAL_TARGET_FILES` → Auto-Rollback |
| 2 | `sites/default/settings.php` | Docroot | R2: `sites/*/settings.php` | `PROTECTED_PATHS_R2` | `CRITICAL_TARGET_FILES` |
| 3 | `sites/default/services.yml` | Docroot | R2: `sites/*/services.yml` | `PROTECTED_PATHS_R2` | `CRITICAL_TARGET_FILES` |
| 4 | `pub/` (file_public_path: alle Uploads, inline-images, Übersetzungen) | Docroot | R2: `pub` | `PROTECTED_PATHS_R2` | – |
| 4b | `sites/default/files` | Docroot | R2: `sites/*/files` (**Vorsorge-Eintrag** — existiert auf PROD faktisch nicht; schützt, falls es jemals angelegt wird) | – | – |
| 5 | `watercrafthub/` (Docroot) | ~/web | R1: `--exclude='watercrafthub'` | `PROTECTED_PATHS_R1` | – |
| 6 | `web` (Symlink → watercrafthub) | ~/web | R1: `--exclude='web'` | `PROTECTED_PATHS_R1` | – (T12-Test) |
| 7 | `www`, `www94.site181098.web02.robhost.net` (Plattform-Symlinks) | ~/web | R1: `rsync-exclude.txt` SERVER-PRESERVE | `PROTECTED_PATHS_R1` | – |
| 8 | `.ssh/` (Hosting-Schlüssel) | ~/web bzw. ~ | R1: `rsync-exclude.txt` | `PROTECTED_PATHS_R1` | – |
| 9 | `backups/`, `stats/`, `imunify-antivirus/` | ~/web | R1: `rsync-exclude.txt` SERVER-PRESERVE | `PROTECTED_PATHS_R1` | – |
| 10 | `backup_web_*/`, `pre_rollback_*/` | ~ (eine Ebene über R1-Ziel → unerreichbar) | R1: `rsync-exclude.txt` | – | – |
| 11 | `hermes-render-prod.php`, `verify_*.php` | ~/web | R1: `rsync-exclude.txt` | – | – |
| 12 | `vendor/` | ~/web | **bewusst NICHT geschützt** (composer-verwaltet, darf ersetzt werden) | – | Integritäts-Postcheck: `autoload.php` + ≥ 500 Dateien → sonst Rollback |

**Lücken: keine.** Jedes PROD-only-Artefakt hat mindestens einen Schutzmechanismus;
die drei datei-kritischen Secrets (.env, settings.php, services.yml) haben sogar drei
(Exclude + Guard + Post-Check mit Auto-Rollback).

## SIM-Verzerrungen (bekannt, unkritisch)
- ~~Backup-Ordner landen im Simulator in `SIM_PATH` statt eine Ebene darüber.~~ **Behoben 25.10. (Fix B2, `BACKUP_BASE`):** SIM-Backups liegen jetzt in `${SIM_PATH}-backups` (außerhalb des Ziel-Baums) — die Verzerrung war entgegen der Annahme kritisch (blockierte das Junk-Aufräumen von `--delete`-Restores, T8-Vorfall). `cd ~/web` im SIM (`HOME="$SIM_PATH"`) bleibt bewusst.
- Health-Probes laufen im SIM gegen einen curl-Stub (immer 200) — echte Proben erst Phase E.
- `BACKUP_MIN_FILES` ist im Sim kleiner (Fixture-Baum).
- `sites/default/files/` existiert im SIM-Fixture, auf PROD aber nicht (dort ist `pub/` das
  Public-Files-Verzeichnis) — kein Einfluss auf die Lösch-Matrix-Tests (E2-F10, Audit 25.10.).

## Proben-Erwartungen → `probe-expectations.txt`
Konsistenz-Check: `deploy/sim/tests/T13_probe_expectations_match.sh` (muss PASS liefern,
solange sich die Proben-Logik ändert).
