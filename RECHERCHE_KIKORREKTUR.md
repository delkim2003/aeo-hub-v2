# Recherche: KI-Korrektorat für deutschsprachige Redaktionen

> **Projekt:** AEO Hub V2 (Drupal 11) — watercraft-fishing.com  
> **Datum:** 07.10.2026  
> **Ziel:** Übersicht über KI-Korrektur-Lösungen, UX-Best-Practices für AI Writing Assistants im CMS-Redaktionsworkflow und Autorenprofil-Incentives für freie Redakteure.

---

## 1. Lösungsvergleich: KI-Korrektorat-Lösungen 2026

### 1.1 LanguageTool

| Kriterium | Bewertung |
|---|---|
| **Typ** | Hybrid: Open-Source-Engine (LGPL) + proprietäre Premium-Erweiterungen + Cloud SaaS + Self-Hosted |
| **DSGVO** | ⚠️ **Cloud-Version:** Betreiber ist Learneo, Inc. (US). DPA vorhanden, aber Datenverarbeitung auch in USA möglich (Data Privacy Framework, SCC). Keine Garantie für reine EU-Datenhaltung in der Cloud. ✅ **Self-Hosted:** Volle DSGVO-Konformität, da Server in eigener Infrastruktur. Kein Textverlassen des Rechenzentrums. |
| **API (Cloud)** | REST API (v2/check). 100 Calls/Tag gratis (ratelimited). Kostenpflichtig: **$49/Monat** (250/500/1000/10000 Calls/Tag wählbar). Max 60.000 Zeichen/Request. |
| **API (Self-Hosted)** | Gleicher Endpunkt (localhost:8081), kein API-Key nötig, keine Limits. Open-Source-Kern gratis. |
| **Premium (User)** | Monat: 19,90 € · Quartal: 39,90 € · Jahr: **59,89 €** (≈ 5 €/Monat) · 2 Jahre: 99,90 € |
| **Teams** | ab ca. 45,52 €/Nutzer/Jahr (bis 20 Mitglieder). Team-Wörterbuch + Styleguide + Nutzerverwaltung. |
| **Sprachen** | 30+ Sprachen, exzellenter Deutsch-Support (deutlich besser als Grammarly) |
| **Aufwand Integration** | Gering. REST-API, Docker-Image verfügbar, WordPress-Plugin, Browser-Add-ons, LibreOffice-Integration. Für Drupal-Anbindung eigener Custom-Code nötig oder über API-Modul. |
| **Besonderheit** | Open-Source-Kern self-hostbar. Regel-Editor für eigene Stil- und Terminologieregeln. Kein Training mit Nutzertexten (Premium/Team). |

**Fazit DSGVO:** Für DSGVO-sicheren Betrieb kommt nur die **Self-Hosted-Variante** in Frage. Die Cloud-Version hat US-Bezug (Learneo) und Datenverarbeitung in US-Rechenzentren möglich. Self-Hosted auf eigenem VPS (ab ~11 €/Monat bei Hostinger) oder eigener Infrastruktur.

**Quellen:**
- https://languagetool.org/proofreading-api
- https://languagetool.org/http-api/
- https://languagetool.org/de/premium
- https://www.ki-syndikat.de/tools/languagetool/
- https://similarlabs.com/de/p/languagetool
- https://www.credativ.de/blog/credativ-inside/languagetool-leistungsfaehige-sprachpruefung-im-eigenen-netzwerk/

---

### 1.2 DeepL Write / DeepL Write Pro

