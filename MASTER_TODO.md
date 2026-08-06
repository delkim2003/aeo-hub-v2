# MASTER_TODO — Watercraft (aeo-hub-v2)
> Stand: 06.08.2026 | Session: Komplett-Audit, Routing-Fix, Workflow-Update + Broken-Seiten-Bereinigung

## 🔴 P0 — KRITISCH
| # | Was | Status |
|---|-----|--------|
| — | *(keine offenen P0)* | |

## 🟠 P1 — WICHTIG (vor Launch)
| # | Was | Status |
|---|-----|--------|
| 1 | ~~Frontpage-Routing: / → Blog statt Startseite~~ → page.front=/node/58 | ✅ |
| 2 | ~~Horizontales Scrollen~~ → overflow-x:hidden + quickfix.css | ✅ |
| 3 | ~~Blog-Titel auf Startseite~~ → per CSS ausgeblendet | ✅ |
| 4 | Meta-Texte mit "AEO Hub": /produkte, /faq, /videos (descriptions vorhanden, OG fehlt) | ⬜ |
| 5 | **Fehlende OG-Tags**: /produkte, /faq, /videos, /contact, /autoren | ⬜ |
| 6 | Mobile: Blog-Filter-Tags horizontal scrollbar | ⬜ |

## 🟡 P2 — QUALITÄT
| # | Was | Status |
|---|-----|--------|
| 7 | Instagram-Section hartcodiert → Drupal-Backend | ⬜ |
| 8 | Blog-Detail kein og:image (fehlt field_og_image) | ⬜ |
| 9 | Impressum: Platzhalter "[FIRMENNAME EINTRAGEN]" | ⬜ |
| 10 | Footer-Props 3× dupliziert (page, 404, front) → DRY | ⬜ |
| 11 | |t-Filter fehlt in mehreren Templates (translatable) | ⬜ |
| 12 | aeo_theme_preprocess_navbar() Dead Code | ⬜ |
| 13 | Dormant Variablen: blog_items, og_image_url, element (0 Treffer in Templates) | ⬜ |

## 🔧 SPRINT: Müll-Seiten nach 4-Phasen-Workflow nachziehen (Diagnose 06.08.)
> Architektur-Problem: Seiten gegen den Skill gebaut. Jede Seite: Phase 1-4 + Browser-Screenshot + Vision vs. Stitch. Fixes via OpenCode GLM 5.2 (Apollo), sequentiell, ein Fix = ein Commit.

| # | Was | Status |
|---|-----|--------|
| L1 | ~~Login: extends-Block-Fix~~ → Wrapper + login-page.css + Library | ✅ |
| L2 | ~~FAQ: faq-item-SDC + Header + View-Templates~~ → 9/9 Checks, Vision-OK | ✅ |
| L3 | ~~Videos: video-card-SDC + Header + View-Templates~~ → Checks, Vision-OK | ✅ |
| L4 | ~~Autoren: autor-card-SDC + Header + View-Templates~~ (row:fields→_entity) → Checks, Vision-OK | ✅ |
| L5 | ~~404: button-SDC + BEM-CSS + main/Anchor~~ → Checks, Vision-OK | ✅ |
| L6 | ~~Produkte-Header: H1 + Grid-Wrapper~~ → Checks, Vision-OK | ✅ |
| L7 | ~~Hub-Template: toter Code~~ → gelöscht (kein View-Mode 'hub', /de/hub 404) | ✅ |
| L8 | ~~Produkt-Detail: watercraft.myshopify hartcodiert~~ → shopify_domain aus Hub | ✅ |

## ✅ ERLEDIGT (Session 06.08.)
| # | Was |
|---|-----|
| ✅ | AEO/SEO: system.site.yml, og:image, og:/twitter:-Titel |
| ✅ | JSON-LD: BlogPosting Author, HubResolver::getHubName |
| ✅ | llms.txt: Carp24-Datenleck, Hub-Isolation |
| ✅ | Footer: 4 Seiten erstellt, YouTube-Link |
| ✅ | Blog: Dopplung entfernt, Pager 44px |
| ✅ | Feature-Section: SVG-Icons, Stitch-Styling |
| ✅ | CSS: Aggregation deaktiviert, quickfix.css |
| ✅ | Routing: page.front /blog→/node/58 |
| ✅ | Workflow-Skill: 6+8 Lessons Learned |
| ✅ | Kontakt: page--contact.html.twig + contact-page.css + 3 SDCs (14/14 Checks) |
| ✅ | Produkt: node--product--card/full + aeo_theme_preprocess_node__product (Shopify-Mapping) |
| ✅ | Login: Wrapper statt extends, login-page.css, Library, Preprocess 0 (14/14 + Vision) |
| ✅ | FAQ/Videos/Autoren/404/Produkte-Header/Hub/Shopify: Broken-Seiten-Bereinigung via OpenCode GLM 5.2 |
