# 🧪 AUDIT: Frontend/Test-Perspektive — Phase 12 (Alpha-Release)

> **Geprüft:** 30.08.2026 | **Prüfer:** Frontend/Test-Audit | **Status: 🔴 BESTEHENSRELEVANTE LÜCKEN**

Bezugsquellen:
- `MASTER_SPRINT.md` Phase 12 (Alpha-Release — Komplett-Audit + Go-Live)
- `PHASE_C_REPORT_20260808.md` (Feature-Matrix 20 Features)
- `PRAESENTATIONS_ABGLEICH.md` (16 Kundenversprechen)
- `scripts/qa-gate.sh` (G0–G3 Pipeline)
- `scripts/smoke-routes.sh` (9 HTTP-Routen-Checks)

---

## 1️⃣ FRONTEND-TESTS: Ausreichend?

**Nein — schwere Unterversorgung.**

Phase 12 enthält **ausschließlich manuelle Prüfungen** (Checkbox-Liste). Alle 41+ Tests in den Sektionen A/B/C/D/E sind als "im Browser anschauen und abhaken" konzipiert. Es existiert:

| Test-Typ | Vorhanden? | Details |
|----------|-----------|---------|
| HTTP-Smoke-Tests | ✅ | `smoke-routes.sh` — 9 Routen via curl auf 200/403 |
| PHP-Lint / Config-Sync | ✅ | `qa-gate.sh` — G0/G2 |
| Unit-Tests (PHP) | ❌ **FEHLT** | Kein PHPUnit, keine Drupal-Tests |
| **Frontend-Komponententests (SDC)** | ❌ **FEHLT** | Keine Jest/Vitest-Tests für 21 SDCs |
| **E2E-Tests (Browser)** | ❌ **FEHLT** | Kein Playwright, Cypress o.ä. |
| **Visuelle Regression** | ❌ **FEHLT** | Kein Playwright-Screenshot-Vergleich |
| **Responsive-Tests** | ❌ **FEHLT** | Keine automatisierte Viewport-Prüfung |
| **A11y-Tests** | ❌ **FEHLT** | Keine Barrierefreiheit-Prüfung |
| Performance-Tests | ❌ **FEHLT (im Alpha)** | Phase 9.4 Lighthouse >95, aber nicht in Phase 12 integriert |

**Risiko:** Bei 21 SDCs, 5 Hubs mit individuellen Brandings, und Dutzenden Frontend-Konfigurationsoptionen (show_*-Checkboxen, Titel-Override, etc.) ist manuelles Testen aller Kombinationen fehleranfällig und nicht reproduzierbar.

**Empfehlung:** Mindestens 3 Playwright-E2E-Tests für die kritischsten User-Journeys vor Alpha.

---

## 2️⃣ VISUELLE CHECKS (Playwright)

**Fehlen vollständig.**

- F14 ("Stitch-Konsistenz") erwähnt im Test-Description zwar "Playwright-Vision", aber **es existiert kein Playwright-Skript** im Repository (0 Treffer für `*playwright*`).
- Die PHASE-C-Report sagt "Design-Tokens 100% (Browser-verifiziert)" — das war manuelle Sichtprüfung, kein automatisierter visueller Test.
- Keine visuellen Regressionstests (Screenshot-Vergleich vor/nach Changes).
- Keine automatisierten Checks für:
  - Farb-Token-Konsistenz über 5 Hubs
  - Font-Rendering (Headline/Body/Mono)
  - SDC-Rendering-Konsistenz
  - Splide.js-Carousel-Darstellung
  - Footer-Spaltendarstellung
  - Instagram-Block-Rendering

**Empfehlung:** Playwright mit Screenshot-Comparison für die 5 Hubs mit unterschiedlichen Brandings einrichten (3 Screenshots pro Hub = 15 Baseline-Screenshots).

---

## 3️⃣ RESPONSIVE-TESTS

**Nicht enthalten.**

- In Phase 11 gab es Task `11.19 — Responsive: Mobile korrekt?`
- In Phase 12 gibt es **KEINEN EINZIGEN** responsiven Test, weder manuell noch automatisiert.
- D14 erwähnt "Splide.js Carousel funktioniert auf Mobile" nur im Phase-10-Checkpoint, nicht als expliziter Test in Phase 12.
- Keine Viewport-spezifischen Checks (320px, 768px, 1024px, 1440px).
- Keine Breakpoint-Verifikation.
- Keine Touch-Interaktionstests.

