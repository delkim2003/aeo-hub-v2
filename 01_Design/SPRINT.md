# SPRINT-DOKUMENT — Watercraft Root-Hub (aeo-hub-v2)

> Stand: 07.08.2026 | Phase 0 (Architektur) — A6-Design final

## 🎯 Phase-0-Entscheidungen (final, 07.08.2026)

### Architektur: 3 Sub-Hubs statt 15 Einzel-Hubs

| # | Bereich | Sub-Domain | Kategorien (Chips = Filter) |
|---|---------|-----------|------------------------------|
| 1 | **BOILIES & KÖDER** | `boilies.watercraft.com` | Boilies · Pop-Ups & Wafter · Pellets · Liquids · Flavour · Groundbait · Partikel · Powder Dip · Bait Paste |
| 2 | **TACKLE** | `tackle.watercraft.com` | Ruten · Schnüre · Rigzubehör · Tackle & Zubehör |
| 3 | **BEKLEIDUNG** | `bekleidung.watercraft.com` | Bekleidung · Sonstiges Zubehör |

**Regeln:**
- Root `/produkte` = Bereichs-Übersicht (skalierbar auf weitere Bereiche)
- Unterkategorien = **Filter innerhalb** der Sub-Hubs (keine weiteren Hubs)
- Kategorien-Zuordnung ist erweiterbar — neue Bereiche kommen als weitere Karten auf `/produkte`

### Design-Details (aus Stitch final)

- 3 große Bereichs-Karten, editorial: **Image links / Content rechts**
- Typografie: `font-headline-sm` / `font-body-md` (Token)
- Chips: `bg-secondary-fixed/30 text-on-secondary-variant` (Token)
- **Korrektur:** Bereich 3 = „BEKLEIDUNG" (nicht „AUSRÜSTUNG") — Beschreibung „Stylische und funktionale Anglerbekleidung fürs Wasser: Bekleidung und praktisches Zubehör."

### Quellen

| Datei | Zweck |
|-------|-------|
| `01_Design/stitch_watercraft/produktbereiche/code.html` | **MAẞGEBLICH** für Build (Stitch-Export war gecacht, lokal gepatcht auf BEKLEIDUNG) |
| `01_Design/stitch_watercraft/produktbereiche/screen.png` | Visuelle Referenz |

## ⏭️ NÄCHSTE SCHRITTE (Phase 2)

1. **Hub-Entity: Produkt-Kategorie-Feld** — Kategorie je Produkt (Bezug auf Sub-Hub)
2. **Auto-Mapping-Service** — Produkte automatisch dem richtigen Sub-Hub zuordnen (Shopify-Kollektion / Tags → Hub)
3. **Build `/produkte`-Übersicht** nach `code.html` (SDC, durch die Endspiel-Pipeline)

> Pipeline: Skill `aeo-hub-endgame-pipeline` — G0–G5 vor jedem Schritt.
