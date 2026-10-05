# Tags komplett: Drupal-Taxonomy, Tag-Journey & AEO-Score — Plan v2 (Ende-zu-Ende)

> **For Hermes:** Plan-Modus. Umsetzung erst nach Freigabe, dann via OpenCode (FE: V4-Flash `--variant max`, PHP/DI: MiMo v2.5-Pro), sequenziell, Commits erst nach Re-Audit NULL. Neue Seiten IMMER über Stitch (Projekt `16842567795337446767`, Design-System `assets/c905674f15ef4b7cb5d8d253769e35d6`) + User-Abnahme.

**Goal:** Durchgängiges Tag-System: Tags im Artikel (klickbar) → gestaltete Tag-Themenseite → Artikel-Rundflug, SEO/GEO-sauber, + AEO-Score-Punkt „Tags gesetzt". Ausgelegt auf **~50 Beiträge** (10 live + 40 in Vorbereitung).

**Architecture:** Bestehendes `field_tags` (entity_reference → Taxonomy `tags`) wird durchgängig: Preprocess → SDC-Chips (Links) → Tag-Themenseite (View + Stitch-Design) → SEO-Layer (index/noindex-Regel, Sitemap, JSON-LD) → ScoreCalculator-Faktor.

**Tech Stack:** Drupal 11.4.7, SDC (aeo_theme), Views, PHPUnit (`ScoreCalculatorTest`), Stitch-MCP, ggf. Pathauto (Check P1).

---

## DIE JOURNEY (Kernanfrage: „was passiert wenn jemand auf einen Tag klickt")

**1. Leser im Blogartikel** → unter der Meta-Zeile (Kategorie/Datum) stehen Tag-Chips (max. 5): graues Chip-Label, Hover grün/underline. Jeder Chip = Link.

**2. Klick Chip „Köderwahl"** → **Tag-Themenseite** `/thema/koederwahl`:
- Breadcrumb: `Startseite / Themen / Köderwahl`
- H1 = Tag-Name (Bebas, Stitch-Design, Weißraum/editorial)
- **Themen-Intro** (40–70 Wörter, redaktionell gepflegt = GEO-Regel) — pro Tag im Term-Feld `field_tag_intro`; Fallback: „Alle Beiträge zum Thema X"
- **Beitrags-Grid** = gleiche Karten wie Blog-Übersicht (Bild, Titel, Datum, Teaser, Tags), **12 pro Seite + Pagination**
- **„Weitere Themen"** = Chip-Leiste der anderen Tags (≥2 Beiträge) = Cross-Navigation
- CTA: „Alle Beiträge" → `/blog`
- SEO: Title „Köderwahl – Themenübersicht | WATERCRAFT", canonical self, JSON-LD `CollectionPage` + `BreadcrumbList`

**3. Klick auf Karte** → Blogartikel → wieder Tag-Chips → Zyklus (Verweildauer + Crawl-Loops).

**Sonderfälle (alle definiert):**
- **0 Beiträge:** Redaktionsregel = Tag nicht anlegen. Guard: „Noch keine Beiträge geplant" + „Weiter zu allen Themen".
- **Genau 1 Beitrag:** rendert normal, aber **`noindex, follow`** (dünn, nicht im Index; Links wirken weiter).
- **≥2 Beiträge:** index + Sitemap-Eintrag.
- **Unbekannter/gelöschter Tag:** Core-404.
- **Mobile:** 1-spaltiges Grid, Chip-Leiste bricht um — Vision-QA-Pflicht.
- **i18n:** Terme translatable (D11), URLs mit Sprach-Prefix (`/de/thema/…`); DE-first, EN parallel pflegbar.

---

## BEKANNTER STAND (Fakten PROD `9715480db12`)

