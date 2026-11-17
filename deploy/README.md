# Deploy-Workflow — AEO Hub V2 (GEHÄRTET)

> **⚠️ HINWEIS (R4-Fund D4): Diese Datei beschreibt die DEAKTIVIERTE Alt-Pipeline
> (`prod-deploy.sh`/`prod-rollback.sh`, nur noch Sim-Basis mit `SIM=1`).**
> Die **aktive** Pipeline ist: `.github/workflows/deploy-releases.yml` →
> `deploy/deployer/deploy.php` (Deployer 8, Capistrano-Muster). Siehe
> `deploy/DEPLOY_GATES.md` (Gates) und `deploy/RUNBOOK.md` (Operateur).

Automatisiertes Deployment von AEO Hub V2 auf World4You Shared Hosting (Production).
**Drei Sicherheitsbarrieren** verhindern eine Wiederholung des Webroot-Lösch-Vorfalls vom 23.10.2026.

## VORFALL 23.10.2026 — Warum die Guards existieren

Am 23.10.2026 löschte `prod-deploy.sh` mit einem einzigen `rsync -a --delete SOURCE/ ~/web/`
das gesamte Live-Docroot `~/web/watercrafthub/`, weil:

- Das alte Mapping sync'te das Repo-Root 1:1 nach `~/web/`
- `watercrafthub/` existiert im Repo NICHT → rsync `--delete` löschte es
- PROD brachte 404 auf allen 3 Hubs
- **Nur das Pre-Deploy-Backup hat die Wiederherstellung ermöglicht**

**Was sich geändert hat:**

| Alt (vor 23.10.2026) | Neu (gehärtet) |
|---|---|
| 1 rsync-Transfer (Repo-Root → ~/web) | **2 getrennte Transfers:** R1 (Root→~/web) + R2 (web/→watercrafthub/) |
| Kein Schutz vor Docroot-Löschung | **R1: `--exclude=web/ --exclude=watercrafthub/`** → Docroot nie im Scope |
| Kein Pre-Flight-Check | **Deletion-Guard:** Dry-Run-Analyse blockt geschützte Löschungen VOR Transfer |
| Backup ohne Verifikation | **Backup-Verifikation:** watercrafthub/ muss im Backup sein (>1000 Dateien) |
| `set -e` ohne Rollback | **ERR-Trap:** JEDER unerwartete Fehler → Auto-Rollback |
| MD5-Abgleich fehleranfällig | **Repariert:** Listen VOR Transfer, xargs-Fehlererkennung |

## Datei-Mapping

```
Repo (/mnt/projekte/aeo-hub-v2/)          Server (~/web/)
─────────────────────────────────         ─────────────────────────────
composer.json                             composer.json          (R1)
vendor/                                   vendor/                (R1)
config/                                   config/                (R1)
deploy/                                   [nicht deployed]
web/                                      web → watercrafthub    (SYMLINK, nie antasten!)
  ├── autoload.php                        └→ watercrafthub/
  ├── core/                                   ├── autoload.php   (R2)
  ├── modules/                                ├── core/           (R2)
  ├── themes/                                 ├── modules/        (R2)
  ├── sites/                                  ├── themes/         (R2)
  └── ...                                     └── sites/          (R2)
```

- **R1** (Repo-Root → `~/web/`): `composer.json`, `vendor/`, `config/` — **ohne** `web/` und `watercrafthub/`
- **R2** (Repo `web/` → `~/web/watercrafthub/`): Drupal-Core, Module, Themes, Sites
- **Symlink** `~/web/web → watercrafthub`: Apache-Docroot, NIE von rsync berührt

## Übersicht

| Datei | Zweck |
|---|---|
| `deploy/rsync-exclude.txt` | rsync-Ausschlussmuster für R1 (Root-Transfer) |
| `deploy/rsync-exclude-docroot.txt` | rsync-Ausschlussmuster für R2 (Docroot-Transfer) |
| `deploy/prod-deploy.sh` | **Hauptskript:** Backup → Guard → MD5-Listen → R1 → R2 → MD5 → drush cr → Health |
| `deploy/prod-rollback.sh` | Manuelles Rollback: Backup-Ordner zurückspielen + Health-Probe |
| `deploy/guard-test-r1-dryrun.txt` | Test-Datei für Deletion-Guard (GUARD_TEST_MODE=1) |
| `.github/workflows/deploy.yml` | GitHub Actions: CI/CD-Pipeline mit Approval-Gate |

