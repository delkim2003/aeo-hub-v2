# PHASE-2-PLAN v4 — Hub-Entity Produkt-Kategorie + Auto-Mapping (Watercraft)

> Stand: 07.08.2026 | Status: v4 NACH Re-Review Runde 3 (8 Funde eingearbeitet) — Re-Review Runde 4 ausstehend

## 🎯 ZIEL

Produkte automatisch den 3 Sub-Hubs zuordnen (Boilies & Köder / Tackle / Bekleidung), die
Chip-Filter innerhalb der Sub-Hubs versorgen und `/produkte` nach Stitch-Design bauen.

## 🏗️ ARCHITEKTUR (3 Ebenen)

```
EBENE 1: KATEGORIE (am Produkt)   ← field_category_chip (NEU, abgeleitet vom Mapping)
EBENE 2: SUB-HUB (Hub-Entity)     ← field_hub_reference (existiert)
EBENE 3: ROOT /produkte           ← Bereichs-Übersicht (Stitch produktbereiche)
```

## ✅ REVIEW-FIXES RUNDE 1-3 (alle eingearbeitet)

### Runde 1 (→ v2): Boundary-Matching · Chip-Feld · product_type primär · deterministische Priorität · --force-Guard · Interface · JSON-Validierung · Batch-Processing

### Runde 2 (→ v3): services.yml-Befund · drush.services.yml · Beispiel-Mappings 3 Hubs · unmappbare Produkte dokumentiert · PHPUnit-Test · Test-Matrix 13 Fälle · Smoke-Routen · MASTER_TODO vorab

### Runde 3 (→ v4):

| # | Fix | Umsetzung |
|---|-----|-----------|
| 1 | **services.yml neu bewertet** | `social_links` ohne `arguments:` ist KEIN Blocker (kein Constructor → Symfony defaultet `[]`) — aber **kosmetisch fixen** + `product_hub_mapper` braucht `arguments` zwingend (Constructor Injection) |
| 2 | **XSS-Hinweis** | `field_category_chip` NUR Standard-Drupal-Rendering (`{{ content.field_category_chip }}`), explizit KEIN `\|raw` — Autoescape bleibt aktiv |
| 3 | **Unmapped-Reporting** | `drush aeo:map-products --list-unmapped` — zeigt Titel+ID aller Produkte ohne field_hub_reference |
| 4 | **frontpage_products geklärt** | View bleibt AKTIV als Sub-Hub-Produktliste (filtert auf field_hub_reference); `/produkte`-Route wird durch Stitch-Bereichsübersicht ersetzt (neue View/Route), alte View wird NICHT gelöscht, nur deren Pfad wird umgehängt |
| 5 | **Admin-Handbuch** | Phase-2-Abschnitt (Mapping pflegen, --list-unmapped, Batch) als Pflicht-Datei `AEO_HUB_ADMIN_HANDBUCH.md`-Update |
| 6 | **Rollback pro Baustein** | siehe unten — jeder Baustein hat expliziten Rückweg inkl. DB-Schema-Cleanup |
| 7 | **Migration-Timing** | expliziter Schritt zwischen Baustein 4→5 (dry-run → prüfen → map → cr → Gate) — mind. 1 Produkt pro Hub, sonst STOPP |
| 8 | **Empty-Data-Guard** | Baustein 5 darf erst starten, wenn `aeo:map-products` >0 gemappte Produkte pro Hub meldet |

## 🔧 BAUSTEIN 0 (BESTANDS-FIXES, separater Commit)

**Commit 0a — services.yml kosmetisch + vorbereiten:**
- `aeo_multihub.services.yml`: `social_links` `arguments: []` ergänzen (kosmetisch, kein Blocker — aber sauber)
- `aeo_multihub/drush.services.yml` anlegen (drush.command-Tag, Pattern `aeo_hub/drush.services.yml`)
- Verifizieren: `drush cr` + `drush list | grep aeo` + Gate G0-G3
- **Rollback:** `git revert` + `drush cr`

## 🔧 BAUSTEIN 1: Hub-Entity erweitern (category_mapping)

Neues Base-Field `category_mapping` (string_long, JSON) an `aeo_hub` + HubForm-Textarea + JSON-Validator.

**Beispiel-Mappings (alle 3 Hubs):**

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

- `product_types`: exakter CI-Match (PRIMÄR) · `tags`: Boundary-Regex (FALLBACK)
- JSON-Validierung: HubForm-Validator (verständliche Fehlermeldung) + Mapper-Guard (`json_validate()`)
- Formular-Hilfe: Syntax-Beispiel als `#description`
- **Rollback:** `git revert` + **DB-Schema-Cleanup** (`drush entity-updates --entity-type=aeo_hub` nach Revert, Spalte entfernen)

## 🔧 BAUSTEIN 2: ProductHubMapper (aeo_multihub)

- `ProductHubMapperInterface` + `ProductHubMapper` (Constructor Injection: EntityTypeManager, Logger, State)
- `mapProduct(Node $product, bool $force = FALSE): ?int` — wie v3 (product_type CI → Tags Boundary → erster Treffer nach hub_id-Sortierung)
- Schreibt `field_hub_reference` + `field_category_chip`
- Guard: ohne `--force` kein Überschreiben; unmappbare bleiben hub-los (Default-Ansicht, dokumentiert)
- **XSS:** Chip-Werte nur via Standard-Rendering, kein `|raw`
- **Rollback:** `git revert` + `drush cr`

## 🔧 BAUSTEIN 3: Drush-Command (aeo:map-products)

