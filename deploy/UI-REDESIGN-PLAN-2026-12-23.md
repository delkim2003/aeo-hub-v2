# AEO-DASHBOARD UI/UX-REDESIGN — MASTERPLAN (23.12.2026)

**Auftrag Philipp:** Komplettes UI in Claro neu machen — jede Sektion (Übersicht, Score-Verteilung,
Share of Voice, Crawler-Aktivität, LLM Analytics, KI-Chat-Analyse, Neueste Inhalte, Team Challenges)
voll auditieren + neues UI/UX für Desktop UND Mobile. **Sequentiell: eine Phase nach der anderen.**

**Scope:** `/admin/aeo/dashboard` — Dateien in `web/modules/custom/aeo_analytics/` (CSS, Render-Arrays
in `DashboardController.php`, Daten in `DashboardDataService.php`).

---

## REGELN (verbindlich)

1. **Sequentiell:** 1 Phase = 1–2 Commits, erst danach nächste Phase. Keine parallelen Builds.
2. **Kein Push/Deploy ohne Philipp** (Klasse C = LIVE). Jede Phase endet lokal committed +
   DEV-verifiziert + Screenshot-Beweis Desktop (1440px) UND Mobile (390px). Push erst nach Philipps Go.
3. **Vor JEDEM Commit die CI-Gates lokal:** `php -l` auf geänderte Dateien,
   `vendor/bin/phpcs --standard=Drupal,DrupalPractice web/modules/custom/aeo_analytics/...` (0 Errors auf
   geänderten Dateien), `php vendor/phpstan/phpstan/phpstan.phar analyse --no-progress --memory-limit=1G`
   (0 Fehler). Gezielt stagen, kein `git add -A`.
4. **`drush cr` nach JEDEM CSS-/Render-Change** lokal (Registry-Cache-Falle vom 23.12.: ohne cr = 500er).
5. **Jede Phase erbt die Audit-Funde** des 12-Experten-Audits (siehe `deploy/AUDIT-AEO-DASHBOARD-2026-12-23.md`)
   — die betroffenen Orange/Gelb-Funde werden im Zuge der Sektion mitgefixt.
6. **Werte nur mit Read-Back:** jede geänderte Zahl im Browser gegen die DB gegenlesen.

---

## P0 — DESIGN-GRUNDLAGE (CSS-Architektur, wird von allen Phasen genutzt)

**Datei:** `css/aeo-dashboard.css` (komplett neu, geordnet in Tokens → Layout → Komponenten → Responsive)
+ Version-Bump in `aeo_analytics.libraries.yml` (Cache-Busting!).

**Design-Sprache (Claro-konform, hell):**
- Tokens in `:root` (Scope `.aeo-dashboard`): `--aeo-surface` (weisse Cards), `--aeo-bg` (neutral-grau
  wie Claro-Content-Hintergrund), `--aeo-border`, `--aeo-text`, `--aeo-muted`, `--aeo-accent`
  (Claro-Link-Blau), Status `--aeo-ok/-warn/-fail` je mit Text- UND Hintergrundvariante (WCAG AA).
- **KPI-Karten:** `.aeo-kpi-grid` (CSS Grid, `repeat(auto-fit, minmax(180px, 1fr))`), `.aeo-kpi` mit
  grosser Zahl, Label, optionalem Trend/Badge. Zahlen `font-variant-numeric: tabular-nums`.
- **Sektionen:** `details`/`summary` als Card-Look (Rahmen, Padding, Pfeil-Rotation), `.aeo-section`.
- **Tabellen:** `.aeo-table-wrap` (horizontaler Scroll auf schmal), `.aeo-table` mit Sticky-Header,
  Zebrastreifen dezent, `.mono` für technische Werte.
