# Team-Onboarding & Redaktionsprozess — AEO Hub V2

**Projekt:** AEO Hub V2 (Drupal 11.4.7)  
**Website:** watercraft-fishing.com (Fishing/Köder-Shop + Hubs)  
**Zielgruppe:** Teammitglieder (Redakteure/Autoren)  
**Termin:** 15.10.2026  
**Status:** Konzept (keine Code-Änderungen)

---

## 1. Ist-Stand-Analyse (Codebase)

### Content-Types

| Typ | Maschinenname | Beschreibung |
|---|---|---|
| Blog | `blog` | AEO-optimierte Artikel & Beiträge |
| Autor | `autor` | AEO-optimierte Autorenprofile mit Person-Schema |
| FAQ | `faq` | FAQ-Einträge |
| Product | `product` | Shop-Produkte (Shopify-Import) |

### Blog-Felder (für Redakteure relevant)

| Feld | Typ | Pflicht | Beschreibung |
|---|---|---|---|
| `title` | Text (string) | ✅ | Titel |
| `body` | Text (formatted, long) | ❌ | Artikel-Inhalt |
| `field_image` | Image (5 MB, 3000×3000) | ❌ | Beitragsbild |
| `field_og_image` | Image | ❌ | Open Graph Bild |
| `field_tags` | Term Reference (Vokabular: tags) | ❌ | Schlagworte |
| `field_hub_reference` | Entity Reference (AEO Hub) | ✅ **Pflicht** | Hub-Zuordnung |
| `field_product_reference` | Entity Reference (Product) | ❌ | Produkt einbetten |
| `field_autor_reference` | Entity Reference (Autor) | ❌ | Autor des Artikels |
| `field_faq_items` | Paragraphs (faq_item) | ❌ | Eingebettete FAQs |
| `field_aeo_answer` | Text (long) | ❌ | Generierte AEO Answer |
| `field_aeo_score` | Integer (0–100) | ❌ | AEO-Score |

### Autor-Felder (für Autorenprofil relevant)

| Feld | Typ | Beschreibung |
|---|---|---|
| `title` | Text (string) | Name / Künstlername |
| `field_autor_bio` | Text (long) | Biografie-Beschreibung |
| `field_autor_image` | Image | Profilbild |
| `field_autor_social_instagram` | Link | Instagram-URL |
| `field_autor_social_twitter` | Link | X/Twitter-URL |
| `field_autor_social_facebook` | Link | Facebook-URL |
| `field_autor_social_youtube` | Link | YouTube-URL |
| `field_autor_social_tiktok` | Link | TikTok-URL |
| `field_autor_social_linkedin` | Link | LinkedIn-URL |
| `field_og_image` | Image | OG Image |
| `field_aeo_answer` | Text (long) | Generierte AEO Answer |
| `field_hub_reference` | Entity Reference (AEO Hub) | Hub-Zuordnung |

### Rollen

| Rolle | Maschinenname | Beschreibung |
|---|---|---|
| Administrator | `administrator` | Vollzugriff |
| Redakteur | `content_editor` | Inhalte erstellen/bearbeiten, AEO-Score, Dashboard |
| Influencer | `influencer` | Blog/FAQ erstellen (eigene), Basic-HTML |
| Authenticated | `authenticated` | Standard |
| Anonymous | `anonymous` | Öffentlich |

### Editorial Workflow

```
Entwurf (draft) ──→ Needs Review ──→ Veröffentlicht (published)
     ↑                    ↑
     └── Draft → Needs Review (Redakteur)
     └── Needs Review → Draft (Redakteur, zurückholen)
```

- **Redakteur** (`content_editor`) kann: `draft_needs_review`, `needs_review_draft`
- **Redakteur** hat **kein** `needs_review_published` — das ist dem Admin vorbehalten
- Blog, Article, Video, FAQ, HowTo, Event sind im Workflow

### Bestehendes Teamer-Dashboard (`/admin/teamer`)

- KPI-Karten: Meine Beiträge, Veröffentlicht, Ø AEO-Score
- Challenges & Credits-Sektion
- Aktionen: + Neuer Blog-Artikel, Mein Profil (erstellen/bearbeiten), Alle meine Inhalte
- Tabelle mit Score-Faktoren (Antwort, Struktur, Lesbarkeit, KI)
- ✅ Existiert bereits, muss nur genutzt werden

