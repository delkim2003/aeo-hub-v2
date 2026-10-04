# PLAN — 2 verschiedene Hub-Startseiten (tackle + Boilies)

> Stand 04.10.2026 · Status: **ENTWURF ZUR VERIFIKATION — noch nichts gebaut**
> Auftrag (Philipp): 2 KOMPLETT VERSCHIEDENE Startseiten für die Hubs tackle + Boilies, Fokus Blog-Posts, Produkte konfigurierbar, Typo-Konsistenz zum Haupt-Hub. Erst bauen, wenn dieser Plan verifiziert ist.

---

## 0. Ziel & Abgrenzung

**Ziel**
1. Zwei visuell/layoutmäßig KOMPLETT VERSCHIEDENE Hub-Startseiten (tackle ≠ Boilies ≠ Haupt-Hub) — nicht nur Texte/Farben getauscht.
2. Fokus Blog-Posts: Blog-Inhalte werden die tragende Sektion (Lead-Post + Grid), nicht nur eine 3er-Zeile.
3. Produkte + Blogs pro Hub einzeln konfigurierbar (Redaktion wählt, welche Beiträge/Produkte auf der Startseite erscheinen).
4. Typo-Konsistenz: identische Schriftgrößen/-skalen wie der Haupt-Hub, ausschließlich über die bestehenden Tokens.

