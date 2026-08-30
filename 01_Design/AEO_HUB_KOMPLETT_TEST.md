# AEO Hub v2 — KOMPLETTE FUNKTIONS-VERIFIKATION

> **Stand:** 30.08.2026 | **Status:** TEST-BEREIT
> **Server:** http://100.93.250.103 (Dev, redirectet auf /de)
> **Zugänge:** admin/AdminTest2026! · teamer1/Teamertest2026!
> **Module:** aeo_hub, aeo_analytics, aeo_multihub
> **Content Types:** 11 (product, blog, faq, autor, event, video, howto, localbusiness, page, article, promotion)

---

## 🔧 VORRAUSSETZUNGEN

```bash
cd /mnt/projekte/aeo-hub-v2
vendor/bin/drush --root=web updb -y && vendor/bin/drush --root=web cr
vendor/bin/drush --root=web cim -y && vendor/bin/drush --root=web cr
vendor/bin/drush --root=web status
```

---

## 📋 TEST-MATRIX (16 Kategorien, 168 Checks)

---

### K1: HUB-ENTITY (Multi-Hub) — 12 Checks

| # | Test | Befehl / Aktion | Erwartung | ✅ |
|---|------|-----------------|-----------|---|
| 1.1 | Hub-Entity existiert | `drush ev "print_r(array_keys(\Drupal::entityTypeManager()->getStorage('aeo_hub')->loadMultiple()))"` | mind. 1 Hub (default) | ⬜ |
| 1.2 | Hub-Edit-Formular | Admin → Structure → AEO Hubs → Edit | Vertical Tabs sichtbar (8 Gruppen) | ⬜ |
| 1.3 | Tab: Identity | Tab klicken | hub_id, hub_name | ⬜ |
| 1.4 | Tab: Branding | Tab klicken | accent_color, fonts, logo, favicon | ⬜ |
| 1.5 | Tab: Hero | Tab klicken | hero_title, hero_subtitle, hero_image, tagline | ⬜ |
| 1.6 | Tab: CTA | Tab klicken | cta_label, cta_url, cta_secondary_* | ⬜ |
| 1.7 | Tab: Social | Tab klicken | social_facebook, social_instagram, etc. | ⬜ |
| 1.8 | Tab: Footer | Tab klicken | footer_* Felder | ⬜ |
| 1.9 | Tab: Frontpage | Tab klicken | field_featured_count, field_promotions_enabled, field_frontpage_hero_style | ⬜ |
| 1.10 | Tab: Advanced | Tab klicken | google_*, cookie_*, custom_css, robots_txt | ⬜ |
| 1.11 | Hub-Resolver Service | `drush ev "print_r(\Drupal::service('aeo_multihub.hub_resolver')->getHubId())"` | 'default' oder Hub-ID | ⬜ |
| 1.12 | Multi-Hub-Isolation | 2 Hubs anlegen, Produkte zuweisen | Hub A zeigt nur Hub-A-Produkte | ⬜ |

### K2: CONTENT TYPES — 15 Checks

| # | Test | Befehl / Aktion | Erwartung | ✅ |
|---|------|-----------------|-----------|---|
| 2.1 | Product CT | Admin → Content → Add Product | Alle Felder sichtbar (inkl. field_featured, Shopify-Felder) | ⬜ |
| 2.2 | Blog CT | Admin → Content → Add Blog | Titel, Body, Bild, Autor-Referenz, Kategorien | ⬜ |
| 2.3 | FAQ CT | Admin → Content → Add FAQ | Frage, Antwort, Kategorie, Reihenfolge | ⬜ |
| 2.4 | Autor CT | Admin → Content → Add Autor | Name, Bild, Bio, Social-Links | ⬜ |
| 2.5 | Event CT | Admin → Content → Add Event | Titel, Datum, Ort, Beschreibung | ⬜ |
| 2.6 | Video CT | Admin → Content → Add Video | Titel, YouTube-URL, Beschreibung, Thumbnail | ⬜ |
| 2.7 | HowTo CT | Admin → Content → Add HowTo | Titel, Schritte, Bilder | ⬜ |
| 2.8 | LocalBusiness CT | Admin → Content → Add LocalBusiness | Name, Adresse, Telefon, Öffnungszeiten | ⬜ |
| 2.9 | Page CT | Admin → Content → Add Page | Titel, Body, Bild | ⬜ |
| 2.10 | Article CT | Admin → Content → Add Article | Titel, Body, Tags | ⬜ |
| 2.11 | Promotion CT | Admin → Content → Add Promotion | 9 Felder: image, text, date_from/to, hub_ref, cta_url, cta_label, active | ⬜ |
| 2.12 | field_featured Checkbox | Product-Edit | Checkbox "Hervorgehoben" sichtbar | ⬜ |
| 2.13 | field_hub_reference | Product-Edit | Entity-Reference auf Hub | ⬜ |
| 2.14 | field_aeo_answer | Product-Edit | AEO-Antwort-Feld | ⬜ |
| 2.15 | View-Modes | Product-Edit → Display | full, teaser, card, aeo_snippet | ⬜ |

