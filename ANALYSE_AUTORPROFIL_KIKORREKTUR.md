# Machbarkeits-Analyse: Autorenprofil & KI-Rechtschreibprüfung (AEO Hub V2)

Projekt: **AEO Hub V2** (Drupal 11.4.7)
Stand: 06.10.2026
Autor: Hermes Subagent (DeepSeek v4 Flash)

---

## A) Autorenprofil-Feature

### 1. IST-Zustand: Was existiert bereits?

**Content-Type `autor` ist vollständig implementiert.**

| Bereich | Status | Details |
|---|---|---|
| Content-Type `autor` | ✅ Fertig | `node.type.autor.yml` — Deskription: "Autor-Content-Type für AEO-optimierte Autorenprofile mit Person-Schema." |
| Profilbild (`field_autor_image`) | ✅ Fertig | Image-Feld, Datei-Upload png/gif/jpg/jpeg/webp |
| Bio (`field_autor_bio`) | ✅ Fertig | text_long (plain text, kein Editor) |
| Social Links (6 Plattformen) | ✅ Fertig | Facebook, Instagram, LinkedIn, TikTok, Twitter/X, YouTube — je link-Feld |
| AEO-Antwort (`field_aeo_answer`) | ✅ Fertig | String long (für KI-Exzerpt) |
| Hub-Zuordnung (`field_hub_reference`) | ✅ Fertig | Auch vorhanden |
| Rolle (`field_autor_rolle`) | ⚠️ Im Template referenziert | `node--autor--full.html.twig` verwendet `content.field_autor_rolle`, aber **keine Feld-Konfiguration** in `config/sync/field.field.node.autor.*.yml` gefunden — vermutlich noch nicht deployed oder gelöscht |
| Blog-Verbindung | ✅ Fertig | `field_autor_reference` (entity_reference) auf Blog-Content-Type |
| Autoren-Detailseite | ✅ Fertig | `node--autor--full.html.twig` (2-Spalten-Layout: Bild 40%/Content 60%, Bio, Social-Chips) |
| Autoren-Übersicht `/autoren` | ✅ Fertig | `views.view.autoren.yml` — View mit Page-Display unter Pfad `/autoren`, im Hauptmenü als "Team" |
| Autoren-Card-SDC | ✅ Fertig | `aeo_theme:autor-card` SDC + `aeo_theme_build_autor_item()` Preprocess |
| JSON-LD Person-Schema | ✅ Fertig | `JsonLdGenerator.php` (Zeilen 251–392) — volles Person-Schema aus Autor-Node |
| Artikel-des-Autors-Block | ✅ Fertig | `views.view.autor_articles.yml` — Block auf Autor-Detailseite |
| **Pathauto-Pattern** | ❌ Fehlt | Kein `pathauto.pattern.autor.yml` gefunden — Autor-Nodes haben vermutlich keinen sprechenden URL-Pfad |

### 2. Was sieht der Leser aktuell am Blog-Artikel?

Die Blog-Detailseite (`node--blog.html.twig`) rendert via `aeo_theme:article` SDC. Der Preprocess-Hook `aeo_theme_preprocess_node__blog` (aeo_theme.theme, Zeilen 50–69) extrahiert:

```php
// Aus aeo_theme.theme, Zeile 53-69 (gekürzt)
$variables['author_name'] = '';
$variables['author_image'] = '';
if ($node->hasField('field_autor_reference') && !$node->get('field_autor_reference')->isEmpty()) {
    $author = $node->get('field_autor_reference')->entity;
    if ($author instanceof NodeInterface) {
        $variables['author_name'] = $author->label();
        // + author_image aus field_autor_image
    }
}
```

→ **Autor-Name + Autor-Bild** werden in der article-SDC dargestellt. Es gibt **bereits eine Author-Box** im Blog-Template — allerdings nur mit Name und Bild. Eine ausführliche Bio, Social-Links oder Fachgebiet werden NICHT in der Blog-Article-SDC übergeben (nur `author_name` und `author_image`).

