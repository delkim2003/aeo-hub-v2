# BESTANDSAUFNAHME — AEO Hub V2 Watercraft (Stand: 07.08.2026, V2 VOLLSTÄNDIG)

> Basis für das große Frontend-/Backend-Audit. V2 erfasst die GESAMTE Systemlandschaft
> (nicht nur Module/Services, sondern auch Config, Felder, Views, Menüs, Rollen, Content, Hooks).
> Jedes Feature wird mit Proof geprüft.

## 1. ARCHITEKTUR

```
3 Custom-Module: aeo_hub (Chat/SEO/Shopify) · aeo_multihub (Hubs/Mapping) · aeo_analytics (Score/Dashboard)
Theme: aeo_theme (SDC-Barebones, 3-Schichten)
Contrib: contact_storage, devel, entity_reference_revisions, honeypot, hreflang, metatag(+OG/Twitter/Views),
         oembed_providers, paragraphs, pathauto, redirect, redis, smtp, token
Core: 40+ (node, views, field, media, paragraphs, layout_builder, content_moderation, toolbar, redis...)
Hubs: 4 (default=Base, boilies, tackle, bekleidung)
```

## 2. MODULE-ÜBERSICHT (56 enabled)

| Typ | Module |
|-----|--------|
| Custom | aeo_hub, aeo_multihub, aeo_analytics, aeo_theme |
| Contrib | contact_storage 8.x-1.5, devel 5.5.0, entity_reference_revisions 8.x-1.14, honeypot 2.2.2, hreflang 8.x-1.16, metatag 2.2.0, metatag_open_graph, metatag_twitter_cards, metatag_views, oembed_providers 3.0.0, paragraphs 8.x-1.21, pathauto 8.x-1.15, redirect 8.x-1.13, redis 8.x-1.11, smtp 8.x-1.4, token 8.x-1.17 |
| Core | 40+ (node, views, field, media, block, layout_builder, content_moderation, toolbar, redis, claro, olivero...) |

## 3. SERVICES (20 Custom)

| Modul | Service | Proof |
|-------|---------|-------|
| aeo_hub | aeo_chat, answer_generator, chat_budget, jsonld_generator, llm_client, llms_txt_generator, llm_tracker, shopify_import, shopify_lock, sitemap_generator | ⬜ API/curl |
| aeo_hub | media.oembed.resource_fetcher.nocookie (Override) | ⬜ |
| aeo_multihub | hub_resolver, hub_resolver_subscriber, product_hub_mapper, social_links, cache_context.hub | ✅ Mapper; ⬜ Rest |
| aeo_analytics | chat_analytics, chat_logger, dashboard_data, live_score, live_score_controller, score_calculator, teamer_login_redirect | ⬜ |

## 4. ROUTEN (21)

| Bereich | Routen |
|---------|--------|
| SEO | /jsonld, /jsonld/node/{node}, /llms.txt, /sitemap.xml, /robots.txt |
| API | /aeo-api/shopify/webhook, /aeo-api/chat, /aeo-api/chat-consent, /aeo-api/live-score, /aeo-api/generate-answer/{node}, /aeo-api/generate-answer-from-form |
| Admin | /admin/config/aeo-hub, /admin/config/aeo-hub/chat, /admin/reports/aeo-crawlers, /admin/aeo/dashboard, /admin/aeo/dashboard/publish/{node}, /admin/aeo/dashboard/chat-refresh, /admin/aeo/chat-report/pdf-form, /admin/aeo/chat-report/pdf, /admin/teamer |
| Frontend | /aeo/chat-test + 9 Views-Seiten (/de, /blog, /faq, /videos, /autoren, /contact, /produkte, /produkte/alle, /user/login) |

## 5. CONTENT-TYPES (10) + FELDER

| CT | Felder | Besonderheit |
|----|--------|--------------|
| blog | 8 | field_faq_items (Paragraphs), field_autor_reference, field_image, field_tags |
| product | 17 | 13× field_shopify_*, field_category_chip, field_hub_reference |
| autor | 11 | 6× field_autor_social_* (Links), field_autor_bio, field_autor_image |
| faq | 4 | field_aeo_answer, field_aeo_score |
| video | 8 | field_video_media, field_faq_items |
| article | 5 | field_autor_reference |
| page | 3 | Standard |
| event | 3 | Standard |
| howto | 3 | Standard |
| localbusiness | 3 | Standard |

**Gemeinsam:** field_aeo_answer (10×), field_hub_reference (10×), field_og_image (10×)

## 6. CONFIG-SYNC (≈400 Dateien)

