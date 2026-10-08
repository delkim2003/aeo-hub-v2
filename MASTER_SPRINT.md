# 🚀 Watercraft HUB v2.0 — MASTER SPRINT

> **Stand:** 08.10.2026 | **Drupal 11.4.7 | Dev: Optiplex :8088 | PROD: World4You www94 (`www.watercraft-fishing.com`) | 4 Hubs (bekleidung unpublished 02.10.)** | Session-Status: Closed-Beta BB1–BB7 ✅ · Login-Pflicht ✅ · **Closed-Beta-Gate ✅ (`page--403`)** · **Vorfall „kaputte Seite" ✅ GESCHLOSSEN 01.10.** (Vision-verified ANON+LOGIN mobil) · **qa-gate 🟢 GRÜN** · **BETA-GO erteilt 30.09. 23:09 (`449e8334`)** · **Sprint 2: SOV-01–07 ✅ `173367f5` (Karten+Metrik+Messwerk v2.0+Manuell-Button+Gemini-Free 0 €+Qualitäts-Fixes+Laien-Report/Widget, Minerva 4× VERIFIZIERT) · Wasser-Ebene 0.4 + Zahlenformat DE ✅ · Kernwerte: Perplexity 56,7 % / Gemini-Free 83,3 % / Claude 23,3 % (AEO-Lücke) · offen: Billing-Verknüpfung (0 €) → 0-€-Messläufe, Claude-AEO-Optimierung** · offen: Blog-Daten 2020 + Logo-Cover, WAITING 179 robots/llms/sitemap vor Go-LIVE · **04.10.–08.10. abgeschlossen: Tags-Themenwelt ✅ · Hub-Startseiten (Stitch) ✅ · Produkt-/Blog-500-Fix ✅ · Gesamt-Audit + Fix-Block 1–4 ✅ · KI-Assistent-Audit ✅ · KI-Sprachprüfung ✅ (OpenRouter/gpt-4o-mini) · Autorenprofil ✅ · Offizieller Weg ✅ · Spellfix-Regression behoben ✅ (PATCH-005, E2E bewiesen) · DSGVO-Texte ✅ · Config-Drift ✅**
> **Doku-Basis:** Architektur-Handbuch, API-Referenz, Admin-Handbuch, Deployment-Guide (3-fach auditiert R1→R3, 2× Gemini-Review)

---

## 🔥 Closed Beta 30.09. — MUSS (Beta-Blocker)

> **Ziel:** Closed Beta am **30.09.2026**. Diese Punkte sind vor Beta-Start zu klären (3-Experten-Audit 29.09., Konsolidiert + gegen Beweise verifiziert). Alles andere darf während der Beta offen bleiben — siehe die drei Klassen unten.
> **Offizielles BETA-KRITERIUM (s. u.):** P13 Zero-Click ✅ · P16 LLM-Dashboard ✅ · **P14 Share-of-Voice ✅ 30.09.** — ALLE Beta-Kriterien erfüllt (Messmethodik: `01_Design/P14_SHARE_OF_VOICE_MESSPLAN.md`, Modul `aeo_sov`, Report `/admin/reports/share-of-voice`).

| # | Task | Beweis / Root | Aufwand | Status |
|---|------|---------------|---------|--------|
| BB1 | Produkt-Detailseiten 403 → 200 + aus Produktliste verlinken | Paket 6 (6.8/6.A/Z1), `/tmp/aeo-p6-42.txt` | M | ✅ `e0c886b` + `3576ba6` (30.09.) |
| BB2 | team_credit DB-Fehler „Unknown column 'status'“ beheben | Paket 6 (Z2), `/tmp/aeo-p6-118.txt` | S | ✅ `dfa4a734` (30.09.) |
| BB3 | node-JSON-LD nid 84/85: leere Arrays füllen | Paket 6 (6.9/6.C), `/tmp/aeo-p6-47.txt` | S | ✅ `77156f6` (30.09.) |
| BB4 | llms.txt: JSON-LD/Schema-Erwähnung ergänzen | Paket 6 (6.10), `/tmp/aeo-p6-116.txt` | S | ✅ `a9015e7` (30.09.) |
| BB5 | 114 DB-Queries/Seite → < 50 | Paket 6 (6.6), Beweise `/tmp/aeo-p6-104/69/73` (Sep 29: 114/ /de) | M | ✅ 30.09. (`2ac3d4c`): /de 114→25, Dashboard 157→36, Report 32, alle Seiten <50 steady |
| BB6 | F17 Teamer-Redirect + Teamer-Dashboard (Login-Roundtrip Beta-Tester) | F-Sektion / L-Sektion | M | ✅ 30.09. (`110aaf6`): 3 Mechanik-Cases + teamer1-Roundtrip 200 bewiesen |
| BB7 | P14 Share-of-Voice bauen (BETA-KRITERIUM — **vor Beta-Start**, Philipp 29.09.) | `01_Design/P14_SHARE_OF_VOICE_MESSPLAN.md` | L | ✅ 30.09. (Mess-Engine + 3-Runden-Audit + Aggregator + Report-UI §5 + Wochen-Cron)

**Klasse „darf in der Beta offen bleiben":** canonical=localhost (6.B) · srcset/lazy (6.3) · Lighthouse/CWV (6.1/6.2) · Tracking-E2E (13.12) · F5/F12/F15/F18 · G5–G10 Mobile · I2–I10 · J2–J15 · K2–K4/K6 (DB-Dump genügt für Beta) · M3/M6–M20 · P2–P5 · Q1–Q7 · N14 Devel-Modul (Tailscale-only) · N23 Crontab (manueller Import)
**Klasse „später (vor Go-Live)":** §6-Abnahme = Phase 13 (K7–K14) · R1–R3-Findings · Stitch-Token-Abgleich · WCAG-AA · Load-Test 5 Hubs · Monitoring/Alerting
**Erledigt + verifiziert 29.09.:** ~~D1 Parser-Bug~~ (`5c4a9dd`: 372 → 496 Checks) · ~~D2 Klartext-Logins~~ (`5c4a9dd`, live 0 Treffer) · ~~D3 PHPStan-Zahl~~ (`1189bff`/`ba28e09`) · ~~D4 CORS-Wildcard~~ (`2c9cc38`) · ~~D5 Stats hartcodiert~~ + ~~D6 Scorecard-Totcode~~ (`5c4a9dd`)

---

## Phase 17 — World4You-Migration + Shopify + Kollektionen (02.10.2026)

**Ziel:** Live-Betrieb auf World4You (`www.watercraft-fishing.com`), Shopify-Anbindung, Kollektions-Struktur.

| # | Task | Deps | Std |
|---|------|------|-----|
| 17.1 | Migration → World4You www94 (Composer `~/web`, Docroot `~/web/watercrafthub`, MariaDB `9715480db12`) + QA-Gate 9/9 (`deleg_e9788eb6`) | — | 8 ✅ |
| 17.2 | Subdomains `boilies.`/`tackle.`/`bekleidung.` + HubResolver | 17.1 | 2 ✅ |
| 17.3 | Shopify: Secret via Vault-Pipe (4 Hubs, je 38 Z.) + 3 Webhooks + Ersteinfuhr 166/166 (HMAC-Replays) | 17.1 | 4 ✅ |
| 17.4 | Hub-Verteilung + `category_mapping`: „Dies & Das\"→tackle (dauerhaft), bekleidung unpublished (Nodes 230–233 status=0) | 17.3 | 1 ✅ |
| 17.5 | Kontaktseite komplett (Honeypot, OSM-Embed, Erfolgsmeldung+Auto-Scroll) | 17.1 | 3 ✅ |
| 17.6 | Bugfix-Batch: 404 „Bearbeiten\" (Query-Alter `2c72dd2c`+`8cee6531`), Claro-Overlay (`168ae7a9`+`232de627`), Featured-Workflow (`5c89edc`) | — | 3 ✅ |
| 17.7 | Kollektionen: `/kollektionen` + `/kollektion/{type}` + Produkt-Badge (`af016251`, `fd53d908`, `89d915cf`) — 9 Serien + 4 Sonstige | 17.3 | 4 ✅ |
| 17.8 | Beta-Sperre-Loch `/kollektion*` geschlossen: `_permission: access content` (`5249f96c`) | 17.7 | 0.2 ✅ |
| 17.9 | Empfänger-Wechsel Kontaktformular auf echte Mail (aktuell info@einfach-online.dev) | 17.5 | 0.2 ⬜ |
| 17.10 | SSL-Nachcheck (443, Zertifikat, Redirect-Chain) | 17.1 | 0.5 ⬜ |
| 17.11 | WAITING 179: robots/llms/sitemap vor Go-LIVE öffnen | — | 0.5 ⬜ |
| 17.12 | Test-Nodes 50–53/96 unveröffentlichen? (Entscheidung Philipp) | — | 0.2 ⬜ |
| 17.13 | aeo:sync = Stub (laufender Sync via Webhooks) — Lücke dokumentiert | 17.3 | 2 🔴 |
| 17.14 | Shop-URL künftig `shop.watercraft-fishing.com` (Trusted-Hosts + HubResolver + Webhook-URLs) | — | 1 ⬜ |
| 17.15 | Claude-AEO-Optimierung (23,3 % Mention) | — | 3 ⬜ |

---

## Phase 0 — Environment (Optiplex Test-Umgebung)

**Ziel:** Saubere, getrennte Test-Umgebung auf dem Optiplex. Apache VHost mit Subdomain-Routing, MySQL-DB, Redis. KEIN Code — reine lokale Infrastruktur. Getrennt vom alten `/mnt/projekte/aeo-hub/`.

| # | Task | Deps | Std |
|---|------|------|-----|
| 0.1 | Apache VHost: `*.aeo-hub.local` → `/mnt/projekte/aeo-hub-v2/web`, `<Directory AllowOverride All>` | — | 0.5 ✅ |
| 0.2 | Apache Security: `<FilesMatch "\.(md|txt|log|sql|gpg|env)$"> Require all denied` | 0.1 | 0.2 ✅ |
| 0.3 | `/etc/hosts` Subdomain-Simulation: watercraft, carp24, smartfish, tennishalle, +1 Reserve | 0.1 | 0.2 ✅ |
| 0.4 | MySQL: `CREATE DATABASE aeo_hub_v2`, User + Rechte | — | 0.3 ✅ |
| 0.5 | Redis: läuft bereits (Port 6379) — `requirepass` prüfen, Drupal-Redis-Modul composer-require | — | 0.2 ✅ |
| 0.6 | Projekt-Verzeichnis: `/mnt/projekte/aeo-hub-v2/`, `web/sites/default/files/`, `chown www-data` | — | 0.2 ✅ |
| 0.7 | `settings.php`: DB-Credentials (aeo_hub_v2), Redis-Config, `$settings['reverse_proxy']`-Platzhalter | 0.6 | 0.3 ✅ |
| 0.8 | `.env`-File: DEEPSEEK_API_KEY, OPENROUTER_API_KEY, SMTP_PASSWORD, Rechte **`chgrp www-data .env && chmod 640 .env`** (Korrektur 10.09.2026: `chmod 600` war falsch — `settings.php` lädt die Secrets per `putenv()`, der Apache-Worker www-data konnte die Datei daher nicht lesen und alle Keys waren im Web-Kontext leer) | 0.6 | 0.2 ✅ |
| 0.9 | `composer create-project drupal/recommended-project` in `/mnt/projekte/aeo-hub-v2` | 0.7 | 0.5 ✅ |
| 0.10 | Drush: `vendor/bin/drush si --existing-config` → Test-Installation validieren | 0.9 | 0.3 ✅ |
| 0.11 | ngrok installieren für Shopify-Webhook-Tests | — | 0.2 ✅ |