Im Formular (`core.entity_form_display.node.blog.default.yml`): `field_autor_reference` ist ein Entity-Reference-Autocomplete-Feld auf `autor`-Nodes.

### 3. Optionen im Vergleich

#### Option 1: Drupal-User-Profil erweitern

| Aspekt | Bewertung |
|---|---|
| **Konzept** | Die bestehenden `field_autor_*` vom autor-Node auf das Drupal-User-Entity (`user`) übertragen: Bio, Profilbild, Social-Links als User-Felder. Blog-Artikel referenzieren dann `uid` (den Drupal-User) statt `field_autor_reference`. |
| **Aufwand** | **Mittel-Hoch (3–5 Tage).** User-Felder anlegen (etwa 10 Felder analog zum autor-Node). Form-Display einrichten. Die bestehende `field_autor_reference` auf Blog/Article müsste durch eine User-Referenz ersetzt werden. Der Preprocess (`aeo_theme_preprocess_node__blog`) müsste umgebaut werden (von Node-Referenz auf User-Referenz). Die bestehenden autor-Nodes müssten migriert werden. Der JSON-LD-Generator müsste angepasst werden. |
| **Wartung** | **Höher.** User-Konten sind sensible Entitäten (Passwort, Rollen). CMS-Redakteure bekommen Drupal-User (muss gemanaged werden). Die Trennung "Autor als Redakteur ≠ Autor als Person" ist aufgehoben. |
| **Vorteil** | Drupal-User haben von Haus aus `uid` als Autor — kein extra Referenz-Feld nötig. |
| **Nachteil** | Brüche: Bestehende autor-Nodes (nid 98 auf PROD) + alle Blog-Referenzen müssen migriert werden. User-Felder mischen Authentifizierung und Autorenprofil — nicht empfehlenswert. |

**Fazit: Nicht empfohlen.** Die User-Entität sollte Autorisierung/Authentifizierung bleiben, nicht als CMS-Profil zweckentfremdet werden.

#### Option 2: Bestehenden autor-Node-Typ ausbauen ✅ **(EMPFOHLEN)**

| Aspekt | Bewertung |
|---|---|
| **Konzept** | Der bestehende `autor`-Content-Type (voll implementiert, siehe oben) wird genutzt. Fehlende Felder ergänzen (`field_autor_rolle` deployen). Die Blog-Article-SDC um Bio und Social-Links erweitern. |
| **Aufwand** | **Gering (1–2 Tage).** `field_autor_rolle` als Config installieren. In `aeo_theme_preprocess_node__blog` die Variablen `author_bio` und `author_social_links` aus dem referenzierten autor-Node extrahieren (analog zu `aeo_theme_build_autor_item()`, das bereits existiert). Template `node--blog.html.twig` bzw. die `article`-SDC um diese Props ergänzen. |
| **Wartung** | **Niedrig.** Alles ist bereits als "Autor als Person" entkoppelt von Drupal-Usern. Redakteure legen Autoren zentral im CMS an. Keine Migration von best. Nodes nötig. |
| **Vorteil** | Volle Wiederverwendung: JSON-LD (`JsonLdGenerator.php`), Autoren-Listing (`/autoren`), Autor-Cards, Autor-Detailseite — alles existiert bereits. Bio + Social im Blog ist nur Template-Erweiterung. |
| **Nachteil** | Pathauto-Pattern fehlt noch (muss für autor-Nodes konfiguriert werden für sprechende URLs). |

**Erforderliche Schritte:**
1. `field_autor_rolle` als Feld-Konfiguration deployen (Config aus `field.field.node.autor.field_autor_rolle.yml` generieren)
2. Pathauto-Pattern für autor-Nodes (z. B. `/autoren/[node:title]`)
3. In `aeo_theme_preprocess_node__blog`: `author_bio`, `author_role`, `author_social_links` aus referenziertem autor-Node extrahieren
4. article-SDC um Bio/Rolle/Social-Links für die Blog-Detailseite ergänzen
5. Ggf. Author-Box (Name + Bild aktuell) um Bio-Zeile + Social-Chips erweitern