## Die drei Sicherheitsbarrieren

### Barriere 1: Backup-Verifikation (Schritt 1)

Nach dem Pre-Backup wird VALIDIERT:
- `~/backup_.../files/watercrafthub/` muss existieren
- Mindestens **1000 Dateien** müssen im Docroot-Backup sein
- Fehlt das → **SOFORT Abbruch, KEIN Transfer**

Das Backup hat PROD am 23.10.2026 gerettet — es muss intakt sein.

### Barriere 2: Deletion-Guard (Schritt 2)

**Vor JEDEM Transfer** wird ein `rsync --dry-run` ausgeführt und alle `deleting …`-Zeilen
gegen eine Liste **geschützter Pfade** geprüft:

**R1-geschützte Pfade** (relativ zu `~/web/`):
- `watercrafthub` — das Docroot
- `web` — der Symlink
- `vendor` — Composer-Abhängigkeiten
- `composer.json`
- `.ssh`
- `backups`

**R2-geschützte Pfade** (relativ zu `~/web/watercrafthub/`):
- `../vendor`, `../composer.json`, `../.ssh`, `../backups`, `../web`

**Ergebnis:** Erlaubte vs. blockierte Löschungen werden geloggt. Eine einzige
geschützte Löschung → **Exit 12, KEIN Transfer**.

### Barriere 3: ERR-Trap mit Auto-Rollback

```bash
trap handle_err ERR
```

JEDER unerwartete Fehler (nicht in `if`/`||`/`while`) triggert `do_rollback()`.
Rekursionsschutz: nur einmalig. Damit gehen auch nicht-antizipierte Fehler
(z.B. `xargs`-Crash) nicht mehr stumm durch — es wird SOFORT zurückgerollt.

## Ablauf (prod-deploy.sh)

```
1. Pre-Backup         → ~/backup_web_<timestamp>/ + Verifikation (>1000 Dateien in watercrafthub/)
2. Deletion-Guard     → R1+R2 Dry-Run-Analyse: geschützte Löschungen = ABBRUCH
3. MD5-Dateilisten    → Aus Dry-Runs generiert (VOR Transfers, deleting-Zeilen gefiltert)
4. rsync R1           → Repo-Root → ~/web/ (--exclude=web/ --exclude=watercrafthub/, --delete)
5. rsync R2           → Repo web/ → ~/web/watercrafthub/ (--delete)
6. MD5-Verifikation   → R1+R2 lokal vs. remote, xargs-Fehler werden erkannt
7. drush cr            → Cache leeren + Bootstrap-Prüfung (MUSS "Successful")
8. Health-Probes      → Alle 3 Hubs (www/tackle/boilies): /de, /llms.txt, /robots.txt, /sitemap.xml
→ Bei Fehlschlag     → Automatisches Rollback (ERR-Trap oder explizit)
```

## Beta-Gate-Logik

Die 3 Hubs sind durch eine Beta-Sperre geschützt — **anonyme Requests antworten mit HTTP 403**. Das ist by Design, kein Fehler.

Health-Probes werten:
- **HTTP 200** → OK (authentifiziert, Content-Marker "navbar" im HTML erforderlich)
- **HTTP 403** → OK (Beta-Gate, anonym — erwartetes Verhalten)
- **HTTP 4xx/5xx** (außer 403) → **FAIL** → Rollback
- **Verbindungsfehler** → **FAIL** → Rollback

## Modi

### DRY_RUN (Trockenlauf)

```bash
DRY_RUN=1 bash deploy/prod-deploy.sh
```

Alle Schritte werden geloggt, Guard+MD5 simuliert, keine Änderungen. Health-Probes laufen LIVE.

### GUARD_TEST_MODE (Guard-Test)

```bash
GUARD_TEST_MODE=1 bash deploy/prod-deploy.sh
```

