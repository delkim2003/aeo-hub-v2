# PHASE-2-PLAN v2 — Hub-Entity Produkt-Kategorie + Auto-Mapping (Watercraft)

> Stand: 07.08.2026 | Status: v2 NACH 3-Experten-Review (alle 8 Funde eingearbeitet) — Re-Review ausstehend

## 🎯 ZIEL

Produkte automatisch den 3 Sub-Hubs zuordnen (Boilies & Köder / Tackle / Bekleidung), die
Chip-Filter innerhalb der Sub-Hubs versorgen und `/produkte` nach Stitch-Design bauen.

## 🏗️ ARCHITEKTUR (3 Ebenen)

```
EBENE 1: KATEGORIE (am Produkt)   ← field_category_chip (NEU, abgeleitet vom Mapping)
EBENE 2: SUB-HUB (Hub-Entity)     ← field_hub_reference (existiert)
EBENE 3: ROOT /produkte           ← Bereichs-Übersicht (Stitch produktbereiche)
```

## ✅ REVIEW-FIXES (eingearbeitet, 07.08.)

| # | Fix | Umsetzung |
|---|-----|-----------|
| 1 | Word-Boundary-Matching | `preg_match('/\b' . preg_quote($key, '/') . '\b/i', $tag)` — kein nackter Substring |
| 2 | Chip-Filter realisierbar | NEUES Feld `field_category_chip` (string) am Produkt — speichert gematchten Mapping-Key |
| 3 | product_type primär | Mapping-Reihenfolge: 1) `product_type` exakter Match (CI) → 2) Tags mit Boundary-Regex (Fallback) |
| 4 | Deterministische Priorität | Hubs nach `hub_id` alphabetisch sortieren; erster Match gewinnt. Doku im Plan + Formular-Hilfe |
| 5 | Kein Überschreiben ohne --force | Batch mappt NUR Produkte mit LEEREM field_hub_reference. `--force` überschreibt bewusst |
| 6 | Interface | `ProductHubMapperInterface` + Constructor Injection (Projekt-Pattern: ShopImportService → HubResolverInterface) |
| 7 | JSON-Validierung | `json_validate()` im Mapper (try/catch → Log-Error, Hub überspringen) + Formular-Hilfe + Validator im HubForm |
| 8 | Batch-Processing | Chunked-Load (50er-Pakete, entityTypeManager->loadMultiple mit range/pager), kein loadAll |

## 🔧 BAUSTEIN 1: Hub-Entity erweitern (category_mapping)

Neues Base-Field `category_mapping` (string_long, JSON) an `aeo_hub`:

```json
{
  "product_types": ["Boilie", "Boilies", "Pop-Up", "Pellets", "Liquid", "Flavour", "Groundbait", "Partikel", "Powder Dip", "Bait Paste"],
  "tags": ["boilie", "boilies", "pop-up", "pellets", "liquid", "flavour", "groundbait", "partikel", "powder-dip", "bait-paste"]
}
```