### K3: PROMOTION-SYSTEM — 12 Checks

| # | Test | Befehl / Aktion | Erwartung | ✅ |
|---|------|-----------------|-----------|---|
| 3.1 | Promotion erstellen | Admin → Content → Add Promotion | Formular funktioniert | ⬜ |
| 3.2 | Datum-Filter | Promotion mit abgelaufenem Datum | Nicht auf Frontpage sichtbar | ⬜ |
| 3.3 | Aktive Promotion | Promotion mit aktivem Datum | Auf Frontpage sichtbar | ⬜ |
| 3.4 | Promotion deaktivieren | field_promo_active = FALSE | Nicht sichtbar | ⬜ |
| 3.5 | Promotion-Slider | Frontpage prüfen | Splide Carousel sichtbar | ⬜ |
| 3.6 | Slider Navigation | Pfeile klicken | Slides wechseln | ⬜ |
| 3.7 | Slider Autoplay | 5 Sekunden warten | Slide wechselt automatisch | ⬜ |
| 3.8 | Slider Mobile | Viewport auf 375px setzen | Slider responsive | ⬜ |
| 3.9 | Slider A11y | Tab-Navigation | Fokus auf Slider-Elemente | ⬜ |
| 3.10 | Cache-Invalidation | Promotion speichern | Frontpage aktualisiert sich | ⬜ |
| 3.11 | Leere Promotionen | Keine Promotionen vorhanden | Kein leerer Slider | ⬜ |
| 3.12 | Admin-Menü | Admin → Content → Aktionen | Menüpunkt sichtbar | ⬜ |

### K4: FEATURED PRODUCTS — 8 Checks

| # | Test | Befehl / Aktion | Erwartung | ✅ |
|---|------|-----------------|-----------|---|
| 4.1 | Featured markieren | Product-Edit → Checkbox "Hervorgehoben" | Checkbox funktioniert | ⬜ |
| 4.2 | Featured auf Frontpage | Frontpage prüfen | Featured Products zuerst | ⬜ |
| 4.3 | Featured Count | Hub → field_featured_count = 2 | Nur 2 Featured auf Frontpage | ⬜ |
| 4.4 | Featured + Hub-Filter | 2 Hubs, verschiedene Featured | Jeder Hub zeigt eigene Featured | ⬜ |
| 4.5 | Featured Cache | Featured ändern → Frontpage prüfen | Aktualisiert sich nach max-age | ⬜ |
| 4.6 | Featured Sortierung | 3 Products, 1 Featured | Featured zuerst, dann nach Datum | ⬜ |
| 4.7 | Featured ohne Products | Keine Products vorhanden | Keine Fehlermeldung | ⬜ |
| 4.8 | Featured Permissions | teamer1 einloggen | Kann Featured NICHT markieren | ⬜ |

### K5: FRONTPAGE-TEMPLATE — 12 Checks

