# PHASE-2-PLAN v3 — Hub-Entity Produkt-Kategorie + Auto-Mapping (Watercraft)

> Stand: 07.08.2026 | Status: v3 NACH Re-Review Runde 2 (9 Funde eingearbeitet) — Re-Review Runde 3 ausstehend

## 🎯 ZIEL

Produkte automatisch den 3 Sub-Hubs zuordnen (Boilies & Köder / Tackle / Bekleidung), die
Chip-Filter innerhalb der Sub-Hubs versorgen und `/produkte` nach Stitch-Design bauen.

## 🏗️ ARCHITEKTUR (3 Ebenen)

```
EBENE 1: KATEGORIE (am Produkt)   ← field_category_chip (NEU, abgeleitet vom Mapping)
EBENE 2: SUB-HUB (Hub-Entity)     ← field_hub_reference (existiert)
EBENE 3: ROOT /produkte           ← Bereichs-Übersicht (Stitch produktbereiche)
```

## ✅ REVIEW-FIXES RUNDE 1 (eingearbeitet in v2)

| # | Fix | Umsetzung |
|---|-----|-----------|
| 1 | Word-Boundary-Matching | `preg_match('/\b' . preg_quote($key, '/') . '\b/i', $tag)` — kein nackter Substring |
| 2 | Chip-Filter realisierbar | NEUES Feld `field_category_chip` (string) am Produkt |
| 3 | product_type primär | 1) product_type exakt (CI) → 2) Tags mit Boundary-Regex (Fallback) |
| 4 | Deterministische Priorität | Hubs nach `hub_id` alphabetisch; erster Match gewinnt |
| 5 | Kein Überschreiben ohne --force | Batch mappt NUR leere field_hub_reference; `--force` überschreibt bewusst |
| 6 | Interface | `ProductHubMapperInterface` + Constructor Injection |
| 7 | JSON-Validierung | `json_validate()` im Mapper + HubForm-Validator |
| 8 | Batch-Processing | Chunked-Load (50er) statt loadAll |

## ✅ REVIEW-FIXES RUNDE 2 (eingearbeitet in v3)