**Risiko:** Bei Tailwind-basiertem Theme mit Custom-Properties ist Responsive-Fehler (Overflow, versteckte Inhalte, falsche Breakpoints) ein häufiges Problem. Ohne explizite Tests wird das nicht erfasst.

**Empfehlung:** 3 Viewport-Breiten (Mobile 375px, Tablet 768px, Desktop 1280px) in Phase-12-Checkliste und idealerweise als Playwright-Test.

---

## 4️⃣ DSGVO-CHECKS

**Unvollständig.**

### Vorhandene DSGVO-Prüfungen in Phase 12:
| Item | Check | Bewertung |
|------|-------|-----------|
| P7 | YouTube-Einbettung: Consent-Banner → Opt-in | ✅ |
| F4 | KI-Chat: Consent → 403 ohne Consent | ✅ |
| F7 | Social-Profile-Links: DSGVO-SVGs | ✅ |
| (Phase 11.20) | Klaro Cookie-Consent | ⬜️ (nicht in Phase 12 übernommen) |

### Fehlende DSGVO-Checks (KRITISCH):

| # | Fehlender Check | Impact |
|---|----------------|--------|
| 🔴 | **Impressum/Disclaimer** — existiert die Seite? Erreichbar? | DSGVO-Pflicht (§5 TMG) |
| 🔴 | **Datenschutzerklärung** — existiert? Erreichbar? | DSGVO-Pflicht (Art. 13 DSGVO) |
| 🔴 | **Cookie-Consent (Klaro) Voll-Audit** — Funktioniert der Consent-Mechanismus für ALLE Tracker? | DSGVO (Art. 7 + ePrivacy) |
| 🔴 | **Matomo-Consent** — Ist Matomo an Klaro gekoppelt? Ohne Consent deaktiviert? | DSGVO (Art. 6) |
| 🔴 | **YouTube-Consent-E2E** — Klick auf Play → Consent-Dialog → Video lädt? | DSGVO (Art. 6) |
| 🟡 | **Google Fonts DSGVO** — Werden Fonts lokal geladen oder von Google? | EuGH-Urteil (lokaler Host erforderlich) |
| 🟡 | **DSGVO-Datenexport** — Kann ein Nutzer seine Daten anfordern? | Art. 15 DSGVO (für registrierte Nutzer) |
| 🟡 | **DSGVO-Datenlöschung** — Können Inhalte gelöscht werden? | Art. 17 DSGVO |
| 🟡 | **Kontaktformular DSGVO** — Hinweistext zur Datenverarbeitung? | Art. 13 DSGVO |
| 🟡 | **Plausible-Tracking (Fehlt komplett)** — Präsentation verspricht "cookiefreies Tracking" | Kundenversprechen nicht eingehalten |

**Bewertung:** Von den notwendigen DSGVO-Checks für einen Go-Live sind nur ~30% in Phase 12 enthalten. Die fehlenden Impressum/Datenschutz/Cookie-Consent-Checks sind **Go-Live-Blocker**.

---

## 5️⃣ WAS WURDE VERGESSEN? — VOLLSTÄNDIGE LÜCKENLISTE

### 🟢 Im Sprint-Plan aufgenommen, aber unzureichend definiert:

| Item | Problem |
|------|---------|
| P11 (Social-Media-Autoposting) | 🔴 In Präsentation versprochen, als "NICHT GEBAUT" markiert, **kein Plan zum Schließen der Lücke** |
| P14 (Share-of-Voice) | 🔴 Nicht gebaut, kein Plan |
| P15 (Provisions-Modell) | 🔴 Nicht gebaut, kein Plan |
| P13 (Zero-Click-Tracking) | 🟡 Teilweise, unklar ob akzeptabel |
| P16 (LLM-Zugriffe) | 🟡 "zu prüfen" statt konkretem Test |

### 🔴 Vollständig fehlende Test-Kategorien:

1. **Keine automatisierten Frontend-Tests** (Jest/Vitest für SDC-Komponenten)
2. **Keine visuellen Regressionstests** (Playwright-Screenshots)
3. **Keine Responsive-Tests** (Mobile/Tablet/Desktop)
4. **Keine Accessibility-Tests** (A11y — WCAG 2.1)
5. **Keine Cross-Browser-Tests** (Chrome/Firefox/Safari mindestens)
6. **Keine Ladezeit/Performance-Tests** in Phase 12 (obwohl in Phase 9.4 erwähnt)
7. **Keine Offline-/Fehlerzustands-Tests** (leere Listen, 404-Seiten, API-Failures)
8. **Keine Formularvalidierungs-Tests** (Kontaktformular, Login)
9. **Keine Ladezustands-Tests** (Spinner/Skeleton bei async Content)
10. **Keine Font-Ladetests** (FOUC/FOUT-Prüfung)
11. **Keine Bild-Ladetests** (Alt-Texte, Lazy-Loading, Aspect-Ratio)
12. **Keine Keyboard-Navigation-Tests** (Tab-Reihenfolge, Fokus-Management)
13. **Keine SEO-Metadaten-Tests** (Title, Description, OG-Tags in Phase 12 — waren in Phase 5/11)
14. **Keine Cache-Verhaltenstests** (nach Cache-Clear: aktuelle Werte?)