| Kriterium | Bewertung |
|---|---|
| **Typ** | Proprietäre Cloud-Lösung (Übersetzung + Schreibassistent). Hauptsitz Köln, Deutschland. |
| **DSGVO** | ✅ **DSGVO-konform.** Hauptsitz Deutschland (unterliegt DSGVO + EU-KI-Gesetz). Rechenzentren in Frankfurt/Main und Helsinki (EU). ISO 27001, SOC 2 Type II, C5-Typ-2 (BSI)-zertifiziert. AV-Vertrag (Art. 28 DSGVO) möglich. Daten werden nach Verarbeitung gelöscht, kein Training mit Pro-Daten. BYOK (Bring Your Own Key) für Enterprise. Hinweis: DeepL nutzt AWS als Subunternehmer (mit AV-Vertrag), Datenresidenz-Option für Business/Enterprise. |
| **API** | Separate API (nicht in Pro-Abos enthalten). **DeepL API Growth:** $26/Monat (annual) = 12M Zeichen/Jahr (≈1M/Monat), $27,50/1M Overage. **API Enterprise:** Custom. **Write API** (Korrektur/Verbesserung): `/v2/write/correct` + `/v2/write/rephrase`. |
| **DeepL Write Pro (Add-On)** | $7,49/Nutzer/Monat (annual). Im Business-Tarif ($57,49/Nutzer/Monat) enthalten. |
| **Pro-Tarife (Translator)** | Free: 50K Zeichen/Monat · Individual: $8,74/Monat (300K Zeichen) · Team: $28,74/Nutzer/Monat (1M Zeichen) · Business: $57,49/Nutzer/Monat (unlimited fair use, Write Pro inklusive) |
| **Sprachen** | Korrektur/Verbesserung: DE, EN, FR, ES, PT (+ Varianten). Übersetzung: 31 Sprachen. |
| **Aufwand Integration** | Gering–Mittel. REST-API (JSON), klare Doku. Drupal-Anbindung über API-Modul möglich. CAT-Tool-Integration bei Team+. Aber: API und Pro-Abos sind **getrennte Produkte** (getrennte Abrechnung). |
| **Besonderheit** | **Zwei getrennte Meter:** Per-Seat-Abos (Translator Pro) + API (per-Zeichen). Write Pro hat zwei Endpunkte: `/correct` (nur Korrektur) und `/rephrase` (Stil + Ton). Formality Control. |

**Fazit DSGVO:** Für DSGVO-kritische Redaktionen die sauberste EU-Lösung. Rechenzentren in DE/FI, Zertifizierungen, AV-Vertrag. AWS als Subunternehmer aber akzeptiert (AV vorhanden). Datenresidenz-Option (nur EU) für Business/Enterprise.

**Quellen:**
- https://www.deepl.com/en/pro-data-security
- https://www.deepl.com/en/privacy
- https://support.deepl.com/hc/de/articles/26380849099932-DeepL-Infrastruktur-und-Datenschutz
- https://www.deepl.com/en/pro-license (DeepL Write Pro Terms)
- https://www.deepl.com/en/press-release (Write API Launch 2025)
- https://developers.deepl.com/api-reference/improve-text/correct-text
- https://usagepricing.com/blueprint/deepl (API-Pricing 2026)
- https://www.eesel.ai/blog/deepl-pricing-in-2026
- https://www.itauseuropa.de/2025/11/deepl-im-detail-features-und-dsgvo.html
- https://tech-from-europe.eu/product/deepl-write

---

### 1.3 OpenAI/GPT-basierte Korrektur-Prompts (Custom Solution)

