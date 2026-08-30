# SPRINT: Featured Products + Aktionen/Slider auf Hub-Frontpages

> **Stand:** 30.08.2026 | **Status:** EXPERTEN-AUDITIERT (2 Runden, 3 Experten)
> **Vorlage:** 3-Experten-Audit 30.08. (6 Fehler identifiziert, 0% implementiert)
> **Pipeline:** Endspiel-Gates G0-G5 (Skill `aeo-hub-endgame-pipeline`)

---

## IST-STAND (Beweise, korrigiert nach Experten-Audit)

| Was | Beweis |
|-----|--------|
| Hub.php hat KEIN featured/action-Feld | `grep BaseFieldDefinition Hub.php` → 30 Felder, 0 featured/action |
| `aeo_theme_get_product_items(4)` hardcoded | aeo_theme.theme:330 — `$limit = 4`, keine Hub-Filterung |
| Kein Action/Promotion Content Type | `ls config/sync/node.type.*` → 10 CTs, kein promotion |
| **page--front.html.twig EXISTIERT** | 69 Zeilen, 5 Sektionen (navbar, hero, product-section, feature-section, blog-section) |
| product-section SDC existiert | Akzeptiert `items[]` + `title` + `link_url` + `link_label` — Card-Grid-Wrapper |
| frontpage_products View existiert | `views.view.frontpage_products.yml` in config/sync |
| Höchste update_N = 8017 | `aeo_multihub.install` — Muster für BaseField-Persistenz dokumentiert |

---

## SPRINT-STRUKTUR (7 Bausteine, sequentiell)

### B0: Featured-Feld auf Product-CT + Hub-Filter
**Aufgabe:** `field_featured` (Boolean) auf Product-Node + `field_hub_reference`-Filterung in `aeo_theme_get_product_items()`

**Änderungen:**
- **FieldStorageConfig + FieldConfig via hook_update_N** (NICHT BaseField — Node-Bundles nutzen FieldStorageConfig, nicht BaseFieldDefinition. Beweis: update_8016 für field_category_chip):
  ```php
  // aeo_multihub_update_8018(&$sandbox)
  FieldStorageConfig::create([
    'field_name' => 'field_featured',
    'entity_type' => 'node',
    'type' => 'boolean',
  ])->save();
  FieldConfig::create([
    'field_name' => 'field_featured',
    'entity_type' => 'node',
    'bundle' => 'product',
    'label' => 'Hervorgehoben',
  ])->save();
  ```
- `aeo_theme.theme`: `aeo_theme_get_product_items()` erweitert:
  - Parameter: `$hub_id = 'default'`, `$limit = 4`, `$featured_only = FALSE`
  - Filter: `field_hub_reference = $hub_id` (existiert bereits)
  - Wenn `$featured_only`: `field_featured = 1`
  - Sortierung: `field_featured DESC, created DESC` (Featured zuerst)
  - **Cache:** `Cache::set('aeo_hub:featured:' . $hub_id, $items, Cache::PERMANENT, ['node_list:product', 'aeo_hub:' . $hub_id])` mit max-age=300
- `aeo_theme_preprocess_page__front()`: `$featured_products` + `$all_products` getrennt
- Entity-Form-Display: `field_featured` als Checkbox im Product-Edit-Form

**Gates:** G0→G1→G2→G3
**Verify:** `drush ev` → Featured-Produkte werden zuerst gelistet, Hub-Filter korrekt

### B1: Promotion Content Type (Entity)
**Aufgabe:** Neuer Content Type `promotion` mit Feldern für Aktionen

**Änderungen:**
- `config/install/node.type.promotion.yml` — Label "Aktion", Promotable
- Felder via hook_update_N in `aeo_multihub.install`:
  - `field_promo_image` (entity_reference, media/image)
  - `field_promo_text` (string_long) — Kurzbeschreibung
  - `field_promo_date_from` (datetime) — Startdatum
  - `field_promo_date_to` (datetime) — Enddatum
  - `field_promo_hub` (**entity_reference → aeo_hub**) — Hub-Zuordnung (Experte bestätigt: entity_reference ist korrekt, NICHT string)
  - `field_promo_cta_url` (link) — CTA-Link
  - `field_promo_cta_label` (string) — CTA-Text
  - `field_promo_active` (boolean, default TRUE) — Manuell aktivieren/deaktivieren
