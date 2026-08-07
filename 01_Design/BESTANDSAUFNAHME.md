# BESTANDSAUFNAHME — AEO Hub V2 Watercraft (Stand: 07.08.2026)

> Basis für das große Frontend-/Backend-Audit. Jedes Feature wird mit Proof geprüft.
> Erfasst aus: Dateisystem, Drush, Routing, Sessions, MASTER_TODO, Audit-Zyklen.

## 1. ARCHITEKTUR

```
3 Custom-Module:
├── aeo_hub          — KI-Chat, AEO/SEO (JSON-LD, llms.txt, sitemap), Shopify-Import, Crawler
├── aeo_multihub     — Hub-Entity, Hub-Isolation, HubResolver, ProductHubMapper, Social-Links
└── aeo_analytics    — Live-Score, Dashboard, Chat-Analytics, PDF-Report, Teamer-Redirect

Theme: aeo_theme (SDC-Barebones, 21 Komponenten, 3-Schichten: SDC-CSS / dist-Baseline / Templates)
Hubs:  default (Base/Watercraft), boilies, tackle, bekleidung
Nodes: article, autor, blog, event, faq, howto, localbusiness, page, product, video (10 CTs)
```

## 2. SERVICES (Backend-Proof-Pflicht)

| Modul | Service | Funktion | Proof-Methode |
|-------|---------|----------|---------------|
| aeo_hub | `aeo_hub.aeo_chat` | Chat-Orchestrierung | API-Test /de/aeo-api/chat |
| aeo_hub | `aeo_hub.answer_generator` | KI-Antwort-Generierung | API /generate-answer |
| aeo_hub | `aeo_hub.chat_budget` | Budget-Limits | API-Test |
| aeo_hub | `aeo_hub.jsonld_generator` | JSON-LD (org/website/product) | curl /jsonld + Validator |
| aeo_hub | `aeo_hub.llm_client` | LLM-Provider | API-Test |
| aeo_hub | `aeo_hub.llms_txt_generator` | llms.txt | curl /llms.txt |
| aeo_hub | `aeo_hub.llm_tracker` | Token-Tracking | Dashboard |
| aeo_hub | `aeo_hub.shopify_import` | Webhook-Import + Mapping | Webhook-Test |
| aeo_hub | `aeo_hub.shopify_lock` | Lock-Guard | Import-Test |
| aeo_hub | `aeo_hub.sitemap_generator` | sitemap.xml | curl + XML-Validierung |
| aeo_multihub | `aeo_multihub.hub_resolver` | Host→Hub-Auflösung | Host-Test |
| aeo_multihub | `aeo_multihub.product_hub_mapper` | Produkt→Hub-Mapping | drush aeo:map-products |
| aeo_multihub | `aeo_multihub.social_links` | Footer-Social | curl Footer |
| aeo_multihub | `cache_context.hub` | Hub-Cache-Context | Regression |
| aeo_analytics | `aeo_analytics.live_score` | Live-Scoring | /aeo-api/live-score |
| aeo_analytics | `aeo_analytics.score_calculator` | Score-Logik | PHPUnit + Bulk |
| aeo_analytics | `aeo_analytics.dashboard_data` | Dashboard-Daten | /admin/aeo/dashboard |
| aeo_analytics | `aeo_analytics.chat_logger` | Chat-Logging | DB-Check |
| aeo_analytics | `aeo_analytics.chat_analytics` | Analytics | DB-Check |
| aeo_analytics | `aeo_analytics.teamer_login_redirect` | Teamer-Redirect | Login-Test |

## 3. DRUSH-COMMANDS

| Command | Funktion | Proof |
|---------|----------|-------|
| `aeo:map-products` (+--force/--dry-run/--list-unmapped) | Produkt-Hub-Mapping | ✅ getestet 4 Modi |
| `aeo:sync` | Shopify-Sync-Queue | ⬜ zu testen |
| `aeo:score-bulk` | Score für alle Nodes | ⬜ zu testen |

## 4. ROUTEN (Frontend + API)

