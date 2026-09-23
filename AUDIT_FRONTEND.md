# Frontend-Audit — AEO Hub V2

**Datum:** 2026-09-17
**Umfang:** 27 Twig-Komponenten in `web/themes/custom/aeo_theme/components/`
**Methodik:** Statische Analyse aller `.twig`- und `.css`-Dateien

---

## 1. `|raw`-Verwendung (XSS-Risiko)

**Ergebnis: KEINE Verwendung gefunden.**

In keiner der 27 Twig-Dateien wird der `|raw`-Filter eingesetzt. Die Komponenten `article.twig:5` und `product-detail.twig:5` dokumentieren explizit in Kommentaren, dass `body` als `SafeMarkup` (`Markup::create`) übergeben wird — nicht über `|raw`. Das ist eine saubere Praxis.

**Bewertung:** ✅ Keine Aktion erforderlich.

---

## 2. Hardcoded Strings (nicht mit `|t` übersetzbar)

**Ergebnis: 20 Stellen in 10 Dateien.**

### Kritisch (sichtbare UI-Texte, nicht übersetzbar)

| Datei | Zeile | Hardcoded String | Typ |
|---|---|---|---|
| `contact-info/contact-info.twig` | 6 | `GET IN TOUCH` | `<h3>`-Heading |
| `contact-info/contact-info.twig` | 30 | `HEADQUARTERS` | `<h3>`-Heading |
| `contact-info/contact-info.twig` | 47 | `SOCIAL` | `<h3>`-Heading |
| `footer/footer.twig` | 31 | `default('GET IN TOUCH')` | Heading-Fallback |
| `footer/footer.twig` | 50 | `placeholder="Deine E-Mail Adresse"` | Input-Placeholder |
| `footer/footer.twig` | 51 | `'ABONNIEREN'` | Button-Label |
| `footer/footer.twig` | 57 | `alt="Watercraft"` | Bild-Alt-Text |
| `article/article.twig` | 31 | `Von {{ author_name }}` | Autor-Prefix |
| `article/article.twig` | 48 | `default('Pro-Tipp')` | Label-Fallback |
| `article/article.twig` | 83 | `€` | Währungssymbol |
| `article/article.twig` | 86 | `default('JETZT ANSEHEN')` | CTA-Fallback |
| `article/article.twig` | 112 | `default('WEITERLESEN')` | Link-Fallback |
| `blog-section/blog-section.twig` | 21 | `default('WEITERLESEN')` | Link-Fallback |
| `product-area-card/product-area-card.twig` | 24 | `default('ZUM HUB')` | Link-Fallback |
| `card/card.twig` | 20 | `default('DETAILS')` | Link-Fallback |
| `video-card/video-card.twig` | 21 | `default('ANSEHEN')` | Link-Fallback |
| `blog-card/blog-card.twig` | 19 | `default('WEITERLESEN')` | Link-Fallback |

### Mäßig (aria-labels, nicht sichtbar aber screenreader-relevant)

| Datei | Zeile | Hardcoded String |
|---|---|---|
| `navbar/navbar.twig` | 24 | `aria-label="Suche"` |
| `navbar/navbar.twig` | 35 | `aria-label="Menü öffnen"` |
| `product-detail/product-detail.twig` | 10 | `aria-label="Breadcrumb"` |

**Empfehlung:**
- Alle sichtbaren Strings mit `|t` filtern: `{{ 'GET IN TOUCH'|t }}`
- Default-Werte ebenfalls: `{{ link_label|default('WEITERLESEN'|t) }}`
- Deutsche Fallback-Defaults (`'Deine E-Mail Adresse'`, `'ABONNIEREN'`) müssen zwingend übersetzbar sein, wenn Mehrsprachigkeit geplant ist.
- `€` als Währungssymbol: Besser `{{ price }}` als formatierten String vom Backend übergeben oder `{{ 'EUR'|t }}` nutzen.

---

## 3. Fehlende `aria-labels` / Barrierefreiheit

**Ergebnis: 8 Stellen in 7 Dateien.**