### KI-Infrastruktur (für QA-Gate nutzbar)

- `LlmClientInterface.chat(messages, options)` — OpenAI-kompatibel
- `LiveScoreService.analyze(title, body, type)` — DeepSeek, gibt Score/Level/Strengths/Improvements
- `ChatAnalyticsService` — Nutzt LLM für Business-Reports
- `GeminiFreeClient` — Kostenlose Gemini-Alternative (optional)
- Berechtigungen: `use aeo live score`, `use aeo answer generator`

---

## 2. Onboarding-Ablauf 15.10.

### 2.1 Account-Erstellung (vorbereitet durch Admin)

**Rolle:** `content_editor` (Redakteur) — bestehend, einsatzbereit.

**Auszustattende Berechtigungen der Rolle (bereits konfiguriert):**
- Blog, Autor, FAQ, Article, Video: create/edit own
- AEO-Answer-Generator, Live-Score nutzen
- Teamer-Dashboard aufrufen
- Editorial-Workflow: Draft ↔ Needs Review

**Vorbereitung (vor dem 15.10.):**

1. **User-Accounts anlegen** (Admin):
   - Für jedes Teammitglied: E-Mail, Benutzername, Passwort (temporär)
   - Rolle `content_editor` zuweisen
   - E-Mail-Benachrichtigung mit Link zum Login

2. **Einstiegsdokument bereitlegen:**
   - Link zum Teamer-Dashboard (`/admin/teamer`)
   - Kurzanleitung PDF/Page (1 Seite) mit Screenshots

### 2.2 Erste Schritte (Day 1, 15.10.)

| Schritt | Wer | Wie |
|---|---|---|
| 1. Login | Teammitglied | `/user/login` → eigenes Passwort setzen |
| 2. Dashboard | Teammitglied | `/admin/teamer` → KPI + Aktionen sichtbar |
| 3. Profil erstellen | Teammitglied | „Mein Profil erstellen" (Autor-Node) |
| 4. Ersten Artikel | Teammitglied | „+ Neuer Blog-Artikel" |

### 2.3 Autorenprofil-Aufgabe

**Aufgabe für jedes Teammitglied (Day 1):** Ein Autorenprofil (Autor-Node) erstellen.

**Pflichtfelder:**
- **Name** (`title`) — Realname oder Angel-Pseudonym
- **Biografie** (`field_autor_bio`) — 2–5 Sätze: Wer bin ich? Seit wann angle ich? Was ist mein Spezialgebiet? (z. B. Karpfen, Raubfisch, Meeresangeln)
- **Profilbild** (`field_autor_image`) — Portraitfoto (min. 400×400 px, JPG/PNG)

**Optionale Felder (werden empfohlen):**
- Sozial-Media-Profile (Instagram, YouTube, TikTok, etc.) — Link-URLs
- Fachgebiete → über `field_tags` (sobald implementiert) oder in der Bio nennen

**Abnahme-Prozess:**
1. Teammitglied erstellt Autor-Node → bleibt **Entwurf**
2. Teammitglied wechselt Status auf **Needs Review** (im Moderation-Widget)
3. Admin/Projektleitung prüft:
   - Bio sinnvoll? (kein Lorem Ipsum, kein Spam)
   - Bild ok? (keine Urheberrechtsverletzung, angemessen)
4. Admin setzt auf **Veröffentlicht**
5. ✅ Autorenprofil ist live

**Wer prüft?** — Der Projektleiter (Admin-Rolle, aktuell 1 Person) prüft alle Autorenprofile. Bei 3–4 Personen = max. 15 Min. Aufwand.

### 2.4 Incentive-Optionen fürs Autorenprofil

**Option A: „Angelschein-Gutschein" (Niedriger Aufwand, Mittlerer Nutzen)**
- **Beschreibung:** Jeder Redakteur, der bis 22.10. ein vollständiges Profil (Bio + Bild) abgibt, erhält einen 25 €-Gutschein für wasseraffine Produkte (Amazon, Decathlon, lokaler Angelladen).
- **Aufwand:** 15 Min. (Gutschein-Codes besorgen/erstellen)
- **Nutzen:** Einfach, sofort wirksam, geringe Kosten
- **Nachteil:** Kein Bezug zur Website, kein Dauereffekt