| # | Test | Befehl / Aktion | Erwartung | ✅ |
|---|------|-----------------|-----------|---|
| 5.1 | Hero-Sektion | Frontpage prüfen | Hero mit Hub-Daten (Titel, Subtitel, Bild, CTA) | ⬜ |
| 5.2 | Product-Section | Frontpage prüfen | Produkte als Card-Grid (product-section SDC) | ⬜ |
| 5.3 | Promotion-Slider | Frontpage prüfen | Splide Carousel mit aktiven Promotions | ⬜ |
| 5.4 | Feature-Section | Frontpage prüfen | Feature-Cards sichtbar | ⬜ |
| 5.5 | Blog-Section | Frontpage prüfen | 3 Blog-Teaser (frontpage-blogs View) | ⬜ |
| 5.6 | Contact-Section | Frontpage prüfen | Kontakt-Info (contact-info SDC) | ⬜ |
| 5.7 | Footer | Frontpage prüfen | Footer mit Social-Links (AeoSocialLinksService) | ⬜ |
| 5.8 | Kein Hardcode | `grep -r "watercraft\|hardcode" templates/page/page--front.html.twig` | Keine Hardcodes | ⬜ |
| 5.9 | Responsive Mobile | Viewport auf 375px | Alle Sektionen responsive | ⬜ |
| 5.10 | Responsive Tablet | Viewport auf 768px | Alle Sektionen responsive | ⬜ |
| 5.11 | JS-Errors | Browser Console prüfen | 0 Errors | ⬜ |
| 5.12 | page--front.html.twig | `cat templates/page/page--front.html.twig` | 7+ Sektionen, kein extends | ⬜ |

### K6: THEME & SDCs — 18 Checks

| # | Test | Befehl / Aktion | Erwartung | ✅ |
|---|------|-----------------|-----------|---|
| 6.1 | hero SDC | Hero prüfen | Bild + Titel + Subtitel + CTA | ⬜ |
| 6.2 | card SDC | Card-Rendering prüfen | Bild + Titel + Badge + Preis + Link | ⬜ |
| 6.3 | product-section SDC | Product-Card klicken | Link funktioniert, Grid responsive | ⬜ |
| 6.4 | promotion-slider SDC | Slider prüfen | Splide funktioniert, ARIA | ⬜ |
| 6.5 | blog-section SDC | Blog-Teaser prüfen | 3 Blog-Posts mit Bild + Titel | ⬜ |
| 6.6 | blog-card SDC | Blog-Card klicken | Link zum Blog-Artikel | ⬜ |
| 6.7 | blog-header SDC | Blog-Detail prüfen | Header mit Titel + Autor + Datum | ⬜ |
| 6.8 | contact-form SDC | Formular ausfüllen | Absenden funktioniert | ⬜ |
| 6.9 | contact-info SDC | Kontakt prüfen | E-Mail + Telefon + Adresse | ⬜ |
| 6.10 | feature-section SDC | Feature-Cards prüfen | Icons + Text | ⬜ |
| 6.11 | faq-item SDC | FAQ prüfen | Accordion funktioniert | ⬜ |
| 6.12 | autor-card SDC | Autor-Card prüfen | Bild + Name + Bio | ⬜ |
| 6.13 | video-card SDC | Video-Card prüfen | Thumbnail + Titel + Play-Button | ⬜ |
| 6.14 | video-detail SDC | Video-Detail prüfen | YouTube-Embed funktioniert | ⬜ |
| 6.15 | product-detail SDC | Product-Detail prüfen | Alle Felder + Shopify-Daten | ⬜ |
| 6.16 | product-area-card SDC | Produktbereich prüfen | Bild + Titel + Link | ⬜ |
| 6.17 | instagram-section SDC | Instagram prüfen | Galerie sichtbar | ⬜ |
| 6.18 | map-section SDC | Karte prüfen | Karte lädt | ⬜ |

### K7: VIEWS — 12 Checks

