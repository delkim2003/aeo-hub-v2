# AEO Hub V2

Multi-Hub-Plattform für watercraft-fishing.com auf Basis von **Drupal 11** — drei Hubs (`www.` / `tackle.` / `boilies.`) mit Shopify-Anbindung, Challenge-/Einreichungs-System, Team-Credits und KI-gestützten Inhalten (AEO = Answer Engine Optimization).

> Build-Agents/automatisierte Builds: Die verbindlichen Regeln stehen in [`AGENTS.md`](AGENTS.md).

## Überblick

- **Drei Hubs** unter `watercraft-fishing.com` (Subdomains), ein Code-Stand (Multi-Hub-Architektur in `aeo_multihub`)
- **Shopify-Anbindung**: 166 Produkte, Webhooks → Hub-Nodes (`field_shopify_*`)
- **Challenges & Einreichungen**: Team-Challenges, Einreichungs-Flow „Meine Einreichungen", Credit-Einlösung, Leaderboard
- **Design-Quelle**: Stitch (`01_Design/stitch_watercraft/`) — Screens werden 1:1 umgesetzt, keine freie Interpretation
- **Beta-Sperre**: 403 für anonyme Zugriffe ist by Design (kein Bug)

## Technischer Stack

| Komponente | Technologie |
|---|---|
| CMS | Drupal 11.4.7 |
| PHP | >= 8.3 (CLI), Composer 2 (Layout `drupal/recommended-project`: Code in `web/`, Dependencies im Projekt-Root) |
| Datenbank | MySQL (`utf8mb4_unicode_ci`) — DEV: MySQL 8, PROD: MySQL 5.7 |
| Theme | `web/themes/custom/aeo_theme` (Drupal SDC-Komponenten, Tailwind-Build aus `src/css`) |
| KI | `ai`-Modul + OpenRouter — Schlüssel ausschließlich über ENV `OPENROUTER_API_KEY` (Key-Config zeigt nur die ENV-Referenz) |
| Analytik | Matomo (DSGVO-konfiguriert), Klaro Consent |

## Voraussetzungen

- PHP >= 8.3 (CLI) mit üblichen Drupal-Extensions (gd, pdo_mysql, mbstring, opcache)
- Composer 2, MySQL/MariaDB
- Node.js >= 20 (nur für den Theme-Build)
- Drush liegt projektlokal vor (`./vendor/bin/drush`)

## Installation (frisch)

```bash
git clone https://github.com/delkim2003/aeo-hub-v2.git
cd aeo-hub-v2
composer install
cp web/sites/default/default.settings.php web/sites/default/settings.php   # DB-Zugang eintragen
./vendor/bin/drush site:install --existing-config   # oder DB-Dump importieren
./vendor/bin/drush cr
```

- Web-Root = `web/`, Composer-Root = Projektverzeichnis (`vendor/` liegt außerhalb der Web-Root).
- **Abhängigkeiten werden nicht versioniert** (`vendor/`, `web/core/`, `web/modules/contrib/` sind gitignored — composer-managed).
- Config-Exporte liegen in `config/sync/`; einzelne settings-Dateien mit Umgebungs-Secrets sind dort gitignored.

## Umgebungen

| Umgebung | Ort | Besonderheiten |
|---|---|---|
| DEV | `100.93.250.103:8088` (Tailscale) | DB `aeo_hub_v2`, Sandbox ohne Live-Shopify-Daten |
| PROD | `www94.world4you.com` (Shared Hosting) | Composer-Root `~/web`, Docroot `~/web/watercrafthub`, Drush: `cd ~/web && ~/bin/php vendor/drush/drush/drush.php`, PHP-CLI 7.2 als System-PHP |

**DEV grün ≠ PROD grün.** Abnahme findet grundsätzlich auf PROD statt.

## Entwicklung

- Commits: **eine fachliche Änderung pro Commit**, gezielt stagen (kein `git add -A`)
- Branch: `master` — vor Session-Ende `git push` (Off-Site-Backup)
- Entity-/Hook-Konventionen und bekannte Fallstricke: [`AGENTS.md`](AGENTS.md)
- Patch-Nummern für PROD-Deploys: `PATCH-YYYY-MM-DD-NNN` (Dokumentation im Kunden-Vault, PATCHLOG)

## Qualitätssicherung & Audit

Industrie-Standard-Pipeline als ein Script (`scripts/audit_pipeline.py`), read-only, Exit-Codes 0/1/2:

| Stufe | Inhalt | Tooling |
|---|---|---|
| S1 | PHPStan + PHP-Syntax | `phpstan.phar` |
| S2 | Taint-Analyse + SAST | Psalm (mortenson/psalm-plugin-drupal) + Semgrep |
| S3 | SCA (Dependency-CVEs) | `composer audit` |
| S4 | Secrets in Code/Historie | Gitleaks (`.gitleaks.toml`-Allowlist für Core/Vendor) |
| S5 | DAST (`--with-dast`) | Nuclei |
| S6 | Smoke/Gate/Cache-Isolation | `scripts/smoke-routes.sh` + Beta-Gate-Readback |
| S7 | WCAG 2.2 AA + Lighthouse | `@axe-core/cli`, `lighthouse` |

```bash
python3 scripts/audit_pipeline.py                  # S1-S4, S6, S7
python3 scripts/audit_pipeline.py --with-dast      # inkl. S5
python3 scripts/audit_pipeline.py --stages s1,s3   # gezielt
```

Reports liegen in `audit/reports/<timestamp>/` und sind **gitignored** (können Secret-Bruchstücke enthalten). Crash-Outputs nie als „0 Funde" werten.

## Deployment (PROD)

Jede Änderung läuft als nummerierter Patch (`PATCH-YYYY-MM-DD-NNN`) über die feste Prozedur:

1. **Backup** der betroffenen Dateien auf PROD (`~/backups/aeo-hub-<PATCH>/code_pre.tar.gz`)
2. Dateien übertragen (scp/rsync)
3. **MD5-Abgleich BEIDER Seiten** (nur Remote ≠ Abgleich)
4. `drush cr`
5. **Readback + Render-Proben** (Betriebszustand, Beta-Gate 403, ggf. Klick-Delta)

Rollback: Backup-Archiv zurückspielen + `drush cr`.

## Repository-Struktur

```
web/modules/custom/      Eigene Module: aeo_hub, aeo_multihub, aeo_challenges,
                         aeo_analytics, aeo_sov, aeo_feedback
web/themes/custom/aeo_theme/   Theme (SDC-Komponenten, Quell-CSS unter src/css)
config/sync/             Drupal-Konfiguration (Secret-freie Exporte)
scripts/                 Audit-Pipeline, Smoke-Routen, Wartungsskripte
01_Design/               Stitch-Design-Quellen (1:1-Umsetzung = Vertrag)
tests/, patches/, recipes/, audit/
```

## Sicherheit

- **Secrets nie im Repo**: API-Keys über ENV (z.B. `OPENROUTER_API_KEY`), Zugangsdaten im Password-Manager. Keine Secrets in Config-Exporten (Vor jedem Push Secret-Pre-Check; Gitleaks läuft in der Pipeline)
- Nicht committiert (bewusst gitignored): `web/sites/default/settings.php`, `.env`, `*.sql`, settings-Dateien mit Umgebungsbezug
- Das Repository ist **privat** — Weitergabe nur nach Freigabe
- Interne Geschäftsdaten (Kennzahlen, Analytics, Reports) gehören nicht in öffentlich sichtbare Dokumente

## Lizenz

Proprietär — alle Rechte vorbehalten. Keine Weitergabe ohne schriftliche Freigabe.