**Checkpoint:** `curl -H "Host: watercraft.aeo-hub.local" http://localhost/` → Drupal-Installation antwortet. `vendor/bin/drush cr` läuft. Redis `PING` → `PONG`.

> **Getrennt vom alten System:** Neues Verzeichnis `/mnt/projekte/aeo-hub-v2/` — keine Überschneidung mit `/mnt/projekte/aeo-hub/`.

---

## Phase 1 — Foundation (Drupal + Hub-Entity)

**Ziel:** Saubere Greenfield-Modul-Struktur, Hub-Entity mit BaseFieldDefinition.

| # | Task | Deps | Std |
|---|------|------|-----|
| 1.1 | `composer create-project drupal/recommended-project` in `/var/www/aeo-hub` | 0.9 | 0.5 ✅ |
| 1.2 | Custom-Module-Gerüst: `aeo_hub`, `aeo_analytics`, `aeo_multihub` | 1.1 | 1 ✅ |
| 1.3 | Hub-Entity: `Drupal\aeo_multihub\Entity\Hub` (Content Entity) | 1.2 | 2 ✅ |
| 1.4 | **BaseFieldDefinition** für ALLE String-Felder: accent_color, headline_font, body_font, mono_font, hero_title, hero_subtitle, tagline, cta_label/url, cta_secondary_label/url, nav_cta_label, social_*, footer_*, google_*, cookie_*, hub_brand_voice, custom_css — und **`shopify_domain`** (string) für Webhook-Routing | 1.3 | 4 ✅ |
| 1.5 | Media-Entity-References: `field_og_image`, `logo_path`, `favicon_path`, `hero_image` | 1.4 | 1 ✅ |
| 1.6 | Entity-Validierung: Subdomain-Regex, UniqueField, Length:max=255, preSave() | 1.3 | 1 ✅ |
| 1.7 | Config-Schema `aeo_hub.schema.yml` + Permissions | 1.6 | 0.5 ✅ |
| 1.8 | Default-Hub in `aeo_hub.hubs.yml` anlegen | 1.7 | 0.3 ✅ |

**Checkpoint:** `drush ev "loadByProperties([])"` → 1 Hub (default). `SELECT * FROM aeo_hub` → 1 Zeile.

---

## Phase 2 — Core Routing (Das Gehirn)

**Ziel:** HubResolver-Service, Subdomain-Routing, Theme-Injection.

| # | Task | Deps | Std |
|---|------|------|-----|
| 2.1 | `aeo_hub.hub_resolver` Service (ersetzt HubContext + HubThemeManager) | 1.3 | 2 ✅ |
| 2.2 | `HubResolverSubscriber`: KernelEvents::REQUEST prio 255, `_aeo_hub_id` setzen | 2.1 | 1 ✅ |
| 2.3 | Response-Event prio 200: CSS-Custom-Properties via `:root` injecten | 2.2 | 1 ✅ |
| 2.4 | Cache-Tag `hub:{hub_id}` + Cache-Kontext `hub` | 2.2 | 0.5 ✅ |
| 2.5 | Canonical-Tag pro Subdomain (`<link rel="canonical" href="...">`) | 2.2 | 0.5 ✅ |
| 2.6 | `aeo_hub.routing.yml` + Controller für `/jsonld`, `/llms.txt`, `/api/` | 2.2 | 1 ✅ |

**Checkpoint:** `curl -H "Host: watercraft.aeo-hub.local" http://localhost/` → Theme-Variablen, Canonical korrekt.

---

## Phase 3 — Content-Isolierung (Kein Bleed)

**Ziel:** 10 Content-Types, `field_hub_reference`, automatische Query-Isolation.

| # | Task | Deps | Std |
|---|------|------|-----|
| 3.1 | 10 Content-Types anlegen (Product, Blog, FAQ, Autor, Event, Video, HowTo, LocalBusiness, Page, Article) | 1.1 | 3 ✅ |
| 3.2 | `field_hub_reference` auf ALLEN 10 CTs (Entity-Reference → aeo_hub, Pflichtfeld) | 3.1 | 1 ✅ |
| 3.3 | `field_aeo_answer` auf ALLEN 10 CTs (string_long) | 3.1 | 0.5 ✅ |
| 3.4 | `hook_entity_query_alter()` in aeo_multihub — automatische Hub-Filterung | 3.2 | 1.5 ✅ |
| 3.5 | Product-CT: Shopify-Felder (shopify_id, handle, vendor, price, compare_at, etc.) | 3.1 | 1 ✅ |
| 3.6 | View-Modes pro CT: `full`, `teaser`, `card`, `aeo_snippet` | 3.1 | 1 ✅ |
| 3.7 | Views: frontpage_products, frontpage_blogs (Hub-gefiltert via Query-Alter) | 3.4 | 1.5 ✅ |

**Checkpoint:** Node auf Hub A erstellen → auf Hub B NICHT sichtbar. Query-Alter greift.

---

## Phase 4 — Shopify-Integration

**Ziel:** Webhook-First Sync, QueueWorker, LockBackend.

| # | Task | Deps | Std |
|---|------|------|-----|
| 4.1 | `aeo_hub.shopify_webhook` Controller: `X-Shopify-Shop-Domain` → hub_id-Mapping | 2.6 | 1.5 ✅ |
| 4.2 | HMAC-Validierung (`hash_hmac('sha256', ...)`) | 4.1 | 0.5 ✅ |
| 4.3 | `LockBackendInterface` pro `shopify_id` (Redis-backed) | 4.1 | 1 ✅ |
| 4.4 | `aeo_hub.shopify_import` Service: Produkt-Node erstellen/updaten | 4.1 | 2 ✅ |
| 4.5 | QueueWorker: `aeo_hub_shopify_import` (50 Items/Durchlauf) | 4.4 | 1.5 ✅ |
| 4.6 | Delta-Cron: `vendor/bin/drush aeo:sync` (nur `updated_at` > letztes Sync) | 4.4 | 1 ✅ |
| 4.7 | Drafts-Filter: `strtolower($status) === 'active'` | 4.4 | 0.3 ✅ |

**Checkpoint:** ngrok → Shopify-Test-Store → Webhook → Produkt erscheint im richtigen Hub.

---

## Phase 5 — AEO/GEO-Engine

**Ziel:** JSON-LD, llms.txt, Answer-First-Scoring, KI-Integration.

| # | Task | Deps | Std |
|---|------|------|-----|
| 5.1 | `aeo_hub.jsonld_generator`: Product+Offer+shippingDetails+returnPolicy+aggregateRating | 3.1 | 2 ✅ |
| 5.2 | Site-Level JSON-LD: Organization+WebSite+Products (`/jsonld`) | 5.1 | 1 ✅ |
| 5.3 | `/jsonld/node/{node}` Route + Controller | 5.1 | 1 ✅ |
| 5.4 | `aeo_hub.llms_txt_generator`: Markdown-Index (NUR Frontend-URLs) | 3.1 | 1.5 ✅ |
| 5.5 | `/llms.txt` Route + Controller | 5.4 | 0.5 ✅ |
| 5.6 | `field_aeo_answer` in ersten 500 DOM-Tokens (Template-Level) | 3.3 | 0.5 ✅ |
| 5.7 | `aeo_analytics.score_calculator`: 4-Faktor-Score (answer_first, jsonld, meta, structure) | 5.1 | 2 ✅ |
| 5.8 | `aeo_analytics.live_score`: KI-API-Integration (DeepSeek) | — | 2 ✅ |
| 5.9 | `aeo_hub.answer_generator`: KI-gestützte AEO-Antwort | 5.8 | 1.5 ✅ |
| 5.10 | `aeo_hub.sitemap_generator`: Dynamische sitemap.xml + robots.txt pro Hub | 3.4 | 1 ✅ |
| 5.11 | `aeo_hub.llm_tracker`: KI-API-Calls tracken & loggen (Architektur §5) | 5.8 | 0.5 ✅ |

**Checkpoint:** `curl /jsonld/node/1` → valides JSON-LD mit shippingDetails. `/llms.txt` → Markdown-Index.

---

## Phase 6 — Theme & SDC

**Ziel:** Tailwind v4 Theme, 6 SDCs, CSS-Custom-Properties.

| # | Task | Deps | Std |
|---|------|------|-----|
| 6.1 | `aeo_theme` Basis: Tailwind v4 + package.json (`tailwindcss ^4`) | — | 1 ✅ |
| 6.2 | `src/input.css`: `@import "tailwindcss"` + CSS-Custom-Properties | 6.1 | 0.5 ✅ |
| 6.3 | `page.html.twig`: Regionen + `hub_theme`-Injection + Canonical | 2.5 | 1 ✅ |
| 6.4 | SDC: `hero` (component.yml + hero.twig + **JSON-Schema** für Canvas) | 6.1 | 2 ✅ |
| 6.5 | SDC: `card` (component.yml + card.twig + **JSON-Schema**) | 6.1 | 1.5 ✅ |
| 6.6 | SDC: `feature-card` (component.yml + **JSON-Schema**) | 6.5 | 1 ✅ |
| 6.7 | SDC: `button` | 6.1 | 0.5 ✅ |
| 6.8 | SDC: `section-header` | 6.1 | 0.5 ✅ |
| 6.9 | SDC: `newsletter-form` | 6.1 | 1 ✅ |
| 6.10 | Node-Templates SDC-Embedded: `node--product.html.twig`, `node--blog.html.twig` | 6.5 | 1.5 ✅ |
| 6.11 | `bg-[var(--color-accent)]`-Pattern für Hub-Theme (EIN CSS für alle 5 Hubs) | 6.2 | 0.5 ✅ |

**Checkpoint:** 5 Hubs mit unterschiedlichen Farben — alle nutzen dasselbe `dist/style.css`.

---

## Phase 7 — API & Security

**Ziel:** Alle 10 Endpunkte, Auth, CSP, Fehler-Responses.

| # | Task | Deps | Std |
|---|------|------|-----|
| 7.1 | `/api/v1/score/{nid}`: Permission `access aeo dashboard` | 5.7 | 0.5 ✅ |
| 7.2 | `/api/v1/crawlers` + `/api/v1/crawlers/stats`: Public | — | 1 ✅ |
| 7.3 | `/api/v1/jsonld/{nid}`: Public | 5.3 | 0.3 ✅ |
| 7.4 | `/aeo-api/live-score`: Permission `create blog content` | 5.8 | 1 ✅ |
| 7.5 | `/aeo-api/generate-answer`: Permission `create blog content` | 5.9 | 0.5 ✅ |
| 7.6 | CSP-Header: vollständig (frame-src youtube, interest-cohort, etc.) | — | 0.5 ✅ |
| 7.7 | Fehler-Responses: 400/401/403/404/500 mit JSON-Body | 7.1 | 0.5 ✅ |
| 7.8 | Auth-Doku: Public vs Permission vs HMAC | — | 0.3 ✅ |