**Option B: „Redakteurs-Rabattcode" (Mittlerer Aufwand, Hoher Nutzen)**
- **Beschreibung:** Persönlicher 15 %-Rabattcode für watercraft-fishing.com, gültig 6 Monate. Code wird im Autorenprofil eingeblendet, sodass der Redakteur ihn sieht.
- **Aufwand:** 1 Std. (Rabattcode-Anlage im Shop, Integration ins Profil-Display)
- **Nutzen:** Fördert Eigenumsatz auf der Plattform, schafft Verbundenheit, wiederkehrender Kaufanreiz
- **Nachteil:** Erfordert Shopify/Rabatt-Coupon-Anlage (besteht bereits über Shopify-Integration)

**Option C: „Exklusiv-Content & Produkttester-Status" (Höherer Aufwand, Höchster Nutzen)**
- **Beschreibung:** Redakteure mit vollständigem Profil werden zum „Watercraft-Produkttester" — erhalten kostenlose Muster neuer Köder/Montagen vor Marktstart, exklusive Einblicke in Produktentwicklung.
- **Aufwand:** 2–3 Std. (Logistik: Adressen-Sammlung, Produktauswahl, Versand)
- **Nutzen:** Hochwertiger Content entsteht (Testberichte = SEO-Gold), starke Bindung, intrinsische Motivation
- **Nachteil:** Laufende Kosten (Produktmuster), Koordinationsaufwand

**Empfehlung:** Kombination aus **B + C** — Rabattcode als Sofort-Incentive, Produkttester-Status als Motivation für Quality-Content. Option A nur, wenn Budget für externe Gutscheine vorhanden ist.

---

## 3. Redaktionsprozess (Berichte/Artikel schreiben)

### 3.1 Formular & Felder

Redakteure nutzen das **Blog-Node-Formular** (`/node/add/blog`):