#### Option 3: Taxonomy-Term als Autor-Profil

| Aspekt | Bewertung |
|---|---|
| **Konzept** | Autoren als Taxonomy-Terme eines "Autoren"-Vokabulars abbilden. Bio als Description, Bild als Taxonomy-Bild, Social als zusätzliche Felder. |
| **Aufwand** | **Hoch (4–6 Tage).** Keine vorhandene Infrastruktur. Müsste komplett neu: Taxonomy-Vokabular, Felder, Form-Display, View, JSON-LD, SDC. Alle bestehenden Blog-Referenzen müssten umgestellt werden. |
| **Wartung** | **Mittel.** Taxonomy-Terme sind einfacher als Nodes, aber das Taxonomy-Bild-Feld ist rudimentär (kein Alt-Text, keine Mehrfach-Bild-Einstellungen). Social-Felder an Taxonomy sind unüblich. |
| **Vorteil** | Leichtere Term-Verschlagwortung, ggf. mehrsprachig einfacher. |
| **Nachteil** | Kompletter Umbruch zum bestehenden autor-Node-Ansatz. Taxonomy-Images haben kein Alt-Text-Feld (Barrierefreiheit!). Kein Workflow/Moderation für Terme. |

**Fazit: Nicht empfohlen.** Der autor-Node existiert und ist voll funktionsfähig — ein paralleles Taxonomy-System wäre Rückschritt.

### 4. Empfehlung Autorenprofil

**→ Option 2 (autor-Node ausbauen).** Der Content-Type `autor` ist bereits voll implementiert inkl. Template, JSON-LD, View, SDC und Block. Es fehlen nur kleine Details:
- `field_autor_rolle` deployen
- Pathauto-Pattern
- Bio + Social in der article-SDC/Blog-Detailseite

Das ist der mit Abstand geringste Aufwand bei höchster Konsistenz mit dem bestehenden System.

---

## B) KI-Rechtschreib-/Grammatikprüfung im Blog-Formular

### 1. IST-Zustand: Existierende Infrastruktur

| Komponente | Beschreibung |
|---|---|
| `LlmClient` (`aeo_hub/src/Service/LlmClient.php`) | OpenAI-kompatibler Chat-Client. Nutzt OpenRouter API (Default), fällt auf DEEPSEEK_API_KEY zurück. Basis-URL konfigurierbar. Von `AnswerGenerator` und `AeoChatService` verwendet. |
| `GeminiFreeClient` (`aeo_sov/src/Service/GeminiFreeClient.php`) | Google Gemini API v1beta. Kostenlos (Free Tier)! Mit 7-Tage-Caching (604800s), Retry-Logik bei 429/5xx. Von `SovRunner` verwendet. |
| `AnswerController` + `answer-generator.js` | Fertiges AJAX-Pattern: Button im Node-Form → POST an `/aeo-api/generate-answer` → JSON-Antwort → Feld befüllen. Inkl. CSRF-Schutz. |
| Form-Alter-Hooks | `aeo_hub_form_node_form_alter` (fügt AI Answer Generator ins Form), `aeo_analytics_form_alter` (fügt AEO Live Score). |
| JS-Library-Pattern | `answer-generator.js` (Drupal Behavior, `once()`, CSRF, fetch). Referenz für weitere AJAX-Formular-Erweiterungen. |
| **LanguageTool** | ❌ Nicht installiert. Kein Drupal-Modul (`languagetool`), kein composer-Package, kein lokales LT. |

### 2. Optionen im Vergleich

#### Option 1: Button "KI-Prüfung" mit LLM-AJAX (Empfohlen)

