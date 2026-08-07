# PHASE-2-PLAN v5 (FINAL) — Hub-Entity Produkt-Kategorie + Auto-Mapping (Watercraft)

> Stand: 07.08.2026 | Status: v5 NACH Re-Review Runde 4 (finale Verifikation: 2× OK, 1× AENDERN mit Mini-Fixes) — Build-FREIGABE durch Experten

## 🎯 ZIEL

Produkte automatisch den 3 Sub-Hubs zuordnen (Boilies & Köder / Tackle / Bekleidung), die
Chip-Filter innerhalb der Sub-Hubs versorgen und `/produkte` nach Stitch-Design bauen.

## 🏗️ ARCHITEKTUR (3 Ebenen)

```
EBENE 1: KATEGORIE (am Produkt)   ← field_category_chip (NEU, abgeleitet vom Mapping)
EBENE 2: SUB-HUB (Hub-Entity)     ← field_hub_reference (existiert)
EBENE 3: ROOT /produkte           ← Bereichs-Übersicht (Stitch produktbereiche)
```

## ✅ REVIEW-HISTORIE (12 Experten-Reviews, 4 Runden)

| Runde | Perspektiven | Ergebnis |
|-------|-------------|----------|
| 1 | Backend-Architektur · Datenmodell · Risiko/Operations | 8 strukturelle Funde → v2 |
| 2 | Form/Field-API · Shopify-Daten · Test/QA/Gate | 9 präzise Funde → v3 |
| 3 | Security/Edge-Case · Admin-UX · Migration/Rollback | 8 Detail-Funde → v4 |
| 4 | Backend-Korrektheit · Operations/Admin · QA/Gate | 2× OK, 1× AENDERN (Mini-Fixes) → v5 |

## ✅ REVIEW-FIXES RUNDE 4 (→ v5)

| # | Fix | Umsetzung |
|---|-----|-----------|
| 17 | **Admin-Handbuch ERSTELLEN** (existiert nicht — verifiziert) | Neu anlegen `AEO_HUB_ADMIN_HANDBUCH.md` mit Phase-2-Abschnitt (Mapping pflegen, Batch, --list-unmapped) — nicht nur "updaten" |
| 18 | **drush entity-updates korrigiert** | Existiert in Drupal 11 NICHT (verifiziert: nur `updatedb`). Rollback Baustein 1: `git revert + drush cr` (Spalte bleibt harmloses Orphan) oder `hook_update_N()` für Cleanup |
| 19 | **Troubleshooting-Abschnitt** | Admin-Handbuch: Fehlerfall-Checkliste (0 Produkte pro Hub → Mapping prüfen; kaputtes JSON → Formular-Fehler; --list-unmapped Rest) |
| 20 | **PHPUnit-Integration explizit** | `phpunit.xml` um `aeo_multihub`-Testsuite ergänzen + Hinweis: qa-gate.sh führt PHPUnit NICHT aus (Ausführungsdetail, beim Build in Gate-G2-Erweiterung optional) |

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
- **Rollback:** `git revert` + `drush cr` (Feld verschwindet aus Entity-Definition; DB-Spalte bleibt harmloses Orphan — Cleanup optional via `hook_update_N()` oder `drush sql:query`; `drush entity-updates` existiert in Drupal 11 NICHT)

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
drush aeo:map-products --force            → Migration (WICHTIG: --force nötig!)
drush cr                                  → Caches leeren
bash scripts/qa-gate.sh                   → G0-G3 grün
drush aeo:map-products --list-unmapped    → Rest-Kontrolle
```

**Abnahme-Kriterium:** Mindestens 1 gemapptes Produkt pro Hub. Sonst STOPP — Mapping-Regeln prüfen, nicht weiterbauen.

⚠️ **Erkenntnis aus Migration (07.08.):** Bestands-Produkte vom Root-Import haben `field_hub_reference = default` — der Mapper-Guard behandelt das als „bereits zugeordnet" (nicht leer!). **Migration braucht deshalb `--force`**, sonst `Mapped: 0 | Skipped: N`. Vorschau (`--dry-run`) vorher Pflicht, da --force überschreibt.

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