- `product_types`: exakter CI-Match gegen `field_shopify_product_type` (PRIMÄR)
- `tags`: Boundary-Regex gegen `field_shopify_tags` (FALLBACK, kommagetrennt)
- JSON-Validierung: HubForm-Validator (meldet „Ungültiges JSON") + Mapper-Guard

## 🔧 BAUSTEIN 2: ProductHubMapper (aeo_multihub)

- `ProductHubMapperInterface` + `ProductHubMapper` (Constructor Injection: EntityTypeManager, Logger, State)
- `mapProduct(Node $product, bool $force = FALSE): ?int`:
  1. Hubs laden (nur Hubs mit non-empty category_mapping), nach hub_id sortiert
  2. Für jeden Hub: product_type exakt (CI) → Treffer? Chip = product_type, Hub = dieser
  3. Kein product_type-Treffer → Tags parsen, Boundary-Regex gegen tag-Liste → Treffer? Chip = gematchter Key
  4. Erster Treffer gewinnt (deterministisch)
  5. Kein Treffer → Log-Notice, Produkt unverändert
- Schreibt `field_hub_reference` + `field_category_chip`
- **Guard:** ohne `--force` wird ein bereits zugeordnetes Produkt NICHT überschrieben
- Idempotent: korrekt zugeordnete Produkte bleiben unverändert

## 🔧 BAUSTEIN 3: Drush-Command (aeo:map-products)

```
drush aeo:map-products              → nur Produkte mit leerem field_hub_reference (chunked 50)
drush aeo:map-products --force      → überschreibt ALLE (bewusst, mit Warnung)
drush aeo:map-products --dry-run    → zeigt, was passieren würde, ändert nichts
```

- Chunked-Load (50er), Output: `n mapped / n skipped / n no-match`
- `--dry-run` für gefahrlose Vorschau (Test ohne Webhooks)

## 🔧 BAUSTEIN 4: Integration in Import

`ShopifyImportService::importProduct()`:
- Webhook liefert expliziten Hub → manuelle Zuordnung gewinnt (unchanged)
- Kein Hub im Webhook → Mapper bestimmt Hub + Chip nach dem Speichern

## 🔧 BAUSTEIN 5: /produkte Build (Stitch produktbereiche)

Nach Mapping: `/produkte` zeigt 3 Bereichs-Karten aus `code.html` (SDC, editorial).
Chip-Filter innerhalb Sub-Hub: Views-Filter auf `field_category_chip` (aus Baustein 2 befüllt).

## 📦 DATEIEN (Schätzung)

| Datei | Zweck |
|-------|-------|
| `src/Entity/Hub.php` | + `category_mapping` Base-Field |
| `src/Form/HubForm.php` | + Textarea + JSON-Validator + Hilfe |
| `src/Service/ProductHubMapper.php` + `...Interface.php` | neuer Service |
| `aeo_multihub.services.yml` | Service-Registrierung |
| `src/Commands/MapProductsCommands.php` | Drush-Command (chunked, --force, --dry-run) |
| `config/install/field.storage.node.field_category_chip.yml` + bundle | neues Produkt-Feld |
| `ShopifyImportService.php` | + Mapper-Aufruf |
| config/sync | Feld-Config-Export (drush cex nach cim!) |

## 🚫 NICHT IM SCOPE

- Keine Taxonomie-Anlage (Kategorien kommen aus Shopify-Daten)
- Kein Shopify-Kollektionen-Import
- Kein Produkt-Kategorie-UI (Admin pflegt Tags/product_type in Shopify)

## ✅ AKZEPTANZKRITERIEN (durch Endspiel-Pipeline, G0-G5)

- G0-G3 grün nach jedem Commit, MASTER_TODO-Update Pflicht pro Baustein
- `drush aeo:map-products --dry-run` zeigt korrekte Vorschau ohne Änderung
- Batch mapped nur leere Hubs (ohne --force) — manuelle Zuordnung bleibt
- False-Positive-Test: Produkt „Broderick Rod" → NICHT Boilies (Boundary-Regex)
- product_type „Boilie" → Boilies-Hub + Chip „Boilie"
- HubForm speichert/lädt category_mapping, weist kaputtes JSON zurück
- Webhook-Import setzt Hub+Chip automatisch
- /produkte zeigt 3 Bereichs-Karten nach Stitch

## 🧪 TEST-MATRIX (ohne echte Webhooks)

| Test | Erwartung |
|------|-----------|
| `--dry-run` mit Test-Produkt (Tags: „Boilies 12mm") | → Boilies-Hub, Chip „boilies" |
| Produkt „Broderick Rod" (Tag: rod) | → KEIN Boilies-Match, ggf. Tackle via product_type |
| Produkt mit product_type „Boilie" + Tag „rod" | → Boilies (product_type gewinnt) |
| Manuell zugeordnetes Produkt + Batch ohne --force | → unverändert |
| Kaputtes JSON im Hub category_mapping | → Mapper überspringt Hub, Log-Error |