| Kriterium | Bewertung |
|---|---|
| **Typ** | Eigenbau auf LLM-API (GPT-4.1, GPT-4.1-mini, GPT-5, o3/o4-mini via OpenAI). Prompt-Engineering + ggf. Fine-Tuning. |
| **DSGVO** | ⚠️ OpenAI API: Datenverarbeitung in US-Rechenzentren. OpenAI bietet DPA (Art. 28) für Business-Kunden. Kein Training mit API-Daten (seit März 2023). Aber: US-Cloud-Act-Risiko. **Enterprise-Vertrag** (OpenAI Enterprise) bietet EU-Datenverarbeitung (Azure). Für DSGVO-puristen nicht die erste Wahl. |
| **Kosten (API)** | GPT-4.1: $2,00/M Input + $8,00/M Output Tokens · GPT-4.1-mini: $0,40/$1,60 · GPT-4.1-nano: $0,10/$0,40. Für eine Korrektur (500 Tokens Text ≈ 350 Wörter Deutsch): GPT-4.1 ≈ 0,003–0,005 € pro Durchlauf. |
| **Aufwand** | **Hoch.** Prompt-Engineering, System-Prompt, RAG für Styleguide, Qualitätssicherung, Fallback bei Halluzination. Braucht Monitoring + Tests. Flexibel aber wartungsintensiv. |
| **Sprachen** | Alle (Deutsch exzellent). |
| **Vorteil** | Maximale Kontrolle über Stil, Ton, Regeln. Kann Marken-Styleguide präzise folgen. Schemata-bewusste Korrektur. Erweiterbar (Keyword-Prüfung, Fact-Checking, SEO). |
| **Nachteil** | Latenz höher (50-200ms Network + Generation). Token-Kosten schwer vorhersagbar. Prompt-Injection-Risiko bei User-Input. |

**Prompt-Engineering-Ansatz für Redaktionen:**
- **System Prompt (instructions-Parameter):** Rolle als „Korrektorat-Assistent für eine deutschsprachige Angler-Fachredaktion". Regeln: Dativ/Akkusativ-Prüfung, Kommasetzung, Facheterminologie (Angeln) erhalten, keine Änderung von Produktnamen/Marken.
- **Few-Shot:** Typische Fehlermuster + Korrektur als Beispiele.
- **Diff-Output:** Nur Änderungen zurückgeben (nicht den gesamten Text) für Inline-Suggestions.
- **Styleguide-RAG:** Marken-Styleguide als Context-Dokument beilegen (max. ~4000 Tokens).

**Quellen:**
- https://developers.openai.com/api/docs/guides/prompt-engineering
- https://developers.openai.com/de-DE/api/docs/guides/text
- https://academy.openai.com/public/blogs/technical-editor-gpt-main-review
- https://help.openai.com/en/articles/6654000-best-practices-for-prompt-engineering-with-the-openai-api
- https://community.openai.com/t/is-grammar-check-api-for-german-language-available/86959
- https://blog.gopenai.com/creating-a-grammar-correction-application-with-openai-apis-3e8d4b731e46
- https://medium.com/@gamzsaglam/building-our-own-grammarly-with-python-and-chatgpt-aa92c4f71b1e
- https://dev.to/jangwook_kim_e31e7291ad98/self-hosting-llms-vs-cloud-apis-cost-performance-privacy-compared-2026-1k09

---

### 1.4 Gemini (Google) – Alternative

| Kriterium | Bewertung |
|---|---|
| **Typ** | Proprietäre Cloud-API. Google Cloud Infrastruktur. |
| **DSGVO** | ⚠️ Google verarbeitet in EU-Rechenzentren (DPA, SCC vorhanden), aber US-Konzert. DSGVO-Angriffe (noch) nicht endgültig geklärt. Google Cloud bietet DPA, aber praktische Durchsetzbarkeit bei US-Bezug fraglich. |
| **Kosten** | Gemini 2.5 Flash: extrem günstig ($0,30/1M Input, $2,50/1M Output). Gemini 2.5 Pro: teurer. Für Korrektur oft Flash ausreichend. |
| **Aufwand** | Mittel. Prompt-Engineering wie bei OpenAI. |

---

### 1.5 Gesamtvergleichstabelle

