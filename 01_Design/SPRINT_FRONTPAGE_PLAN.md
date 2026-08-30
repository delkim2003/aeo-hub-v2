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

## SPRINT-STRUKTUR (9 Bausteine, sequentiell)

### B0a: Featured-Feld auf Product-CT (FieldStorageConfig)
**Aufgabe:** `field_featured` (Boolean) auf Product-Node via FieldStorageConfig + FieldConfig

**Änderungen:**
- **hook_update_N 8018** in `aeo_multihub.install`:
  - **Idempotenz-Guard:** `if (!$database->schema()->fieldExists('node__field_featured', 'field_featured_value')) { ... }`
  - FieldStorageConfig + FieldConfig erstellen (Muster aus update_8016/8017)
- Entity-Form-Display: `field_featured` als Checkbox im Product-Edit-Form

**Gates:** G0→G1→G2→G3
**Verify:** `drush updb` → Feld existiert. Product-Edit → Checkbox sichtbar.

### B0b: Featured-Filter + Cache in Preprocess
**Aufgabe:** `aeo_theme_get_product_items()` erweitern mit Hub-Filter + featured_only + Cache

**Änderungen:**
- `aeo_theme.theme`: `aeo_theme_get_product_items()` erweitert:
  - Parameter: `$hub_id = 'default'`, `$limit = 4`, `$featured_only = FALSE`
  - Filter: `field_hub_reference = $hub_id` (existiert bereits)
  - Wenn `$featured_only`: `field_featured = 1`
  - Sortierung: `field_featured DESC, created DESC` (Featured zuerst)
  - **Cache:** `Cache::set('aeo_hub:featured:' . $hub_id, $items, Cache::PERMANENT, ['node_list:product', 'aeo_hub:' . $hub_id])` mit max-age=300
- `aeo_theme_preprocess_page__front()`: `$featured_products` + `$all_products` getrennt

**Gates:** G0→G1→G2→G3
**Verify:** `drush ev` → Featured-Produkte werden zuerst gelistet, Hub-Filter korrekt

### B1a: Promotion Content Type erstellen
**Aufgabe:** Neuer Content Type `promotion` programmatisch via `NodeType::create()`

**Änderungen:**
- **hook_update_N 8019** in `aeo_multihub.install`:
  - **Idempotenz-Guard:** `if (NodeType::load('promotion') !== NULL) { return; }`
  - `NodeType::create(['type' => 'promotion', 'name' => 'Aktion'])->save()`
  - Erste 4 Felder: `field_promo_image`, `field_promo_text`, `field_promo_date_from`, `field_promo_date_to`
  - **`field_hub_reference`** (entity_reference, target_type=aeo_hub) — **PFLICHT für Multi-Hub-Isolation!**
- `.links.menu.yml` + `.links.action.yml` für Admin-Zugang (neue Dateien im Modul)
- **⚠️ SOFORT nach drush updb: `drush cex` + config/sync committen!** (sonst löscht drush cim den CT)

**Gates:** G0→G1→G2→G3
**Verify:** `drush updb` → CT existiert. `drush cex` → config/sync/node.type.promotion.yml vorhanden.

### B1b: Promotion-Felder + Displays
**Aufgabe:** Restliche Promotion-Felder + Form/View-Displays

**Änderungen:**
- **hook_update_N 8020** in `aeo_multihub.install`:
  - **Idempotenz-Guard:** `if (NodeType::load('promotion') === NULL) { return; }`
  - `field_promo_cta_url` (link) — CTA-Link
  - `field_promo_cta_label` (string) — CTA-Text
  - `field_promo_active` (boolean, default TRUE) — Manuell aktivieren/deaktivieren
  - Form-Display + View-Display konfigurieren
- **⚠️ SOFORT nach drush updb: `drush cex` + config/sync committen!**

**Gates:** G0→G1→G2→G3
**Verify:** Promotion-Edit → alle 9 Felder sichtbar + speicherbar. `drush cex` → keine Abweichungen.

### B2: Hub-Entity: Frontpage-Settings-Felder
**Aufgabe:** Hub-Entity bekommt Felder für Frontpage-Konfiguration

**Änderungen:**
- **hook_update_N 8021** in `aeo_multihub.install` — MUSS `setLastInstalledFieldStorageDefinition` + `clearCachedFieldDefinitions` nutzen (Beweis: update_8017):
  - `field_featured_count` (integer, default 4)
  - `field_promotions_enabled` (boolean, default TRUE)
  - `field_frontpage_hero_style` (string, default 'standard')
- `HubForm.php`: Vertical Tabs (~20-30 Zeilen Patch, 63 Zeilen aktuell)
- Preprocess: `aeo_theme_get_product_items()` liest `$hub->get('field_featured_count')->value`

**Gates:** G0→G1→G2→G3
**Verify:** Hub-Edit → Frontpage-Tab → Anzahl ändern → Frontpage zeigt neue Anzahl

### B3: Promotion-Logik + Auto-Ausblenden + Cache
**Aufgabe:** Service/Helper für Promotion-Abfrage mit Datum-Filter + Hub-Isolation