| Aspekt | Bewertung |
|---|---|
| **Konzept** | Ein Button "🔍 Rechtschreibung prüfen" im Blog-Formular. Sendet `body` + `field_aeo_answer` per AJAX an einen neuen Controller. Der Controller schickt an `GeminiFreeClient` (kostenlos!) mit Prompt: "Finde Rechtschreib-/Grammatikfehler. Antworte als JSON: {korrekturen: [{original: ..., vorschlag: ..., typ: ...}]}". Ergebnis wird im Formular als Liste von Hinweisen angezeigt. |
| **Aufwand** | **Gering (2–3 Tage).** Majortität der Arbeit ist Kopieren/Anpassen des existierenden `AnswerController`-Patterns. |
| | **Schritte:** (1) Neuer `SpellCheckController.php` mit `check()`-Methode (POST). (2) Neue Route `/aeo-api/spellcheck` in `aeo_hub.routing.yml`. (3) Neue Methode in `GeminiFreeClient` oder eigener Service, der Prompt sendet + JSON-Validierung. (4) JS `spellcheck-button.js` (angelehnt an `answer-generator.js`). (5) Form-Alter in `aeo_hub.module` für den Button + Hinweis-Container. (6) Ergebnisliste unter dem Editor rendern. |
| **API-Kosten** | **€0** — Nutzt `GeminiFreeClient` (Google Gemini Free API). Nur bei 429 (Rate-Limit) 60s Pause, dann Retry. |
| **UX** | **Gut.** Button = manuelle Aktion (kein unerwünschtes Auto-Senden). Laufender Text wird nicht unterbrochen. Ergebnisse als farbige Liste. |
| **DSGVO** | ⚠️ **Zu prüfen.** Texte gehen an Google Gemini API (USA). Da Gemini kostenlos = Verarbeitung für Training wahrscheinlich. DSGVO-konform nur mit: (a) Hinweis im Formular, (b) Nutzer willigt durch Button-Klick ein, (c) Privacy-Policy erwähnt externe Textprüfung. Alternativ: DeepSeek (selbst gehostet? Nein, aber über OpenRouter) — besser. |
| **Prompt-Engineering** | Wichtig: Prompt muss auf KI-Fehlererkennung optimiert sein (nicht auf Textgenerierung). Sprachstil: "Du bist ein Korrekturassistent. Prüfe den folgenden deutschen Text auf Rechtschreib- und Grammatikfehler. Antworte NUR im JSON-Format." |

#### Option 2: Automatische Prüfung beim Speichern (Warning-Only)

| Aspekt | Bewertung |
|---|---|
| **Konzept** | `hook_form_validate()` oder `hook_node_presave()` prüft den body/field_aeo_answer auf Fehler via LLM und zeigt eine Drupal-Message (Warning) an oder blockiert das Speichern. |
| **Aufwand** | **Gering (1–2 Tage).** Validator-Hook ist schnell implementiert. Kein JS nötig. |
| **UX** | **Schlecht.** Speichern wird verzögert (LLM-Aufruf ≈ 2–10s). Bei Fehlern kann der Nutzer nicht speichern. Keine visuelle Markierung der Fehlerstellen. |
| **API-Kosten** | **€0** (wie Option 1) — aber bei JEDEM Speichern = mehr Aufrufe. |
| **DSGVO** | **Schlechter.** Automatisches Senden = keine informierte Einwilligung. |

**Fazit:** Nur als Ergänzung zu Option 1 sinnvoll (z. B. "bei Speichern grobe Fehler melden"). Allein zu schwach.

#### Option 3: LanguageTool Widget (Extern)

| Aspekt | Bewertung |
|---|---|
| **Konzept** | LanguageTool als Drittanbieter-API (languagetool.org) oder als Self-Hosted Server. Bietet echte Rechtschreibprüfung (kein LLM), Markierung im Text. |
| **Aufwand** | **Niedrig-Mittel (2–4 Tage).** Es gibt Drupal-Module (z. B. `languagetool` für CKEditor). Aber: CKEditor ist ggf. nicht im Einsatz. Self-Hosted LT braucht Java-Server (~2GB RAM). |
| **API-Kosten** | **€0 (Self-Hosted)** oder **€0 (Public API mit Limit)**. Public LT-API hat 20 Zeichen/sec Limit — okay für Blog-Editoren. |
| **UX** | **Hervorragend.** LanguageTool markiert Fehler direkt im Text (CKEditor-Integration). Kein Button-Klick nötig. |
| **DSGVO** | ✅ **Besser.** LanguageTool bietet Self-Hosting (Docker-Image). Text verlässt den Server nicht. Public API: wie bei Option 1 — Daten gehen an LT-Server (Deutschland). |
| **Nachteil** | LanguageTool erkennt KEINE stilistischen/SEO-Probleme. Reine Rechtschreibung/Grammatik. Self-Hosted = zusätzlicher Service (Java, RAM). LT-API ist bei Bulk-Nutzung kostenpflichtig. |