| # | Test | Befehl / Aktion | Erwartung | ✅ |
|---|------|-----------------|-----------|---|
| 7.1 | frontpage_products | `/de` prüfen | Produkte als Card-Grid | ⬜ |
| 7.2 | frontpage_blogs | `/de` prüfen | Blog-Teaser | ⬜ |
| 7.3 | faq_overview | `/de/faq` prüfen | FAQ-Liste mit Accordion | ⬜ |
| 7.4 | autoren | `/de/autoren` prüfen | Autor-Cards | ⬜ |
| 7.5 | autor_articles | Autor-Detail prüfen | Artikel des Autors | ⬜ |
| 7.6 | video_overview | `/de/videos` prüfen | Video-Cards | ⬜ |
| 7.7 | produktbereiche | `/de/produktbereiche` prüfen | Produktbereich-Cards | ⬜ |
| 7.8 | contact_messages | Admin → Content → Contact Messages | Nachrichten sichtbar | ⬜ |
| 7.9 | content | Admin → Content | Alle Inhalte auflisten | ⬜ |
| 7.10 | frontpage | `/de` prüfen | Frontpage-View | ⬜ |
| 7.11 | archive | `/de/archive` prüfen | Archiv-Liste | ⬜ |
| 7.12 | Hub-Filter | 2 Hubs, verschiedene Inhalte | Views filtern nach Hub | ⬜ |

### K8: NODE-TEMPLATES — 10 Checks

| # | Test | Befehl / Aktion | Erwartung | ✅ |
|---|------|-----------------|-----------|---|
| 8.1 | node--product--full | Product-Detail-Seite | Alle Felder + Shopify-Daten + JSON-LD | ⬜ |
| 8.2 | node--product--card | Product-Card in Views | Bild + Titel + Badge + Preis | ⬜ |
| 8.3 | node--blog | Blog-Detail-Seite | Titel + Body + Autor + Datum + Blog-Header | ⬜ |
| 8.4 | node--faq | FAQ-Detail-Seite | Frage + Antwort | ⬜ |
| 8.5 | node--video | Video-Detail-Seite | YouTube-Embed + Beschreibung | ⬜ |
| 8.6 | node--video--card | Video-Card in Views | Thumbnail + Titel | ⬜ |
| 8.7 | page--contact | Kontaktseite | Formular + Karte + Info | ⬜ |
| 8.8 | page--404 | Fehlerseite | 404-Content + Navigation | ⬜ |
| 8.9 | page--user--login | Login-Seite | Login-Formular funktioniert | ⬜ |
| 8.10 | page.html.twig | Standard-Layout | Header + Content + Footer | ⬜ |

### K9: AEO CHAT SYSTEM — 12 Checks

| # | Test | Befehl / Aktion | Erwartung | ✅ |
|---|------|-----------------|-----------|---|
| 9.1 | Chat-Widget | Frontpage prüfen | Chat-Widget sichtbar (block.aeo_chat_widget) | ⬜ |
| 9.2 | Chat-API | `curl -X POST http://100.93.250.103/api/chat` | 200 oder 401 | ⬜ |
| 9.3 | Chat-Settings | Admin → AEO → Chat Settings | Einstellungen sichtbar | ⬜ |
| 9.4 | Chat-Budget | Chat-Settings prüfen | Budget-Konfiguration | ⬜ |
| 9.5 | Chat-Logger | Chat-Nachricht senden | Log-Eintrag erstellt | ⬜ |
| 9.6 | Chat-Analytics | Admin → AEO → Chat Analytics | Statistiken sichtbar | ⬜ |
| 9.7 | Chat-Report PDF | Admin → Chat Report → PDF | PDF generiert | ⬜ |
| 9.8 | AeoChatService | `drush ev "print_r(\Drupal::service('aeo_hub.aeo_chat')"` | Service verfügbar | ⬜ |
| 9.9 | Chat-Widget Mobile | Viewport auf 375px | Widget responsive | ⬜ |
| 9.10 | Chat-Widget DSGVO | Widget prüfen | Cookie-Consent erforderlich | ⬜ |
| 9.11 | Chat-Test | Admin → Chat Test | Test-Interface funktioniert | ⬜ |
| 9.12 | Chat-Permissions | teamer1 einloggen | Chat-Nutzung erlaubt | ⬜ |

### K10: AEO ANALYTICS & SCORE — 10 Checks

