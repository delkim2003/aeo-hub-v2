# AEO Hub v2 — Frontpage-Konfiguration Plan v2

> **Stand:** 30.08.2026 | **Version:** 2.0 (nach Experten-Audit Runde 1)
> **Änderungen zu v1:** B0 hinzugefügt, B3 geändert, show_* konsistent, Sektions-Titel

---

## BAUSTEINE (priorisiert)

### B0: Hero-Bild/Text konfigurierbar (NEU — KRITISCH)

**Was:** Philipp kann Hero-Bild, Titel, Subtitle im Hub-Edit ändern

**Felder auf Hub-Entity:**
- `hero_title` (string) — existiert bereits ✅
- `hero_subtitle` (string) — existiert bereits ✅
- `hero_image` (entity_reference → media) — existiert aber Widget kaputt ❌

**Fix:** media_library_widget reparieren oder Fallback auf file_upload

---

### B1: Footer-Kontakt aus Hub-Entity (FERTIG)

**Status:** ✅ Implementiert
- `footer_company_name` = Email
- `footer_tagline` = Telefon
- Footer-SDC hat 4 Spalten (Navigation, Rechtliches, Get in Touch, Newsletter)
- Preprocess gibt `footer_email` + `footer_phone` weiter

---

### B2: Frontpage-Sektionen konfigurierbar

**Was:** Philipp kann Sektionen ein-/ausblenden UND Titel ändern

**Felder auf Hub-Entity (Boolean + String):**
- `show_products` (boolean, default: TRUE) + `products_title` (string, default: "Unsere Produkte")
- `show_promotions` (boolean, default: TRUE) + `promotions_title` (string, default: "Aktionen")
- `show_features` (boolean, default: TRUE) + `features_title` (string, default: "Warum Watercraft?")
- `show_blog` (boolean, default: TRUE) + `blog_title` (string, default: "Neueste Beiträge")
- `show_instagram` (boolean, default: TRUE)

**Template-Änderungen:**
- `{% if show_products %}` um Product-Section
- `{% if show_promotions %}` um Promotion-Slider (NICHT `has_promotions`)
- `{% if show_features %}` um Feature-Section
- `{% if show_blog %}` um Blog-Section
- `{% if show_instagram %}` um Instagram-Block
- Titel aus Variablen: `{{ products_title|default('Unsere Produkte') }}`

**Preprocess-Änderungen:**
- `$variables['show_promotions']` = Hub-Feld (ersetzt `has_promotions`)
- `$variables['show_features']` = Hub-Feld
- `$variables['show_blog']` = Hub-Feld
- `$variables['show_instagram']` = Hub-Feld
- Titel-Variablen aus Hub-Feldern

---

### B3: Menü pro Hub konfigurierbar (GEÄNDERT)

**v1:** JSON-Textarea ❌ (Experten: nicht zumutbar)
**v2:** Drupal-natives Menu-System mit Entity-Reference

**Felder auf Hub-Entity:**
- `menu_entity_id` (string) — ID eines Drupal-Menüs (z.B. "main", "main-boilies")

**Workflow:**
1. Philipp erstellt Menü unter `/admin/structure/menu/add`
2. Fügt Links hinzu (Label + URL, per Drag & Drop sortierbar)
3. Wählt im Hub-Edit das Menü aus (Dropdown)

**Preprocess:**
- Menü-Entity laden → Links als Array parsen
- `$variables['menu_items']` = geparste Links
- Fallback: Standard-Menü wenn leer

---

## OFFENE FRAGEN (für Runde 2)

1. Soll `hero_image` Widget repariert werden oder reicht file_upload?
2. Braucht es eine Vorschau-Funktion?
3. Soll die Reihenfolge der Sektionen änderbar sein (V2)?
4. Lazy Loading für Sektionen (nur DB-Queries wenn Sektion aktiv)?

---

## TECHNISCHE DETAILS

### hook_update_N Reihenfolge
- 8022: `footer_email` + `footer_phone` (B1)
- 8023: `show_*` + `*_title` Felder (B2)
- 8024: `menu_entity_id` Feld (B3)

### Cache-Invalidierung
- Hub-Feld-Änderung → `aeo_hub:{hub_id}` Cache-Tag invalidieren
- Preprocess cached Hub-Daten → Cache-Tag `aeo_hub:front:{hub_id}`

---

*Version 2.0 — Experten-Audit Runde 1 eingearbeitet*