| Schritt | Feld | Hinweis |
|---|---|---|
| 1 | **Titel** (`title`) | Prägnant, Keyword-relevant (z. B. „Grundbleivorfach-Montage für Karpfen 2026") |
| 2 | **Hub** (`field_hub_reference`) | ❗ **Pflicht** — Hub auswählen (z. B. „Karpfenangeln", „Spinnfischen") |
| 3 | **Body** (`body`) | Fließtext mit Überschriften (`<h2>`, `<h3>`), Listen, Absätzen |
| 4 | **Bild** (`field_image`) | Beitragsbild (max. 5 MB, 3000×3000 px) |
| 5 | **Tags** (`field_tags`) | 1–3 Schlagworte aus dem Vokabular |
| 6 | **Autor** (`field_autor_reference`) | Eigenes Profil auswählen (sobald erstellt) |
| 7 | **Produkt einbetten** (`field_product_reference`) | Optional: Shop-Produkt referenzieren |
| 8 | **FAQs** (`field_faq_items`) | Optional: FAQ-Paragraphen hinzufügen |
| 9 | **AEO Answer** (`field_aeo_answer`) | Optional: KI-generierte Kurzantwort („use aeo answer generator") |
| 10 | **Speichern + Status** | Entwurf speichern → später auf „Needs Review" |

### 3.2 Vorgaben & Styleguide (für Redakteure)

- **Ton:** Sachlich-fachlich, aber zugänglich (Freizeitangler, nicht Biologen)
- **Länge:** 800–2.500 Wörter pro Artikel
- **Struktur:** Einleitung → 2–5 Unterabschnitte mit `<h2>` → Fazit
- **Bilder:** Mindestens 1 Bild pro Artikel, Alt-Text ausfüllen
- **Links:** Auf Produkte und verwandte Artikel verlinken (interne Verlinkung)
- **Kein Copy & Paste:** Einmaliger Content (Duplicate-Content-Strafen vermeiden)

### 3.3 QA-Gate + Freigabe + Veröffentlichung

**Status-Kette im Editorial Workflow:**

```
┌─────────────────────────────────────────────────────┐
│  Entwurf (draft)                                    │
│  → Redakteur schreibt, speichert, hat Live-Score    │
└─────────────────────┬───────────────────────────────┘
                      ↓
┌─────────────────────────────────────────────────────┐
│  Needs Review                                        │
│  → Redakteur wechselt Status (draft→needs_review)    │
│  → Automatische KI-Prüfung (optional)                │
│  → Admin/Redaktionsleitung prüft                     │
└─────────────────────┬───────────────────────────────┘
                      ↓
┌─────────────────────────────────────────────────────┐
│  Veröffentlicht (published)                           │
│  → Admin setzt auf published                         │
│  → Content ist live auf watercraft-fishing.com       │
└─────────────────────────────────────────────────────┘
```

- **Redakteur** kann eigene Artikel _nicht_ selbst veröffentlichen → Qualitätskontrolle
- **Rückholen:** Redakteur kann „Needs Review → Draft" setzen, um Nachbesserungen zu machen

---

## 4. Qualitätssicherung ohne Kontrollaufwand

### 4.1 KI-Prüfung (automatisch im Hintergrund)

**Ziel:** Redakteure bekommen direktes Feedback, bevor sie auf „Needs Review" schalten — ohne dass ein Mensch prüfen muss.

**Vorschlag: Live-Score-Integration (bestehend)**

Der bestehende `LiveScoreService` (DeepSeek-API) analysiert Titel + Body + Content-Type und gibt:
- Score (0–100)
- Level (green/yellow/red)
- Stärken (z. B. „Gute Struktur mit Überschriften")
- Verbesserungen (z. B. „Bild fehlt", „Keywords könnten prominenter sein")

**Wie der Redakteur es sieht:**
- Auf der **Artikel-Bearbeiten-Seite** → Button/Widget „AEO-Score prüfen"
- Nach Klick: Score + Ampelfarbe + konkrete Verbesserungsvorschläge
- Wahlweise: **Automatisch nach Speichern** (AJAX-Call beim Node-Save)

**Wie der Admin es sieht:**
- Auf dem **Teamer-Dashboard** (`/admin/teamer`) ist der Score pro Artikel sichtbar (ROT/GELB/GRÜN)
- Alle Artikel mit Score < 40 sind rot markiert → Admin erkennt sofort Qualitätsmängel
- **Kein manuelles Review nötig** — Admin kann nach Score-Liste priorisieren

### 4.2 Zusätzliche KI-Checks (niedriger Aufwand)

| Check | Beschreibung | Implementierung |
|---|---|---|
| **Rechtschreibung** | Automatischer Browser-Check (HTML5 `spellcheck`) + optional Editor-Plugin (CKEditor5 spellcheck) | 0 Aufwand (Browser-Feature) |
| **Bild-Qualität** | `field_image` vorhanden? → Wenn leer → Warnung im Widget | Einfache PHP-Prüfung |
| **Länge** | Body-Zeichen ≤ 200? → „Artikel ist zu kurz" | Einfache PHP-Prüfung |
| **Autor-Referenz** | `field_autor_reference` gesetzt? → Wenn nicht → Warnung | Einfache PHP-Prüfung |
| **Duplikat-Warnung** | Ähnlicher Titel existiert? → Hinweis | Optional (kostet LLM-Aufruf) |

### 4.3 Was Admin sieht (ohne Mehraufwand)

- **Dashboard** (`/admin/aeo/dashboard`) — Gesamtübersicht aller Scores
- **Content-Übersicht** (`/admin/content`) — Filter auf Blog, Status, Autor
- **Teamer-Dashboard** jedes Redakteurs einsehbar (falls Admin sich als User ausgibt)
- **E-Mail-Benachrichtigung** wenn ein Artikel auf „Needs Review" gesetzt wird (Drupal-Standard-Feature via `content_moderation`)

### 4.4 Prüf-Raster für Admin (bei Needs Review)

| Kriterium | Prüfung | Automatisierbar? |
|---|---|---|
| Rechtschreibung | Browser-Check reicht | ✅ Ja |
| Bilder vorhanden | Live-Score erkennt Fehlen | ✅ Ja |
| Struktur (h2/h3) | Live-Score erkennt | ✅ Ja |
| Interne Links | Manuelle Stichprobe | ❌ Nein |
| Einzigartigkeit | Manuelle Prüfung | ❌ Nein |
| Fachliche Korrektheit | Manuelle Prüfung (nur Admin) | ❌ Nein (KI-Halluzination) |

**Fazit:** ~80 % der Qualitätsprüfung automatisierbar, der Rest erfordert 5–10 Minuten Admin-Zeit pro Artikel.

---

## 5. Konkreter Tagesplan — 15.10.2026

### Zeitplan

| Zeit | Dauer | Wer | Was |
|---|---|---|---|
| **09:00–09:15** | 15 Min. | Alle | **Kickoff** im Meet/Teams/Chat: Vorstellung, Ziel des Tages, was ist AEO Hub? |
| **09:15–09:30** | 15 Min. | Admin | **Account-Übergabe:** Zugangsdaten an Teammitglieder, Login-Link |
| **09:30–09:45** | 15 Min. | Alle | **Erster Login** + Passwort ändern, Dashboard erkunden (`/admin/teamer`) |
| **09:45–09:50** | 5 Min. | Admin | **Aufgabe 1 vorstellen:** Autorenprofil anlegen (Bio + Bild + Soziale Links) |
| **09:50–10:20** | 30 Min. | Redakteure | **Autorenprofil erstellen** (eigenständig) |
| **10:20–10:35** | 15 Min. | Admin | **Abnahme Runde 1:** Profile checken, auf „published" setzen oder Feedback geben |
| **10:35–10:45** | 10 Min. | Alle | ☕ **Pause** |
| **10:45–10:50** | 5 Min. | Admin | **Aufgabe 2 vorstellen:** Ersten Blog-Artikel schreiben (Thema: Fachgebiet des Redakteurs, z. B. „Meine Top 5 Karpfenköder 2026") |
| **10:50–11:00** | 10 Min. | Admin | **Kurze Schulung:** Blog-Formular, Pflichtfelder (Hub!), AEO-Score-Button, Status-Wechsel |
| **11:00–12:00** | 60 Min. | Redakteure | **Schreibzeit:** Erster Artikel (Entwurf) |
| **12:00–12:30** | 30 Min. | Alle | 🌮 **Mittagspause** |
| **12:30–13:00** | 30 Min. | Redakteure | **Artikel fertigstellen:** KI-Score prüfen, überarbeiten, auf „Needs Review" setzen |
| **13:00–13:30** | 30 Min. | Admin | **Abnahme Runde 2:** Artikel prüfen, freigeben (published) |
| **13:30–13:40** | 10 Min. | Alle | **Abschluss:** Nächste Schritte, Redaktionsplan für Woche 2, Fragen |

### Gesamtzeit pro Person

- **Redakteur:** ~3,5 Std. (inkl. Pausen) — danach ist der erste Artikel live
- **Admin/Projektleitung:** ~4 Std. (Account-Vorbereitung + Betreuung + Abnahme)

### Nachbereitung (Restwoche 15.–18.10.)

- **Journal** (optional): Zweiter Artikel (anderes Thema), Erfahrungen sammeln
- **Redaktionsplan** für KW43–47 (Inhalte für die kommenden Wochen planen)
- **Incentive-Auslösung:** Rabattcodes generieren, Produkttester-Liste aufsetzen

---

## 6. Risiken & Massnahmen

| Risiko | Wahrscheinlichkeit | Massnahme |
|---|---|---|
| Redakteur findet Dashboard nicht | Niedrig | Direktlink in E-Mail, Lesezeichen setzen im Kickoff |
| Passwort-Probleme beim Login | Mittel | Admin hat Reset-Recht, Ersatz-Zugang bereithalten |
| Hub-Auswahl unklar (field_hub_reference) | Mittel | Im Kickoff erklären, „Watercraft Fishing" als Default-Hub |
| Bild zu gross (5 MB Limit) | Niedrig | Im Kickoff erwähnen, Tool-Empfehlung (irfanview, squoosh.app) |
| Rechtschreibfehler im Live-Artikel | Mittel | Autom. Browser-Check + Admin-Schnellprüfung vor Publish |
| Redakteur möchte eigenen Artikel nicht veröffentlichen (Scham) | Niedrig | Empathisch ermutigen: „Erstversion muss nicht perfekt sein" |
| KI-Score wird als „zu streng" empfunden | Mittel | Erklären: Score ist Orientierung, nicht Zensur; Admin-Entscheid geht vor |

---

## 7. Zusammenfassung der empfohlenen Incitive-Optionen

| Option | Aufwand (Admin) | Wirkung | Empfehlung |
|---|---|---|---|
| A: Gutschein 25 € | 15 Min. | Kurzfristig, neutral | ❌ Nur Backup |
| **B: Rabattcode 15 %** | **1 Std.** | **Mittelfristig, Plattformbindung** | **✅ Ja** |
| **C: Produkttester-Status** | **2–3 Std.** | **Langfristig, hochwertiger Content** | **✅ Ja** |

**Empfehlung:** B (sofort) + C (ab KW44, wenn mehrere Artikel veröffentlicht wurden).