**Änderungen:**
- `aeo_theme.theme`: Neue Funktion `aeo_theme_get_active_promotions(string $hub_id): array`
  - Query: `node.type = promotion`, `status = 1`, **`field_hub_reference.target_id = $hub_id`** (Multi-Hub-Isolation!)
  - Filter: `(field_promo_date_from IS NULL OR date_from <= now) AND (field_promo_date_to IS NULL OR date_to >= now) AND field_promo_active = 1`
  - **Cache:** `Cache::set('aeo_hub:promotions:' . $hub_id, $results, Cache::PERMANENT, ['node_list:promotion', 'aeo_hub:' . $hub_id])` mit max-age=300
  - **Leere-Prüfung:** Wenn 0 Ergebnisse → `$variables['has_promotions'] = FALSE` (kein leerer Slider rendern)
- **Cache-Invalidation in `hook_node_insert` + `hook_node_update` + `hook_entity_delete`** (NICHT presave!):
  ```php
  function aeo_multihub_node_insert(EntityInterface $node): void {
    if ($node->bundle() !== 'promotion') return;
    Cache::invalidateTags(['node_list:promotion']);
  }
  function aeo_multihub_node_update(EntityInterface $node): void {
    if ($node->bundle() !== 'promotion') return;
    Cache::invalidateTags(['node_list:promotion']);
  }
  function aeo_multihub_entity_delete(EntityInterface $entity): void {
    if (!$entity instanceof \Drupal\node\NodeInterface || $entity->bundle() !== 'promotion') return;
    Cache::invalidateTags(['node_list:promotion']);
  }
  ```
- `aeo_theme_preprocess_page__front()`: `$promotions = aeo_theme_get_active_promotions('default')`

**Gates:** G0→G1→G2→G3
**Verify:** Promotion mit abgelaufenem Datum → nicht sichtbar. Aktive → sichtbar.

### B4: Promotion-Slider SDC + Splide.js Integration
**Aufgabe:** NEUE SDC `promotion-slider` + Splide.js als Vendor-Library

**Änderungen:**
- **featured-products SDC WIRD NICHT GEBAUT** — bestehende `product-section` SDC wird wiederverwendet
- **SDC `promotion-slider`:**
  - `promotion-slider.component.yml` — Props: title, promotions[]
  - `promotion-slider.twig` — Splide.js Carousel
  - `promotion-slider.css` — BEM + `var(--aeo-*)` Tokens (27 Tokens definiert)
  - `promotion-slider.js` — Splide Init via `data-splide` Attribut
- **Splide.js als Vendor-Library** (lokal, NICHT CDN!):
  - Download: `curl -o js/vendor/splide.min.js https://cdn.jsdelivr.net/npm/@splidejs/splide@4/dist/js/splide.min.js`
  - Download: `curl -o css/vendor/splide.min.css https://cdn.jsdelivr.net/npm/@splidejs/splide@4/dist/css/splide.min.css`
  - Self-hosted in `js/vendor/` + `css/vendor/` — git-committed
  - Library in `aeo_theme.libraries.yml` registriert
  - **|t-Filter:** Alle Strings im promotion-slider.twig mit |t übersetzbar machen

**Gates:** G0→G1→G2→G3→G4 (Design!)
**Verify:** Splide Carousel funktioniert, Mobile responsive, A11y-Check

### B5: Frontpage-Template ERWEITERN
**Aufgabe:** Bestehendes `page--front.html.twig` ERWEITERN — nicht neu bauen!

**KRITISCH:** Korrekter Pfad ist `templates/page/page--front.html.twig` (NICHT `templates/layout/`!)

**Änderungen:**
- `templates/page/page--front.html.twig` (69 Zeilen) — fehlende Sektionen einfügen:
  - ✅ navbar (existiert)
  - ✅ hero (existiert)
  - ✅ product-section (existiert) — jetzt mit featured-Filterung aus B0b
  - ➕ **promotion-slider** (NEU aus B4) — ~5 Zeilen Twig
  - ✅ feature-section (existiert)
  - ✅ blog-section (existiert)
  - ➕ **contact-info/contact-form** (NEU) — SDCs existieren bereits
  - ✅ footer (existiert)
- Smoke-Routes: `/` in `scripts/smoke-routes.sh` aufnehmen

**Gates:** G0→G1→G2→G3→G4
**Verify:** Frontpage zeigt Featured Products + aktive Aktionen + Blog + Kontakt.

### B6: Admin-UX + Konfigurierbarkeit
**Aufgabe:** Admin-Workflow für Featured-Markierung + Promotion-Management

**Änderungen:**
- **HubForm.php: Vertical Tabs** — 33+ Felder in Gruppen
- **Granulare Permissions** — `aeo_multihub.permissions.yml`: `create promotion content`, `edit any promotion content`, `mark product as featured`
- **Promotion Admin-Menü** — `aeo_multihub.links.menu.yml` + `.links.action.yml`
- **Views Table** — `views.view.promotions.yml` in config/install mit Hub-Filter
- **Quick-Edit** — `field_featured` als Spalte + Bulk-Operations
- **Promotions-Caching** — in B3 bereits implementiert

**Gates:** G0→G1→G2→G3
**Verify:** Editor markiert Produkt als Featured → Frontpage aktualisiert sich.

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
