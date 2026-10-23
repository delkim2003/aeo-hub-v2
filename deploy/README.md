# Deploy-Workflow — AEO Hub V2

Automatisiertes Deployment von AEO Hub V2 auf World4You Shared Hosting (Production).

## Übersicht

| Datei | Zweck |
|---|---|
| `deploy/rsync-exclude.txt` | rsync-Ausschlussmuster (Secrets, Uploads, Dev-Dateien) |
| `deploy/prod-deploy.sh` | **Hauptskript:** Backup → rsync → MD5 → drush cr → Health → Auto-Rollback |
| `deploy/prod-rollback.sh` | Manuelles Rollback: Backup-Ordner zurückspielen + Health-Probe |
| `.github/workflows/deploy.yml` | GitHub Actions: CI/CD-Pipeline mit Approval-Gate |

## Ablauf (prod-deploy.sh)

```
1. Pre-Backup         → ~/backup_web_<timestamp>/ (Dateien + DB-Dump via drush sql:dump)
2. rsync              → Dateien deployen (--exclude-from=rsync-exclude.txt, --delete)
3. MD5-Abgleich       → Alle übertragenen Dateien lokal vs. remote Hashes vergleichen
4. drush cr            → Cache leeren + Bootstrap-Prüfung (MUSS "Successful")
5. Health-Probes      → Alle 3 Hubs (www/tackle/boilies): /de, /llms.txt, /robots.txt, /sitemap.xml
6. Bei Fehlschlag     → Automatisches Rollback (Backup zurückspielen + drush cr + Probe)
```

## Beta-Gate-Logik

Die 3 Hubs sind durch eine Beta-Sperre geschützt — **anonyme Requests antworten mit HTTP 403**. Das ist by Design, kein Fehler.

Health-Probes werten:
- **HTTP 200** → OK (authentifiziert, Content-Marker "navbar" im HTML erforderlich)
- **HTTP 403** → OK (Beta-Gate, anonym — erwartetes Verhalten)
- **HTTP 4xx/5xx** (außer 403) → **FAIL** → Rollback
- **Verbindungsfehler** → **FAIL** → Rollback

Authentifizierte Probes: Cookie-Jar via `JAR_PATH`-Umgebungsvariable setzen.

## DRY_RUN-Modus

```bash
DRY_RUN=1 bash deploy/prod-deploy.sh /home/.sites/660/site9715480/web
```

Alle Schritte werden geloggt, aber keine Änderungen vorgenommen (kein rsync, kein Backup, kein Rollback).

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
# Public Key auf World4You in ~/.ssh/authorized_keys eintragen
cat deploy_key.pub | ssh ftp9715480@www94.world4you.com "cat >> ~/.ssh/authorized_keys"
# Secret für GitHub:
cat deploy_key | base64 -w0  # base64-kodiert in GitHub Secret SSH_DEPLOY_KEY
```

**Known Hosts:**
```bash
ssh-keyscan www94.world4you.com 2>/dev/null
```

## Phase 1 vs. Phase 2

- **Phase 1 (aktuell):** Deployment auf bestehende Pfade (`DEPLOY_PATH`). rsync überschreibt die vorhandene Installation. Backup wird vor jedem Deploy angelegt.
- **Phase 2 (geplant):** Blue-Green- oder Release-Ordner-Deployment. Mehrere Versionen parallel, Umschaltung via Symlink. Ermöglicht atomare Rollbacks ohne Datei-Wiederherstellung.

## Manuelles Rollback

```bash
# Rollback auf ein bestimmtes Backup:
bash deploy/prod-rollback.sh backup_web_20251023_143022

# Mit Cookie-Jar für authentifizierte Health-Probes:
JAR_PATH=/tmp/cookies.txt bash deploy/prod-rollback.sh backup_web_20251023_143022

# Trockenlauf:
DRY_RUN=1 bash deploy/prod-rollback.sh backup_web_20251023_143022
```

Backup-Ordner liegen auf dem Server unter `~/` und werden beim Deploy automatisch mit Timestamp angelegt.

## Deployment auslösen

### Via GitHub Actions (Web-UI) — EINZIGER WEG

1. Repository → **Actions** → **Deploy to Production**
2. **Run workflow** → `confirm`-Feld: `deploy` eintippen → **Run workflow**

Das `confirm`-Input ist die manuelle Bestätigung (kein Push-Trigger, kein automatisches Deployment).

### ⚠️ GitHub Free-Plan — Keine Required Reviewers

Der Free-Plan unterstützt **keine Required Reviewers** für Environment Protection Rules (HTTP 422 beim Speichern, bewiesen). Deployment-Schutz erfolgt ausschließlich über:

- **Manueller Trigger per Klick** (workflow_dispatch, kein Push)
- **`confirm`-Input-Feld** als explizite Bestätigung

**Upgrade auf Team-Plan** würde nachrüsten:
- Environment Protection Rule: Required Reviewers ≥ 1
- Dann: automatischer Push-Trigger + Approval-Gate möglich
- `deploy.yml` müsste dann um Push-Trigger + Environment-Protection ergänzt werden

## Fehlerbehandlung

| Schritt | Fehler | Aktion |
|---|---|---|
| SSH-Verbindung | Timeout/Refused | 3 Retries, dann Abbruch |
| Pre-Backup | Kein Schreibzugriff | Abbruch vor rsync |
| rsync | Netzwerk/Rechte | Rollback (noch nichts verändert) |
| MD5-Abgleich | Hash-Abweichung | Rollback |
| drush cr | Bootstrap fehlt | Rollback |
| Health-Probe | 5xx/Timeout | **Rollback** |
| Rollback selbst | Fehlschlag | Exit 99, manueller Eingriff nötig |

## Exit-Codes

| Code | Bedeutung |
|---|---|
| 0 | Deployment erfolgreich |
| 1 | Allgemeiner Fehler (Rollback ausgelöst) |
| 2 | Vorbedingungen nicht erfüllt (fehlende Env-Vars, Dateien) |
| 3 | Backup fehlgeschlagen |
| 4 | rsync/MD5 fehlgeschlagen |
| 5 | drush cr fehlgeschlagen |
| 6 | Health-Probes fehlgeschlagen |
| 99 | Rollback selbst fehlgeschlagen (manueller Eingriff) |