**Fazit:** Für reine Rechtschreibung ideal, aber Self-Hosted-Aufwand und kein KI-Mehrwert (keine stilistische Optimierung).

### 3. DSGVO-Betrachtung (alle Optionen)

| Dienst | Datenverarbeitung | DSGVO |
|---|---|---|
| Google Gemini (kostenloses API-Konto) | Texte an Google (USA). Free Tier = Daten werden für Training verwendet. | ⚠️ **Kritisch.** Privacy-First-Kunden akzeptieren das nicht. Hinweispflicht + Einwilligung nötig. |
| DeepSeek via OpenRouter | Texte an OpenRouter (welcher Server?). OpenRouter ist US-Proxy. | ⚠️ **Unklar.** Keine DPA mit OpenRouter. Besser als Google wegen keinem Training? |
| LanguageTool Self-Hosted | Texte bleiben lokal (Server im gleichen Rechenzentrum). | ✅ **DSGVO-konform.** Kontrolle über die Daten. |
| LanguageTool Cloud (languagetool.org) | Server in Deutschland. | ✅ **DSGVO-konform** (DPA möglich). Aber Rate-Limited und kostenpflichtig ab > 20 Anfragen/min. |

**Datenschutz-Folgenabschätzung:** In jedem Fall sollte das Formular einen Hinweis enthalten:
> "Mit Klick auf 'Rechtschreibung prüfen' wird der Text zur Fehleranalyse an [Dienst] übermittelt."

### 4. Empfehlung & Architektur-Plan

#### Empfehlung: **Hybrid aus Option 1 (LLM-Button) + Vorbereitung für Option 3 (LT)**

**Phase 1 (Sofort, 2–3 Tage):** Button-gesteuerte KI-Prüfung via GeminiFreeClient.

**Phase 2 (Optional, 2–4 Tage):** LanguageTool Self-Hosted für Redakteure mit hohem Schreibaufkommen.

#### Architektur-Plan (Phase 1)

```
┌─────────────────────────────────────────────────────────────────────┐
│  Blog-Node-Form (node--blog--edit)                                 │
│                                                                     │
│  ┌──────────────────────────────────────────────────────────────┐  │
│  │ [🔍 Rechtschreibung prüfen]  ← Button (AJAX)                │  │
│  │                                                              │  │
│  │  ┌──────────────────────────────────────────────────────┐    │  │
│  │  │  ⚠️ 3 Fehler gefunden:                              │    │  │
│  │  │  • "Wiederhohlen" → "Wiederholen" (Rechtschreibung)  │    │  │
│  │  │  • "den" → "dem" (Grammatik)                        │    │  │
│  │  │  • "Lorem Ipsum" → Entfernen (Stil: Fülltext)       │    │  │
│  │  └──────────────────────────────────────────────────────┘    │  │
│  └──────────────────────────────────────────────────────────────┘  │
└─────────────────────────────────────────────────────────────────────┘
         │
         │ POST /aeo-api/spellcheck  (JSON: {body, answer})
         ▼
┌─────────────────────────────────────────────────────────────────────┐
│  SpellCheckController                                              │
│  - CSRF-Token validieren                                           │
│  - JSON aus Request parsen                                         │
│  - Prompt bauen:                                                   │
│    "Prüfe den folgenden deutschen Text auf Rechtschreib- und       │
│     Grammatikfehler. Gib NUR ein JSON-Array zurück:                │
│     [{original, vorschlag, typ:'rechtschreibung'|'grammatik'}]."   │
└─────────────────────────────────────────────────────────────────────┘
         │
         ▼
┌─────────────────────────────────────────────────────────────────────┐
│  GeminiFreeClient::chat()  ← kostenlos (GEMINI_API_KEY aus .env)  │
│  ODER: LlmClient::chat()   ← falls kostenpflichtig bevorzugt      │
└─────────────────────────────────────────────────────────────────────┘
         │
         ▼
┌─────────────────────────────────────────────────────────────────────┐
│  JSON-Antwort zurück an JS                                         │
│  → Fehlerliste unter Button rendern (CSS: rot/gelb für Typ)       │
│  → Klick auf Fehler springt zur Position im Editor                │
└─────────────────────────────────────────────────────────────────────┘
```

