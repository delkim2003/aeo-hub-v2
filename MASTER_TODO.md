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