| # | Test | Befehl / Aktion | Erwartung | ✅ |
|---|------|-----------------|-----------|---|
| 10.1 | Live Score | Product-Detail → Score | Score-Berechnung funktioniert | ⬜ |
| 10.2 | Score-Service | `drush ev "print_r(\Drupal::service('aeo_analytics.live_score'))"` | Service verfügbar | ⬜ |
| 10.3 | Dashboard | Admin → AEO Dashboard | Dashboard sichtbar | ⬜ |
| 10.4 | Dashboard Data | Dashboard prüfen | Echte Daten (keine Mockups) | ⬜ |
| 10.5 | Teamer Dashboard | teamer1 einloggen → Dashboard | Teamer-spezifisches Dashboard | ⬜ |
| 10.6 | Crawler Report | Admin → Crawler Report | Report sichtbar | ⬜ |
| 10.7 | Answer System | Admin → Answers | AEO-Antworten generiert | ⬜ |
| 10.8 | Publish Workflow | Content → Publish | Publish-Formular funktioniert | ⬜ |
| 10.9 | Score-Visualisierung | Dashboard prüfen | Score als Gauge/Chart | ⬜ |
| 10.10 | Analytics-Cache | Dashboard laden → Cache prüfen | Cache-Einträge vorhanden | ⬜ |

### K11: SHOPIFY-INTEGRATION — 10 Checks

| # | Test | Befehl / Aktion | Erwartung | ✅ |
|---|------|-----------------|-----------|---|
| 11.1 | Shopify-Config | Hub-Edit → Shopify-Tab | API-Key, Secret, Domain | ⬜ |
| 11.2 | Webhook-Endpoint | `curl -X POST http://100.93.250.103/webhook/shopify` | 200 oder 403 (nicht 500) | ⬜ |
| 11.3 | Product-Sync | Shopify-Product erstellen | Product in Drupal sichtbar | ⬜ |
| 11.4 | field_shopify_id | Product-Edit | Shopify-ID gespeichert | ⬜ |
| 11.5 | field_shopify_price | Product-Edit | Preis gespeichert | ⬜ |
| 11.6 | field_shopify_handle | Product-Edit | Handle gespeichert | ⬜ |
| 11.7 | Delta-Sync | `drush aeo:sync` | Nur geänderte Products | ⬜ |
| 11.8 | Shopify-Lock | 2 gleichzeitige Syncs | Lock verhindert Duplikate | ⬜ |
| 11.9 | Shopify-Import Service | `drush ev "print_r(\Drupal::service('aeo_hub.shopify_import'))"` | Service verfügbar | ⬜ |
| 11.10 | Shopify-Webhook HMAC | Webhook mit ungültigem HMAC | 403 Forbidden | ⬜ |

### K12: SOCIAL LINKS — 6 Checks

| # | Test | Befehl / Aktion | Erwartung | ✅ |
|---|------|-----------------|-----------|---|
| 12.1 | Social-Links Service | `drush ev "print_r(\Drupal::service('aeo_multihub.social_links'))"` | Service verfügbar | ⬜ |
| 12.2 | Footer Social-Links | Frontpage → Footer | Facebook, Instagram, etc. | ⬜ |
| 12.3 | Social-Links DSGVO | Footer prüfen | Externe Links mit Hinweis | ⬜ |
| 12.4 | Social-Links Hub-spezifisch | 2 Hubs prüfen | Verschiedene Social-Links | ⬜ |
| 12.5 | Social-Links URL-Validierung | Ungültige URL eingeben | Validierungsfehler | ⬜ |
| 12.6 | Social-Links SVG | Footer prüfen | SVG-Icons (keine externen CDN) | ⬜ |

### K13: CACHE-SYSTEM — 10 Checks