**NICHT im Scope**
- Haupt-Hub-Startseite (`page--front.html.twig`) bleibt wie sie ist (Referenz!)
- /thema/*-Seiten, Blog-Detail, Produkte-Übersicht
- **NAV + FOOTER: bleiben 1:1 wie im Haupt-Hub** (bestehende SDCs `navbar` + `_footer_shared.html.twig` wiederverwenden — KEINE Stitch-Nav/Footer-Varianten umsetzen!) [Freigabe-Bedingung Philipp 04.10.]
- Farb-/Markenwechsel (Watercraft Editorial System bleibt)

---

## 1. IST-Stand (gemessen, nicht geschätzt)

### Warum „alles zu gleich aussieht" — Ursache bewiesen
- Jede Hub-Startseite rendert durch **EIN Template**: `templates/page/page--front.html.twig`.
- Die Hub-Entity (`aeo_multihub`) liefert nur **Inhalts-Variablen** (`hero_title`, `hero_subtitle`, `hero_image`, `cta_*`, `show_products/promotions/features/blog/instagram`, `*_title`) — die **Sektions-Reihenfolge und das Layout sind fest im Template**.
- Konfigurierbar sind damit nur Texte/Bilder/Sichtbarkeiten → „sieht trotzdem zu gleich aus" = korrekte Wahrnehmung.

### Typo-Abweichung (Fund für „Schriftgröße passt nicht")
- `css/input.css` definiert die verbindliche Skala als Tokens/Klassen:
  - `.aeo-display-hero` = `clamp(64px, 8vw, 80px)` (Bebas Neue)
  - `.aeo-headline-section` = `clamp(36px, 5vw, 48px)`
  - `.aeo-headline-sm` = 24px · `.aeo-label-caps` = 12px/700/0.1em
  - `.aeo-body-lg` = 18px/28px · `.aeo-body-md` = 16px/24px · `.aeo-body-sm` = 14px/20px
- Haupt-Hub nutzt diese Skala konsistent; die Hub-Startseiten weichen ab (eigene Größen in den genutzten SDC-Variablen/Fallbacks). Fix = Tokens-Pflicht (siehe 4.2), nicht neue Größen erfinden.

### Datenmodell heute (Backend)
- Entity `aeo_hub` (aeo_multihub): Base-Fields `hub_id`, `hub_name`, `accent_color`, `headline_font`, `body_font`, `mono_font`, `logo_path`, `favicon_path`, `hero_title`, `hero_subtitle`, `tagline`, `hero_image`, `field_og_image`, `cta_label`, `cta_url`, dazu `show_products`, `show_promotions`, `show_features`, `show_blog`, `show_instagram`, `*_title`; Config-Feld `field_front_page` → Referenz auf `page`-Node.
- Blog-Auswahl: `aeo_theme_get_blog_items(3)` = **immer die 3 neuesten — NICHT konfigurierbar** (gemessen).
- Produkt-Auswahl: `aeo_theme_get_product_items($limit, $hub_id, $featured_only)` = pro Hub + `featured`-Flag am Produkt — **aber keine explizite Auswahl für die Startseite**.

### SDC-Bestand (WIEDERVERWENDUNG vor Neu-Bau!)
`navbar, footer, button, card, hero, blog-card, blog-section, blog-header, product-section, product-area-card, product-detail, feature-section, instagram-section, promotion-slider, article, topic-chips, video-card, autor-card, faq-item, contact-form, contact-info, map-section, animations, challenge-card/grid, leaderboard, credit-balance, redemption-card, beta-gate, video-detail`

---

## 2. Design-Konzept — zwei klar verschiedene Layouts (Stitch-Phase)

**Layout A — Hub `tackle`: „Editorial / Blog-first"**
Sektions-Reihenfolge (komplett andere Dramaturgie als Haupt-Hub):
1. Schlanker Hero (Text-lastig, Kategorie-Chips = topic-chips)
2. **Blog-Lead** (großer Editorial-Post, 2-spaltiger Text-Ausschnitt, volle Breite)
3. **Blog-Grid** (weitere konfigurierte Beiträge, 2-spaltig)
4. Produkt-Banner (quer, 2–3 konfigurierte Produkte, dezent)
5. CTA-Band

**Layout B — Hub `Boilies`: „Produkt-First / Katalog"**
1. Hero (produkt-orientiert, größere Bild-Fläche)
2. **Produkt-Highlights** (konfigurierte Produkte, große Cards, Preis prominent)
3. Kategorie-Band (topic-chips)
4. **Blog-Teaser-Row** (konfigurierte Beiträge, kompakt unterhalb)
5. CTA-Band

**Unterschiede sind strukturell** (andere Reihenfolge, andere Sektions-Gewichte, andere Grids) — nicht nur andere Texte. Beide bleiben im Watercraft-Editorial-Design (Design-System `assets/c905674f15ef4b7cb5d8d253769e35d6`).

### Stitch-Ablauf (nach Plan-GO, Phase 0)
1. Zwei `generate_screen_from_text`-Aufrufe (je 1 Screen, `deviceType: DESKTOP`), Prompt = NUR Layout/Struktur/Inhalt (Stitch-Golden-Rule: keine Hex/Fonts im Prompt), `designSystem` explizit setzen, „ALLE UI-TEXTE AUF DEUTSCH".
2. Screens + HTML nach `web/themes/custom/aeo_theme/ref/hub-startseiten/` sichern.
3. Vision-Selbstcheck → **Philipp-Abnahme der Screens (GATE 1)** → erst dann Build.
4. Reihenfolge: eine Generierung nach der anderen (kein Parallel-Betrieb, Provider-Stau).

---

## 3. Backend-Plan (Drupal)

### 3.1 Konfigurierbarkeit — neue Felder auf `aeo_hub`
Via `hook_update_N` (idempotent, Reihenfolge: FieldStorageConfig → FieldConfig → Display):
| Feld | Typ | Bedeutung |
|---|---|---|
| `field_featured_blogs` | entity_reference → `blog`, cardinality `-1` | Reihenfolge = Anzeige-Reihenfolge; leer = Fallback „3 neueste" |
| `field_featured_products` | entity_reference → `product`, cardinality `-1` | explizite Produktauswahl; leer = Fallback wie bisher |

(Falls gewünscht zusätzlich `field_start_layout` als Auswahl `blog-first`/`produkt-first` — Standard-Vorschlag ist bewusst **KEIN** Layout-Wähler: 2 feste Layouts pro Hub über Template-Auswahl, siehe 3.3. Weniger Overengineering.)

### 3.2 Preprocess (`aeo_theme.theme`)
- `aeo_theme_get_blog_items` / `get_product_items` um „explicit selection"-Modus erweitern: zuerst `field_featured_blogs`/`field_featured_products` der Hub-Entity nutzen (in gesetzter Reihenfolge), Fallback = aktuelles Verhalten.
- Bestehende Signaturen erweitern (KEIN neuer Service), Guards gegen gelöschte Referenzen.

### 3.3 Template-Auswahl pro Hub
- `hook_theme_suggestions_page__front_alter()` ergänzen: `page__front__{hub_id}` → `page--front--tackle.html.twig`, `page--front--boilies.html.twig`.
- Fallback auf `page--front.html.twig` = Haupt-Hub + unbekannte Hubs bleiben unverändert (**keine Regression**).
- Die neuen Templates enthalten NUR `{% include %}`/`{% embed %}` (SDC-Regel, `only`-Pflicht), kein eigenes HTML/CSS.

### 3.4 Verify Backend
`php -l` → `drush updb -y` → `drush cr` (+ Twig-Cache löschen) → CRUD-Test der Felder (`drush ev`) → E2E: in Hub-Edit Produkte/Blogs wählen → Startseite ändert sich sichtbar.

---

## 4. Frontend-Plan (SDC/Templates)

### 4.1 Neue/angepasste SDCs (Reihenfolge: Wiederverwendung zuerst)
- **Wiederverwenden:** navbar, footer, hero, blog-card, blog-section, product-section, product-area-card, button, card, topic-chips, animations
- **Neu (nur wenn nach Stitch-Prüfung nötig):**
  - `blog-lead` (Layout A: großer Editorial-Lead-Post, 2-spaltiger Text) — Abgrenzung zu `blog-card` prüfen, ggf. Variante von `blog-card`
  - `product-highlight` (Layout B: große Produkt-Card mit Preis) — Abgrenzung zu `product-area-card` prüfen
- SDC-Regeln (harte Skills): JSON-Schema-Props, `{{ attributes }}`, `only`-Isolation, CSS nur `[name].css` (auto-load), mobile-first (Breakpoints 560/851/1280), `drush cr` nach jeder `.component.yml`

### 4.2 Typo-Konsistenz (zentrale Anforderung)
- **Harte Regel: KEIN `font-size` ohne Token.** In den neuen SDC-CSS nur `var(--hub-*)`/`.aeo-*`-Klassen bzw. `clamp()`-Werte IDENTISCH zur input.css-Skala.
- Die Stitch-Screens werden bei der Umsetzung auf die bestehende Skala **abgeglichen** (Stitch-Werte ≠ Quelle für Größen — die input.css-Skala ist die Quelle der Wahrheit; Design-System stellt die Konsistenz her).
- Verify: `grep -rn 'font-size' components/blog-lead components/product-highlight` → nur Token-/clamp-Werte; gemessener `getComputedStyle`-Vergleich H1/H2/Body zwischen Haupt-Hub und beiden Hub-Startseiten = identisch.

### 4.3 Stilregeln (aus den Skills, verbindlich)
- KEIN Seiten-CSS (`css/*.css` verboten) — Layout-Baseline in `css/dist/style.css`, Komponenten-Styles in SDC-CSS
- KEINE Tailwind-Utilities in Twig — BEM + `var(--aeo-*)`
- Effekte (Hover, Fade-In `js-fade-in`) gehören mit ins SDC-CSS
- Bilder: Original-Assets lokal, verlustarm (WebP q92), keine Google/Stitch-URLs als SRC

---

## 5. Bau-Reihenfolge (Phasen mit Gates)

| Phase | Inhalt | Gate |
|---|---|---|
| **0** | 2 Stitch-Screens generieren + Vision-Selbstcheck | **GATE 1: Philipp-Abnahme der Designs** |
| **1** | Backend: Felder + Update-Hook + Preprocess + theme_suggestions | Verify 3.4 |
| **2** | Layout A `tackle` (SDCs + Template) | Vision vs. Stitch + Regression |
| **3** | Layout B `Boilies` (SDCs + Template) | Vision vs. Stitch + Regression |
| **4** | Typo-Audit (3 Seiten gemessen verglichen) + Korrekturen | Messprotokoll |
| **5** | Minerva-Re-Audit → ✅ VERIFIZIERT + Endabnahme | **GATE 2: Philipp-Abnahme final** |

- **1 Sektion = 1 Commit = 1 Verify** (Seiten-CSS-Verbot, drush cr nach yml-Änderungen)
- Build ausschließlich via OpenCode (Apollo): Frontend = `openrouter/~deepseek/deepseek-v4-flash-latest --variant max`, Backend = `openrouter/xiaomi/mimo-v2.6-pro`; Prompts nach `apollo-prompt-rules` (≤2,5 KB, ARBEITSBEREICH, Fakten injiziert, AUSFÜHREN-MODUS)
- Regression nach jedem Schritt: Haupt-Hub-Startseite, Blog, /thema/boilies, Produkte-Übersicht

## 6. Verify-Gates (messbar, vor jeder Abnahme)
1. `php -l` alle geänderten Dateien, `drush cr` + Twig-Cache geleert
2. `curl` 200 auf beiden Hub-Startseiten
3. `grep data-component-id` = alle eingebundenen SDCs vorhanden
4. Typo-Messung: H1/H2/Body `getComputedStyle` identisch zum Haupt-Hub
5. Konfig-E2E: Featured-Produkt/Blog umstellen → Seite zeigt Änderung
6. Vision-Vergleich Screenshots vs. Stitch-Screens (Desktop 1280 + Mobile 390)
7. Kein Debug-Müll (`file_put_contents`, `print_r`), keine Tailwind-Utilities in Twig, keine Seiten-CSS

## 7. Offene Entscheidungen für dich (vor Build-Start)
1. **Blog-Auswahl ebenfalls konfigurierbar?** (Vorschlag: JA, `field_featured_blogs` — sonst bleiben es immer die 3 neuesten)
2. **Layouts fest pro Hub** (Vorschlag) oder Layout-Wähler in der Hub-Konfiguration?
3. **Stitch-Prompts:** Ich schlage beide Prompts vor, du nickst ab, dann generiere ich (Alternative: ich generiere direkt, du prüfst die Screens — identisch zu unserem Stitch-Workflow)

---
*Erstellt aus: stitch-to-drupal-sdc-workflow, drupal-sdc-development, drupal-stitch-theming-pitfalls, aeo-hub-design-delegation, stitch-mcp-usage, drupal-entity-module-workflow, apollo-prompt-rules, agenturstandard-tech-stack + IST-Messungen (aeo_multihub/Hub.php, aeo_theme.theme, page--front.html.twig, input.css, SDC-Liste).*