- **Pills:** `.aeo-pill--ok|--warn|--fail|--neutral` (Status, Checks ✅/❌ als Text-Pill statt Emoji-Layout).
- **Charts:** SVG-Linechart-Wrapper `.aeo-chart`, Stunden-Balken `.aeo-hour-row` als Grid-Bars,
  Donut/Stacked-Bar `.aeo-stackbar` mit Legende.
- **Empty-States:** `.aeo-empty` (Icon-Fläche, klare Aussage, optionaler CTA-Button).
- **Formulare:** `.aeo-form-row` (PDF Von/Bis inline, Claro-Buttons).
- **Responsive (Breakpoint 767px):** KPI-Grid 2-spaltig (darunter 1), Tabellen scrollbar mit
  Sticky-Erstspalte, Charts kleinere Höhe, Details full-width, Touch-Ziele ≥ 44px.
- **A11y:** `:focus-visible` Outlines, Kontraste AA, `summary` cursor pointer, Schriftskalierung stabil.

---

## P1 — ÜBERSICHT (inkl. Daten-Fix 228-vs-217)

**Audit-Befunde (12-Experten + Live-PROD-Check):**
- 🔴 Zahlentrugschluss: „Veröffentlicht 228" — real sind nur 217 live. 11 Nodes haben
  `moderation_state='published'` + `status=0` (nicht erreichbar). `getStats()` zählt Moderation,
  `getHubs()` zählt echten Status → zwei Sektionen widersprechen sich.
- 🟡 Fehlende Null-Checks `$stats[...]` (DashboardController Z.564 ff.).
- 🟡 JOIN in `getStats()` ohne `revision_id`/`langcode` (DashboardDataService Z.110).

**Daten-Fix (getStats + buildStatsTable):**
- `isPublished` muss ZUSÄTZLICH `status = 1` verlangen → „Live" = 217.
- Neue Kategorie „Veröffentlicht aber offline" = 11 (state=published + status=0) — ehrlich und
  handlungsleitend für Editoren.
- Zeilen: Gesamt 232 · Live 217 · Veröffentlicht-aber-offline 11 · Needs Review 1 · Entwurf 3 (Summe = 232 ✔).
- JOIN um `content_entity_revision_id = n.vid AND cms.langcode = n.langcode` ergänzen (nur wenn
  default_langcode-Filter konsistent bleibt — Read-Back-Zahlen MÜSSEN danach identisch sein).
- Null-Coalescing auf alle Stats-Keys.

**UI:** KPI-Grid (Gesamt / Live / Offline / Needs Review / Entwurf, Offline in Warn-Farbe) +
Status-Tabelle (pro Content-Type, aus `perContentType`).

**Akzeptanz:** Screenshot Desktop+Mobile; Read-Back: 232 = 217+11+1+3 gegen `drush sqlq`; Hubs-Summe = 217.

---

## P2 — SCORE-VERTEILUNG
- Audit: Null-Checks (F6); nur blog+faq gescored (32 von 217 Live) — Transparenz-Hinweis anzeigen.
- UI: gestapelte Verteilungs-Bar (grün/gelb/rot) + Legende + Ø-Badge (71,5) + „32 von 217 bewertet".
- Akzeptanz: Zahlen gegen `node__field_aeo_score` read-back.

## P3 — SHARE OF VOICE
- Audit: Count-0-Feature (keine Messdaten); stille Catch-Maskierung (F4): Fehler ≠ „keine Daten".
- UI: Empty-State „Noch keine Messdaten — ersten Messlauf starten" + CTA; Fehlerfall separat sichtbar.
- Akzeptanz: leerer Zustand + simulierter Fehlerpfad (Catch rendert Fehlerhinweis, nicht Empty-State).

## P4 — CRAWLER-AKTIVITÄT
- Audit: Count-0 (0 Anfragen/0 Tage) — Feature prüfen: Tracking aktiv? Sonst ehrlicher Empty-State.
- UI: Metrik-Karten + Empty-State mit Erklärung (Beta-Gate blockt Crawler → 0 ist korrekt, erklären).
- Akzeptanz: Zahlen read-back gegen Crawler-Log-Tabelle.