```
drush aeo:map-products                   → nur leere field_hub_reference (chunked 50)
drush aeo:map-products --force           → überschreibt ALLE (Warnung)
drush aeo:map-products --dry-run         → Vorschau ohne Änderung
drush aeo:map-products --list-unmapped   → Titel+ID aller hub-losen Produkte (Review-Fix 3)
```

- Registrierung via `aeo_multihub/drush.services.yml`
- Chunked-Load (50er), Output: `n mapped / n skipped / n no-match`
- **Rollback:** `git revert` + `drush cr`

## 🔧 BAUSTEIN 4: Integration in Import

`ShopifyImportService::importProduct()`:
- Webhook mit explizitem Hub → manuelle Zuordnung gewinnt
- Kein Hub im Webhook → Mapper nach dem Speichern
- **Rollback:** `git revert` + `drush cr`

## 🔧 BAUSTEIN 4.5 (NEU): MIGRATION Bestands-Produkte (Review-Fix 7)

```
drush aeo:map-products --dry-run          → Vorschau prüfen (keine False Positives!)
drush aeo:map-products                    → echte Zuordnung
drush cr                                  → Caches leeren
bash scripts/qa-gate.sh                   → G0-G3 grün
drush aeo:map-products --list-unmapped    → Rest-Kontrolle
```

**Abnahme-Kriterium:** Mindestens 1 gemapptes Produkt pro Hub. Sonst STOPP — Mapping-Regeln prüfen, nicht weiterbauen.

## 🔧 BAUSTEIN 5: /produkte Build (Stitch produktbereiche)

- **Empty-Data-Guard (Review-Fix 8):** erst starten, wenn Baustein 4.5 >0 Produkte pro Hub gemappt hat
- `/produkte`-Route → Stitch-Bereichsübersicht (3 Karten aus `code.html`, SDC, editorial)
- `frontpage_products`-View bleibt AKTIV als Sub-Hub-Produktliste (filtert field_hub_reference) — Pfad wird umgehängt, View NICHT gelöscht (Review-Fix 4)
- Chip-Filter: Views-Filter auf `field_category_chip`
- Sub-Hub-Routen in `smoke-routes.sh` (Review-Fix 15)
- Gate G4: Playwright-Screenshots gegen Stitch-Referenz
- **Rollback:** `git revert` + `drush cr` (View-Pfad-Revert inklusive)

## 📦 DATEIEN (vollständig)

| Datei | Zweck |
|-------|-------|
| `aeo_multihub.services.yml` | social_links `arguments: []` + product_hub_mapper registrieren |
| `aeo_multihub/drush.services.yml` | **NEU**: drush.command-Tag |
| `src/Entity/Hub.php` | + `category_mapping` Base-Field |
| `src/Form/HubForm.php` | + Textarea + JSON-Validator + #description-Beispiel |
| `src/Service/ProductHubMapper.php` + `...Interface.php` | neuer Service |
| `src/Commands/MapProductsCommands.php` | Drush (chunked, --force, --dry-run, --list-unmapped) |
| `config/install/field.storage.node.field_category_chip.yml` + bundle | neues Produkt-Feld |
| `tests/src/Unit/ProductHubMapperTest.php` | **NEU** PHPUnit |
| `phpunit.xml` | aeo_multihub-Testsuite |
| `ShopifyImportService.php` | + Mapper-Aufruf |
| `scripts/smoke-routes.sh` | + Sub-Hub-Routen |
| `AEO_HUB_ADMIN_HANDBUCH.md` | + Phase-2-Abschnitt (Review-Fix 5) |
| config/sync | Feld-Config-Export (cex nach cim!) |

## 🚫 NICHT IM SCOPE

- Keine Taxonomie-Anlage · kein Shopify-Kollektionen-Import · kein Produkt-Kategorie-UI

## ✅ AKZEPTANZKRITERIEN (Endspiel-Pipeline G0-G5)

- G0-G3 grün nach jedem Commit; MASTER_TODO-Phase-2-Sektion VOR Baustein 1
- Baustein 0: `drush cr` + `drush list | grep aeo` OK
- Baustein 4.5: mind. 1 Produkt pro Hub gemappt, `--list-unmapped` Rest-Kontrolle
- False-Positive: „Broderick Rod" → NICHT Boilies; product_type „Boilie" → Boilies + Chip
- HubForm weist kaputtes JSON zurück (verständlich)
- PHPUnit `ProductHubMapperTest` grün
- /produkte zeigt 3 Karten nach Stitch (G4, gegen Stitch-Referenz)
- Rollback-Pfad pro Baustein dokumentiert und ausführbar

## 🧪 TEST-MATRIX (13 Fälle, aus v3 übernommen)

1. `--dry-run`, Tags „Boilies 12mm" → Boilies, Chip „boilies"
2. „Broderick Rod" (Tag: rod) → KEIN Boilies-FP (Boundary), ggf. Tackle via product_type
3. product_type „Boilie" + Tag „rod" → Boilies (product_type gewinnt)
4. Manuell zugeordnet + Batch ohne --force → unverändert
5. Kaputtes JSON im Hub → Mapper überspringt Hub, Log-Error
6. --force → überschreibt korrekt
7. Leere Tags + leeres product_type → kein Crash, no-match
8. Nur product_type, keine Tags → mapped via product_type
9. Hub ohne category_mapping → übersprungen
10. 2 Hubs gleicher product_type-Key → alphabetische Sortierung
11. Cross-Hub-Kollision (Tag „bag") → erster Match nach hub_id
12. Case-Insensitivity („BOILIE" vs „boilie") → identisch
13. Leeres Produkt → no-match, Log-Notice