**Checkpoint:** `curl -I` → CSP vollständig. `curl /api/v1/score/1` → 403 Forbidden.

---

## Phase 8 — Deployment & DR

**Ziel:** Redis, Cloudflare, Backup-Strategie, Go-Live.

| # | Task | Deps | Std |
|---|------|------|-----|
| 8.1 | Redis Drupal-Modul aktivieren + Cache-Config | 0.5 | 1 ✅ |
| 8.2 | Cloudflare CDN + Cache-Tag-Purger (`hub:{hub_id}`) | 0.1 | 1 ✅ |
| 8.3 | Cron-Jobs: Shopify-Sync (15m), Cache-Cleanup (stündlich), Backup (täglich), SSL-Renewal | 0.8 | 0.5 ✅ |
| 8.4 | DR: Tägliche Hetzner-Snapshots + `mysqldump` → Storage Box (verschlüsselt) | 0.1 | 0.5 ✅ |
| 8.5 | Performance-Tuning: InnoDB 4 GB final, OPcache validieren, PHP-FPM monitoren | 0.4 | 0.5 ✅ |

**Checkpoint:** `redis-cli PING` → PONG. Cloudflare Analytics zeigt Traffic pro Subdomain.

---

## Phase 9 — QA & Launch

**Ziel:** 3-fach Audit, Gemini-Final-Review, 5 Hubs live.

| # | Task | Deps | Std |
|---|------|------|-----|
| 9.1 | Faktencheck: Alle Endpoints, CTs, Services gegen Doku | 8.5 | 2 ✅ |
| 9.2 | Content-Isolations-Test: Cross-Hub-Bleed | 3.4 | 1 ✅ |
| 9.3 | Shopify-E2E: Webhook → Node → Frontend | 4.7 | 1 ✅ |
| 9.4 | Performance: Lighthouse >95, WebPageTest | 8.2 | 1 ✅ |
| 9.5 | Sicherheit: CSP, CORS, XSS, CSRF | 7.6 | 1 ✅ |
| 9.6 | Gemini-Final-Review: Alle Docs + Live-System prüfen | 9.1 | 1 ✅ |
| 9.7 | 5 Hubs anlegen: watercraft, carp24, smartfish, tennishalle, +1 Reserve | 8.5 | 1 ✅ |
| 9.8 | Go-Live | 9.6 | 0.5 ✅ |

**Test-Checklisten (aus Audits):**
- 11-Punkte CT-Live-Test pro Content-Type
- 4-Punkte Integrations-Test (Shopify→Drupal→Frontend)
- 10-Punkte Edge-Case-Robustness (leere Felder, Sonderzeichen, Massen-Import)

**Checkpoint:** 5 Hubs live, alle Tests grün, Gemini approved.

---

## Phase 10 — Frontpage Features (Featured Products + Promotions)

**Ziel:** Featured Products + Aktions-Slider auf Hub-Frontpages. 3-Experten-auditiert (2 Runden, 18 Findings). Plan: `01_Design/SPRINT_FRONTPAGE_PLAN.md`.