| Datei | Zeile | Problem | Priorität |
|---|---|---|---|
| `autor-card/autor-card.twig` | 20 | Social-Links (`<a>`) ohne `aria-label` — reines Icon-Label reicht nicht für Screenreader | Hoch |
| `blog-header/blog-header.twig` | 11 | Filter-Chips (`<button>`) ohne `aria-label` mit Kontext (z.B. `"Filter: {{ category }}"`) | Mittel |
| `video-card/video-card.twig` | 21 | Link-Label `ANSEHEN` ohne Kontext — bei mehreren Videos nicht unterscheidbar | Mittel |
| `footer/footer.twig` | 50 | Newsletter-`<input>` ohne `aria-label` oder `<label>` | Hoch |
| `footer/footer.twig` | 61 | Social-Links im Footer ohne `aria-label` | Mittel |
| `product-detail/product-detail.twig` | 70 | CTA-Link mit Icon `shopping_bag` — Icon-Text nicht als `aria-hidden` markiert | Mittel |
| `product-detail/product-detail.twig` | 76 | Trust-Icon `local_shipping` — Icon-Text nicht als `aria-hidden` markiert | Mittel |
| `blog-card/blog-card.twig` | 19 | Link-Pfeil `→` nicht als `aria-hidden="true"` markiert (im Gegensatz zu `card.twig` korrekt) | Niedrig |

**Zusätzlich positiv hervorzuheben:**
- `challenge-card.twig:27` — `role="progressbar"` mit `aria-valuenow`, `aria-valuemin`, `aria-valuemax` korrekt gesetzt.
- `navbar.twig` — `aria-expanded`, `aria-controls`, `aria-label` am Hamburger korrekt.
- `video-detail.twig` — Consent-Button korrekt als `<button>` mit `data-klaro-consent-trigger`.
- `faq-item.twig` — `<details>/<summary>` als nativ barrierefreies Accordion.

---

## 4. Responsive CSS

**Ergebnis: 4 von 28 CSS-Dateien ohne `@media`-Queries.**

### Breakpoints im Projekt (konsistent genutzt)
| Breakpoint | Verwendung |
|---|---|
| `560px` | Mobile → Tablet |
| `851px` | Tablet → Desktop (Häufigster Breakpoint) |
| `1280px` | Desktop → Large |

### Fehlende Responsive-Styles

| CSS-Datei | Komponente | Status |
|---|---|---|
| `autor-card/autor-card.css` | Autoren-Karte | **Kein `@media`** — feste `font-size: 24px`, Padding `24px` |
| `card/card.css` | Produkt-Karte | **Kein `@media`** — feste `font-size: 24px`, `padding: 16px` |
| `video-card/video-card.css` | Video-Karte | **Kein `@media`** — feste `font-size: 24px`, Padding `24px` |
| `video-detail/video-detail.css` | Video-Detail | **Kein `@media`** — feste `font-size: 48px` Titel |

**Bewertung:** Diese Komponenten sind Karten, die in responsiven Grids (z.B. `challenge-grid`, `product-section`, `blog-section`) eingebettet werden. Das Grid passt sich an, die Karten selbst skalieren über `flex-direction: column` und `%`-Breiten mit. Die fehlenden Media Queries sind daher **nicht kritisch**, aber:
- `video-detail.twig` mit `font-size: 48px` auf dem Titel sollte auf Mobile verkleinert werden.
- Karten-Padding könnte auf Mobile von `24px` auf `16px` reduziert werden.

### Besonderheit: Breakpoint-Inkonsistenz

`challenge-grid.css` nutzt abweichende Breakpoints (`601px`, `1025px`, `1401px`) statt der projektweiten `560px`/`851px`/`1280px`. Das sollte vereinheitlicht werden.

---

## Zusammenfassung

| Prüfpunkt | Status | Aktionen |
|---|---|---|
| `\|raw`-Verwendung | ✅ Keine | — |
| Hardcoded Strings | ⚠️ 20 Stellen | 10 Dateien: `\|t`-Filter ergänzen |
| Fehlende aria-labels | ⚠️ 8 Stellen | 7 Dateien: A11y-Labels ergänzen |
| Responsive CSS | ⚠️ 4 Dateien | `video-detail` priorisieren, Breakpoints vereinheitlichen |

### Top-5 Sofortmaßnahmen

1. **`footer.twig`** — Newsletter-Input: `<label>` oder `aria-label` ergänzen, `'ABONNIEREN'|t`, `'Deine E-Mail Adresse'|t`
2. **`contact-info.twig`** — Alle 3 Headings mit `|t` filtern
3. **`autor-card.twig`** — Social-Links: `aria-label="{{ link.label }}"` ergänzen
4. **`article.twig`** — `'Von '|t ~ author_name`, `'Pro-Tipp'|t`, CTA-Fallbacks mit `|t`
5. **`video-detail.css`** — `@media (max-width: 560px)` für Titel-Font-Size ergänzen
