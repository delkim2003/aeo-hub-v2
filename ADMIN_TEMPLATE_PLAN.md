# Admin Template Overhaul — Plan
> **Erstellt:** 18.09.2026, 11:15 CEST
> **Status:** PLANUNG
> **Ziel:** Komplettes Admin-Template mit Claro-Overrides + Responsive Tables

## Problemstellung
1. `quickfix.css` VERSTECKT horizontalen Scroll (overflow-x: hidden)
2. Admin-Dashboard hat KEIN eigenes CSS → Tabellen überlaufen
3. `white-space: nowrap` ohne Width-Constraint in 5 Components
4. Kein html.html.twig → keine Kontrolle über Viewport/Reset
5. Kein Base Theme → alles muss selbst gestylt werden

## Scope

### In Scope
- [ ] Admin-CSS für Claro-Overrides (aeo_theme)
- [ ] Responsive Tables (table-responsive Wrapper)
- [ ] SVG Charts mit max-width Constraint
- [ ] white-space: nowrap Fixes in5 Components
- [ ] quickfix.css durch echte Lösung ersetzen
- [ ] html.html.twig mit Viewport-Meta

### Out of Scope
- Neues Base Theme (bleibt bei base theme: false)
- Claro ersetzen (nur override, nicht ersetzen)
- Frontend-Theme-Redesign (nur Admin)

## Architektur

### Dateistruktur
```
web/themes/custom/aeo_theme/
├── templates/
│   └── layout/
│       └── html.html.twig          ← NEU: Viewport + Reset
├── css/
│   ├── admin.css                    ← NEU: Claro-Overrides
│   ├── quickfix.css                 ← ÄNDERN: Band-Aid entfernen
│   └── dist/
│       └── style.css                ← BESTEHEND: unverändert
├── components/
│   ├── product-detail/
│   │   └── product-detail.css       ← FIX: nowrap→wrap
│   ├── product-section/
│   │   └── product-section.css      ← FIX: nowrap→wrap
│   ├── blog-header/
│   │   └── blog-header.css          ← FIX: nowrap→wrap
│   ├── navbar/
│   │   └── navbar.css               ← FIX: nowrap→wrap
│   └── challenge-card/
│       └── challenge-card.css       ← FIX: nowrap→wrap
└── aeo_theme.libraries.yml          ← ÄNDERN: admin.css laden
```

### CSS-Strategie
1. **admin.css** — Claro-Overrides für:
   - `.aeo-dashboard` Container: max-width, padding
   - `.aeo-table`: table-responsive Wrapper
   - `.aeo-chat-kpi-grid`: CSS Grid für KPI Cards
   - SVG Charts: max-width: 100%
   - Details/Summary: Styling

2. **quickfix.css** — Vereinfachen:
   - `overflow-x: hidden` ENTFERNEN
   - Stattdessen: korrekte Breiten-Constraints

3. **Component Fixes** — nowrap→wrap:
   - `white-space: nowrap` → `white-space: normal` oder `overflow: hidden; text-overflow: ellipsis`

## Implementierungs-Reihenfolge

### Phase 1: html.html.twig (Grundlage)
- [ ] html.html.twig erstellen mit Viewport-Meta
- [ ] CSS-Reset für body/html

### Phase 2: admin.css (Hauptarbeit)
- [ ] admin.css erstellen
- [ ] In aeo_theme.libraries.yml einbinden
- [ ] Claro-Overrides für Dashboard

### Phase 3: Component Fixes
- [ ] 5× nowrap→wrap Fixes
- [ ] SVG Chart Constraints

### Phase 4: quickfix.css Cleanup
- [ ] Band-Aid entfernen
- [ ] Echte Constraints implementieren

### Phase 5: Verifikation
- [ ] Browser-Test: Kein horizontaler Scroll
- [ ] Admin-Dashboard: Alle Tabellen responsive
- [ ] Mobile: Kein Overflow
- [ ] PHPStan: 0 Errors (unchanged)
- [ ] Drush: Functional

## Risiken
- Claro-Overrides können Drupal-Update brechen → CSS-Spezifität niedrig halten
- SVG-Constraints können Charts verzerren → max-width statt width
- nowrap→wrap kann Textumbruch verändern → visuell prüfen

## Rollback
- Git-Branch für Änderungen
- Einzelne Commits pro Phase