| # | Test | Befehl / Aktion | Erwartung | ✅ |
|---|------|-----------------|-----------|---|
| 13.1 | Product-Cache | `drush ev "print_r(\Drupal::cache()->get('aeo_hub:featured:default:0'))"` | Cache-Eintrag | ⬜ |
| 13.2 | Promotion-Cache | `drush ev "print_r(\Drupal::cache()->get('aeo_hub:promotions:default'))"` | Cache-Eintrag | ⬜ |
| 13.3 | Cache-Invalidation Product | Product speichern | Cache gelöscht | ⬜ |
| 13.4 | Cache-Invalidation Promotion | Promotion speichern | Cache gelöscht | ⬜ |
| 13.5 | Cache-Invalidation Delete | Product löschen | Cache gelöscht | ⬜ |
| 13.6 | Cache-Tags | `drush ev "print_r(\Drupal::cache()->getTags())"` | node_list:product, aeo_hub:default | ⬜ |
| 13.7 | max-age=300 | 5 Min warten → Frontpage prüfen | Cache aktualisiert sich | ⬜ |
| 13.8 | Cache-Warm | Frontpage nach Cache-Clear | Daten sofort sichtbar | ⬜ |
| 13.9 | Hub-Cache-Tag | `drush ev "print_r(\Drupal::cache()->get('aeo_hub:default'))"` | Cache-Eintrag | ⬜ |
| 13.10 | Cache-Context url.site | 2 Hubs, verschiedene Domains | Jeder Hub eigenen Cache | ⬜ |

### K14: API & SECURITY — 12 Checks

| # | Test | Befehl / Aktion | Erwartung | ✅ |
|---|------|-----------------|-----------|---|
| 14.1 | JSON-LD Endpoint | `curl -L http://100.93.250.103/jsonld` | 200 + JSON-LD | ⬜ |
| 14.2 | llms.txt Endpoint | `curl -L http://100.93.250.103/llms.txt` | 200 + Markdown | ⬜ |
| 14.3 | Sitemap | `curl -L http://100.93.250.103/sitemap.xml` | 200 + XML | ⬜ |
| 14.4 | Robots.txt | `curl -L http://100.93.250.103/robots.txt` | 200 + korrekte Regeln | ⬜ |
| 14.5 | CSP-Header | `curl -I -L http://100.93.250.103/` | Content-Security-Policy vorhanden | ⬜ |
| 14.6 | API-Auth | `curl http://100.93.250.103/api/v1/score/1` | 401 oder 200 (je nach Permission) | ⬜ |
| 14.7 | CSRF-Token | Formular absenden | Token validiert | ⬜ |
| 14.8 | 404-Handling | `curl http://100.93.250.103/nonexistent` | 404 (nicht 500) | ⬜ |
| 14.9 | Hub-API | `curl http://100.93.250.103/api/v1/hubs` | 200 + JSON | ⬜ |
| 14.10 | Crawler-API | `curl http://100.93.250.103/api/v1/crawlers` | 200 + JSON | ⬜ |
| 14.11 | Answer-API | `curl http://100.93.250.103/aeo-api/generate-answer` | 401 (Permission erforderlich) | ⬜ |
| 14.12 | Settings-Form | Admin → AEO Settings | Formular funktioniert | ⬜ |

### K15: BLOCKS & REGIONS — 8 Checks

| # | Test | Befehl / Aktion | Erwartung | ✅ |
|---|------|-----------------|-----------|---|
| 15.1 | Chat-Widget Block | Frontpage prüfen | Block sichtbar | ⬜ |
| 15.2 | Account Menu Block | Header prüfen | Login/Logout-Link | ⬜ |
| 15.3 | Main Menu Block | Header prüfen | Navigation sichtbar | ⬜ |
| 15.4 | Breadcrumbs Block | Subpage prüfen | Breadcrumbs sichtbar | ⬜ |
| 15.5 | Page Title Block | Subpage prüfen | Titel sichtbar | ⬜ |
| 15.6 | Messages Block | Formular absenden | Status-Messages sichtbar | ⬜ |
| 15.7 | Help Block | Admin prüfen | Hilfetext sichtbar | ⬜ |
| 15.8 | Autor Articles Block | Autor-Detail prüfen | Artikel des Autors | ⬜ |

### K16: ANIMATIONS & UX — 6 Checks