- `.links.menu.yml` + `.links.action.yml` für Admin-Zugang
- View-Display: `promotion` als Teaser

**Gates:** G0→G1→G2→G3
**Verify:** Admin → Content → Add Promotion → Felder sichtbar + speicherbar

### B2: Hub-Entity: Frontpage-Settings-Feld
**Aufgabe:** Hub-Entity bekommt Felder für Frontpage-Konfiguration

**Änderungen:**
- **Neue BaseFields via hook_update_N** — MUSS `setLastInstalledFieldStorageDefinition` + `clearCachedFieldDefinitions` nutzen (Beweis: update_8017 dokumentiert diese Lektion — ohne diesen Schritt schreibt Hub::save() NULL):
  ```php
  // aeo_multihub_update_8019(&$sandbox)
  $database = \Drupal::database();
  foreach (['field_featured_count', 'field_promotions_enabled', 'field_frontpage_hero_style'] as $field) {
    if (!$database->schema()->fieldExists('aeo_hub', $field)) {
      $database->schema()->addField('aeo_hub', $field, [...]);
    }
  }
  $definitions = \Drupal::service('entity_field.manager')->getFieldStorageDefinitions('aeo_hub');
  foreach (['field_featured_count', 'field_promotions_enabled', 'field_frontpage_hero_style'] as $field) {
    if (isset($definitions[$field])) {
      \Drupal::service('entity.last_installed_schema.repository')
        ->setLastInstalledFieldStorageDefinition($definitions[$field]);
    }
  }
  \Drupal::service('entity_field.manager')->clearCachedFieldDefinitions();
  \Drupal::entityTypeManager()->clearCachedDefinitions();
  ```
  - `field_featured_count` (integer, default 4) — Anzahl Featured Products auf Frontpage
  - `field_promotions_enabled` (boolean, default TRUE) — Aktionen-Sektion anzeigen
  - `field_frontpage_hero_style` (string, default 'standard') — Hero-Style-Variante
- `HubForm.php`: Vertical Tabs für "Frontpage-Einstellungen" (33+ Felder brauchen Tabs!)
- Preprocess: `aeo_theme_get_product_items()` liest `$hub->get('field_featured_count')->value`

**Gates:** G0→G1→G2→G3
**Verify:** Hub-Edit → Frontpage-Tab → Anzahl ändern → Frontpage zeigt neue Anzahl

### B3: Promotion-Logik + Auto-Ausblenden + Cache
**Aufgabe:** Service/Helper für Promotion-Abfrage mit Datum-Filter

**Änderungen:**
- `aeo_theme.theme`: Neue Funktion `aeo_theme_get_active_promotions(string $hub_id): array`
  - Query: `node.type = promotion`, `status = 1`, `field_promo_hub.target_id = $hub_id`
  - Filter: `(field_promo_date_from IS NULL OR date_from <= now) AND (field_promo_date_to IS NULL OR date_to >= now) AND field_promo_active = 1`
  - Sort: `created DESC`
  - Return: Array mit image_url, text, cta_url, cta_label
  - **Cache:** `Cache::set('aeo_hub:promotions:' . $hub_id, $results, Cache::PERMANENT, ['node_list:promotion', 'aeo_hub:' . $hub_id])` mit max-age=300
  - **Invalidation:** `hook_node_insert/update/presave` für Promotion-Nodes → Cache::invalidate
- `aeo_theme_preprocess_page__front()`: `$promotions = aeo_theme_get_active_promotions('default')`

**Gates:** G0→G1→G2→G3
**Verify:** Promotion mit abgelaufenem Datum → nicht sichtbar. Aktive → sichtbar.

### B4: Promotion-Slider SDC + Splide.js Integration
**Aufgabe:** NEUE SDC `promotion-slider` + Splide.js als Vendor-Library

**Änderungen:**
- **featured-products SDC WIRD NICHT GEBAUT** — bestehende `product-section` SDC wird wiederverwendet (identische Props: title, items[], link_url, link_label. Beweis: product-section.component.yml hat exakt dieselben Card-Props-Objekte)
- **SDC `promotion-slider`:**
  - `promotion-slider.component.yml` — Props: title, promotions[]
  - `promotion-slider.twig` — Splide.js Carousel
  - `promotion-slider.css` — BEM + `var(--aeo-*)` Tokens (27 Tokens definiert in :root)
  - `promotion-slider.js` — Splide Init via `data-splide` Attribut
