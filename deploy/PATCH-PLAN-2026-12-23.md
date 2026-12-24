# PATCH-PLAN 23.12.2026 — Post-Deploy-Bereinigung (11.5)

Quelle: 6-Experten-Audit `deleg_15428789` (23.12.2026).
Philipp-Entscheidung: Option A (Crawler erlauben) — nicht dringend, da nicht live.
Status: **ENTWURF — wartet auf 6-Experten-Loop-Audit.**

---

## PATCH-HOCH (kritische Fixes, ein Patch — Deploy 1)

| # | Fix | Datei(en) | Test/Verifikation |
|---|-----|-----------|-------------------|
| H1 | **rollback-Task ohne Read-Back**: raw `state:set` (Z.662) durch `maintenance_off_verified()` ersetzen — sonst kann Site im Wartungsmodus hängen bleiben | deploy/deployer/deploy.php Z.662 | php -l + Dry-Run auf DEV (manuellen Rollback auslösen) |
| H3 | **Dupliziertes html.html.twig aufräumen**: `templates/html.html.twig` (Rekonstruktion) löschen, `templates/layout/html.html.twig` (Original mit body_classes) behalten | web/themes/custom/aeo_theme/templates/ | Theme-Debug auf DEV (Twig-Debug-Zeile: layout/html.html.twig wird geladen) |
| M1 | **keep_dumps-Fallback korrigieren**: `get('keep_dumps', 10)` → `get('keep_dumps', 5)` (Z.161) + Test `T30_cleanup_filter.sh` Z.99/104 konsistent auf 5 | deploy/deployer/deploy.php Z.161 + deploy/sim/tests/T30_cleanup_filter.sh | php -l + Sim-Test T30 |

## PATCH-MITTEL (Qualität/Pipeline, ein Patch — Deploy 2, NACH HOCH)

| # | Fix | Datei(en) | Test/Verifikation |
|---|-----|-----------|-------------------|
| H2 | **admin-css gezielt laden** (Pfad-Whitelist, NICHT global): Library via `hook_page_attachments_alter` auf `/admin/aeo*`, `/admin/teamer*`, `/admin/challenges*`, `/admin/analytics*` — aktuell nur in 2 Controllern | aeo_theme.theme (hook_page_attachments_alter) | Browser-Screenshot: Dashboard + Config + Views + User (konkrete Routen) |
| M2 | **Stale Workflow-Kommentare bereinigen** (Auto-Sync-Begründungen Z.20-21, 75-76, 213-215) | .github/workflows/deploy-releases.yml | visuell |
| M3 | **patch:record für manuelle Hotfixes**: RUNBOOK-Doku + Wrapper `deploy/record-hotfix.sh` | deploy/RUNBOOK.md + deploy/ | Skript-Test |
| M5 | **member_for aus user-View-Displays entfernen** (Deprecation 11.5) + `drush cex`-Nachweis (config:status leer) | config/sync/core.entity_view_display.user.* | config:status prüfen (keine neuen Drifts) |

## NICHT IM PATCH (separat / bei Launch)

| # | Thema | Begründung |
|---|-------|------------|
| X1 | Beta-Gate Crawler-Whitelist (Googlebot) + robots.txt/sitemap.xml + **JSON-LD Node-Kontext auf 403** (H4) | „passt noch so, wir sind nicht live" — bei Launch MIT Feature-Flag (`ALLOW_CRAWLERS`); H4 hängt an der Crawler-Freigabe |
| X2 | OPcache + APCu aktivieren | Server-Konfiguration (World4you Panel), nicht Code |
| X3 | hreflang (metatag_hreflang) | Bei Launch mit Crawler-Freigabe |
| X4 | GDPR-Modul konfigurieren | Separates Projekt |
| X5 | Security Review (UID 1, Private-Files, Views-Access) | Separates Ticket (Klasse C) |
| X6 | text_with_summary Migration | Vor Drupal 12 |
| X7 | CSS/JS-Aggregation reaktivieren | Erst nach visuellem Regressionstest |
| X8 | Contact-Modul deaktivieren, argon2id, Before-Hook-Doku | Low-Prio, optional |
| X9 | system.performance Drift (M4) | **No-Op** — `preprocess: false` bereits in config/sync committed |

---

## ABLAUF (Philipp-Vorgabe + Plan-Audit Runde 1+2)
1. ✅ Plan erstellt
2. ✅ Plan-Audit Runde 1 (Korrekturen umgesetzt)
3. ✅ Plan-Audit Runde 2 (Blocker H4→X1, M4→X9 gelöst; Auflagen unten eingearbeitet)
4. ⏳ **PATCH-HOCH bauen** (H1+H3+M1) → Pre-Build-Gates → CI grün → Deploy 1
5. ⏳ Dann **PATCH-MITTEL bauen** (H2+M2+M3+M5) → CI grün → Deploy 2
6. ⏳ Post-Deploy-Smoke-Tests (siehe unten)

## PRE-BUILD-GATES (AGENTS.md §6, verbindlich vor JEDEM Push)
- `php -l` auf geänderte Dateien
- `vendor/bin/phpcs --standard=phpcs.xml.dist` (0 Errors)
- `vendor/bin/phpcs --standard=Drupal,DrupalPractice` (0 Errors) — CI-Parität
- `php vendor/phpstan/phpstan/phpstan.phar analyse --no-progress --memory-limit=1G` (0 Fehler)

## POST-DEPLOY-SMOKE-TESTS
- Alle 4 Domains erreichbar (www/boilies/schnuere/tackle) — 403 Beta-Gate korrekt
- H1: Maintenance-Mode-Zyklus (Wartungsmodus aus nach Rollback) — Read-Back `state:get system.maintenance_mode` = 0
- H2: Admin-Routen Screenshot: `/admin/aeo/dashboard`, `/admin/teamer*`, `/admin/challenges*`, `/admin/analytics*`, `/admin/config`, `/admin/content`, `/admin/people`
- H3: Twig-Debug zeigt `layout/html.html.twig` (nicht `html.html.twig`)
- M5: User-Profil-Seite rendert (kein member_for-Fehler)
- `/robots.txt`, `/sitemap.xml` (je Flag X1)
- JSON-LD auf Node-Seite (curl + jq)

## ROLLBACK-PLAN (falls Deploy 1 fehlschlägt)
1. `gh workflow run deploy-releases.yml` bricht ab → Auto-Rollback in deploy.php (maintenance_off_verified)
2. Falls Site im Wartungsmodus hängt: SSH `drush state:set system.maintenance_mode 0` + Read-Back
3. Vorheriges Release reaktivieren: `deployer rollback` (Symlink auf releases/20261222_222904)
4. Patch-Historie: Eintrag `status=rolled_back`