| Lösung | DSGVO-konform? | Kosten (ca.) | API verfügbar? | Integrationsaufwand | Deutsch-Qualität | Self-Hosting? |
|---|---|---|---|---|---|---|
| **LanguageTool Self-Hosted** | ✅ Ja (eigene Infrastruktur) | Server ab ~11 €/Monat + Ops | ✅ REST API (OpenAPI) | Gering (Standard-API) | Sehr gut (bester Deutsch-Support) | ✅ Ja (Open Source) |
| **LanguageTool Cloud** | ⚠️ Eingeschränkt (US-Betreiber) | $49/Monat (API) / 5 €/Monat (Premium User) | ✅ REST API | Gering | Sehr gut | ❌ |
| **DeepL Write Pro** | ✅ Ja (DE/FI Rechenzentren) | $7,49/Nutzer/Monat (Add-On) oder $57,49 Business (inkl.) | ✅ Write API (/correct + /rephrase) | Gering–Mittel | Hervorragend | ❌ |
| **DeepL API (Write)** | ✅ Ja | $26/Monat (Growth) + $27,50/1M Overage | ✅ REST API | Mittel | Hervorragend | ❌ |
| **OpenAI GPT (Custom)** | ⚠️ US-Datenverarbeitung | ~0,003-0,01 €/Check (GPT-4.1) | ✅ Chat Completions/Responses API | **Hoch** (Prompt-Engineering + Testing) | Exzellent | Nur via Drittanbieter (Azure) |
| **Gemini API (Custom)** | ⚠️ US-Konzern | $0,30-2,50/1M Tokens (Flash) | ✅ Gemini API | Mittel–Hoch | Sehr gut | ❌ |

---

## 2. UX-Best-Practices: AI Writing Assistant für Redaktionen

### 2.1 Interaktionsmuster: Drei Ansätze

#### a) Inline-Suggestions („Grammarly-Modell")
- **Beschreibung:** KI unterstreicht Fehler/Verbesserungsvorschläge direkt im Text (Wellenlinie, farbige Markierung). Bei Klick/Hover erscheint Vorschlag mit Accept/Reject.
- **Vorteil:** Geringste Reibung. Korrektur direkt am Entstehungsort.
- **Nachteil:** Kann als aufdringlich empfunden werden. Studie (Reactive Writers, arXiv 2026): Autoren fühlten sich von Inline-Vorschlägen „überrannt" und tippten schneller, um Vorschläge zu vermeiden.
- **Empfehlung:** Nutzer müssen Vorschläge explizit anfordern können (on-demand) statt automatisch. Nie automatisch anwenden.
- **Referenz:** CKEditor AI, Chaptora, Grammarly, Notion AI.