- **Splide.js als Vendor-Library** (kein D11-Contrib-Modul — Splide-Modul ist D7-only):
  - `js/vendor/splide.min.js` (15KB gzipped, vanilla JS, kein jQuery)
  - `css/vendor/splide.min.css`
  - Library in `aeo_theme.libraries.yml`:
    ```yaml
    promotion-slider:
      version: 1.x
      css:
        component:
          components/promotion-slider/promotion-slider.css: {}
      js:
        js/vendor/splide.min.js: { minified: true }
        components/promotion-slider/promotion-slider.js: {}
      dependencies:
        - core/drupal
    ```
  - DSGVO: Self-hosted, keine CDN, keine Cookies
  - A11y: Tastaturnavigation, ARIA-Labels built-in

**Gates:** G0→G1→G2→G3→G4 (Design!)
**Verify:** Splide Carousel funktioniert, Mobile responsive, A11y-Check

### B5: Frontpage-Template ERWEITERN + Preprocess-Integration
**Aufgabe:** Bestehendes `page--front.html.twig` (69 Zeilen, 5 Sektionen) ERWEITERN — nicht neu bauen!

**Änderungen:**
- `templates/layout/page--front.html.twig` — fehlende Sektionen einfügen:
  - ✅ navbar (existiert)
  - ✅ hero (existiert)
  - ✅ product-section (existiert, Zeile 32) — jetzt mit featured-Filterung aus B0
  - ➕ **promotion-slider** (NEU aus B4) — nach product-section einfügen
  - ✅ feature-section (existiert)
  - ✅ blog-section (existiert)
  - ➕ **contact-info/contact-form** (NEU) — SDCs existieren bereits
  - ✅ footer (existiert)
- `aeo_theme_preprocess_page__front()`: Alle Variablen aufbereiten (featured_products, promotions, blog_items)
- Smoke-Routes: `/` in `scripts/smoke-routes.sh` aufnehmen

**Gates:** G0→G1→G2→G3→G4
**Verify:** Frontpage zeigt Featured Products + aktive Aktionen + Blog + Kontakt. Kein Hardcode.

### B6: Admin-UX + Konfigurierbarkeit
**Aufgabe:** Admin-Workflow für Featured-Markierung + Promotion-Management

**Änderungen:**
- **HubForm.php: Vertical Tabs einführen** — 33+ Felder in Gruppen: Identity, Branding, Hero, CTA, Social, Footer, Frontpage-Settings, Promotions
- **Granulare Permissions** — `aeo_multihub.permissions.yml`: `create promotion content`, `edit any promotion content`, `mark product as featured`
- **Frontpage-Preview für Editoren** — Dedizierter "Preview Frontpage"-Link im Admin
- **Promotion Admin-Menü** — `aeo_multihub.links.menu.yml` unter `system.admin_content`. `.links.action.yml` für Add-Promotion
- **Quick-Edit: Views Table + exposed Filter** — `field_featured` als Spalte + Bulk-Operations
- **Promotions-Caching** — In B3 bereits implementiert
- Product-Edit-Form: `field_featured` als Checkbox sichtbar
- Hub-Edit-Form: Frontpage-Tab mit Anzahl-Konfiguration

**Gates:** G0→G1→G2→G3
**Verify:** Editor markiert Produkt als Featured → Frontpage aktualisiert sich. Promotion erstellen → Slider zeigt sie an.

---

## TECHNISCHE ENTSCHEIDUNGEN (Experten-verifiziert)

