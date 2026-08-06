# MASTER_TODO — Watercraft (aeo-hub-v2)
> Stand: 06.08.2026 | Session: Komplett-Audit, Routing-Fix, Workflow-Update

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
| 4 | **Meta-Texte mit "AEO Hub"**: /produkte, /faq, /videos | ⬜ |
| 5 | **Fehlende OG-Tags**: /blog (og:title, og:image), /contact, /autoren | ⬜ |
| 6 | Mobile: Blog-Filter-Tags horizontal scrollbar | ⬜ |

## 🟡 P2 — QUALITÄT
| # | Was | Status |
|---|-----|--------|
| 7 | Instagram-Section hartcodiert → Drupal-Backend | ⬜ |
| 8 | Blog-Detail kein og:image (fehlt field_og_image) | ⬜ |
| 9 | Impressum: Platzhalter "[FIRMENNAME EINTRAGEN]" | ⬜ |

## 🔧 SPRINT: Müll-Seiten nach 4-Phasen-Workflow nachziehen (Diagnose 06.08.)
> Architektur-Problem: Seiten gegen den Skill gebaut (Inline-Styles, rohes Views-Markup, extends-Block). Reihenfolge nach Launch-Blocker-Priorität. Jede Seite: Phase 1-4 + Browser-Screenshot + Vision vs. Stitch.

| # | Was | Status |
|---|-----|--------|
| L1 | ~~Login: extends-Block-Fix (page.html.twig hat keinen main-Block → Seite war tot)~~ → Wrapper + login-page.css + Library | ✅ |
| L2 | FAQ: node--faq → faq-item-SDC + Preprocess, Übersicht + Header | ⬜ |
| L3 | Videos: video-card-SDC + View-Template + Header | ⬜ |
| L4 | Autoren: autor-card-SDC + View-Template + Header | ⬜ |
| L5 | 404: 404-Section-SDC, button-SDC statt manueller Klasse | ⬜ |
| L6 | Produkte-Header: H1/Seiten-Header ergänzen (Cards laufen ✅) | ⬜ |
| L7 | Hub-Seite: hardcodierte Texte → Drupal-Felder | ⬜ |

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
