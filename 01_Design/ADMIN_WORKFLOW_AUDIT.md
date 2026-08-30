# AEO Hub v2 — Admin-Workflow-Audit

> **Stand:** 30.08.2026 | **Status:** IN ARBEIT
> **Geprüft von:** Hermes (Playwright MCP + Terminal)
> **Server:** http://100.93.250.103

---

## 🔍 AUDIT-ERGEBNISSE

### A1: Hub-Edit-Formular (`/admin/aeo/hubs/{id}/edit`)

| # | Check | Status | Details |
|---|-------|--------|---------|
| A1.1 | Hub-Liste sichtbar | ✅ | 5 Hubs gelistet (bekleidung, boilies, default, tackle, watercraft) |
| A1.2 | Edit-Button funktioniert | ✅ | `/admin/aeo/hubs/default/edit` lädt |
| A1.3 | Vertical Tabs sichtbar | ✅ | 8 Tabs: Identity, Branding, Hero, CTA, Social, Footer, Startseite, Advanced |
| A1.4 | Hero Title feld | ✅ | Sichtbar, editierbar |
| A1.5 | Hero Subtitle feld | ✅ | Sichtbar, editierbar |
| A1.6 | Hero Image feld | ❌ | **FEHLT** — `media_library_widget` wird nicht gerendert |
| A1.7 | Kontakt-Email feld | ❌ | **FEHLT** — Kein Feld für Email auf Hub-Entity |
| A1.8 | Kontakt-Telefon feld | ❌ | **FEHLT** — Kein Feld für Telefon auf Hub-Entity |
| A1.9 | Frontpage-Sektionen konfigurierbar | ❌ | **FEHLT** — Kein "Startseite konfigurieren" Tab |
| A1.10 | Sprache konsistent | ❌ | Deutsche UI, englische Feld-Labels |
| A1.11 | Breadcrumb | ❌ | Kein Breadcrumb sichtbar |
| A1.12 | Cancel-Button | ❌ | Nur "Speichern" + "Löschen" |

### A2: Content-Erstellung

| # | Check | Status | Details |
|---|-------|--------|---------|
| A2.1 | Promotion erstellen | ✅ | `/node/add/promotion` funktioniert |
| A2.2 | Promotion-Felder vollständig | ⚠️ | Titel, Bild, Text, Datum, Hub, CTA, Aktiv — aber Datum-Format unklar |
| A2.3 | Hub-Referenz Autocomplete | ⚠️ | "Watercraft (default)" muss manuell eingegeben werden |
| A2.4 | Product erstellen | ✅ | `/node/add/product` funktioniert |
| A2.5 | Product als Featured markieren | ⚠️ | Checkbox existiert aber nicht prominent |
| A2.6 | Blog erstellen | ✅ | `/node/add/blog` funktioniert |
| A2.7 | Admin-Menü "Aktionen" | ✅ | Sichtbar unter Content |

### A3: Teamer-Workflow (teamer1)

| # | Check | Status | Details |
|---|-------|--------|---------|
| A3.1 | teamer1 Login | ⬜ | Noch nicht getestet |
| A3.2 | teamer1 kann Content erstellen | ⬜ | Noch nicht getestet |
| A3.3 | teamer1 kann NICHT Hub bearbeiten | ⬜ | Noch nicht getestet |
| A3.4 | teamer1 kann NICHT Featured markieren | ⬜ | Noch nicht getestet |

### A4: Block-Konfiguration

| # | Check | Status | Details |
|---|-------|--------|---------|
| A4.1 | Instagram-Block sichtbar | ✅ | Via `drupal_entity('block', 'instagram_gallery_front')` |
| A4.2 | Instagram-Block konfigurierbar | ⬜ | Noch nicht geprüft |
| A4.3 | Footer-Block konfigurierbar | ⬜ | Noch nicht geprüft |

### A5: Frontpage-Rendering

| # | Check | Status | Details |
|---|-------|--------|---------|
| A5.1 | Hero aus Hub-Daten | ✅ | `hero_title`, `hero_subtitle` aus Hub-Entity |
| A5.2 | Hero Image aus Hub | ❌ | Fallback auf Hardcoded-Pfad |
| A5.3 | Products nur auf Sub-Hubs | ✅ | `show_products = ($hub_id !== 'default')` |
| A5.4 | Promotion-Slider | ✅ | Funktioniert (1 Promotion sichtbar) |
| A5.5 | Feature-Section | ✅ | 3 Cards sichtbar |
| A5.6 | Blog-Section | ✅ | 3 Posts sichtbar |
| A5.7 | Instagram-Section | ✅ | Block sichtbar |
| A5.8 | Contact-Section | ❌ | Hardcoded `info@watercraft.at` + `+43 123 456789` |
| A5.9 | Footer | ✅ | Shared Footer sichtbar |

---

## 🚨 KRITISCHE FINDINGS (Fix nötig)

### F1: Hero Image nicht konfigurierbar (CRITICAL)
- **Problem:** `hero_image` Feld existiert aber `media_library_widget` rendert nicht
- **Impact:** Philipp kann das Hero-Bild nicht ändern
- **Fix:** Widget-Typ ändern oder Media-Library-Konfiguration prüfen

### F2: Keine Kontakt-Felder auf Hub (CRITICAL)
- **Problem:** Keine Email/Telefon-Felder auf Hub-Entity
- **Impact:** Kontakt-Info ist hardcoded im Template
- **Fix:** `field_contact_email` + `field_contact_phone` auf Hub-Entity hinzufügen

### F3: Frontpage-Sektionen nicht konfigurierbar (HIGH)
- **Problem:** Philipp kann nicht einstellen welche Sektionen auf der Frontpage angezeigt werden
- **Impact:** Products, Features, Blog sind immer sichtbar (oder nicht)
- **Fix:** `field_show_products`, `field_show_features`, `field_show_blog` auf Hub-Entity

### F4: Datum-Format unklar (MEDIUM)
- **Problem:** Promotion-Datum-Feld akzeptiert nur `Y-m-d\TH:i:s` Format
- **Impact:** Philipp muss manuell das Format eingeben
- **Fix:** Date-Picker Widget oder Hilfetext hinzufügen

### F5: Sprach-Mix (LOW)
- **Problem:** Deutsche UI, englische Feld-Labels
- **Impact:** Verwirrend für Philipp
- **Fix:** Alle Labels auf Deutsch übersetzen

---

## 📋 NÄCHSTE SCHRITTE

1. **F1 fixen:** Hero Image Widget reparieren
2. **F2 fixen:** Kontakt-Felder auf Hub-Entity hinzufügen
3. **F3 fixen:** Frontpage-Konfigurationsfelder hinzufügen
4. **A3 testen:** Teamer-Workflow durchtesten
5. **Skills aktualisieren**

---

*Erstellt: 30.08.2026 | Playwright MCP + Terminal*