| Frage | Entscheidung | Begründung | Experte |
|-------|-------------|------------|---------|
| field_featured: Boolean oder Taxonomy? | **Boolean** | Einfach, kein Overhead, Editor-Checkbox | Backend ✅ |
| field_featured: BaseField oder FieldStorageConfig? | **FieldStorageConfig** | Node-Bundles nutzen FieldStorageConfig, NICHT BaseFieldDefinition | Backend ✅ |
| Promotion: Eigener CT oder Textfelder? | **Eigener CT** | Wiederverwendbar, eigenes Datum, Hub-Zuordnung | Admin/UX ✅ |
| field_promo_hub: entity_reference oder string? | **entity_reference** | Referentielle Integrität, Autoloading, Form-Widgets | Backend ✅ |
| Slider-Library | **Splide.js** (15KB gzipped) | DSGVO-clean, A11y, vanilla JS, kleiner als Swiper (60KB) | Backend + Frontend ✅ |
| featured-products SDC | **NICHT bauen** — product-section wiederverwenden | Identische Props, Duplikat-Vermeidung | Frontend ✅ |
| page--front.html.twig | **Erweitern** (nicht neu bauen) | Existiert bereits mit 5/7 Sektionen | Frontend ✅ |
| Cache-Strategie | **Cache::set mit max-age=300** + Cache-Tags | Performance bei vielen Entities | Backend ✅ |
| Hub-BaseFields | **setLastInstalledFieldStorageDefinition Pflicht** | Ohne → NULL beim Save (update_8017 Beweis) | Backend ✅ |
| Admin-Workflow | **Views Table + exposed Filter** | Einfach, schnell, Hub-isoliert | Admin/UX ✅ |

---

## ABHÄNGIGKEITEN

```
B0 (Featured-Feld) ──→ B4 (Promotion-Slider) ──→ B5 (Frontpage erweitern)
B1 (Promotion-CT) ──→ B3 (Promo-Logik) ──→ B4 (Promotion-Slider)
B2 (Hub-Settings) ──→ B5 (Frontpage erweitern)
B3 (Promo-Logik) ──→ B5 (Frontpage erweitern)
B5 (Frontpage) ──→ B6 (Admin-UX)
```

**Kritischer Pfad:** B0 → B4 → B5 (Frontpage ohne Slider nutzlos)
**ABER:** Philipp-Regel = STRENG SEQUENTIELL. Also: B0 → B1 → B2 → B3 → B4 → B5 → B6

---

## RISIKEN (Experten-bewertet)

| Risiko | Impact | Mitigation | Experte |
|--------|--------|------------|---------|
| Splide.js DSGVO | LOW | Self-hosted, keine CDN, keine Cookies | Frontend ✅ |
| BaseField-Update-Hook komplex | **HIGH** | setLastInstalledFieldStorageDefinition MUSS (update_8017 Muster) | Backend ✅ |
| field_featured als BaseField → silent fail | **CRITICAL** | FieldStorageConfig statt BaseFieldDefinition | Backend ✅ |
| featured-products Duplikat | **HIGH** | product-section wiederverwenden | Frontend ✅ |
| Performance bei Promotions | MEDIUM | Cache::set mit max-age=300 + Cache-Tags | Backend ✅ |
| page--front existiert bereits | MEDIUM | Erweitern statt neu bauen | Frontend ✅ |

---

## EXPERTEN-LOOP — ERGEBNISSE (30.08.2026)

### Runde 1 (3 parallel)

| Experte | Status | Findings |
|---------|--------|----------|
| 🏗️ Backend | ⏱️ Timeout | — |
| 🎨 Frontend | ⏱️ Timeout | — |
| 👤 Admin/UX | ✅ Fertig | 8 Findings (F1-F8), B0-B5 approved, B6 blocked |

**Admin/UX-Fixes (F3-F8) in B6 eingearbeitet.**

### Runde 2 (2 parallel, schärferes Scoping)

| Experte | Status | Findings |
|---------|--------|----------|
| 🏗️ Backend | ✅ Fertig | 6 Findings (2 CRITICAL, 2 HIGH, 2 MEDIUM) |
| 🎨 Frontend | ✅ Fertig | 4 Findings (1 HIGH, 2 MEDIUM, 1 LOW) |

**Backend-Fixes:**
- B0: FieldStorageConfig statt BaseField (CRITICAL)
- B0: Cache-Strategie für EntityQuery (HIGH)
- B2: setLastInstalledFieldStorageDefinition Pflicht (CRITICAL)
- B4: Splide als custom library (HIGH)
- B1: entity_reference bestätigt (MEDIUM)
- B3: Cache-Strategie für Promotions (MEDIUM)

**Frontend-Fixes:**
- F1: featured-products = Duplikat → product-section wiederverwenden (HIGH)
- F2: Splide-Library registrieren (MEDIUM)
- F3: Token-Naming hub-* vs aeo-* (LOW)
- F4: page--front existiert → erweitern (MEDIUM)

---

*Nächster Schritt: Philipp-Review → dann Build via OpenCode*