### 🔴 DSGVO-Lücken (siehe Punkt 4):

15. **Impressum-Seite** fehlt oder nicht geprüft
16. **Datenschutz-Seite** fehlt oder nicht geprüft
17. **Cookie-Consent-Vollaudit** fehlt (Klaro-Konfiguration)
18. **Matomo-Consent-Kopplung** ungeprüft
19. **YouTube-Consent-E2E** nicht vollständig getestet
20. **Google Fonts DSGVO** nicht geprüft

### 🟡 Prozessuale Lücken:

21. **Kein klares Alpha-Kriterium für den BUG-FIX-Zyklus** — Was passiert wenn bei Tests Fehler gefunden werden? Wie viele Runden Fix → Re-Test?
22. **P11/P14/P15: unklare Kommunikation** — Sprint-Plan sagt "NICHT GEBAUT" aber kein Vermerk ob gestrichen oder Roadmap
23. **Score-Diskrepanz (4 vs 6 Kategorien)** — ungeklärt ob Kunde 4 oder 6 erwartet
24. **Plausible-Fehlstelle** — DSGVO-Versprechen aus Präsentation nicht eingehalten

---

## 📊 BEWERTUNGSTABELLE

| Kriterium | Note | Begründung |
|-----------|------|------------|
| Frontend-Tests ausreichend? | 🔴 **5-** | Nur manuelle Checklisten, keine Automatisierung |
| Visuelle Checks (Playwright)? | 🔴 **6** | 0 Playwright-Skripte, 0 visuelle Regression |
| Responsive-Tests? | 🔴 **6** | Nicht enthalten |
| DSGVO-Checks vollständig? | 🔴 **4-** | Nur 30% der nötigen Checks, Impressum/Datenschutz fehlen |
| Sprint-Plan Vollständigkeit | 🟡 **3** | Solide manuelle Checkliste, aber ohne Testautomatisierung kein Alpha |

**Gesamt: 🟡 4- (ausreichend für Sprint-Weiterarbeit, aber Alpha-Gefährdung durch fehlende E2E-Tests und DSGVO-Lücken)**

---

## 🔧 EMPFEHLUNGEN (Priorisiert)

### P0 — Vor Alpha (Must-Have):
1. **Impressum + Datenschutz-Seite prüfen** — DSGVO-Pflicht, Go-Live-Blocker
2. **Cookie-Consent (Klaro) Voll-Audit** — Alle Tracker gelistet? Ohne Consent blockiert? Matomo angebunden?
3. **YouTube-Consent-E2E** — Einmal vollständig durchklicken: Play → Dialog → Opt-in → Video lädt
4. **3 Playwright-E2E-Smokes** — Frontpage laden + Hub-Wechsel + Promotion-Slider
5. **Responsive-Checkliste in Phase 12 aufnehmen** — Mindestens 3 Viewports als manuelle Tests

### P1 — Vor Beta (Should-Have):
6. **Playwright-Screenshot-Vergleich** für 5 Hubs (15 Baseline-Screenshots)
7. **A11y-Check** (automatisiert via axe-core oder manuell)
8. **Leer-/Fehlerzustände testen** (leere Produktliste, keine Promotions, etc.)
9. **Formularvalidierung testen** (Kontakt, Login — leere Felder, falsche Eingaben)
10. **Klaro-Konfiguration auditen** — Sind alle externen Dienste (YouTube, Matomo, evtl. Google Fonts) im Consent-Katalog?

### P2 — Mittel (Nice-to-Have):
11. SDC-Komponententests (Storybook oder Jest)
12. Performance-Budget-Test in Phase-12-Pipeline integrieren
13. Cache-Verhalten nach Cache-Clear prüfen
14. P11/P14/P15: Kommunikation klären (gestrichen? Roadmap?)
15. Score-Diskrepanz (4 vs 6) klären