| # | Test | Befehl / Aktion | Erwartung | ✅ |
|---|------|-----------------|-----------|---|
| 16.1 | Animations SDC | Scrollen auf Frontpage | Fade-in Animationen | ⬜ |
| 16.2 | prefers-reduced-motion | System-Einstellung prüfen | Keine Animationen bei Reduced Motion | ⬜ |
| 16.3 | Focus-Styles | Tab-Navigation | :focus-visible sichtbar | ⬜ |
| 16.4 | Skip-to-Content | Tab drücken | Skip-Link sichtbar | ⬜ |
| 16.5 | Dark Mode | System auf Dark Mode | Theme passt sich an | ⬜ |
| 16.6 | Print-Styles | Druckansicht | CSS für Druck | ⬜ |

---

## 🚀 SNAPSHOT-TESTS (Automatisch)

```bash
# Alle öffentlichen Routen prüfen
bash scripts/smoke-routes.sh

# QA-Gates
bash scripts/qa-gate.sh

# Config-Status
vendor/bin/drush --root=web config:status

# Cache-Clear + Rebuild
vendor/bin/drush --root=web cr

# Update-Status
vendor/bin/drush --root=web updb --status

# Frontpage-Test (Python)
python3 scripts/test_frontpage.py http://100.93.250.103
```

---

## 📊 ERGEBNIS-TRACKING

| Kategorie | Checks | Bestanden | Offen |
|-----------|--------|-----------|-------|
| K1: Hub-Entity | 12 | ⬜ | 12 |
| K2: Content Types | 15 | ⬜ | 15 |
| K3: Promotion-System | 12 | ⬜ | 12 |
| K4: Featured Products | 8 | ⬜ | 8 |
| K5: Frontpage-Template | 12 | ⬜ | 12 |
| K6: Theme & SDCs | 18 | ⬜ | 18 |
| K7: Views | 12 | ⬜ | 12 |
| K8: Node-Templates | 10 | ⬜ | 10 |
| K9: AEO Chat System | 12 | ⬜ | 12 |
| K10: AEO Analytics | 10 | ⬜ | 10 |
| K11: Shopify-Integration | 10 | ⬜ | 10 |
| K12: Social Links | 6 | ⬜ | 6 |
| K13: Cache-System | 10 | ⬜ | 10 |
| K14: API & Security | 12 | ⬜ | 12 |
| K15: Blocks & Regions | 8 | ⬜ | 8 |
| K16: Animations & UX | 6 | ⬜ | 6 |
| **TOTAL** | **171** | ⬜ | **171** |

---

## 🔄 TEST-REIHENFOLGE

1. **Voraussetzungen** (drush updb + cim + cr)
2. **K1: Hub-Entity** (Basis für alles)
3. **K2: Content Types** (Basis für Daten)
4. **K4: Featured Products** (Basis für Frontpage)
5. **K3: Promotion-System** (Basis für Slider)
6. **K5: Frontpage-Template** (Integration)
7. **K6: Theme & SDCs** (Frontend)
8. **K7: Views** (Listen)
9. **K8: Node-Templates** (Detail-Seiten)
10. **K9: AEO Chat** (KI-Feature)
11. **K10: AEO Analytics** (Scoring)
12. **K11: Shopify** (External)
13. **K12: Social Links** (Footer)
14. **K13: Cache** (Performance)
15. **K14: API & Security** (Abschluss)
16. **K15: Blocks** (Layout)
17. **K16: Animations** (UX)

---

## ⚠️ BEKANNTE ISSUES (nicht blockierend)

- **LOW:** `aeo_theme_get_product_items()` cached leeres Ergebnis nicht
- **LOW:** Splide.js Version 4.1.4 (2022) — keine bekannten CVEs
- **MEDIUM:** Editor kann fremde Hubs referenzieren (field_hub_reference ohne Access-Check)

---

*Erstellt: 30.08.2026 | Sprint Phase 10 — 10 Commits, 5 Experten-Runden, SPRINT GRÜN*
*Überarbeitet: 30.08.2026 — Alle Funktionen erfasst (16 Kategorien, 171 Checks)*