## P5 — LLM ANALYTICS
- Audit: Datenlage alt (2 Calls, Aug 2026) — Hinweis auf Datenalter; Null-Checks; Escaping ok (F6 widerlegt).
- UI: KPI-Reihe (Aufrufe/Token/Ø-Dauer) + Modell-Tabelle, Zeitstempel formatiert, Alter-Badge.
- Akzeptanz: Summen gegen `aeo_hub.llm_tracker`-Daten.

## P6 — KI-CHAT-ANALYSE (größte Sektion)
- Audit: Unescaped Kategorie im Business-Report (F2 Z.473) FIXEN; Race Conditions Refresh/Report-Keys
  (O9/O10) dokumentieren/fixen; „Statistische Zusammenfassung" statt LLM-Bericht = Fallback sichtbar machen.
- UI: KPI-Karten (Anfragen, Beantwortungsquote mit Ziel-70%-Balken, Ø-Antwortlänge, Token/Kosten),
  Liniendiagramm (30 Tage), Stunden-Balken, Top-Fragen + Wissenslücken als priorisierte Tabellen,
  Business-Bericht als Card mit Badge „LLM" / „Statistik-Fallback", PDF-Formular (Von/Bis) als Form-Row.
- Akzeptanz: Zahlen gegen `aeo_chat_log` read-back (11 Anfragen, 72,7 %); Screenshot beider Charts.

## P7 — NEUESTE INHALTE
- Audit: „Punktzahl 0" → „—" für unscorete Bundles (products/pages); Moderation-vs-Status-Transparenz
  (published-aber-offline in der Zeile markieren!); Null-Checks (F8, 13 Keys).
- UI: responsive Tabelle (11 Spalten → mobil Sticky-Erstspalte + Scroll), Status-Pills, Check-Spalten
  als kompakte Pills (JSON-LD/Answer/llms.txt/Sitemap), Score als farbiger Badge, Aktionsspalte.
- Akzeptanz: Screenshot Desktop+Mobile mit echten PROD-Daten (DEV-Dump); Punktzahl-Spalte zeigt „—".

## P8 — TEAM CHALLENGES
- Audit: stille Catches (F3) → Logging; KPI-Werte read-back (1 Challenge, 1 Credit).
- UI: KPI-Karten + Verwaltungs-Links als Buttons.
- Akzeptanz: Zahlen gegen Challenge-Entities.

## P9 — GESAMT-PRÜFUNG
- Screenshots ALLER Sektionen Desktop (1440) + Mobile (390), Vision-Kontrast-Check, Tabellen-Scroll auf
  390px, Fokus-Zustände, `drush cr` + frischer Reload ohne Cache-Artefakte.
- Konsistenz-Check: gleiche KPI-/Pill-/Tabellen-Sprache über alle 8 Sektionen.
- Danach: Deploy-Vorschlag an Philipp (1 Commit-Stack, CI grün, dann sein Go für Push).

---

## Sequenz-Übersicht

| Phase | Sektion | Besonderheit |
|---|---|---|
| P0 | Design-Grundlage | CSS-Tokens + Komponenten, Cache-Busting |
| P1 | Übersicht | 🔴 Zahlen-Fix (228→217+11) |
| P2 | Score-Verteilung | Transparenz „32 von 217 bewertet" |
| P3 | Share of Voice | Empty-State + Fehler-≠-Leer-Fix |
| P4 | Crawler-Aktivität | Empty-State + Tracking-Klärung |
| P5 | LLM Analytics | Datenalter-Badge |
| P6 | KI-Chat-Analyse | größte Sektion, Business-Report-Escaping-Fix |
| P7 | Neueste Inhalte | 11-Spalten-Tabelle responsive |
| P8 | Team Challenges | Catch-Logging |
| P9 | Gesamt | Desktop+Mobile-Abnahme |