- `field_tags` existiert; genutzt nur für Kategorie-Chip (1. Tag) + Video-Tags (ohne Links). Blog-DETAIL zeigt keine Tags.
- DB: **0 Terms, 0 getaggte Nodes** · 20 `field_aeo_score` · Typen: product 166, blog 10, page 9, faq 5, promotion 3, autor 1
- Score: `aeo_analytics/src/Service/ScoreCalculator.php::calculateNodeScore()` → Faktor = `{name, label, score, max, weight, tips}` via `evaluateXxx()`+`buildTips()`; Unit-Tests vorhanden. Persistenz `field_aeo_score` = P4-Check (wer schreibt es).
- Shopify-Rohdaten: `field_shopify_product_type` (20 Werte, fragmentiert „Boilie/Boilies"), `field_shopify_tags` (Serien+Marke) — NICHT als Blog-Tags übernehmen (Abgrenzung: Serien = Kollektionen).
- Doppelte Blog-Nodes: „Karpfenangeln im Winter" ×2, „Köderwahl" ×2 (Sammelfrage 199).

## TAG-LISTE v2 (14 — zur Freigabe)

**A Köder & Sortiment:** Boilies · Pop-Ups · Pellets · Partikel & Tigernüsse · Futter & Stick Mix · Liquids & Aromen · Tackle · Bekleidung
**B Angelwissen:** Köderwahl · Winterangeln · Boilies nach Jahreszeit · Gewässer & Reise · Köder-Zubereitung · Karpfenangeln-Grundlagen

---

## P1 — Basis (Tech + Redaktions-Rahmen)

1. **Module-Check (read-only):** pathauto? metatag? Core-View „Taxonomy term"? → URL-Muster: `/thema/{term}` (pathauto) ODER View-Path `/thema/{name}`.
2. **Vokabular belegen** (das von `field_tags` referenzierte, Standard `tags`) + Feld-Widget prüfen (Tags-Autocomplete = neue Terms im Form?).
3. **14 Terms anlegen** + Feld `field_tag_intro` (string_long) an taxonomy_term für GEO-Intros. Config-DB-Hinweis: manuell beide Umgebungen (Lektion cardinality 04.10.).
4. **Redaktionsregel** dokumentieren: max. 5 Tags/Beitrag, nur Kern-Liste, neuer Tag nur bei ≥2 geplanten Beiträgen.

## P2 — Journey-Frontend (Stitch-Design + Build)

1. **Stitch-Screen „Tag-Themenseite"** (Basis = Blog-Übersichts-Design) → Vision → **Freigabe Philipp** (Stitch = QUELLE).
2. **View „Themen"** (Page): Filter taxonomy term, Argument term, Grid = bestehende Blog-Karten-Component (DRY), Pager 12.
3. **Templates:** `templates/views/views-view--themen.html.twig` (+ ggf. `page--taxonomy-term.html.twig`): Breadcrumb, H1, Intro-Fallback, „Weitere Themen"-Chips, CTA.
4. **Chips im Artikel:** Preprocess `preprocess_node__blog` → `tags: [{label, url}]` (mit `$term->toUrl()`); `article.component.yml` (Prop `tags: type: [array, 'null']`), `article.twig`, `article.css` (Chip-Links `#316b00`, hover), `node--blog.html.twig` Übergabe.
5. Optional: Video-Cards-Tags ebenfalls verlinken.

## P3 — SEO/GEO-Layer

1. **Index-Regel dynamisch:** `<2 Beiträge` → `noindex, follow`; `≥2` → index (Template/Preprocess oder metatag).
2. **Sitemap:** `aeo_hub/src/Service/SitemapGenerator.php` erweitern (Tag-Seiten ≥2 Beiträge).
3. **JSON-LD:** `JsonLdGenerator` → `CollectionPage` + `BreadcrumbList` auf Tag-Seiten; Artikel `keywords` = Tag-Labels.
4. Metatags pro Tag-Seite (Description = Intro-Fallback).
5. Optional (YAGNI-Check): `LlmsTxtGenerator` Themen-Block.

## P4 — AEO-Score-Faktor „Tags" (TDD)

1. Persistenz-Check: `grep -rn "field_aeo_score"` → wer schreibt das Feld → dort neuen Faktor mitwirken lassen.
2. Failing Test (`aeo_analytics/tests/src/Unit/ScoreCalculatorTest.php`): Node MIT Tags → `tags`-Faktor > 0; OHNE → 0 + Tipp „Tags setzen".
3. `evaluateTags()` + factors-Eintrag `name: tags, label: 'Tags', max: 8, weight: 8` (Gewicht = Vorschlag zur Freigabe) + `buildTips()`.
4. Tests grün → Neuberechnung (`aeo:score-bulk` als Kontrolle) → Dashboard-Verteilung aktualisiert sich.

## P5 — Redaktions-Batch (40 Beiträge in der Hinterhand)

Pro Beitrag Checkliste (~3 Min):
- [ ] Tags gesetzt (1–5 aus Kern-Liste)
- [ ] ≥1 Produkt verknüpft (`field_product_reference` → `mentions`-Kette steht seit 04.10.)
- [ ] `field_aeo_answer` belegt (Answer-First)
- [ ] Score ≥ 70 (aeo:score-Check)
VORHER: Blog-Doppel (199) löschen (2 doppelte Nodes = Doppel-Index).

## P6 — Journey-Verifikation + Commits

1. **E2E-Clickthrough (Browser):** Chip → Tag-Themenseite → Karte → Artikel → Chip — Desktop + **Mobile (Vision-QA)**
2. Sonderfälle: 1-Beitrag-Tag = `noindex` im Quelltext belegen; unbekannter Tag = 404
3. Sitemap-Eintrag + robots-Verhalten belegen
4. Re-Audit NULL → Commits: `tags: journey frontend` · `tags: seo layer` · `aeo-analytics: score factor tags` (+tests)

---

## Offene Entscheidungen (Philipp)

1. **URL-Muster:** `/thema/koederwahl` (Vorschlag) vs. `/tags/köderwahl`
2. **Gewicht „Tags" = 8 Punkte** im Score ok?
3. **Tag-Liste (14)** final OK?
4. **14 Intro-Texte** (40–70 Wörter): ich schreibe → gesammelt oder einzeln freigeben?

## Risiken

- Taxonomy/Field-Config DB-only (kein config/sync) → Deploy manuell dokumentieren
- 40-Beitrag-Batch ohne Gate → Tag-Müll → P5-Checkliste + Score ≥ 70 als Qualitätstor
- Tag-Duplikate („Boilie/Boilies" wie bei Shopify) → Redaktionsregel + Autocomplete zeigt bestehende Terms zuerst

## Kriterien/Abnahme (Philipp)

- [ ] Chip-Klick führt zur Themenseite, Rundflug zurück zum Artikel funktioniert (Desktop + Mobile)
- [ ] Themenseite = gestaltet (Stitch), mit Intro, Grid, Pagination, „Weitere Themen"
- [ ] 1-Beitrag-Tags = noindex, ≥2 = index + Sitemap
- [ ] AEO Score enthält „Tags gesetzt ja/nein" (Widget + Tipp)
- [ ] Vision-QA grün, Commits erst nach Re-Audit NULL