Testet den Deletion-Guard mit einer gespeicherten Dry-Run-Datei
(`deploy/guard-test-r1-dryrun.txt`), die `deleting watercrafthub/…` enthält.
**Erwartet: Exit 12** — Guard blockt die geschützten Löschungen.

### ERR_SIMULATE (ERR-Trap-Test)

```bash
ERR_SIMULATE=1 bash deploy/prod-deploy.sh
```

Löst nach Schritt 1 einen simulierten Fehler aus (`false`).
**Erwartet: Exit 1** — ERR-Trap → `do_rollback()` wird aufgerufen.
KEIN echtes Rollback, KEINE Server-Interaktion.

## GitHub Secrets

Diese Secrets müssen im Repository unter **Settings → Environments → production → Environment secrets** gesetzt werden:

| Secret | Beschreibung |
|---|---|
| `SSH_DEPLOY_KEY` | SSH Private Key (ed25519/rsa) für den Deploy-User |
| `DEPLOY_KNOWN_HOSTS` | Output von `ssh-keyscan www94.world4you.com` |
| `DEPLOY_HOST` | `www94.world4you.com` |
| `DEPLOY_USER` | `ftp9715480` |
| `DEPLOY_PATH` | `/home/.sites/660/site9715480/web` |

**SSH-Key generieren:**
```bash
ssh-keygen -t ed25519 -C "deploy@aeo-hub" -f deploy_key
cat deploy_key.pub | ssh ftp9715480@www94.world4you.com "cat >> ~/.ssh/authorized_keys"
cat deploy_key | base64 -w0  # base64-kodiert in GitHub Secret SSH_DEPLOY_KEY
```

## Manuelles Rollback

```bash
bash deploy/prod-rollback.sh backup_web_20251023_143022
JAR_PATH=/tmp/cookies.txt bash deploy/prod-rollback.sh backup_web_20251023_143022
DRY_RUN=1 bash deploy/prod-rollback.sh backup_web_20251023_143022
```

Backup-Ordner liegen auf dem Server unter `~/` und werden beim Deploy automatisch mit Timestamp angelegt.

## Deployment auslösen

### Via GitHub Actions (Web-UI) — EINZIGER WEG

1. Repository → **Actions** → **Deploy to Production**
2. **Run workflow** → `confirm`-Feld: `deploy` eintippen → **Run workflow**

### ⚠️ GitHub Free-Plan — Keine Required Reviewers

Der Free-Plan unterstützt **keine Required Reviewers**. Deployment-Schutz erfolgt über:
- **Manueller Trigger** (workflow_dispatch, kein Push)
- **`confirm`-Input-Feld** als explizite Bestätigung

## Fehlerbehandlung

| Schritt | Fehler | Aktion |
|---|---|---|
| SSH-Verbindung | Timeout/Refused | 3 Retries, dann Abbruch |
| Backup-Verifikation | watercrafthub fehlt oder <1000 Dateien | **Abbruch vor Transfers** |
| Deletion-Guard | Geschützte Löschung im Dry-Run | **Exit 12, KEIN Transfer** |
| rsync R1/R2 | Netzwerk/Rechte | **Rollback** (ERR-Trap) |
| MD5-Abgleich | Hash-Abweichung oder xargs-Fehler | **Rollback** |
| drush cr | Bootstrap fehlt | **Rollback** |
| Health-Probe | 5xx/Timeout | **Rollback** |
| Unerwarteter Fehler | Beliebig (z.B. xargs-Crash) | **ERR-Trap → Rollback** |
| Rollback selbst | Fehlschlag | Exit 99, manueller Eingriff nötig |

## Exit-Codes

| Code | Bedeutung |
|---|---|
| 0 | Deployment erfolgreich |
| 1 | Allgemeiner Fehler / Rollback ausgelöst / ERR_SIMULATE |
| 2 | Vorbedingungen nicht erfüllt (fehlende Env-Vars, Dateien) |
| 3 | Backup fehlgeschlagen oder Backup-Verifikation fehl |
| 10 | GUARD_TEST_MODE: Test-Datei fehlt |
| 11 | Deletion-Guard: rsync --dry-run fehlgeschlagen |
| 12 | **Deletion-Guard: Geschützte Löschung blockiert** |
| 99 | Rollback selbst fehlgeschlagen (manueller Eingriff) |