| # | Fix | Umsetzung |
|---|-----|-----------|
| 9 | **BLOCKER: services.yml defekt** | `aeo_multihub.services.yml` endet bei `social_links:` OHNE `arguments:` — VERIFIZIERT (Z. 18-19). Vor Build fixen: `arguments: []` ergänzen |
| 10 | **drush.services.yml fehlt** | NEUE Datei `aeo_multihub/drush.services.yml` (Pattern: `aeo_hub/drush.services.yml` mit `drush.command`-Tag) — sonst findet Drush den Command nicht |
| 11 | Beispiel-Mappings ALLE 3 Hubs | Tackle + Bekleidung ergänzen (nicht nur Boilies) |
| 12 | Unmappbare Produkte dokumentiert | → Default-Hub, ohne Chip-Filter (Verbleib dokumentiert, kein „Verschwinden") |
| 13 | PHPUnit-Test | `ProductHubMapperTest` (aeo_multihub/tests/src/Unit/) + phpunit.xml-Testsuite erweitern — Projekt-Pattern existiert (JsonLdGeneratorTest, ScoreCalculatorTest) |
| 14 | Test-Matrix erweitert | + --force, leere Tags, nur product_type, Hub ohne category_mapping, 2 Hubs gleicher Key, Cross-Hub-Kollision, Case-Insensitivity, leeres Produkt |
| 15 | Smoke-Routen | Sub-Hub-Routen (boilies/tackle/bekleidung) in smoke-routes.sh NACH Build ergänzen |
| 16 | MASTER_TODO vorab | Phase-2-Sprint-Sektion im MASTER_TODO anlegen, bevor Baustein 1 startet |

## 🔧 BAUSTEIN 0 (NEU, VOR ALLEM): Bestands-Fixes aeo_multihub

- `aeo_multihub.services.yml`: `social_links` `arguments: []` ergänzen (BLOCKER, sonst Symfony DI-Fehler)
- `aeo_multihub/drush.services.yml` anlegen (drush.command-Tag)
- Verifizieren: `drush cr` + `drush list | grep aeo` + Gate G0-G3

## 🔧 BAUSTEIN 1: Hub-Entity erweitern (category_mapping)

Neues Base-Field `category_mapping` (string_long, JSON) an `aeo_hub`.

**Beispiel-Mappings (alle 3 Hubs — Review-Fix 11):**

```json
// BOILIES & KÖDER (hub_id: boilies)
{
  "product_types": ["Boilie", "Boilies", "Pop-Up", "Wafter", "Pellets", "Liquid", "Flavour", "Groundbait", "Partikel", "Powder Dip", "Bait Paste"],
  "tags": ["boilie", "boilies", "pop-up", "wafter", "pellets", "liquid", "flavour", "groundbait", "partikel", "powder-dip", "bait-paste"]
}

// TACKLE (hub_id: tackle)
{
  "product_types": ["Rod", "Reel", "Line", "Rig", "Hook", "Lead", "Accessory"],
  "tags": ["rod", "reel", "line", "rig", "hook", "lead", "tackle", "accessory"]
}

// BEKLEIDUNG (hub_id: bekleidung)
{
  "product_types": ["Jacket", "Hoodie", "Shirt", "Boots", "Waders", "Apparel"],
  "tags": ["jacket", "hoodie", "shirt", "boots", "waders", "apparel", "bekleidung"]
}
```

**Regeln:**
- `product_types`: exakter CI-Match gegen `field_shopify_product_type` (PRIMÄR)
- `tags`: Boundary-Regex gegen `field_shopify_tags` (FALLBACK)
- JSON-Validierung: HubForm-Validator + Mapper-Guard (`json_validate()`)

## 🔧 BAUSTEIN 2: ProductHubMapper (aeo_multihub)

- `ProductHubMapperInterface` + `ProductHubMapper` (Constructor Injection: EntityTypeManager, Logger, State)
- `mapProduct(Node $product, bool $force = FALSE): ?int`:
  1. Hubs laden (nur mit non-empty category_mapping), nach hub_id sortiert
  2. product_type exakt (CI) → Treffer? Chip = product_type, Hub = dieser
  3. Kein product_type → Tags parsen, Boundary-Regex → Treffer? Chip = gematchter Key
  4. Erster Treffer gewinnt (deterministisch)
  5. Kein Treffer → Log-Notice, Produkt unverändert
- Schreibt `field_hub_reference` + `field_category_chip`
- **Guard:** ohne `--force` wird bereits zugeordnetes Produkt NICHT überschrieben
- **Unmappbare Produkte (Review-Fix 12):** bleiben OHNE Hub (Default-Hub-Ansicht), ohne Chip — dokumentiert, kein Löschen

## 🔧 BAUSTEIN 3: Drush-Command (aeo:map-products)

```
drush aeo:map-products              → nur leere field_hub_reference (chunked 50)
drush aeo:map-products --force      → überschreibt ALLE (Warnung)
drush aeo:map-products --dry-run    → Vorschau ohne Änderung
```

- Registrierung via `aeo_multihub/drush.services.yml` (Review-Fix 10)
- Chunked-Load (50er), Output: `n mapped / n skipped / n no-match`

## 🔧 BAUSTEIN 4: Integration in Import

`ShopifyImportService::importProduct()`:
- Webhook mit explizitem Hub → manuelle Zuordnung gewinnt
- Kein Hub im Webhook → Mapper bestimmt Hub + Chip nach dem Speichern

## 🔧 BAUSTEIN 5: /produkte Build (Stitch produktbereiche)

- `/produkte` zeigt 3 Bereichs-Karten aus `code.html` (SDC, editorial, Image links)
- Chip-Filter innerhalb Sub-Hub: Views-Filter auf `field_category_chip`
- **Sub-Hub-Routen in smoke-routes.sh ergänzen (Review-Fix 15)**
- Gate G4: Playwright-Screenshots gegen Stitch-Referenz

## 📦 DATEIEN (vollständig, Review-Fix 10 berücksichtigt)

| Datei | Zweck |
|-------|-------|
| `aeo_multihub.services.yml` | **FIXEN**: social_links `arguments: []` (BLOCKER) + product_hub_mapper registrieren |
| `aeo_multihub/drush.services.yml` | **NEU**: drush.command-Tag für MapProductsCommands |
| `src/Entity/Hub.php` | + `category_mapping` Base-Field |
| `src/Form/HubForm.php` | + Textarea + JSON-Validator + Hilfe |
| `src/Service/ProductHubMapper.php` + `...Interface.php` | neuer Service |
| `src/Commands/MapProductsCommands.php` | Drush-Command (chunked, --force, --dry-run) |
| `config/install/field.storage.node.field_category_chip.yml` + `field.field.node.product.field_category_chip.yml` | neues Produkt-Feld |
| `tests/src/Unit/ProductHubMapperTest.php` | **NEU** PHPUnit (Review-Fix 13) |
| `phpunit.xml` | aeo_multihub-Testsuite ergänzen |
| `ShopifyImportService.php` | + Mapper-Aufruf |
| `scripts/smoke-routes.sh` | + Sub-Hub-Routen (Review-Fix 15) |
| config/sync | Feld-Config-Export (drush cex nach cim!) |

## 🚫 NICHT IM SCOPE

- Keine Taxonomie-Anlage (Kategorien aus Shopify-Daten)
- Kein Shopify-Kollektionen-Import
- Kein Produkt-Kategorie-UI (Admin pflegt in Shopify)

## ✅ AKZEPTANZKRITERIEN (Endspiel-Pipeline G0-G5)

- G0-G3 grün nach jedem Commit; MASTER_TODO-Phase-2-Sektion VOR Baustein 1 (Review-Fix 16)
- Baustein 0: `drush cr` + `drush list | grep aeo` OK (services.yml repariert)
- `--dry-run` zeigt korrekte Vorschau ohne Änderung
- Batch mapped nur leere Hubs (ohne --force)
- False-Positive: „Broderick Rod" → NICHT Boilies; product_type „Boilie" → Boilies + Chip
- HubForm weist kaputtes JSON zurück
- Webhook-Import setzt Hub+Chip
- PHPUnit `ProductHubMapperTest` grün (scripts/run_tests.sh)
- /produkte zeigt 3 Bereichs-Karten nach Stitch (G4)

## 🧪 TEST-MATRIX (erweitert — Review-Fix 14)

| # | Test | Erwartung |
|---|------|-----------|
| 1 | `--dry-run`, Produkt Tags „Boilies 12mm" | Boilies-Hub, Chip „boilies" |
| 2 | Produkt „Broderick Rod" (Tag: rod) | KEIN Boilies-False-Positive (Boundary), ggf. Tackle via product_type |
| 3 | product_type „Boilie" + Tag „rod" | Boilies (product_type gewinnt) |
| 4 | Manuell zugeordnet + Batch ohne --force | unverändert |
| 5 | Kaputtes JSON im Hub | Mapper überspringt Hub, Log-Error |
| 6 | **--force** | überschreibt bestehendes Mapping korrekt |
| 7 | **Leere Tags + leeres product_type** | kein Crash, Produkt unverändert, no-match |
| 8 | **Nur product_type, keine Tags** | mapped via product_type, Fallback nicht getriggert |
| 9 | **Hub ohne category_mapping** | wird übersprungen (nicht „leeres JSON") |
| 10 | **2 Hubs gleicher product_type-Key** | alphabetische Sortierung entscheidet deterministisch |
| 11 | **Cross-Hub-Kollision** (Tag „bag" → Tackle vs Bekleidung) | erster Match nach hub_id-Sortierung |
| 12 | **Case-Insensitivity** („BOILIE" vs „boilie") | identisches Ergebnis |
| 13 | **Leeres Produkt (kein Feldwert)** | no-match, Log-Notice |