| Route | Typ | Proof |
|-------|-----|-------|
| `/jsonld`, `/jsonld/node/{n}` | SEO | curl |
| `/llms.txt`, `/sitemap.xml`, `/robots.txt` | SEO | curl |
| `/aeo-api/shopify/webhook` | Webhook | HMAC-Test |
| `/aeo-api/chat`, `/aeo-api/chat-consent` | Chat-API | API-Test |
| `/aeo/chat-test` | Chat-Widget-Test | Browser |
| `/aeo-api/generate-answer/{node}`, `-from-form` | KI | API-Test |
| `/admin/config/aeo-hub`(+chat) | Settings | Browser |
| `/admin/reports/aeo-crawlers` | Crawler | Browser |
| `/aeo-api/live-score` | Score | curl |
| `/admin/aeo/dashboard`(+publish/chat-refresh) | Dashboard | Browser |
| `/admin/aeo/chat-report/pdf-form`, `/pdf` | PDF | Browser |
| `/admin/teamer` | Teamer-Dash | Login-Test |
| `/de` `/de/blog` `/de/faq` `/de/videos` `/de/autoren` `/de/contact` `/de/produkte` `/de/produkte/alle` `/de/user/login` | Frontend | Smoke ✅ |

## 5. SDCs (21) — Frontend-Proof-Pflicht

navbar, footer, hero, button, card, product-section, product-area-card, product-detail,
blog-card, blog-section, blog-header, faq-item, autor-card, video-card, feature-section,
instagram-section, contact-form, contact-info, map-section, article, animations (Utility)

## 6. FEATURES (chronologisch gebaut — Proof-Status)

| # | Feature | Status |
|---|---------|--------|
| F1 | Hub-Entity + Admin-Routen | ✅ (P1.3) |
| F2 | Hub-Isolation (entity_query_alter, views_query_alter, CacheContext) | ✅ (F1-F5) |
| F3 | JSON-LD Generator (Org, WebSite, Product, BlogPosting, HubResolver) | ✅ |
| F4 | KI-Chat (AeoChatService, Budget, Consent, DSGVO) | ✅ |
| F5 | Live-Score + ScoreCalculator | ✅ PHPUnit |
| F6 | Admin-Dashboard (Publish, Crawler, Hub-Panel, Chat-Refresh) | ✅ |
| F7 | Social-Profile-Links (AeoSocialLinksService, DSGVO-SVGs) | ✅ |
| F8 | Kontakt-Formular (3 SDCs, DSGVO, speichert) | ✅ Browser-Test |
| F9 | Login (Wrapper statt extends, 14/14) | ✅ |
| F10 | FAQ/Videos/Autoren/404 (SDC-Rebuilds) | ✅ |
| F11 | Shopify-Import + Webhook (HMAC, Lock, Queue) | ✅ |
| F12 | ProductHubMapper + Category-Mapping + Drush | ✅ 13 PHPUnit |
| F13 | /produkte Bereichsübersicht (3 Hubs, Stitch) | ✅ G4 Vision |
| F14 | Stitch-Design-Konsistenz (Footer hell, Heading-Hierarchie, Tokens) | ✅ Re-Audit |
| F15 | Chat-PDF-Report (Form + Controller) | ⬜ zu testen |
| F16 | llms.txt + Sitemap + robots (Hub-aware) | ⬜ zu testen |
| F17 | Teamer-Login-Redirect + Teamer-Dashboard | ⬜ zu testen |
| F18 | Crawler-Report + Crawler-Widget | ⬜ zu testen |
| F19 | Endspiel-Pipeline (Gates G0-G5) | ✅ 8/8 |
| F20 | Admin-Handbuch | ⬜ NOCH OFFEN |

## 7. OFFENE PUNKTE (vor Audit)

- Admin-Handbuch `AEO_HUB_ADMIN_HANDBUCH.md` erstellen
- F15-F18 Proof-Tests (PDF, llms, Teamer, Crawler) fehlen
- PHPUnit-Suite vollständig durchlaufen
- Shopify-Webhook E2E mit echtem HMAC
- Lighthouse/Performance-Baseline