| # | Task | Deps | Std |
|---|------|------|-----|
| 10.1 | B0a: field_featured (Boolean) via FieldStorageConfig + hook_update_N 8018 | — | 1 ✅ |
| 10.2 | B0b: Featured-Filter + Cache in aeo_theme_get_product_items() | 10.1 | 1 ✅ |
| 10.3 | B1a: Promotion CT via NodeType::create() + 4 Felder (hook_update_N 8019) | — | 2 ✅ (verifiziert 05.10.: CT „Aktion" + 8/8 Felder) |
| 10.4 | B1b: Promotion restliche 4 Felder + Displays (hook_update_N 8020) | 10.3 | 1 ✅ (verifiziert 05.10.: 8 Felder live) |
| 10.5 | B2: Hub-Entity 3 BaseFields + Vertical Tabs (hook_update_N 8021) | 10.1 | 2 ✅ |
| 10.6 | B3: Promotion-Logik + Auto-Ausblenden + Cache | 10.4 | 2 ✅ |
| 10.7 | B4: promotion-slider SDC + Splide.js Vendor-Library | 10.2, 10.6 | 3 ✅ |
| 10.8 | B5: page--front.html.twig ERWEITERN (templates/page/) | 10.7 | 1 ✅ |
| 10.9 | B6: Admin-UX (Permissions, Views, Quick-Edit) | 10.4 | 3 ✅ |

**Checkpoint:** Frontpage zeigt Featured Products (Hub-gefiltert) + aktive Promotionen (Datum-basiert) + Blog + Kontakt. Editor kann Produkt als Featured markieren + Promotion erstellen. Splide Carousel funktioniert auf Mobile.


---

## Phase 11 — Go-Live Sprint (Audit → Fix → Wartungsmodus)

**Ziel:** Kompletter Audit des gesamten Projekts → alle Fixes → Go-Live im Wartungsmodus für Hub-Testing.

### A1: Backend-Audit

| # | Task | Status |
|---|------|--------|
| 11.1 | Hub-Entity: Alle 50+ BaseFields korrekt? | ✅ |
| 11.2 | hook_update_N: Alle Updates sauber (8001-8024)? | ✅ |
| 11.3 | Cache-Invalidierung: Tags korrekt? | ✅ |
| 11.4 | Hub-Resolver: Multi-Hub-Isolation funktioniert? | ✅ |
| 11.5 | Content-Types: product, promotion, blog korrekt? | ✅ |
| 11.6 | Views: Alle Views funktional? | ✅ |
| 11.7 | Permissions: admin vs teamer1 korrekt? | ✅ |
| 11.8 | Services: Alle DI-Services ladbar? | ✅ |
| 11.9 | Module: Alle Custom-Module aktiv + keine Fehler? | ✅ |

### A2: Frontend-Audit

| # | Task | Status |
|---|------|--------|
| 11.10 | Frontpage: Alle Sektionen sichtbar? | ✅ |
| 11.11 | Frontpage: show_* Checkboxen funktionieren? | ✅ |
| 11.12 | Frontpage: *_title Variablen werden übernommen? | ✅ |
| 11.13 | Footer: 4 Spalten + Kontakt aus Hub? | ✅ |
| 11.14 | Navbar: Menü aus Hub? | ✅ |
| 11.15 | Promotion-Slider: Splide.js funktioniert? | ✅ |
| 11.16 | Product-Cards: Werden angezeigt? | ✅ |
| 11.17 | Blog-Section: Werden Posts angezeigt? | ✅ |
| 11.18 | Instagram-Block: Wird gerendert? | ✅ |
| 11.19 | Responsive: Mobile korrekt? | ✅ |
| 11.20 | Klaro Cookie-Consent: Funktioniert? | ✅ |

### A3: Admin/UX-Audit

| # | Task | Status |
|---|------|--------|
| 11.21 | Hub-Edit: Alle Tabs sichtbar? | ✅ |
| 11.22 | Hub-Edit: Hero Image Widget funktioniert? | ✅ |
| 11.23 | Hub-Edit: Footer-Kontakt-Felder sichtbar? | ✅ |
| 11.24 | Hub-Edit: Frontpage show_* + *_title Felder? | ✅ |
| 11.25 | Hub-Edit: Menü-Dropdown funktioniert? | ✅ |
| 11.26 | Content erstellen: Promotion möglich? | ✅ |
| 11.27 | Content erstellen: Product möglich? | ✅ |
| 11.28 | Content erstellen: Blog möglich? | ✅ |
| 11.29 | teamer1 Login + Permissions? | ✅ |

### A4: Sicherheits-Audit

| # | Task | Status |
|---|------|--------|
| 11.30 | XSS: Keine unescaped Outputs? | ✅ |
| 11.31 | CSRF: Alle Forms geschützt? | ✅ |
| 11.32 | Permissions: Keine Lücken? | ✅ |

### A5: Go-Live (Wartungsmodus)

| # | Task | Status |
|---|------|--------|
| 11.33 | Wartungsmodus aktivieren | ✅ |
| 11.34 | Frontpage lädt (200 OK)? | ✅ |
| 11.35 | Admin kann sich einloggen? | ✅ |
| 11.36 | Hub-Edit funktioniert? | ✅ |
| 11.37 | Philipp testet alle Hubs | ⬜ |
| 11.38 | Wartungsmodus deaktivieren | ✅ |

**Checkpoint:** Philipp testet alle Hubs im Wartungsmodus. Bei Problemen: Fix → Commit → Deploy.

### A1+: Backend-Ergänzungen (Experten-Review)

| # | Task | Status |
|---|------|--------|
| 11.39 | Config-Sync-Status prüfen (drush cst) | ✅ |
| 11.40 | Drupal System-Status (drush status) | ✅ |
| 11.41 | Dateisystem: sites/default/files Berechtigungen | ✅ |
| 11.42 | Watchdog-Logs prüfen (drush wdt) | ✅ |
| 11.43 | Cron & Queue funktionieren? | ✅ |
| 11.44 | Backup erstellen VOR Go-Live | ✅ |

### A2+: Frontend-Ergänzungen (Experten-Review)

| # | Task | Status |
|---|------|--------|
| 11.45 | Produkte-Übersicht (/produkte) funktioniert? | ✅ |
| 11.46 | Blog-Übersicht (/blog) funktioniert? | ✅ |
| 11.47 | Product-Detail (/produkte/[nid]) funktioniert? | ✅ |
| 11.48 | Blog-Detail (/blog/[nid]) funktioniert? | ✅ |
| 11.49 | SDC-Component.yml Vollständigkeit prüfen | ✅ |
| 11.50 | Leer-/Fehler-Zustände prüfen (leere Listen) | ⬜ |

### A3+: Admin/UX-Ergänzungen (Experten-Review)

| # | Task | Status |
|---|------|--------|
| 11.51 | Content editieren/löschen funktioniert? | ✅ |
| 11.52 | Content-Übersichten (/admin/content) funktionieren? | ✅ |
| 11.53 | Medien-Manager: Image-Upload funktioniert? | ✅ |
| 11.54 | teamer1 Wartungsmodus-Permission prüfen | ⬜ |
| 11.55 | Admin kann Teamer anlegen? | ✅ |
| 11.56 | Hub-Edit: Bild-Upload für Branding/Logo? | ⬜ |

### A5+: Go-Live Ergänzungen

| # | Task | Status |
|---|------|--------|
| 11.57 | Deployment-Befehl dokumentieren | ✅ |
| 11.58 | Rollback-Plan erstellen | ✅ |
| 11.59 | 24h Beobachtungsphase nach Live-Schaltung | ⬜ |

---

## Phase 12 — Alpha-Release (Komplett-Audit + Go-Live Wartungsmodus)

**Ziel:** ALLE Features aus Präsentation (16) + Audit (20) testen → Fixes → Alpha-Status → Go-Live im Wartungsmodus.
**Quellen:** PRAESENTATIONS_ABGLEICH.md (16 Features), PHASE_C_REPORT (20 Features), ADMIN_HANDBUCH, MASTER_TODO

---

### A: PRÄSENTATIONS-FEATURES (16 — Kundenversprechen)

| # | Feature | Test | Status |
|---|---------|------|--------|
| P1 | answer_first KI-Antworten (200-Zeichen) | Blog-Node: field_aeo_answer befüllt? Frontend sichtbar? | ✅ |
| P2 | JSON-LD für 8 Content-Typen | /jsonld prüfen, Blog/Product/FAQ/Video je 1 Node → JSON-LD valid? | ✅ |
| P3 | llms.txt Generator | /llms.txt aufrufen → Inhalt korrekt? | ✅ |
| P4 | Hub-Wechsel (Branding) | accent_color #66B032 im HTML | ✅ |
| P5 | AEO Score-Ampel | Backend-Hilfe, nicht sichtbar (per Philipp OK) | ✅ |
| P6 | Influencer-Zugänge | teamer1 (content_editor) existiert, Login 200 | ✅ |
| P7 | YouTube-Einbettung (DSGVO) | /videos 200, Video-Node nid=25, JSON-LD korrekt | ✅ |
| P8 | Instagram-Galerie | SDC instagram-section + CSS geladen + Block-Templates | ✅ |
| P9 | Shopify-Integration | 4 Produkte, 13 Shopify-Fields | ✅ |
| P10 | Multi-User-Workflow | 3 User: admin, teamer1 (content_editor), teamer2 (influencer) | ✅ |
| P11 | Social-Media-Autoposting | ✅ **ENTFÄLLT (02.10. Philipp bestätigt; ursprünglich entschieden 29.09.):** Wird nicht gebaut. Versprechen in der Präsentation getauscht gegen Share-of-Voice (P14 gebaut). Beta-Kriterium (Z. 465) entsprechend korrigiert. | ✅ |
| P12 | LLM-Analytics | aeo_llm_tracker Tabelle existiert | ✅ |
| P13 | Zero-Click-Tracking | aeo_chat_log Tabelle existiert | ✅ |
| P14 | Share-of-Voice | ✅ GEBAUT 30.09. — Modul `aeo_sov` (Schema §3.4, Runner, Scorer, Aggregator, Report, Cron) mit dokumentierter Messmethodik | ✅ |
| P15 | Provisions-Modell | ✅ **ENTFÄLLT (29.09., Philipp)** — durch das **Reward-System** abgedeckt (Team-Credits / Rewards / Redemptions / Rangliste, Modul `aeo_challenges`). Kein separates Provisionsmodell nötig | ✅ |
| P16 | LLM-Zugriffe im Dashboard | LLM Analytics Sektion: 2 Calls, 1500 Tokens, Ø 1.87s | ✅ |

### B: AUDIT-FEATURES (20 — Core Works As Intended)

| # | Feature | Test | Status |
|---|---------|------|--------|
| F1 | Hub-Entity + Admin-Routen | /admin/aeo/hubs → 4 Hubs gelistet? Edit funktioniert? | ✅ |
| F2 | Hub-Isolation | Product auf boilies-Hub → auf default-Hub = 403? | ✅ |
| F3 | JSON-LD Generator | /jsonld → @graph mit 4+ Typen? | ✅ |
| F4 | KI-Chat (Budget, Consent, DSGVO) | Chat-Button → Consent → Frage → Antwort? Ohne Consent = 403? | ✅ |
| F5 | Live-Score + ScoreCalculator | /aeo-api/live-score erreichbar? Score berechnet? | ⬜ |
| F6 | Admin-Dashboard | /admin/aeo/dashboard → 200? KPIs sichtbar? | ✅ |
| F7 | Social-Profile-Links | Footer: FB/IG/YT Links sichtbar? DSGVO-SVGs? | ✅ |
| F8 | Kontakt-Formular | /contact → Formular → Absenden → DB-Eintrag? | ✅ |
| F9 | Login (Wrapper) | /de/user/login → teamer1 Login → Dashboard? | ✅ |
| F10 | FAQ/Videos/Autoren/404 SDC | /faq, /videos, /autoren, /404 → alle 200? SDCs sichtbar? | ✅ |
| F11 | Shopify-Import + Webhook | Queue existiert? Webhook-Endpoint erreichbar? | ✅ |
| F12 | ProductHubMapper + Drush | aeo:map-products --dry-run funktioniert? | ⬜ |
| F13 | /produkte Bereichsübersicht | /produkte → 3 Bereichskarten (Boilies/Tackle/Bekleidung)? | ✅ |
| F14 | Stitch-Konsistenz | Design-Tokens: Farben/Fonts korrekt? Playwright-Vision? | ⬜ |
| F15 | Chat-PDF-Report | /admin/aeo/chat-report/pdf → PDF generiert? | ⬜ |
| F16 | llms.txt + Sitemap + robots | /llms.txt, /sitemap.xml, /robots.txt → alle 200? | ✅ |
| F17 | Teamer-Redirect + Dashboard | teamer1 Login → Redirect zum Teamer-Dashboard? | ✅ `110aaf6` (Case-Tests + Roundtrip „Willkommen, teamer1!") |
| F18 | Crawler-Report + Widget | /admin/reports/aeo-crawlers → 200? Daten sichtbar? | ⬜ |
| F19 | Endspiel-Pipeline G0-G5 | qa-gate.sh + smoke-routes.sh laufen durch? | ✅ |
| F20 | Admin-Handbuch | ADMIN_HANDBUCH.pdf vorhanden? 22 Screenshots? | ✅ |

### C: SYSTEM-CHECKS (Infra + Sicherheit)

| # | Check | Test | Status |
|---|-------|------|--------|
| S1 | Config-Sync | drush cst → keine Abweichungen? | ✅ |
| S2 | System-Status | drush status → PHP, DB, Cron OK? | ✅ |
| S3 | Dateisystem | sites/default/files → Berechtigungen korrekt? | ✅ |
| S4 | Watchdog | drush wdt → keine Fehler? | ⬜ |
| S5 | Cron | Cron letzte 24h? | ✅ |
| S6 | Backup | DB-Dump + Files-Backup möglich? | ✅ |
| S7 | Cache | drush cr → Cache leert sich? Redis? | ✅ |
| S8 | Permissions | admin vs teamer1 → korrekte Rechte? | ✅ |
| S9 | XSS | Keine unescaped Outputs in Twig? | ✅ |
| S10 | CSRF | Alle Forms mit CSRF-Token? | ✅ |

### D: FRONTPAGE-KONFIGURATION (Phase 10 + 11)

| # | Check | Test | Status |
|---|-------|------|--------|
| D1 | Hero aus Hub | Hub-Edit: hero_title ändern → Frontpage zeigt neuen Titel? | ⬜ |
| D2 | Hero Image Widget | Hub-Edit: hero_image Upload → Bild sichtbar? | ⬜ |
| D3 | Footer-Kontakt aus Hub | Hub-Edit: footer_email/phone ändern → Footer zeigt neue Werte? | ⬜ |
| D4 | show_products Checkbox | Hub-Edit: show_products deaktivieren → Products-Sektion weg? | ✅ |
| D5 | show_promotions Checkbox | Hub-Edit: show_promotions deaktivieren → Slider weg? | ✅ |
| D6 | show_features Checkbox | Hub-Edit: show_features deaktivieren → Features weg? | ✅ |
| D7 | show_blog Checkbox | Hub-Edit: show_blog deaktivieren → Blog weg? | ✅ |
| D8 | show_instagram Checkbox | Hub-Edit: show_instagram deaktivieren → Instagram weg? | ✅ |
| D9 | products_title | Hub-Edit: products_title ändern → Frontpage zeigt neuen Titel? | ✅ |
| D10 | promotions_title | Hub-Edit: promotions_title ändern → Frontpage zeigt neuen Titel? | ✅ |
| D11 | features_title | Hub-Edit: features_title ändern → Frontpage zeigt neuen Titel? | ✅ |
| D12 | blog_title | Hub-Edit: blog_title ändern → Frontpage zeigt neuen Titel? | ✅ |
| D13 | Menü-Dropdown | Hub-Edit: menu_entity_id → Dropdown zeigt Menüs? | ⬜ |
| D14 | Promotion-Slider | 3 Promotions → Splide.js Carousel funktioniert? | ✅ |
| D15 | Products nur Sub-Hubs | default-Hub: keine Products. boilies-Hub: Products sichtbar? | ✅ | **Entscheidung Philipp 30.09.:** default zeigt NUR ausgewählte (field_featured) Produkte als Showcase über alle Hubs („wie Aktionen"), Katalog-Kategorie-Hubs zeigen ihre eigenen. Umgesetzt: Access-Whitelist + Query-Opt-Out (`aeo_hub_cross_hub`) + Views-OR. Legal-Pages (bundle page) global. |

### E: GO-LIVE (WARTUNGSMODUS)

> IDs **GL1–GL6** (bis 29.09. „G1–G6" — Kollision mit `### G: MOBILE & RESPONSIVE` (G1–G10) aufgelöst).

| # | Check | Test | Status |
|---|-------|------|--------|
| GL1 | Wartungsmodus aktivieren | drush state:set system.maintenance_mode 1 | ✅ |
| GL2 | Frontpage lädt | curl → 200 OK? | ✅ |
| GL3 | Admin-Login | /de/user/login → admin einloggen? | ✅ |
| GL4 | Hub-Edit funktioniert | /admin/aeo/hubs/default/edit → alle Tabs? | ✅ |
| GL5 | Philipp testet alle Hubs | Jeder Hub: Frontpage + Edit + Content | ⬜ |
| GL6 | Wartungsmodus deaktivieren | drush state:set system.maintenance_mode 0 | ✅ |

---

**ALPHA-KRITERIUM:** Alle P1-P10, P12, F1-F20, S1-S10, D1-D15, GL1-GL6 = **✅** → Alpha-Status
**BETA-KRITERIUM:** *(operative Umsetzung siehe 🔥 Closed Beta 30.09. am Dateianfang)*  ~~P11,~~ P13, P14, ~~P15,~~ P16 gebaut → Beta-Status *(Anpassung 29.09.: **P11 wird nicht gebaut** — Versprechen in der Präsentation getauscht gegen Share-of-Voice; **P15 entfällt** (Reward-System gebaut, kein Provisionsmodell nötig); **P14 wird gebaut** mit dokumentierter Messmethodik, s. `01_Design/P14_SHARE_OF_VOICE_MESSPLAN.md`)*

### F: EXPERTEN-ERGÄNZUNGEN (Runde 1)

| # | Check | Quelle | Status |
|---|-------|--------|--------|
| E1 | Backup VOR Wartungsmodus erstellen | Backend | ✅ |
| E2 | teamer1 Wartungsmodus-Permission prüfen | Admin/UX | ✅ |
| E3 | Deploy-Befehl dokumentieren | Admin/UX | ✅ |
| E4 | Impressum-Seite prüfen (kein Platzhalter) | Frontend | ✅ |
| E5 | Datenschutz-Seite prüfen (kein Platzhalter) | Frontend | ✅ |
| E6 | Klaro Cookie-Consent Voll-Audit | Frontend | ✅ |
| E7 | YouTube-Consent-E2E (manuell durchklicken) | Frontend | ✅ |
| E8 | Responsive-Check (3 Viewports: 320/768/1440) | Frontend | ✅ |
| E9 | hero_subtitle aus Hub testen | Admin/UX | ✅ |
| E10 | tagline aus Hub testen | Admin/UX | ⬜ |
| E11 | cta_label/cta_url aus Hub testen | Admin/UX | ✅ |
| E12 | cta_secondary aus Hub testen | Admin/UX | ⬜ |
| E13 | social_links aus Hub testen | Admin/UX | ⬜ |
| E14 | headline_font/body_font aus Hub testen | Admin/UX | ⬜ |
| E15 | logo_path/favicon_path aus Hub testen | Admin/UX | ⬜ |
| E16 | Content-Moderation Workflow testen | Backend | ⬜ |
| E17 | Metatag-Output prüfen | Backend | ⬜ |
| E18 | SMTP-Mail-Test (Kontaktformular) | Backend | ⬜ |
| E19 | Trusted-Host-Patterns prüfen | Backend | ⬜ |
| E20 | PHP-Konfig prüfen (memory_limit, max_execution_time) | Backend | ⬜ |
| E21 | Matomo-Consent-Kopplung prüfen | Frontend | ⬜ |
| E22 | Content editieren/löschen testen | Admin/UX | ⬜ |
| E23 | Content-Übersicht (/admin/content) testen | Admin/UX | ⬜ |
| E24 | Medien-Manager Image-Upload testen | Admin/UX | ⬜ |
| E25 | Leerzustände prüfen (leere Listen, 0 Produkte) | Frontend | ⬜ |

### G: MOBILE & RESPONSIVE

| # | Check | Test | Status |
|---|-------|------|--------|
| G1 | Frontpage Mobile (320px) | Playwright: Viewport 320 → alle Sektionen sichtbar? | ✅ |
| G2 | Frontpage Tablet (768px) | Playwright: Viewport 768 → Layout korrekt? | ✅ |
| G3 | Frontpage Desktop (1440px) | Playwright: Viewport 1440 → Layout korrekt? | ✅ |
| G4 | Navigation Mobile | Hamburger-Menü funktioniert? Links klickbar? | ✅ |
| G5 | Promotion-Slider Mobile | Splide.js Touch-Swipe funktioniert? | ⬜ |
| G6 | Footer Mobile | 4 Spalten → 1 Spalte? Links klickbar? | ✅ |
| G7 | Hub-Edit Mobile | Formular bedienbar? Tabs sichtbar? | ⬜ |
| G8 | Blog-Detail Mobile | Text lesbar? Bilder skaliert? | ⬜ |
| G9 | Produkt-Detail Mobile | Preis sichtbar? CTA klickbar? | ⬜ |
| G10 | Kontakt-Formular Mobile | Formular ausfüllbar? Absenden funktioniert? | ⬜ |

### H: PERFORMANCE

| # | Check | Test | Status |
|---|-------|------|--------|
| H1 | Lighthouse Score Frontpage | Lighthouse: Performance > 90? | ✅ |
| H2 | Lighthouse Score Blog | Lighthouse: Performance > 90? | ⬜ |
| H3 | Lighthouse Score Produkte | Lighthouse: Performance > 90? | ⬜ |
| H4 | First Contentful Paint | FCP < 1.8s? | ⬜ |
| H5 | Largest Contentful Paint | LCP < 2.5s? | ⬜ |
| H6 | Cumulative Layout Shift | CLS < 0.1? | ⬜ |
| H7 | Time to Interactive | TTI < 3.8s? | ⬜ |
| H8 | Bildoptimierung | WebP? Lazy Loading? Srcset? | ⬜ |
| H9 | CSS/JS Aggregation | Aggregiert? Minifiziert? | ⬜ |
| H10 | Redis Cache | Cache-Hit-Rate? Keys? | ⬜ |
| H11 | DB-Queries pro Seite | < 50 Queries pro Page-Load? | ⬜ |
| H12 | Page-Weight | < 2MB pro Seite? | ⬜ |

### I: CODE-QUALITÄT

| # | Check | Test | Status |
|---|-------|------|--------|
| I1 | PHP Syntax | php -l auf alle Custom-Module? | ✅ |
| I2 | Twig Syntax | Keine Twig-Error im Watchdog? | ⬜ |
| I3 | Drupal Coding Standards | phpcs drupal/coder? | ⬜ |
| I4 | Dead Code | Keine unbenutzten Funktionen/Klassen? | ⬜ |
| I5 | Hardcoded Values | Keine hardcoded Strings in Twig? | ⬜ |
| I6 | XSS-Sicherheit (Re-Test — 11.30 ✅ A4-Audit) | Keine |raw ohne Escape? | ⬜ |
| I7 | CSRF-Schutz (Re-Test — 11.31 ✅ A4-Audit) | Alle Forms mit CSRF-Token? | ⬜ |
| I8 | SQL-Injection | Keine direkten Queries? | ⬜ |
| I9 | File-Upload-Sicherheit | Nur erlaubte Typen? Größe limitiert? | ⬜ |
| I10 | Error-Handling | Keine uncaught Exceptions? | ⬜ |

### J: DRUPAL-EINSTELLUNGEN

| # | Check | Test | Status |
|---|-------|------|--------|
| J1 | Drupal-Version | 11.4.5+? | ✅ |
| J2 | PHP-Version | 8.2+? | ⬜ |
| J3 | MySQL-Version | 8.0+ oder MariaDB 10.6+? | ⬜ |
| J4 | Trusted-Host-Patterns | Gesetzt? | ⬜ |
| J5 | Hash-Salt | Gesetzt? | ⬜ |
| J6 | Config-Sync-Verzeichnis | Korrekt? | ⬜ |
| J7 | File-Permissions | sites/default/files beschreibbar? | ⬜ |
| J8 | Cron-Einrichtung | Alle 15min? | ⬜ |
| J9 | Redis-Konfiguration | Aktiv? Predis? | ⬜ |
| J10 | SMTP-Konfiguration | Zoho? Test-Mail? | ⬜ |
| J11 | Matomo-Konfiguration | Site-ID korrekt? Consent-Gating? | ⬜ |
| J12 | Klaro-Konfiguration | Services korrekt? | ⬜ |
| J13 | robots.txt | Korrekt? Hub-aware? | ⬜ |
| J14 | .htaccess | Security-Header? | ⬜ |
| J15 | settings.php | Keine sensiblen Daten im Git? | ⬜ |

### K: BACKUP & ROLLBACK

| # | Check | Test | Status |
|---|-------|------|--------|
| K1 | DB-Backup erstellen | drush sql:dump → Datei? | ✅ |
| K2 | Files-Backup erstellen | tar sites/default/files → Datei? | ⬜ |
| K3 | Config-Backup erstellen | drush cex → Verzeichnis? | ⬜ |
| K4 | DB-Restore testen | drush sql:cli < backup.sql? | ⬜ |
| K5 | Rollback-Plan dokumentieren | Schritt-für-Schritt Anleitung? | ⬜ |
| K6 | Git-Tag vor Go-Live | git tag alpha-v1? | ⬜ |

### L: TEAMER-DASHBOARD WORKFLOW

| # | Check | Test | Status |
|---|-------|------|--------|
| L1 | teamer1 Login | /user/login → teamer1 → Redirect? | ✅ |
| L2 | Teamer-Dashboard sichtbar | /admin/teamer → 200? | ⬜ |
| L3 | Blog erstellen als teamer1 | node/add/blog → Felder? Speichern? | ⬜ |
| L4 | Blog → Zur Überprüfung | Moderation-State ändern? | ⬜ |
| L5 | Admin veröffentlicht | admin → Content → Überprüfung → Veröffentlichen? | ⬜ |
| L6 | teamer1 darf NICHT veröffentlichen | Button fehlt? | ⬜ |
| L7 | teamer1 darf eigene Inhalte löschen | Löschen-Button sichtbar? | ⬜ |
| L8 | teamer1 darf NICHT fremde Inhalte bearbeiten | 403? | ⬜ |
| L9 | teamer1 → FAQ erstellen | node/add/faq → funktioniert? | ⬜ |
| L10 | teamer1 → Video erstellen | node/add/video → funktioniert? | ⬜ |
| L11 | teamer1 → Autor erstellen | node/add/autor → funktioniert? | ⬜ |
| L12 | teamer1 Redirect nach Login | → /admin/teamer statt /user/1? | ⬜ |

### M: INDUSTRIE-STANDARD ERGÄNZUNGEN (ISO/OWASP/WCAG/DevOps)

| # | Check | Quelle | Status |
|---|-------|--------|--------|
| M1 | WCAG: Alt-Texte auf allen Bildern | WCAG 1.1.1 | ✅ |
| M2 | WCAG: Kontrast-Check (4.5:1) | WCAG 1.4.3 | ✅ |
| M3 | WCAG: Keyboard-Navigation | WCAG 2.1.1 | ⬜ |
| M4 | WCAG: Skip-Link | WCAG 2.4.1 | ✅ |
| M5 | WCAG: Focus-Visible | WCAG 2.4.7 | ✅ |
| M6 | OWASP: composer audit (CVE-Scan) | OWASP A06 | ⬜ |
| M7 | OWASP: npm audit | OWASP A06 | ⬜ |
| M8 | OWASP: Rate-Limiting auf Login | OWASP A07 | ⬜ |
| M9 | OWASP: Security-Header (CSP, X-Frame) | OWASP A05 | ⬜ |
| M10 | DevOps: HTTP 503 im Wartungsmodus (Re-Test — 11.33 ✅) | Deployment | ⬜ |
| M11 | DevOps: Rollback-Plan dokumentiert | Deployment | ⬜ |
| M12 | DevOps: Monitoring nach Go-Live | Deployment | ⬜ |
| M13 | Drupal: Cache-Tag-Invalidierung testen | Drupal | ⬜ |
| M14 | Drupal: Redis-Backend-Proof | Drupal | ⬜ |
| M15 | Drupal: QueueWorker-Ausführung testen | Drupal | ⬜ |
| M16 | Drupal: Config-Sync Abweichungen klären | Drupal | ⬜ |
| M17 | Drupal: Multi-Hub-Test (alle 5 Hubs) | Drupal | ⬜ |
| M18 | Drupal: OG-Image auf Produktseiten | Drupal | ⬜ |
| M19 | Performance: Load-Test (5 Hubs) | ISO 25010 | ⬜ |
| M20 | Performance: axe-core WCAG-Scan | WCAG | ⬜ |

### N: DRUPAL-EINSTELLUNGEN (Experten-Audit 30.08.)

> ⚠️ **HISTORISCH (Stand 30.08.2026)** — widersprüchlich zur aktuellen Arbeitsliste J: N4/N5 ✅ vs. J4/J5 ⬜, N12 ✅ vs. J14 ⬜ (WD1–WD3, Experten-Audit 29.09.). **Maßgeblich ist J** — N nicht als Go-Live-Nachweis verwenden.

| # | Check | Status | Finding |
|---|-------|--------|---------|
| N1 | Drupal-Version 11.4.5+ | ✅ | 11.4.5 |
| N2 | PHP-Version 8.2+ | ✅ | 8.5.4 |
| N3 | DB-Verbindung | ✅ | Connected |
| N4 | Hash-Salt | ✅ | In settings.php |
| N5 | Trusted-Host-Patterns | ✅ | In settings.php |
| N6 | Config-Sync-Verzeichnis | ✅ | Konfiguriert |
| N7 | settings.php Berechtigungen | ✅ | Korrekt |
| N8 | Cache-Backend Redis | ✅ | Predis aktiv |
| N9 | BigPipe | ✅ | Aktiv |
| N10 | Twig-Debug AUS | ✅ | Production-Modus |
| N11 | Error-Level hide | ✅ | Korrekt |
| N12 | .htaccess Security-Header | ✅ | X-Content-Type, HSTS, Referrer-Policy |
| N13 | Custom-Module aktiv | ✅ | aeo_analytics, aeo_hub, aeo_multihub |
| N14 | **Devel-Modul** | 🔴 | **AKTIV — muss deaktiviert werden!** |
| N15 | Matomo-Modul | ✅ | Aktiv (8.x-1.26) |
| N16 | Metatag-Modul | ✅ | Aktiv (2.2.0 + OG + Twitter) |
| N17 | Pathauto-Modul | ✅ | Aktiv |
| N18 | Redirect-Modul | ✅ | Aktiv |
| N19 | Redis-Modul | ✅ | Aktiv |
| N20 | SMTP-Modul | ✅ | Aktiv (smtp.zoho.eu:465) |
| N21 | Content-Moderation | ✅ | Workflow "Editorial" aktiv |
| N22 | Cron letzte Ausführung | ✅ | 2026-08-28 21:00:01 |
| N23 | **Crontab** | 🔴 | **"No crontab for user" — MUSS eingerichtet werden!** |
| N24 | SMTP-Passwort | 🟡 | Leer (evtl. über .env?) |
| N25 | Syslog-Modul | 🟡 | Nicht aktiv (dblog OK für Alpha) |
| N26 | Tags-Taxonomie | ✅ | Vorhanden |
| N27 | Hauptmenü | ✅ | 6 Links korrekt |
| N28 | Views alle aktiv | ✅ | Alle Enabled |
| N29 | Wartungsmodus-Nachricht | ✅ | Deutsch |
| N30 | Zeitzone | ✅ | Europe/Berlin, AT |

### O: EXPERTEN-REVIEW ERGÄNZUNGEN (Runde 3)

| # | Check | Quelle | Status |
|---|-------|--------|--------|
| O1 | Prefix-Kollision fixen: Section G → GW (Mobile) | Backend | ⬜ |
| O2 | Dependencies-Spalte einfügen | Backend | ⬜ |
| O3 | Git-Status (saubere Working Tree) | Backend | ⬜ |
| O4 | composer validate | Backend | ⬜ |
| O5 | npm audit | Backend | ⬜ |
| O6 | Queue-Stuck prüfen | Backend | ⬜ |
| O7 | Error-Pages (403, 404, 500) | Backend | ⬜ |
| O8 | Cross-Hub-Isolation-Beweis | Backend | ⬜ |
| O9 | SMTP-E2E (Test-Mail senden) | QA | ⬜ |
| O10 | Session-Handling prüfen | QA | ⬜ |
| O11 | API-Error-Flow prüfen | QA | ⬜ |
| O12 | Cache-Invalidierung testen | QA | ⬜ |
| O13 | Klaro Opt-Out testen | QA | ⬜ |
| O14 | Regression-Gate nach Fixes | QA | ⬜ |
| O15 | Alpha-Kriterium überarbeiten | QA | ⬜ |

---

---

## Phase 13 — Pre-Live-Audit & Go-Live-Abnahme

**Ziel:** Offene Prüfpakete aus `01_Design/PRELIVE_AUDIT_PLAN.md` (§3) als ausführbare Tasks + Go-Live-Abnahme (§6). Ergänzt 29.09. (3-Experten-Audit, E2: 16 Gaps). X1–X3 = Dashboard-Funde D1–D6, **29.09. erledigt + verifiziert** (Commits `5c4a9dd`, `2c9cc38`, `1189bff`, `ba28e09`).

| # | Task | Deps | Std | Status |
|---|------|------|-----|--------|
| 13.1 | PHPStan MIT Config (phpstan.neon + Drupal-Stubs) durchführen | — | 1 | ⬜ |
| 13.2 | PHPStan --level=5 ohne Config (Reproduktion 29.09.) | 13.1 | 0.5 | ⬜ |
| 13.3 | composer audit CVE-Scan durchführen + dokumentieren | — | 1 | ⬜ |
| 13.4 | npm audit CVE-Scan Theme/JS durchführen | — | 0.5 | ⬜ |
| 13.5 | IDOR-Check: /api/v1/jsonld/{nid}, /api/v1/score/{nid} mit fremdem Hub → 403/404 | — | 0.5 | ⬜ |
| 13.6 | Session-Security: Timeout, Fixation, Cookie-Flags (secure/samesite) prüfen | — | 0.5 | ⬜ |
| 13.7 | DB-Query: field_hub_reference Phantom-Refs + verwaiste Nodes/Terms prüfen | — | 0.5 | ⬜ |
| 13.8 | data_table translatable=TRUE-Abweichung (Checkliste 22.09.) korrigieren | — | 0.5 | ⬜ |
| 13.9 | Cache-Tag hub:{hub_id} Invalidierung testen | 13.7 | 0.5 | ⬜ |
| 13.10 | difficulty/status Widget fixen: Allowed-Values setzen | — | 1 | ⬜ |
| 13.11 | drush-uli-Links OHNE /de-Präfix testen — Login-Roundtrip | — | 0.5 | ⬜ |
| 13.12 | Matomo Site-2-URL setzen + Tracking E2E testen | — | 0.5 | ⬜ |
| X1 | Dashboard: sprint.php Parser-Bug fixen (### ohne ##-Parent) | — | 1 | ✅ 5c4a9dd |
| X2 | Dashboard: Klartext-Logins (admin/teamer1/teamer2) aus HTML entfernen | — | 0.5 | ✅ 5c4a9dd |
| X3 | Dashboard: PHPStan-Zahl datiert + Stats live + Scorecard-Totcode weg | X1 | 1 | ✅ 5c4a9dd/ba28e09 |
| K7 | Go-Live: Pakete 1–7 mit 0🔴 bestätigen | K1 | 0.5 | ⬜ |
| K8 | Go-Live: Jeder 🟡 mit Philipp-Entscheidung | K7 | 0.5 | ⬜ |
| K9 | Go-Live: Backup+Restore grün | K1 | 1 | ⬜ |
| K10 | Go-Live: Git-Tag alpha-v1 + Rollback-Plan geprobt | K6 | 0.5 | ⬜ |
| K11 | Go-Live: 24h-Beobachtung Person + Alarmweg | — | 0.5 | ⬜ |
| K12 | Go-Live: Wartungsmodus 503 sauber | M10 | 0.5 | ⬜ |
| K13 | Go-Live: D1–D6 erledigt/abgenickt | X1 | 0.5 | ⬜ |
| K14 | Go-Live: Philipp sagt GO Live | K7 | — | ⬜ |

> WD-Hinweis (Experten-Audit 29.09.): Status-Widersprüche WD1–WD6 (N↔J, 11.x↔I6/I7/M10) — Notiz bei `### N:` + Re-Test-Vermerke; WD4–WD6 gelten als „Re-Test offen", nicht als „nie geprüft".

---

## 🛡️ SICHERHEITS-PROTOKOLL

> **Skill:** `safe-build-verify-test` (geladen und aktiv)
> **Regel:** Nach JEDEM Fix muss die Seite noch funktionieren. Kein "wir fixen das später".

### 5-Sekunden-Check (vor JEDER Aktion)
```
BACKUP VORHANDEN? → Nein → ERST BACKUP
SEITE LÄDT?      → Nein → SOFORT STOPP
PHILIPP ABGENICKT? → Nein → WARTEN
```

### 8-Schritt-Zyklus (pro Fix)
1. Backup (`drush sql:dump`)
2. Git-Tag (`git tag pre-{step}`)
3. Fix via OpenCode
4. Syntax-Check (`php -l` + `drush cr`)
5. Smoke-Test (`curl → 200`)
6. Watchdog (`drush watchdog:show`)
7. Commit (`git add -A && git commit`)
8. Philipp OK → nächster Fix

### Notfall-Prozedur (bei 500)
1. `git reset --hard pre-{step}`
2. `drush sql:cli < /tmp/backup-{step}.sql`
3. `drush cr`
4. `curl → 200` prüfen

### Dashboard-Integration
Nach JEDEM erfolgreichen Fix:
- MASTER_SPRINT.md aktualisieren (⬜ → ✅)
- Dashboard zeigt automatisch Fortschritt

### P: TEMPLATE-AUDIT (aeo_theme — selbst gebaut)

> **Quelle:** `01_Design/HANDBUCH/TEMPLATE_DOKU.md` (21 Templates, 21 SDCs, 28 CSS)
> **Fokus:** Mobile-Ready, SDC-Konsistenz, Design-Tokens, Performance

#### P1: Template-Übersicht (alle Seiten)

| # | Seite | Template | SDC | Mobile-Test | Status |
|---|-------|----------|-----|-------------|--------|
| P1.1 | Startseite (/de) | page--front.html.twig | hero, product-section, promotion-slider, feature-section, blog-section, footer | 320/768/1440 | ✅ |
| P1.2 | Blog-Übersicht (/blog) | views-view--frontpage-blogs.html.twig | blog-card | 320/768/1440 | ✅ |
| P1.3 | Blog-Detail (/blog/[nid]) | node--blog.html.twig | article | 320/768/1440 | ✅ |
| P1.4 | Produkte-Übersicht (/produkte) | views-view--produktbereiche.html.twig | product-area-card | 320/768/1440 | ✅ |
| P1.5 | Produkt-Detail (/produkte/[nid]) | node--product.html.twig | product-detail | 320/768/1440 | ✅ |
| P1.6 | FAQ (/faq) | views-view--faq-overview.html.twig | faq-item | 320/768/1440 | ✅ |
| P1.7 | Videos (/videos) | views-view--video-overview.html.twig | video-card | 320/768/1440 | ✅ |
| P1.8 | Autoren (/autoren) | views-view--autoren.html.twig | autor-card | 320/768/1440 | ✅ |
| P1.9 | Kontakt (/contact) | page--contact.html.twig | contact-form, contact-info, contact-map | 320/768/1440 | ✅ |
| P1.10 | Login (/user/login) | page--user.html.twig | — | 320/768/1440 | ✅ |
| P1.11 | 404-Seite | page--404.html.twig | button | 320/768/1440 | ✅ |

#### P2: SDC-Konsistenz (21 Komponenten)

| # | SDC | Props korrekt? | CSS vorhanden? | Mobile-Styles? | Status |
|---|-----|----------------|----------------|----------------|--------|
| P2.1 | hero | ✅ | ✅ | ⬜ | ⬜ |
| P2.2 | navbar | ✅ | ✅ | ⬜ | ⬜ |
| P2.3 | footer | ✅ | ✅ | ⬜ | ⬜ |
| P2.4 | product-section | ✅ | ✅ | ⬜ | ⬜ |
| P2.5 | product-card | ✅ | ✅ | ⬜ | ⬜ |
| P2.6 | promotion-slider | ✅ | ✅ | ⬜ | ⬜ |
| P2.7 | feature-section | ✅ | ✅ | ⬜ | ⬜ |
| P2.8 | blog-section | ✅ | ✅ | ⬜ | ⬜ |
| P2.9 | blog-card | ✅ | ✅ | ⬜ | ⬜ |
| P2.10 | article | ✅ | ✅ | ⬜ | ⬜ |
| P2.11 | faq-item | ✅ | ✅ | ⬜ | ⬜ |
| P2.12 | video-card | ✅ | ✅ | ⬜ | ⬜ |
| P2.13 | autor-card | ✅ | ✅ | ⬜ | ⬜ |
| P2.14 | product-detail | ✅ | ✅ | ⬜ | ⬜ |
| P2.15 | product-area-card | ✅ | ✅ | ⬜ | ⬜ |
| P2.16 | contact-form | ✅ | ✅ | ⬜ | ⬜ |
| P2.17 | contact-info | ✅ | ✅ | ⬜ | ⬜ |
| P2.18 | contact-map | ✅ | ✅ | ⬜ | ⬜ |
| P2.19 | button | ✅ | ✅ | ⬜ | ⬜ |
| P2.20 | consent-banner | ✅ | ✅ | ⬜ | ⬜ |
| P2.21 | chat-widget | ✅ | ✅ | ⬜ | ⬜ |

#### P3: Mobile-spezifische Checks

| # | Check | Test | Status |
|---|-------|------|--------|
| P3.1 | Hamburger-Menü | 320px: Menü-Icon sichtbar? Klickbar? Links funktionieren? | ⬜ |
| P3.2 | Hero-Section | 320px: Text lesbar? CTA klickbar? Bild skaliert? | ⬜ |
| P3.3 | Product-Cards | 320px: 1 Spalte? Bilder skaliert? Preise sichtbar? | ⬜ |
| P3.4 | Promotion-Slider | 320px: Touch-Swipe funktioniert? Pfeile sichtbar? | ⬜ |
| P3.5 | Feature-Section | 320px: 1 Spalte? Icons sichtbar? Text lesbar? | ⬜ |
| P3.6 | Blog-Cards | 320px: 1 Spalte? Bilder skaliert? | ⬜ |
| P3.7 | Footer | 320px: 1 Spalte? Links klickbar? Kontakt sichtbar? | ⬜ |
| P3.8 | Kontakt-Formular | 320px: Felder ausfüllbar? Absenden funktioniert? | ⬜ |
| P3.9 | Cookie-Consent | 320px: Banner sichtbar? Buttons klickbar? | ⬜ |
| P3.10 | KI-Chat | 320px: Widget sichtbar? Bedienbar? | ⬜ |
| P3.11 | Font-Größen | 320px: Text lesbar (min 14px)? Kein Horizontal-Scroll? | ⬜ |
| P3.12 | Touch-Targets | 320px: Alle klickbaren Elemente ≥ 44px? | ⬜ |

#### P4: Design-Tokens

| # | Check | Test | Status |
|---|-------|------|--------|
| P4.1 | Farben korrekt | Stitch-Vergleich: accent_color, background, text | ⬜ |
| P4.2 | Fonts korrekt | Stitch-Vergleich: headline_font, body_font | ⬜ |
| P4.3 | Abstände korrekt | Stitch-Vergleich: padding, margin, gap | ⬜ |
| P4.4 | Border-Radius | Stitch-Vergleich: cards, buttons, inputs | ⬜ |
| P4.5 | Schatten | Stitch-Vergleich: cards, modals | ⬜ |

#### P5: Performance (Template-spezifisch)

| # | Check | Test | Status |
|---|-------|------|--------|
| P5.1 | CSS-Dateien | Anzahl? Größe? Aggregiert? | ⬜ |
| P5.2 | JS-Dateien | Anzahl? Größe? Aggregiert? | ⬜ |
| P5.3 | Bilder | WebP? Lazy Loading? Srcset? | ⬜ |
| P5.4 | Fonts | Self-hosted? Woff2? Preload? | ⬜ |
| P5.5 | Keine externen Requests | 0 Google/CDN-Requests ohne Consent? | ⬜ |

### Q: ZUKÜNFTIGE ENTWICKLUNG & DEPLOYMENT (Industrie-Standard)

> **Frage:** Wie wird das Projekt nach Alpha weiterentwickelt und deployed?
> **Ziel:** Klarer Prozess für Philipp + zukünftige Entwickler

#### Q1: Deployment-Pipeline (CI/CD)

| # | Schritt | Tool | Beschreibung | Status |
|---|---------|------|-------------|--------|
| Q1.1 | Git-Repository | GitHub/GitLab | Code-Versionierung, Branches, Pull Requests | ⬜ |
| Q1.2 | Staging-Umgebung | Subdomain | staging.watercraft.at — Test vor Live | ⬜ |
| Q1.3 | Automatisches Deployment | GitHub Actions / Cron | Push → Staging → Test → Live | ⬜ |
| Q1.4 | Rollback-Mechanismus | Git-Tag + DB-Backup | Bei Problemen: sofort zurück | ⬜ |
| Q1.5 | Environment-Variables | .env.production | API-Keys, SMTP, DB-Credentials getrennt | ⬜ |

#### Q2: Entwicklungs-Workflow (Git-Flow)

| # | Regel | Beschreibung |
|---|-------|-------------|
| Q2.1 | **main** = Live | Nur getesteter Code wird gemergt |
| Q2.2 | **develop** = Staging | Aktuelle Entwicklung |
| Q2.3 | **feature/*** = Neue Features | Ein Feature = ein Branch |
| Q2.4 | **hotfix/*** = Schnellfixes | Für kritische Bugs auf Live |
| Q2.5 | Pull Request = Pflicht | Code-Review vor Merge |
| Q2.6 | Automatische Tests | PHPUnit + Playwright vor Merge |

#### Q3: Testing-Strategie

| # | Test-Typ | Tool | Wann | Status |
|---|----------|------|------|--------|
| Q3.1 | Unit-Tests | PHPUnit | Bei jedem Commit | ⬜ |
| Q3.2 | Integration-Tests | PHPUnit + Drupal | Bei jedem Merge | ⬜ |
| Q3.3 | E2E-Tests | Playwright | Vor Deployment | ⬜ |
| Q3.4 | Visual-Regression | Playwright Screenshot | Vor Deployment | ⬜ |
| Q3.5 | Performance-Test | Lighthouse CI | Wöchentlich | ⬜ |
| Q3.6 | Security-Scan | composer audit | Wöchentlich | ⬜ |

#### Q4: Monitoring & Alerting

| # | Was | Tool | Status |
|---|-----|------|--------|
| Q4.1 | Server-Health | Prometheus + Grafana | ⬜ |
| Q4.2 | Drupal-Watchdog | Syslog + Telegram | ⬜ |
| Q4.3 | Uptime-Monitoring | UptimeRobot / Healthchecks.io | ⬜ |
| Q4.4 | Error-Tracking | Sentry / Rollbar | ⬜ |
| Q4.5 | Performance-Monitoring | Lighthouse CI | ⬜ |

#### Q5: Dokumentation

| # | Was | Status |
|---|-----|--------|
| Q5.1 | README.md mit Setup-Anleitung | ⬜ |
| Q5.2 | ARCHITEKTUR.md mit Systemübersicht | ⬜ |
| Q5.3 | API-Dokumentation (OpenAPI/Swagger) | ⬜ |
| Q5.4 | CHANGELOG.md für Versionshistorie | ⬜ |
| Q5.5 | CONTRIBUTING.md für Entwickler | ⬜ |

#### Q6: Release-Prozess

| # | Schritt | Beschreibung |
|---|---------|-------------|
| Q6.1 | Feature fertig → PR an develop | Code-Review |
| Q6.2 | develop → Staging deployen | Automatisch |
| Q6.3 | Philipp testet auf Staging | Manuelles OK |
| Q6.4 | develop → main mergen | Release-Tag setzen |
| Q6.5 | main → Live deployen | Automatisch oder manuell |
| Q6.6 | Monitoring prüfen | 24h beobachten |

#### Q7: Was BRAUCHEN wir dafür?

| # | Was | Priorität | Kosten |
|---|-----|-----------|--------|
| Q7.1 | GitHub-Repository (privat) | 🔴 KRITISCH | Kostenlos |
| Q7.2 | Staging-Subdomain | 🔴 KRITISCH | ~0 (DNS) |
| Q7.3 | PHPUnit-Tests | 🟡 HOCH | Entwicklungszeit |
| Q7.4 | Playwright-Tests | 🟡 HOCH | Entwicklungszeit |
| Q7.5 | GitHub Actions | 🟡 HOCH | Kostenlos (2000min/Monat) |
| Q7.6 | Sentry (Error-Tracking) | 🟢 OPTIONAL | Kostenlos (5k Events) |
| Q7.7 | UptimeRobot | 🟢 OPTIONAL | Kostenlos (50 Monitore) |

### R: EXPERTEN-REVIEW RUNDE 1-3 (9 Experten, 3 Themen)

#### R1: Backend-Findings (3 Experten)

| # | Finding | Schwere | Experte |
|---|---------|---------|---------|
| R1.1 | BaseFieldDefinition-Verifikation fehlt | 🟡 | Backend 1 |
| R1.2 | Schema-Integrität (SHOW TABLES vs hook_schema) | 🔴 | Backend 2 |
| R1.3 | Spalten-Validierung (alle BaseFields in DB?) | 🔴 | Backend 2 |
| R1.4 | Index-Validierung (fehlende/obsolete Indizes) | 🟡 | Backend 2 |
| R1.5 | QueueWorker nicht implementiert | 🔴 | Backend 2 |
| R1.6 | API-Authentifizierung fehlt | 🔴 | Backend 3 |
| R1.7 | API-Response-Format nicht validiert | 🟡 | Backend 3 |
| R1.8 | Rate-Limiting für API fehlt | 🟡 | Backend 3 |
| R1.9 | CORS-Konfiguration fehlt | 🔴 | Backend 3 |

#### R2: Frontend/UX-Findings (3 Experten)

| # | Finding | Schwere | Experte |
|---|---------|---------|---------|
| R2.1 | 5 Content-Types ohne Template (Autor, Event, HowTo, LocalBusiness, Page) | 🔴 | Frontend 1 |
| R2.2 | html.html.twig fehlt (DSGVO/Consent-Injection) | 🔴 | Frontend 1 |
| R2.3 | Loading/Skeleton-States fehlen | 🟡 | UX 2 |
| R2.4 | Success-States nach Aktionen fehlen | 🟡 | UX 2 |
| R2.5 | Error-States (Frontend) fehlen | 🟡 | UX 2 |
| R2.6 | Form-Inline-Validation fehlt | 🟡 | UX 2 |
| R2.7 | UI-State-Check (hover/focus/active/disabled) fehlt | 🟡 | Design 3 |
| R2.8 | Typografie-Hierarchie nicht geprüft | 🟡 | Design 3 |
| R2.9 | Pixel-Perfect-Stitch-Vergleich fehlt | 🟡 | Design 3 |

#### R3: Security/DevOps-Findings (3 Experten)

| # | Finding | Schwere | Experte |
|---|---------|---------|---------|
| R3.1 | SSRF-Check für KI-API-Calls fehlt | 🔴 | Security 1 |
| R3.2 | Stored-XSS-Check für Hub-BaseFields fehlt | 🔴 | Security 1 |
| R3.3 | IDOR-Check für NID-basierte API-Endpunkte fehlt | 🔴 | Security 1 |
| R3.4 | CORS-Konfiguration für API-Routen fehlt | 🔴 | Security 1 |
| R3.5 | Security-Logging fehlt | 🟡 | Security 1 |
| R3.6 | Session-Security (Timeout, Fixation) fehlt | 🟡 | Security 1 |
| R3.7 | Deployment-Guide fehlt komplett | 🔴 | Deployment 3 |
| R3.8 | Kein Staging-Build vor Live | 🔴 | Deployment 3 |
| R3.9 | Kein Git-Tag beim Go-Live | 🟡 | Deployment 3 |
| R3.10 | DNS/SSL-Checks fehlen | 🔴 | Deployment 3 |
| R3.11 | Post-Deploy-Automatisierung fehlt | 🟡 | Deployment 3 |
| R3.12 | Wartungsmodus 503-Status nicht geprüft | 🟡 | Deployment 3 |

## Phase 18 — Tags-Themenwelt, Produkt-Fix & Hub-Startseiten (04.–05.10.2026)

| # | Task | Beweis | Status |
|---|------|--------|--------|
| 18.1 | Tags-Themenwelt /thema/<slug>: Vokabular tags (14 Terms) + field_tag_intro + topic-chips-SDC + SEO-Layer (JSON-LD BreadcrumbList, Sitemap-Regel ab 2 Beitraegen, Metatag-Intro) | 7900521a | ✅ |
| 18.2 | AEO-Score-Faktor Tags (8 Punkte, TDD phpunit 8/8 / 52 Assertions) | b4ac7ab4 | ✅ |
| 18.3 | Produkt-/Blog-Detail-500-Fix: body-Prop [object,string,null] + Twig-Mapper (leere Import-Produkte) — PROD 4/4 gruen | c20b617e | ✅ |
| 18.4 | Navbar Admin-Chrome-Offset mobil (Logo-Clip) + A11y Topic-Chips Touch-Target 44px (WCAG 2.5.5) | 789381f8, 4d363c20 | ✅ |
| 18.5 | Produkt-Detail: 2-spaltige Content-Zone + Specs-Leiste, Kaufen-Button unter Preis, Shopify-Dummy-Option gefiltert | 05aab8c7, 7be6b7e2, 77be8672, 56e9464e | ✅ |
| 18.6 | Blog: Produkt-Sektion Multi (Stitch) + BlogPosting.mentions = referenzierte Produkte (JSON-LD) | e87301b3, 94a4f03c, e273f296 | ✅ |
| 18.7 | Hub-Startseiten Tackle (Blog-first, blog-lead-SDC) + Boilies (Produkt-first, product-merch-SDC) — Stitch-Screens, Vision-QA freigegeben | d1cefa73, 2deb97cb | ✅ |
| 18.8 | Kollektions-Uebersicht + Produkt-Detail-Badge + Mehr-laden-Button (Once-Guard, Cache-Bust v1.1) | 391a676e, fd53d908, 3ca7986c, 0fdecf2d, 0c8fd96f | ✅ |
| 18.9 | Autoren global (/autoren hub-uebergreifend) + pro-Hub Hero-Bilder + mobile Abstaende/Touch-Targets | 5ed87785, eb3a0336, 7daf030a | ✅ |
| 18.10 | Footer: Copyright dynamisch (footer_copyright verdrahtet) + 12 tote Hub-Formularfelder entfernt (F10/F13) | c0b30514 | ✅ |
| 18.11 | Test-Abnahme Philipp (7-Punkte-Checkliste, TASK_CONTEXT.md v22) | — | ⬜ |

## Phase 19 — Gesamt-Audit + KI-Assistent (06.10.2026)

| # | Task | Beweis | Status |
|---|------|--------|--------|
| 19.1 | Gesamt-Audit Runde 0: PLAN_AUDIT_GESAMT + FIXLISTE_AUDIT (18 Eintraege) + phpstan-Baseline 0 errors, Paritaet DEV=PROD 479 | 959dae62, 599cd714 | ✅ |
| 19.2 | Fix-Block 1: DI statt statischer Calls (5 Dateien), POST-Guards LiveScore/ShopifyWebhook/AnswerController (405), CLI-Guard, doppeltes viewport-Meta entfernt | b9aa0c9a, 010585cc, b45578ff, ab3dc39a | ✅ |
| 19.3 | Fix-Block 2: max_tokens 1200->2048, answer_samples ins Prompt, fallbackSentiment heuristisch, phpcs auto-fix (362->344 Errors) | d66e94e3, 99da8746, 260e7d38, 3f8a701c | ✅ |
| 19.4 | Fix-Block 3: Config-Drift cex (203-Feld-Configs), Pathauto (8 stale Duplikate + /aktion/-Pattern), Favicon SVG, og_image auf promotion (11/11 Bundles) | 68828c68, 7666df71, 342a9ae6, d125bbb6 | ✅ |
| 19.5 | Fix-Block 4: KI-Retrieval (Shopify-Felder ins Scoring, Shop-Profil ins Prompt, promotion in chat_content_types, Dashboard-500 DI-Fix @database) | 85ac94b6, a96b8c07, 5edd31de, 87871145 | ✅ |
| 19.6 | KI-Assistent-Audit (Antwortkette + Datenquellen-Matrix + Bauplan) + Anti-Halluzinations-Prompt + kg-Preis + serverseitiges Preis-Ranking (Futterboilies guenstigste = Philipp-Ground-Truth) | eee1404c, 8ab0e32e, e03fe6ef, c90b14f2, 1531d597 | ✅ |
| 19.7 | Relikt-Feld-Fund entkraeftet (Messartefakt 12): PATCH-2026-10-05-014 revertiert — Webhook-Felder leben | 43436a50, 93c251a9 | ✅ |

## Phase 20 — KI-Sprachprüfung & Autorenprofil (07.10.2026)

| # | Task | Beweis | Status |
|---|------|--------|--------|
| 20.1 | KI-Rechtschreibpruefung Blog-Formular: LlmProofreadingService + AJAX-Button mit Diff-Vorschlaegen + DSGVO-Hinweis | b08b75e7 | ✅ |
| 20.2 | ai_ckeditor: Spell-fix im CKEditor (spaeter auf reine Rechtschreib-/Grammatikpruefung reduziert) + DSGVO-Hinweis | 2a5d8b2f, b48f9a47 | ✅ |
| 20.3 | Autorenprofil-Ausbau: field_autor_rolle + Bio-Block (Name/Rolle/Bio/Bild) in Blog-Artikeln | cdce2b1b | ✅ |
| 20.4 | Provider-Wechsel Gemini -> OpenRouter (Root Cause + Modell-Config) + Modell gpt-4o-mini (429-Rate-Limit-Fix) | 82845f5c, 4c50eb0d | ✅ |
| 20.5 | ai_ckeditor selected_text als Klartext + Balloon-Menue aktiviert | 358765fd | ✅ |
| 20.6 | Twig-3.30 escape-compat: Core-Patch revertiert -> Twig 3.28-Downgrade (doppeltes Escaping beseitigt) | d1316870, 859ca2ef | ✅ |
| 20.7 | Code-Audit-Fix: hardcoded /de/-Locale-Pfade -> Route-URLs; Flood-Guard PHP_SAPI cli; kg-Parsing Reihenfolge (variants_json vor Titel-Regex) | f52de718, 2a5a145a, 93097927 | ✅ |
| 20.8 | Team-Onboarding-Plan + Autorenprofil/KI-Korrektur-Analyse (3 Experten) | dd1b5dd6 | ✅ |

## Phase 21 — Offizieller Weg & Spellfix-Regression (08.10.2026)

| # | Task | Beweis | Status |
|---|------|--------|--------|
| 21.1 | Offizieller Weg: ai_ckeditor-Einzel-Button-Patch revertiert (Upstream 1.4.3 1:1), Beschriftung nur via locale (lid 14739) | 78bbcf41, PATCH-001/002 | ✅ |
| 21.2 | recheck.js: Selektoren an gerendertes Markup angepasst (edit-recheck/-results, input.value) | 03ad8c44 | ✅ |
| 21.3 | Blog-Body-Default = Vollstaendiges HTML (field default + filter.format.full_html weight -1) | 67f4e1f8, PATCH-003/004 | ✅ |
| 21.4 | Spellfix-Regression behoben: key.key.openrouter_api_key (Root Cause: config:import loescht Only-in-DB-Config) + Modell gpt-4o-mini — E2E bewiesen (Response from AI = Koeder) | 600b6f79, PATCH-005 | ✅ |
| 21.5 | DSGVO-Texte korrigiert: Empfaenger = OpenRouter (USA) / gpt-4o-mini — alt: Gemini/kostenlos war falsch (Consent-Hinweis + Config) | 06f5eb42, PATCH-006 | ✅ |
| 21.6 | Config-Drift aufgeraeumt: Phantom description:-Feld aus filter.format.full_html entfernt — config:status meldet keine Differenzen | df0bf708 | ✅ |
| 21.7 | Rest offen: robots/llms/sitemap vor Go-LIVE (WAITING 179) · Kontakt-Empfaenger-Mail · Footer F3 Tel + F4 Mail-Wahrheit · TikTok-/YouTube-echte URL (WAITING 197) | — | ⬜ |

## 📊 Zusammenfassung

| Phase | Name | Tasks | Std | Kritisch? |
|-------|------|-------|-----|----------|
| 0 | Environment (Optiplex) | 11 | 3.1 | 🔴 Blockiert ALLES |
| 1 | Foundation | 8 | 10.3 | 🔴 0.9 |
| 2 | Core Routing | 6 | 5.0 | 🔴 1 |
| 3 | Content-Isolierung | 7 | 9.5 | 🔴 2 |
| 4 | Shopify | 7 | 7.8 | 🟡 Parallel 5 |
| 5 | AEO/GEO | 11 | 13.5 | 🟡 Parallel 4 |
| 6 | Theme/SDC | 11 | 10.5 | 🟡 Parallel 7 |
| 7 | API/Security | 8 | 4.6 | 🟡 Parallel 6 |
| 8 | Deployment/DR (Prod) | 5 | 3.5 | 🟢 Nach 7 |
| 9 | QA/Launch | 8 | 8.5 | 🟢 Final |
| **Total** | | **82** | **~77 Std** | |

---

## 🔗 Doku-Quellen

- [Architektur-Handbuch](AEO_HUB_ARCHITEKTUR_HANDBUCH.md)
- [API-Referenz](AEO_HUB_API_REFERENZ.md)
- [Admin-Handbuch](AEO_HUB_ADMIN_HANDBUCH.md)
- [Deployment-Guide](AEO_HUB_DEPLOYMENT_GUIDE.md)
- [Gemini Runde 1+2 Prompt](GEMINI_WATERCRAFT_HUB_PROMPT.md)

**Erweiterte Übersicht (29.09., nach Reorganisation — Tasks gemessen):**

| Block | Tasks | Status |
|-------|-------|--------|
| 🔥 Closed Beta (BB1–BB7) | 7 | 🔴 vor 30.09. |
| 10 Frontpage Features | 9 | 🟡 |
| 11 Go-Live Sprint | 59 | 🟡 |
| 12 Alpha-Release (Checklisten A–O) | 222 | 🟡 |
| 13 Pre-Live-Audit & Go-Live-Abnahme | 23 | ⬜ neu |
| 🛡️ Sicherheitsprotokoll (P/Q/R + Prozeduren) | 124 | 🟡 |