| Kategorie | Anzahl | Kategorie | Anzahl |
|-----------|--------|-----------|--------|
| field.field | 78 | field.storage | 42 |
| core.entity_view_display | 50 | core.entity_view_mode | 22 |
| block.block | 36 | system.action | 27 |
| views.view | 23 | core.entity_form_display | 19 |
| pathauto.pattern | 18 | metatag.metatag_defaults | 17 |
| node.type | 10 | system.menu | 6 |
| user.role | 5 | media.type | 5 |
| image.style | 5 | language.entity | 4 |
| filter.format | 4 | contact.form | 2 |
| + system.theme, editor, workflows, etc. | | | |

## 7. VIEWS (23)

frontpage, frontpage_blogs, frontpage_products, produktbereiche, faq_overview, video_overview, autoren, autor_articles, archive, block_content, contact_messages, content, content_recent, files, glossary, media, media_library, redirect, taxonomy_term, user_admin_people, watchdog, who_s_new, who_s_online

## 8. ROLLEN (5) + MEDIA (5)

**Rollen:** administrator, anonymous, authenticated, content_editor, influencer
**Media-Types:** audio, document, image, remote_video, video

## 9. CONTENT-BESTAND

| Typ | Anzahl | | Typ | Anzahl |
|-----|--------|-|-----|--------|
| blog | 11 | | page | 10 |
| product | 4 | | article | 0 |
| faq | 1 | | event | 1 |
| video | 1 | | howto | 1 |
| autor | 1 | | localbusiness | 1 |
| Hubs | 4 | | Media | 5 |
| Menü-Links | 6 | | | |

## 10. INSTALL-HOOKS (21)

aeo_multihub: 17 (update_8001–8017) · aeo_hub: 1 · aeo_analytics: 3

## 11. THEME (21 SDCs, 21 Templates, 24 CSS, 3 JS)

**SDCs:** navbar, footer, hero, button, card, product-section, product-area-card, product-detail, blog-card, blog-section, blog-header, faq-item, autor-card, video-card, feature-section, instagram-section, contact-form, contact-info, map-section, article, animations(Utility)
**Templates:** page (front/contact/404/login), node (blog/product/video/faq/autor...), views (blog/faq/video/autor/produktbereiche)

## 12. CONTROLLER (10) + PLUGINS (3) + SUBSCRIBER/QUEUE

**Controller:** AnswerController, ChatApiController, ChatTestController, CrawlerReportController, HubApiController, ShopifyWebhookController, DashboardController, LiveScoreController, ChatReportPdfController, TeamerDashboardController
**Plugins:** Block/AeoChatWidgetBlock, QueueWorker/ShopifyImportWorker, views/cache/HubTag
**Subscriber:** HubResolverSubscriber, TeamerLoginRedirect

## 13. DRUSH-COMMANDS (3)

aeo:map-products (4 Modi ✅) · aeo:sync ⬜ · aeo:score-bulk ⬜

## 14. PHPUnit-TESTS (3 Dateien)

JsonLdGeneratorTest · ProductHubMapperTest (6 Tests ✅) · ScoreCalculatorTest

## 15. FEATURES (20) — Proof-Matrix

| # | Feature | Proof-Status |
|---|---------|--------------|
| F1 | Hub-Entity + Admin-Routen | ✅ |
| F2 | Hub-Isolation (entity_query, views_query, CacheContext) | ✅ |
| F3 | JSON-LD Generator (Org/WebSite/Product/BlogPosting) | ⬜ Validator |
| F4 | KI-Chat (AeoChat, Budget, Consent, DSGVO) | ⬜ API |
| F5 | Live-Score + ScoreCalculator | ⬜ Live-API |
| F6 | Admin-Dashboard (Publish/Crawler/Hub/Chat-Refresh) | ⬜ Browser |
| F7 | Social-Profile-Links (DSGVO-SVGs) | ✅ |
| F8 | Kontakt-Formular (3 SDCs, speichert) | ✅ Browser |
| F9 | Login (Wrapper, 14/14) | ✅ |
| F10 | FAQ/Videos/Autoren/404 SDC-Rebuilds | ✅ |
| F11 | Shopify-Import + Webhook (HMAC/Lock/Queue) | ⬜ E2E |
| F12 | ProductHubMapper + Drush | ✅ 13 Tests |
| F13 | /produkte Bereichsübersicht | ✅ G4 |
| F14 | Stitch-Konsistenz (Footer/H1/Tokens) | ✅ Re-Audit |
| F15 | Chat-PDF-Report | ⬜ |
| F16 | llms.txt + Sitemap + robots | ⬜ |
| F17 | Teamer-Redirect + Dashboard | ⬜ |
| F18 | Crawler-Report + Widget | ⬜ |
| F19 | Endspiel-Pipeline G0-G5 | ✅ 8/8 |
| F20 | Admin-Handbuch | ⬜ OFFEN |

## 16. OFFEN (vor großem Audit)

- F15-F18 Proof-Tests
- F3/F5/F11 E2E-Proofs
- PHPUnit-Suite komplett
- Admin-Handbuch erstellen
- Lighthouse/Perf-Baseline
