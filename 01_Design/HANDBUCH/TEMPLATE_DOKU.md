# 🧩 TEMPLATE-DOKU — AEO Hub V2 Watercraft (Theme aeo_theme)

> **Version:** 1.0 (08.08.2026) · **System:** Drupal 11 · **Theme:** `aeo_theme` (SDC-Barebones, 3-Schichten-Prinzip)
> **Grundlage:** Live verifiziert (21 Templates, 21 SDCs, 28 CSS, Design-Tokens 100% Stitch-konform)
> **Zweck:** ALLE Template-Bereiche, alle Fields, alle SDCs — und was mit dem Template möglich ist.

---

## 📑 INHALT

1. [Architektur: 3-Schichten-Prinzip](#1-architektur-3-schichten-prinzip)
2. [Design-Tokens](#2-design-tokens)
3. [Template-Dateien (Übersicht)](#3-template-dateien-übersicht)
4. [Layout-Templates](#4-layout-templates)
5. [Page-Templates](#5-page-templates)
6. [Node-Templates](#6-node-templates)
7. [Views-Templates](#7-views-templates)
8. [SDC-Komponenten (alle 21)](#8-sdc-komponenten-alle-21)
9. [Content-Types & Field-Mapping](#9-content-types--field-mapping)
10. [Preprocess-Logik](#10-preprocess-logik)
11. [CSS/JS-Bestand](#11-cssjs-bestand)
12. [Erweiterungen: Was ist möglich](#12-erweiterungen-was-ist-möglich)
13. [Checkliste: Neue Seite/Sektion bauen](#13-checkliste-neue-seitesektion-bauen)

---

## 1. ARCHITEKTUR: 3-SCHICHTEN-PRINZIP

```
┌─────────────────────────────────────────────┐
│  SCHICHT 3: TEMPLATES (Twig)                 │
│  page--front, node--blog, views-view-...     │
│  Nur Struktur + Props-Übergabe               │
├─────────────────────────────────────────────┤
│  SCHICHT 2: SDC-KOMPONENTEN (components/)    │
│  hero, blog-card, footer, button ...         │
│  component.yml (Props) + twig + css          │
├─────────────────────────────────────────────┤
│  SCHICHT 1: PREPROCESS (aeo_theme.theme)     │
│  PHP: Felder → Props auflösen                │
│  (image_url, title, price, ...)              │
└─────────────────────────────────────────────┘
```

**Regeln:**
- Templates enthalten **KEIN Inline-HTML-Markup** für Inhalte — nur `{% include 'aeo_theme:<komponente>' with {...} only %}`
- SDCs sind **wiederverwendbar** (gleiche Props = gleiche Optik)
- Preprocess liefert **fertige Props** (URLs aufgelöst, HTML bereinigt, Fallbacks gesetzt)

**Vorteil:** Backend-Felder ändern → Seite ändert sich. Kein HTML-Hand-Edit nötig.

---

## 2. DESIGN-TOKENS

Definiert in `css/design-tokens.css` (bzw. CSS-Variablen):

| Token | Wert | Verwendung |
|-------|------|------------|
| `--aeo-bg` | `#f7fbec` | Seitenhintergrund (Cream) |
| `--aeo-primary` | `#316b00` | Primär (Buttons, Links, Headings) |
| `--aeo-primary-container` | `#66b032` | Primär-Container (Hover, Akzente) |
| `--aeo-on-primary` | `#ffffff` | Text auf Primär |
| `--aeo-on-primary-container` | `#193d00` | Text auf Container |
| `--aeo-surface-container-low` | `#f1f5e6` | Helle Flächen (Footer, Sektionen) |
| `--aeo-on-surface` | `#181d14` | Text (anthrazit) |
| `--aeo-radius` | `8px` | Rundung |
| `--hub-headline-font` | Bebas Neue | Headlines |
| `--hub-body-font` | Inter | Fließtext |

**Pro-Hub-Override:** Jeder Hub kann accent_color + Fonts überschreiben (Hub-Entity-Felder).

---

## 3. TEMPLATE-DATEIEN (ÜBERSICHT — 21 Dateien)

### Layout (1)
| Datei | Zweck |
|-------|-------|
| `layout/page.html.twig` | Basis-Layout: Navbar + Main + Footer |

### Page (3)
| Datei | Zweck |
|-------|-------|
| `page/page--front.html.twig` | Startseite (Hero, Feature, Blog, Instagram) |
| `page/page--404.html.twig` | 404-Seite |
| `page/page--user--login.html.twig` | Login-Seite |
| (`layout/page--contact.html.twig` | Kontakt-Layout) |

### Node (5)
| Datei | Zweck |
|-------|-------|
| `node/node--blog.html.twig` | Blog-Artikel (Detail) |
| `node/node--faq.html.twig` | FAQ-Eintrag |
| `node/node--product--card.html.twig` | Produkt-Karte (Listen) |
| `node/node--product--full.html.twig` | Produkt-Detail |
| `node/node--video.html.twig` | Video-Detail (Consent-Guard) |
| (`node/node--video--card.html.twig` | Video-Karte) |

### Views (6)
| Datei | Zweck |
|-------|-------|
| `views/views-view--frontpage-blogs--page-1.html.twig` | Blog-Liste (Startseite) |
| `views/views-view--frontpage-products--page-1.html.twig` | Produkt-Liste (Startseite) |
| `views/views-view--autoren--page-1.html.twig` | Autoren-Liste |
| `views/views-view--faq-overview--page-1.html.twig` | FAQ-Liste |
| `views/views-view--video-overview--page-1.html.twig` | Video-Liste |
| `views/views-view-unformatted--*.html.twig` (6) | Row-Render (SDC-Karten) |

---

## 4. LAYOUT-TEMPLATES

### `layout/page.html.twig`
Die Basis aller Seiten:
```
{% include 'aeo_theme:navbar' with {...} %}
<main> {{ page.content }} </main>
{% include 'aeo_theme:footer' with {...} %}
```

**Bereiche (Drupal-Regionen):** `page.content` (Hauptinhalt), Header/Navbar + Footer als SDC.

---

## 5. PAGE-TEMPLATES

### `page/page--front.html.twig` (Startseite)
Reihenfolge der Sektionen (verifiziert):
```
1. Hero (aeo_theme:hero) — WATERCRAFT + 2 CTAs
2. Feature-Section (aeo_theme:feature-section) — „WARUM WATERCRAFT?" 3 Karten
3. Blog-Section (aeo_theme:blog-section) — „NEUESTE BEITRÄGE"
4. Instagram-Section (aeo_theme:instagram-section) — „FOLGE UNS @WATERCRAFT"
5. Footer (aeo_theme:footer)
+ Chat-Widget (Block, unten rechts)
+ Consent-Banner (Klaro)
```

**Props kommen aus:** `aeo_theme_preprocess_page__front()` im Theme (liest Views + Config).

### `page/page--404.html.twig`
Button-SDC + Hinweis, BEM-CSS, main/Anchor.

### `page/page--user--login.html.twig`
Login-Formular in eigenem Wrapper (kein extends-Bug), login-page.css, Library.

---

## 6. NODE-TEMPLATES

### `node/node--blog.html.twig`
```
{% include 'aeo_theme:article' with {
  breadcrumb, category, date, title, author_name, image_url, image_alt, body, tags, ...
} only %}
```
**Props aus:** `aeo_theme_preprocess_node__blog()` — liest body, field_image, field_tags, field_autor_reference, field_aeo_answer.

### `node/node--faq.html.twig`
```
{% include 'aeo_theme:faq-item' with { question, answer } only %}
```
**Props:** title (Frage) + field_aeo_answer (Antwort).

### `node/node--product--card.html.twig` (Listen-Karte)
```
{% include 'aeo_theme:card' with { image_url, title, ... } %}
```
Oder product-area-card im Bereichs-Kontext.

### `node/node--product--full.html.twig` (Detail)
```
{% include 'aeo_theme:product-detail' with {
  breadcrumb, category, title, price, price_note, description, image_url, ...
} only %}
```
**Props aus:** `aeo_theme_preprocess_node__product()` — Shopify-Felder mappen (Preis, Bild, Tags).

### `node/node--video.html.twig` (Detail mit Consent)
```
{% include 'aeo_theme:video-detail' with {
  title, media_embed, image_url, image_alt, answer
} only %}
```
**Wichtig:** `media_embed` = Render-Array (kein `|raw`). Consent-Guard: Video erst nach Klaro-Zustimmung.

---

## 7. VIEWS-TEMPLATES

Jede View-Seite hat: **Header-Template** (page-1) + **Row-Template** (unformatted).

### `views-view--frontpage-blogs--page-1.html.twig`
```
{% include 'aeo_theme:blog-header' with { title, categories } %}
<div class="blog-overview__grid">
  {{ rows }}  <!-- jede Row = blog-card-SDC -->
</div>
{{ pager }}
```

### `views-view-unformatted--frontpage-blogs.html.twig` (Row)
```
{% for row in rows %}
  {% include 'aeo_theme:blog-card' with {
    image_url, image_alt, date, title, excerpt, link_url
  } only %}
{% endfor %}
```

**Gleiches Muster:** autoren (autor-card), faq-overview (faq-item), video-overview (video-card), produktbereiche (product-area-card).

---

## 8. SDC-KOMPONENTEN (ALLE 21)

| SDC | Props | Verwendung |
|-----|-------|------------|
| **navbar** | brand_name, brand_logo_url, brand_url, items[], cta_label, cta_url | Header auf allen Seiten |
| **hero** | title, subtitle, cta_label, cta_url, cta_secondary_label, cta_secondary_url | Startseite |
| **button** | label, url, variant (primary/ghost) | CTAs überall |
| **feature-section** | title, subtitle, features[], cta_label, cta_url | Startseite „WARUM WATERCRAFT?" |
| **blog-section** | title, items[] | Startseite Blog |
| **blog-header** | title, categories[] | Blog-Übersicht |
| **blog-card** | image_url, image_alt, date, title, excerpt, link_url, tags[] | Blog-Karten |
| **article** | breadcrumb, category, date, title, author_name, image_url, body, tags[] | Blog-Detail |
| **card** | image_url, image_alt, badge, badge_variant, title, description, link_url | Generische Karte (Produkt) |
| **product-section** | title, link_label, link_url, items[] | Startseite Produkte |
| **product-area-card** | title, description, chips[], image_url, image_alt | /produkte Bereichs-Karten |
| **product-detail** | breadcrumb, category, title, price, price_note, description, image_url, tags[] | Produkt-Detail |
| **faq-item** | question, answer | FAQ-Eintrag |
| **video-card** | image_url, image_alt, title, link_url, link_label, tags[] | Video-Karten |
| **video-detail** | title, media_embed, image_url, image_alt, answer | Video-Detail (Consent) |
| **autor-card** | image_url, image_alt, name, bio, social_links[] | Autoren |
| **instagram-section** | title, subtitle, handle_url, items[] | Startseite Instagram |
| **contact-form** | form_content, title | Kontakt |
| **contact-info** | email, phone, address_lines, social_links[] | Kontakt |
| **map-section** | pin_label, pin_subtitle | Kontakt Karte |
| **footer** | nav_title, nav_links[], legal_title, legal_links[], newsletter_title, social_links[] | Footer |
| *(animations* | Utility-Library, kein SDC | Animationen) |

**Konventionen:**
- Jede SDC: `components/<name>/<name>.component.yml` + `.twig` + `.css`
- Props via `with {...} only` — keine Leck-Variablen
- CSS-Klassen: BEM (`blog-card__title`), Präfix = SDC-Name

---

## 9. CONTENT-TYPES & FIELD-MAPPING

### Wie Fields → SDC-Props werden
```
DB-Feld                    →  Preprocess               →  SDC-Prop
─────────────────────────────────────────────────────────────────
node.title                 →  $variables['title']     →  title
node.field_image           →  file_url_generator       →  image_url + image_alt
node.body                  →  check_markup()           →  body
node.field_tags            →  Term-Label-Array         →  tags[]
node.field_autor_reference →  Autor-Node laden         →  author_name, author_url
node.field_hub_reference   →  Hub-Entity laden         →  hub_id (Filter)
node.field_aeo_answer      →  strip_tags + Markup      →  answer
product.field_shopify_*    →  Mapper                   →  price, description, image
video.field_video_media    →  Render-Array             →  media_embed
```

### Alle Felder pro Typ (Referenz)
| Typ | Fields |
|-----|--------|
| **blog** | body, field_aeo_answer, field_aeo_score, field_autor_reference, field_faq_items, field_hub_reference, field_image, field_og_image, field_tags |
| **product** | field_aeo_answer, field_category_chip, field_hub_reference, field_og_image, field_shopify_* (13) |
| **autor** | field_aeo_answer, field_autor_bio, field_autor_image, field_autor_social_* (6), field_hub_reference, field_og_image |
| **faq** | field_aeo_answer, field_aeo_score, field_hub_reference, field_og_image |
| **video** | body, field_aeo_answer, field_aeo_score, field_faq_items, field_hub_reference, field_image, field_og_image, field_tags, field_video_media |

---

## 10. PREPROCESS-LOGIK

Alle Preprocess-Funktionen in `aeo_theme.theme`:

| Funktion | Liefert |
|----------|---------|
| `aeo_theme_preprocess_node__blog()` | article-Props |
| `aeo_theme_preprocess_node__faq()` | faq-item-Props |
| `aeo_theme_preprocess_node__product()` | card/product-detail-Props (Shopify-Mapping) |
| `aeo_theme_preprocess_node__video()` | video-detail-Props (media_embed) |
| `aeo_theme_preprocess_views_view_unformatted__*()` | Row-Props (Karten) |
| `aeo_theme_build_video_item()` | Video-Item-Helfer |
| `aeo_theme_build_blog_item()` | Blog-Item-Helfer |
| `aeo_theme_preprocess_page__front()` | Startseiten-Props (Views + Config) |
| `aeo_theme_preprocess_navbar()` | Navbar (Dead Code-Hinweis: prüfen!) |

**Regel:** Preprocess bereinigt HTML (strip_tags, Markup::create) — nie `|raw|striptags` im Twig.

---

## 11. CSS/JS-BESTAND

| Bereich | Anzahl | Zweck |
|---------|--------|-------|
| `css/` (komponenten-übergreifend) | 28 Dateien | Global, Sektionen, quickfix |
| `components/*/*.css` | pro SDC | Komponenten-Styling (auto-geladen) |
| `js/` | 5 Dateien (inkl. vendor/klaro) | Interaktionen, Consent, Chat |

**Wichtig:**
- CSS-Aggregation deaktiviert (Dev) — in Produktion aktivieren für Performance
- Fonts **self-hosted** (Bebas Neue + Inter, woff2) — 0 Google-Requests
- `focus-visible.css` global (WCAG 2.4.7) — Tastatur-Fokus sichtbar

---

## 12. ERWEITERUNGEN: WAS IST MÖGLICH

### A. Neue SDC-Komponente
1. Ordner `components/<name>/` mit `<name>.component.yml` (Props) + `<name>.twig` + `<name>.css`
2. Im Template einbinden: `{% include 'aeo_theme:<name>' with {...} only %}`
3. Preprocess für Props ergänzen
4. Gates G0-G3 (+ G4 bei Design) — `bash scripts/qa-gate.sh`

### B. Neue Seite (Views)
1. View anlegen (Struktur → Views)
2. Header-Template + Row-Template nach Muster (views-view--...)
3. Menüpunkt (Struktur → Menü)
4. Smoke-Routen-Liste erweitern (`scripts/smoke-routes.sh`)

### C. Neuer Content-Typ
1. Typ + Felder anlegen (Struktur → Content-Typen)
2. node--<type>.html.twig + SDC
3. Preprocess-Funktion
4. Metatag-Defaults (og:image!)

### D. Neuer Hub
1. Hub-Entity anlegen (Struktur → Hub)
2. Design-Tokens überschreiben (accent_color, Fonts)
3. Inhalte zuordnen (field_hub_reference)

### E. Neue Design-Änderung
1. **Stitch MCP** → Screen generieren/ändern (Design = Quelle!)
2. Philipp prüft Stitch-Screen VOR Build
3. SDC-CSS nach Tokens umsetzen (nie hardcoded Farben)
4. G4 Vision-Test gegen Stitch-Referenz

---

## 13. CHECKLISTE: NEUE SEITE/SEKTION BAUEN

- [ ] Stitch-Design vorhanden? Philipp hat freigegeben?
- [ ] SDC angelegt (component.yml + twig + css) ODER bestehende genutzt
- [ ] Preprocess-Funktion liefert Props
- [ ] Template: `{% include 'aeo_theme:...' with {...} only %}` (3-Schichten!)
- [ ] Keine Inline-Styles, keine hardcodierten Farben (nur Tokens)
- [ ] Alt-Texte, aria-hidden, focus-visible beachtet
- [ ] Hub-Isolation beachtet (field_hub_reference)
- [ ] Metatag (og:image!) gesetzt
- [ ] `drush cr` + Smoke-Test (`bash scripts/qa-gate.sh`)
- [ ] G4 Vision gegen Stitch
- [ ] Commit (1 Fix = 1 Commit) + MASTER_TODO-Update

---

*Template-Doku v1.0 · 08.08.2026 · 21 Templates + 21 SDCs + 28 CSS live verifiziert*