#### b) Button/Action-Trigger („Quick Actions")
- **Beschreibung:** Anwender markiert Text → klickt Button („Korrektur", „Stil verbessern", „Vereinfachen") → Ergebnis als Diff (Rot/Grün) mit Accept/Reject pro Änderung.
- **Vorteil:** Bewusste Nutzung, kein „Überrumpelungs"-Effekt. Gibt Kontrolle.
- **Empfehlung:** Im CMS-Editor als Toolbar-Button oder per Slash(/)-Menü. Änderungen immer als sichtbares Diff (Track Changes).
- **Referenz:** Chaptora (Cmd+K), CKEditor Quick Actions, Pantheon Content Publisher.

#### c) Quality-Gate / Review-Modus („Editorial Workflow")
- **Beschreibung:** Beim Speichern/Status-Wechsel (z. B. „Entwurf → Zur Überprüfung") durchläuft der Artikel automatisch einen KI-Qualitäts-Check. Ergebnis: Score + Liste der Vorschläge + Flag bei kritischen Fehlern.
- **Vorteil:** Strukturiert, workflow-integriert, auditierbar.
- **Empfehlung:** Trennung von **Grammar Agent** (Rechtschreibung/Grammatik) und **Style Agent** (Stil/Ton/Consistency). Nie beide gleichzeitig feuern. Ergebnisse in separates Feld (nicht direkt publizieren).
- **Referenz:** Drupal AI Agents + Context Control Center, Pantheon Content Publisher Quality Assistant, Acquia Source CMS Writing Assistant.

### 2.2 Akzeptieren/Ablehnen – UX-Prinzipien

| Prinzip | Beschreibung |
|---|---|
| **Diff-Ansicht** | Änderungen als Rot (alt) / Grün (neu) darstellen. Nie silent apply. |
| **Schrittweises Review** | Vorschläge einzeln durchgehen (← → Navigation) mit Accept/Reject pro Vorschlag + „Alle akzeptieren". |
| **Kontrolle behalten** | Nutzer muss jederzeit ablehnen/überschreiben können. „If I disagree with it, I can take it back" (Zitat Studienteilnehmer). Agency ist entscheidend. |
| **Kein Autopilot** | KI-Ergebnisse nie direkt in published Field schreiben. Immer in Suggestion-Field (Drupal-Architektur: AI Agents → Field Suggestions → Editor übernimmt händisch). |
| **Kontext anzeigen** | Bei jedem Vorschlag begründen, *warum* die Änderung vorgeschlagen wird (Regel-Name, Stil-Guide-Referenz). |
| **Halluzinations-Warnung** | Sprachlich perfekter Text senkt die Prüfbereitschaft. Expliziter Hinweis: „KI-geprüft, aber inhaltlich nicht verifiziert". |

### 2.3 CMS-Workflow-Integration (Drupal-spezifisch)

Der Drupal AI Stack (2026) bietet:

1. **AI Core** – Provider-Abstraktion (Modell egal – OpenAI, Gemini, Local via Ollama)
2. **Context Control Center (CCC)** – Brand Voice, Terminology, Governance Rules als strukturierter Context (Beta 2 seit Mai 2026)
3. **AI Agents** – Task-spezifische Agents (Grammar, Style, Fact-Check). Nie ein Monolith.
4. **ECA + AI Integration** – Workflow-Transition-Trigger (z. B. bei Status „Needs Review" → Grammar Agent feuern)
5. **AI Review Module** – Confidence Score + Suggestions gegen CCC-Guidelines

**Empfohlene Drupal-Pipeline für Korrektorat:**
```
Entwurf speichern
  → CCC-Context laden (Styleguide, Terminologie, Brand Voice)
  → Grammar Agent: Nur Rechtschreibung/Grammatik (≥ Score 0.95)
    → Ergebnisse in field_grammar_suggestions
  → Style Agent: Stil, Ton, Konsistenz (on-demand, nicht automatisch)
    → Ergebnisse in field_style_suggestions
  → Editor sieht Suggestions + Scores im Node-Formular
  → Editor übernimmt/lehnt ab/publiziert
  → Jede Ablehnung wird als Signal ans CCC zurückgespeist
```

**Quellen:**
- https://vardot.com/en/ideas/blog/implementing-human-loop-ai-review-drupal-content-moderation
- https://arocom.de/en/blog/drupal-ai-content-workflows
- https://docs.typo3.org/p/t3planet/rte-ckeditor-pack/main/en-us/_sources/CKEditorAI/AIReview/Index.rst.txt
- https://ckeditor.com/ckeditor-5/capabilities/ai-features
- https://chaptora.com/docs/inline-ai
- https://arxiv.org/pdf/2603.10374 (Reactive Writers Study)
- https://uxdesign.cc/where-should-ai-sit-in-your-ui-1710a258390e
- https://victorstack-ai.github.io/agent-blog/2026-03-03-review-pantheon-content-publisher-quality-assistant
- https://andrewbuildsthings.com/blog/ai-content-quality-control-smes-cut-review-time-2026
- https://thesharpdigital.com/blog/ai-content-publishing-workflow-the-complete-2026-guide
- https://www.aiuxpatterns.com/patterns.html

---

## 3. Autorenprofil-Incentives für freie Redakteure

### 3.1 Gamification & Badge-Systeme

| System | Beispiel | Beschreibung |
|---|---|---|
| **Leistungsstufen** | GoodNovel / Substack Bestseller | Autor-Badges in Stufen (Orange/Weiß/Platin) basierend auf verkauften Abos, Seitenaufrufen oder Wortanzahl. Stufen geben Status + Priorität bei Beförderung. |
| **Fertigkeits-Badges** | Upwork (Top Rated / Rising Talent) | Badges für Qualität (Job Success Score), Aktivität (Stunden) und Spezialisierung. Öffentlich sichtbar → Vertrauenssignal für Auftraggeber. |
| **Schreib-Streaks** | Campfire + Trophy | Wöchentliche Schreib-Streaks („mindestens 1 Wort pro Woche"). Automatische E-Mails + Achievement-Badges bei Meilensteinen (1.000 / 10.000 / 90.000 Wörter). +22% 14-Tage-Retention. |
| **Community-Rangliste** | Campfire (geplant) | Monatliches Leaderboard → gesunder Wettbewerb. |
| **Zertifizierungs-Badges** | Stage 32 | Badge nach Abschluss eines Kurses (sichtbar auf Profil + Posts). |
| **Incentivized Review Badge** | Bazaarvoice | Badge, wenn ein Review durch ein Incentive (Rabatt, Prämie) motiviert wurde. Transparenz für Leser. |

### 3.2 Incentive-Ideen für watercraft-fishing.com

#### Monetäre Anreize
| Idee | Beschreibung |
|---|---|
| **Beitrags-Bonus** | Fixbetrag pro Artikel (z. B. 30–80 € je nach Länge/Recherche-Aufwand). |
| **Performance-Bonus** | Zusätzliche Vergütung pro 1.000 Artikel-Aufrufe (Affiliate-Klicks mitverfolgen). |
| **Exklusiv-Deals** | Freie Autoren erhalten Produktmuster/Köder/Ausrüstung zum Testen (behält nach Review). |
| **Autoren-Rabatt** | 15–25 % Rabatt auf alle Shop-Produkte für aktive Autoren. |

#### Status & Reputation
| Idee | Beschreibung |
|---|---|
| **Autoren-Level** | Bronze → Silber → Gold → Platin basierend auf: Anzahl Artikel, durchschnittliche Leser-Bewertung, Aktualität. Höheres Level = mehr Sichtbarkeit. |
| **Top-Autor-Badge** | Sichtbarer Badge auf Profil + Artikel-Byline. Signal für Qualität. |
| **„Angler des Monats"** | Monatliche Hervorhebung eines Autors auf der Startseite + Social Media + Newsletter. |
| **Experten-Zertifikat** | Autoren mit Fachwissen (z. B. Fliegenfischen, Karpfenangeln) erhalten Themen-Badge. |

#### Beiträge & Community
| Idee | Beschreibung |
|---|---|
| **Autorenprofil-Seite** | Detaillierte Profilseite mit Biographie, Fachgebiet, veröffentlichten Artikeln, Statistiken (Aufrufe, Likes, Kommentare). |
| **Kommentar-Privileg** | Gold/Platin-Autoren können Kommentare moderieren oder als „offizielle Antwort" markieren. |
| **Exklusives Forum** | Geschlossene Autoren-Gruppe für Austausch, Themenplanung, Feedback. |
| **Peer-Review-Badge** | Autoren, die andere Artikel reviewen, erhalten „Lektorats"-Badge und werden namentlich genannt. |

#### Reichweite & Plattform
| Idee | Beschreibung |
|---|---|
| **Gastbeiträge auf Partner-Seiten** | Top-Autoren dürfen auf Angel-Portalen/Magazinen cross-publizieren. |
| **Medienkit** | Autorenprofil wird in Pressemappe und Partner-Kommunikation aufgenommen. |
| **Autoren-Interview** | Videopodcast-Interviews mit Top-Autoren auf YouTube/Instagram. |
| **Buchkooperation** | Möglichkeit, gesammelte Artikel als E-Book unter Autorennamen zu veröffentlichen (Shop-Kooperation). |

#### DSGVO-Hinweis zu Incentives
- Bei Produktbewertungen/Testberichten muss ein Incentive (kostenloses Produkt, Rabatt) **transparent gekennzeichnet** werden (Bazaarvoice-Praxis, FTC/DSGVO-konform).
- Der Autor erhält Vergütung für *Inhalte*, nicht für *Bewertungen*.

**Quellen:**
- https://www.goodnovel.com/incentive (GoodNovel Badge System)
- https://on.substack.com/p/badge (Substack Bestseller Badge)
- https://upwex.io/blog/mastering-upwork-a-guide-to-earning-badges-and-building-reputation (Upwork Badges)
- https://trophy.so/customers/campfire (Campfire Gamification +22% Retention)
- https://business.columbia.edu/sites/default/files-efs/imce-uploads/DRO/faculty/david-holtz/How_Much_Do_Platform_Workers_Value_Reviews--An_Experimental_Method.pdf (Reputation Value Study)
- https://www.stage32.com/blog/new-feature-stage-32-writers-are-now-spotlighted-with-unique-badges-3939 (Stage 32 Writer Badges)
- https://www.stage32.com/blog/new-feature-stage-32-writers-are-now-spotlighted-with-unique-badges-3939 (Certification Badges)
- https://developers.bazaarvoice.com/v1.0-ConversationsAPI/docs/incentivized-reviews (Incentivized Review Badging)
- https://www.autorenwelt.de/pages/team (Autorenwelt – deutschsprachige Autorenplattform mit Profilen)
- https://www.spendit.de/magazin/autoren (Spendit Magazin – Autorenteam-Profile)
- https://www.bergfreunde.de/kundenkonto/ (Bergfreunde Kundenkonto – Vorteilsystem)

---

## 4. Zusammenfassung & Empfehlung für AEO Hub V2

### Korrektorat-Lösung
| Kriterium | Top-Empfehlung |
|---|---|
| **DSGVO-sicher & kostengünstig** | **LanguageTool Self-Hosted** auf eigenem VPS. Open-Source-Kern, keine Datenverarbeitung außerhalb EU, API inhouse, vollständige Kontrolle. Einrichtungskosten: ~11–25 €/Monat (VPS) + initiale Ops-Zeit. |
| **Bequem & EU-DSGVO** | **DeepL Write Pro / DeepL API.** Rechenzentren DE/FI, höchste Zertifizierung, AV-Vertrag. Kosten: $7,49/Nutzer/Monat (Add-On) oder im Business-Tarif ($57,49). Teurer als LT Self-Hosted, aber geringster Aufwand. |
| **Maximale Kontrolle** | **Custom GPT Prompt** (OpenAI/Gemini). Nur wenn DSGVO zweitrangig oder Azure-Enterprise-Deal vorhanden. Höchster Entwicklungsaufwand, aber flexibelster Styleguide. |

### UX-Ansatz für Wasserratten-Redaktion
1. **Quality-Gate beim Status-Übergang** „Entwurf → Prüfung": Automatischer Grammar-Check via Drupal AI Agent.
2. **On-Demand Quick Actions** im Editor (Button: „Grammatik prüfen", „Stil prüfen") für optionale Korrektur.
3. **Vorschläge immer als Diff mit Accept/Reject** (nie silent apply).
4. **Editor-Backlog aus Suggestions-Feldern** (nie Direktpublikation).
5. **Styleguide im Context Control Center (CCC)** mit Terminologie + Brand Voice.

### Autoren-Incentives (MVP)
1. Autorenprofilseite mit Biographie + Artikel-Liste + Statistik.
2. Badge-System: „Bronze/Silber/Gold/Platin" basierend auf Artikeln + Leserbewertungen.
3. Top-Autor-Hervorhebung (monatlich) auf Startseite + Newsletter.
4. Produktmuster für Testberichte (gekennzeichnet als Incentive).
5. Exklusives Autoren-Rabattprogramm im Shop.

---

*Recherche abgeschlossen am 07.10.2026. Alle Preise und DSGVO-Bewertungen basieren auf öffentlich zugänglichen Quellen und können sich ändern. Self-Hosted-Lösungen erfordern eigene Infrastruktur- und Wartungsverantwortung.*