#### Konkrete Implementierungsschritte (Phase 1)

| Schritt | Datei(en) | Beschreibung |
|---|---|---|
| 1. Service | `SpellCheckService.php` | Nimmt Text, ruft GeminiFreeClient oder LlmClient auf, parst JSON-Antwort, returned `[{original, vorschlag, typ}]`. |
| 2. Controller | `SpellCheckController.php` | POST `/aeo-api/spellcheck`, CSRF-Validierung (wie AnswerController), ruft SpellCheckService auf. |
| 3. Route | `aeo_hub.routing.yml` | Neue Route `aeo_hub.spellcheck` → `SpellCheckController::check` |
| 4. Service-Reg | `aeo_hub.services.yml` | `aeo_hub.spell_check: SpellCheckService` |
| 5. JS | `js/spellcheck-button.js` | Drupal Behavior: Button-Listener → fetch POST → Fehlerliste rendern. CSRF aus drupalSettings. |
| 6. Library | `aeo_hub.libraries.yml` | `spellcheck_button:` JS-Datei |
| 7. Form-Alter | `aeo_hub.module` | In `aeo_hub_form_node_form_alter`: Button + Container + JS-Library anhängen (analog answer generator). |
| 8. Prompt | `SpellCheckService` | Text: "Du bist Korrekturassistent. Prüfe auf Rechtschreib-/Grammatikfehler. Antwort: JSON-Array nur." |

#### API-Kosten (Phase 1)

| Szenario | Kosten |
|---|---|
| Gemini Free API (Standard) | **€0** — 60 Requests/min kostenlos (ausreichend für Redakteurs-Team) |
| Gemini Rate-Limit (429) | Automatischer Retry nach 60s (wie im bestehenden GeminiFreeClient implementiert) |
| Bei 10 Redakteuren × 10 Prüfungen/Tag | ~100 Requests/Tag → **€0** |

### 5. Fazit KI-Rechtschreibprüfung

**→ Option 1 (LLM-Button) ist sofort umsetzbar mit bestehender Infrastruktur.**
- Kosten: €0 (GeminiFreeClient)
- Aufwand: 2–3 Tage
- UX: Button-gesteuert (kein Auto-Spamming)
- DSGVO: Hinweis im Formular + Privacy-Policy-Ergänzung nötig
- Pattern: 1:1 Kopie des bestehenden Answer-Controllers & JS

---

## Zusammenfassung der Aufwände

| Feature | Aufwand | Kosten | Priority |
|---|---|---|---|
| **A) Autorenprofil** — autor-Node ausbauen (Bio + Social im Blog, Rolle, Pathauto) | 1–2 Tage | €0 | 🔴 **Hoch** (Schnell umsetzbar, hoher Sichtbarkeitswert) |
| **B) KI-Rechtschreibprüfung** — Button im Formular via GeminiFreeClient | 2–3 Tage | €0 | 🟡 **Mittel** (Nice-to-have für Redakteure, kein Kunde sieht es) |
| **B2) LanguageTool Self-Hosted** (Phase 2) | 2–4 Tage | Server-Ressourcen | 🟢 **Niedrig** (Nur bei Redakteurs-Beschwerden oder DSGVO-Bedenken) |