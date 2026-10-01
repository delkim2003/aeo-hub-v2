# P14 · Share-of-Voice — MESSPLAN (Methodik)

**Stand:** 29.09.2026 · **Status:** VORPLANUNG vor jedem Bau
**Vorgabe Philipp (29.09., wörtlich):** „wir müssen das sehr gut planen wir brauchen keine Vermutungen oder Falschaussagen"
**Entscheidung:** P14 wird gebaut · P11 (Social-Autoposting) wird nicht gebaut.

> Dieses Dokument legt fest, **wie** gemessen wird und — mindestens ebenso wichtig — **was eine Zahl aussagen darf und was nicht**. Erst wenn Abschnitt 5 (Darstellungsregeln) und Abschnitt 6 (Grenzen) akzeptiert sind, wird gebaut. Eine Zahl ohne diese Regeln wäre genau die Falschaussage, die ausgeschlossen ist.

---

## 1. Die methodische Grundwahrheit — warum das heikel ist

Eine KI-Antwort ist **kein Datensatz den man nachschlägt**, sondern **eine Ziehung aus einer Verteilung**. Dieselbe Frage an dasselbe Modell liefert bei jedem Lauf einen anderen Text.

Belege (Stand 09/2026):

- **Rand Fishkin:** „Ask ChatGPT to recommend brands 100 times: less than 1 in 100 chance of getting the same list twice. To get the same order twice: approximately 1 in 1,000." Und: *„any tool that gives a 'ranking position in AI' is full of baloney."* (zit. n. ellevate.fr, Share-of-Model)
- **arXiv:2408.04667v5** „Non-Determinism of 'Deterministic' LLM Settings": Repeated-output-Variabilität selbst bei bewusst deterministischen Einstellungen.
- **arXiv:2609.05059** „Measuring Brand and Source Discovery under Repeated LLM Queries: A Finite-Sample Audit": zeigt, wie stark ein kleiner Wiederholungs-Sample die gefundene Menge unterschätzt.
- **Modell-Abhängigkeit:** INSEAD-Studie — dieselbe Marke (Ariel) kam auf Meta Llama auf ~24 % Share of Model, auf Gemini auf < 1 %. Gleiches Produkt, gleiche Kategorie, gleicher Zeitraum.
- **Engine-Abhängigkeit:** nur ~11 % der Domains werden von ChatGPT **und** Perplexity beide zitiert (PromptAlpha). Eine Marke mit 40 % SoV auf Perplexity kann 5 % auf ChatGPT haben.

**Konsequenz für uns:** Wir messen **Häufigkeiten über viele Wiederholungen pro Engine**, nie Einzelereignisse, nie einen „Platz". Und wir trennen echte Bewegung von Rauschen (Abschnitt 4).

---

## 2. Was gemessen wird — Metriken mit explizitem Nenner

Pro Engine, pro Prompt, pro Wiederholung wird eine Antwort vollständig archiviert und daraus abgeleitet:

| Metrik | Definition (expliziter Nenner) | Formel |
|---|---|---|
| **Mention Rate** | Anteil der Antworten, in denen Watercraft **überhaupt** vorkommt | `Antworten mit Erwähnung ÷ alle Antworten` |
| **Share of Voice** | Anteil an **allen** Marken-Erwähnungen (auch Wettbewerb) | `Watercraft-Erwähnungen ÷ alle Marken-Erwähnungen × 100` |
| **Citation Rate** | Anteil der Antworten, die **watercraft-URLs** als Quelle verlinken/zitieren | `Antworten mit Zitation ÷ alle Antworten` |
| **Recommendation Rate** | Anteil der Antworten, die Watercraft **aktiv empfehlen** (nur erwähnt ≠ empfohlen) | `Antworten mit Empfehlung ÷ alle Antworten` |
| **Avg. Position** | Position der ersten Erwähnung im Antworttext (Nennwert, **kein Rang**) | Mittelwert über alle Erwähnungs-Antworten |
| **Sentiment** | positiv / neutral / negativ je Erwähnung (klassifiziert, mit Klassifikator dokumentiert) | Verteilung |

**Harte Regeln zur Zählung:**
1. **Pro Engine getrennt ausweisen.** Eine Aggregatzahl über Engines ist **verboten** (siehe Abschnitt 1: 11 %-Überschneidung, INSEAD-Befund).
2. **Jeder Zahl steht der absolute Nenner daneben** („34 / 200 Antworten"), nie nur ein Prozentwert.
3. **Marke ≠ Kategorie:** Marken-Prompts („Was ist Watercraft?") werden separat von Kategorie-Prompts („Bester Köder für Karpfen?") ausgewiesen. Grundlage einer Studie mit 112 Startups / 2.240 Queries (authoritytech.io): Marken-Erkennung lag bei 99,4 % (ChatGPT), die **Kategorie-Empfehlung** aber bei nur **3,32 %**. Wer Marken- und Kategorie-Zahlen mischt, erzählt Bullshit.
4. **Keine Rangplätze.** (Fishkin, s. o.) Höchstens „Nennung an Position X des Antworttextes".

---

## 3. Mess-Design (Sampling) — so wird belastbar gemessen

### 3.1 Prompt-Set (fixiert, versioniert, öffentlich einsehbar)
- **Umfang: 30 Prompts**, aufgeteilt in 3 Cluster à 10:
  - **A · Marke:** „Watercraft Baits", „Watercraft Köder Erfahrungen", …
  - **B · Kategorie (Käuferfragen):** „beste Boilies für Stausee", „Karpfenköder für Sommer", …  ← *das ist die relevante Gruppe*
  - **C · Vergleich:** „Watercraft vs. [Wettbewerber]", „alternative zu [Marktführer]", …
- Das Prompt-Set wird **vor der ersten Messung eingefroren** (Version + Datum + Autor). Nachträgliches „Nachlegen" guter Prompts ist **verboten** (Cherry-Picking).
- Jeder Prompt bekommt eine stabile ID (P01–P30). Die Liste ist Teil der Kunden-Doku.

### 3.2 Engines (fixiert, Modellversion wird dokumentiert)
| Engine | Zugang | Bemerkung |
|---|---|---|
| ChatGPT | API (modellversion notieren) | Zitiert nur ~31 % der Antworten mit externen Links (Spotlight, 2,4 Mio. Antworten) |
| Perplexity | API | Zitiert in > 77 % der Antworten mit Links |
| Claude | API | |
| Gemini | API | |
| Google AI Overviews / AI Mode | **keine offizielle API** → siehe Abschnitt 6 (Grenzen) | |

Jede gespeicherte Antwort trägt: **Datum/Uhrzeit, Engine, Modellname+Version, Prompt-ID, vollständiger Antworttext, abgeleitete Merkmale**.

### 3.3 Wiederholungen und Rhythmus
- **n = 5 Wiederholungen** je Prompt × Engine × Messlauf (30 × 4 × 5 = **600 Antworten je Messlauf**).
- **Rhythmus: wöchentlich**, gleicher Wochentag, möglichst gleiche Tageszeit (weniger Drittfaktoren).
- **Begründung für n = 5:** erst ab mehreren Ziehungen je Prompt wird aus einer Einzelbeobachtung ein Häufigkeitswert. Die Finite-Sample-Studie (arXiv:2609.05059) zeigt, dass kleine Wiederholungszahlen die gefundene Menge systematisch unterschätzen. **n = 5 ist ein Kompromiss aus Aussagekraft und Kosten** — die tatsächliche Zahl wird vor dem Bau mit den API-Kosten abgestimmt (siehe Abschnitt 8).
- **Die Rohdaten bleiben erhalten** (Abschnitt 3.4), damit jede Auswertung nachvollziehbar und nachrechenbar ist.

### 3.4 Datenspeicher (Pflicht, ohne das ist alles wertlos)
Jede Antwort als Datensatz mit: `timestamp, engine, model_version, prompt_id, prompt_text, answer_text, mentions[], citations[], recommendation(bool), first_mention_position, sentiment, scorer_version`. Vollständige Antworttexte werden aufbewahrt (nicht nur abgeleitete Zahlen), damit jede Auswertung **nachrechenbar** ist.

---

## 4. Noise-Band — die Regel gegen „Vermutungen"

> „An AI assistant's answer is one sample from a distribution … a single check of whether ChatGPT mentions your brand tells you close to nothing." — LLM Pulse, Methodik

- **4 Wochen Vorlauf als Baseline** (4 × 600 = 2.400 Antworten), **bevor die erste Aussage an den Kunden geht.**
- Aus diesen 4 Wochen wird das **Noise-Band** berechnet: die normale Schwankungsbreite der Metriken von Woche zu Woche (z. B. als Spannweite oder Standardabweichung der wöchentlichen Mention Rate).
- **Aussageregel:** Eine Veränderung gilt nur dann als echte Bewegung, wenn sie **das Noise-Band verlässt**. Sonst heißt es wortwörtlich: „innerhalb der Messunsicherheit, keine Aussage möglich."
- Das Noise-Band wird mit jeder neuen Woche neu geschätzt (rollierendes Fenster) und mit jeder Ausgabe mitgeliefert.

---

## 5. DARSTELLUNGSREGELN — Anti-Falschaussagen

Diese Regeln gelten **für jede Ausgabe**: Dashboard-Kacheln, Kundenbericht, Präsentation, Sales-Deck.

### ✅ ERLAUBT (Formulierungsmuster)
- „Watercraft wurde in **34 von 200 Antworten** auf Kategorie-Prompts erwähnt (**17 %**), Messung KW 39, ChatGPT."
- „Mention Rate **17 % ± 4 Prozentpunkte** (Noise-Band aus 4 Vorlaufwochen)."
- „Zitations-Rate auf Perplexity **12 % (24/200)**, auf ChatGPT **3 % (6/200)** — Engines bewusst getrennt ausgewiesen."
- „Veränderung zur Vorwoche **+1,2 Prozentpunkte = innerhalb des Noise-Bands, keine Aussage möglich.**"

### ❌ VERBOTEN
- **Rangplätze** jeder Art („Platz 2 bei KI", „Top-3-Empfehlung") — methodisch nicht belastbar (Fishkin: „full of baloney").
- **Prozentwerte ohne Nenner** und ohne Messfenster.
- **Engines gemittelt** zu einer einzigen „KI-Sichtbarkeit"-Zahl.
- **Marken- und Kategorie-Prompts gemischt** ausgewiesen.
- **Bewegungen unterhalb des Noise-Bands als Trend** zu verkaufen.
- Aussagen über **echte Nutzer-Sichtbarkeit, Klicks oder Umsatz** aus SoV-Daten (das messen wir nicht).
- **Historische Zahlen ohne Modellversion** (nach einem Modell-Update sind alte Werte nicht vergleichbar — das steht dann dabei).

**Zwangskennzeichnung:** Jede SoV-Anzeige im Produkt trägt einen sichtbaren Hinweis: *„Häufigkeitsmessung über N Antworten · Wochensample · Noise-Band ±X · kein Rangplatz"*. Wer die Methodik wissen will, kommt per Klick auf dieses Dokument.

---

## 6. Was NICHT messbar ist — Grenzen (wird dem Kunden so gesagt)

1. **Kein „Rangplatz in AI"** (s. o.). Nicht messbar, Punkt.
2. **Google AI Overviews / AI Mode:** keine offizielle API, nur UI-Zugriff. Damit sind das **Stichproben, keine belastbare Serie**. Wir weisen sie aus oder lassen sie ganz weg — aber wir tun nicht so, als sei es dasselbe Messniveau.
3. **Kein Rückschluss auf Nutzerverhalten:** SoV misst Modell-Verhalten, nicht Klicks, nicht Bekanntheit, nicht Umsatz.
4. **Modell-Updates:** Ein Modellwechsel beim Anbieter verschiebt alle Zahlen. Deshalb ist die Modellversion Pflichtteil jeder Messung; vor/nach einem Update wird eine **Nulllinie neu gezogen** und die alte Serie als „nicht vergleichbar" markiert.
5. **Prompt-Abhängigkeit:** Das Ergebnis gilt nur für unser festgelegtes Prompt-Set. Wer es austauscht, misst etwas anderes.
6. **Kosten/API-Zugang:** Manche Engine lässt keine automatisierte Abfrage zu (Nutzungsbedingungen!). Das wird vor dem Bau je Engine geprüft und dokumentiert — gegen die AGB messen wir nicht.

---

## 7. Kaufen oder selbst bauen — Bewertung

Stand 09/2026 (Quellen in Abschnitt 9). Preise/Leistungen bewegen sich, **vor Kaufentscheid erneut prüfen**.

| Option | Preis (Stand 09/2026) | Stärke | Schwäche für unseren Zweck |
|---|---|---|---|
| **Peec AI** (EU, Standort Berlin) | ab ~€199/Monat (100 Prompts, 4 Engines) | eigene Prompts, saubere Analytics, EU-DSGVO-Passung | **veröffentlicht keine Stichprobengröße** — Tagesfluktuation ist für Kunden nicht von echter Änderung zu unterscheiden (southasiadigital-Vergleich) |
| **Semrush AI Visibility Toolkit** | ab ~$99–199/Monat | riesiger Prompt-Datensatz (239M+), im SEO-Suite-Kontext | globaler Index mischt Marken-/Non-Brand-Prompts, Schwankungen können Datenbankwechsel sein |
| **Otterly.AI** | ab ~$29/Monat | günstiger Einstieg, Storyblok-Partner | kaum offengelegte Methodik, Engine-Abdeckung erst ab höheren Stufen |
| **Profound** | Enterprise-Preis | misst den echten Consumer-Zugang (UI), kein API-Artefakt | teuer, Overhead für kleine Teams |
| **Selbst bauen** (API-Abfragen + eigene Auswertung) | API-Kosten ~je nach Volumen (600 Antworten/Woche) | **volle Kontrolle über Nenner, Wiederholzahl, Noise-Band, Archiv** — genau die Transparenz die die Tools fehlen lassen | wir tragen Methodik, Scoring und Pflege selbst |

**Bewertung gegen Philips Vorgabe („keine Vermutungen oder Falschaussagen"):**
Die kommerziellen Tools liefern **bequemere Zahlen, aber schlechtere Begründungen** — gerade Peec legt die Stichprobengröße nicht offen, und genau die fehlt um Rauschen von Bewegung zu trennen. Wer eine Zahl zeigen will die einer Rückfrage standhält, braucht **den Nenner im Dashboard**. Genau das ist mit einem eigenen Mess-Lauf möglich, mit einem gekauften Tool nur, wenn es Stichprobengröße und Modellversionen exportiert.

**Empfehlung (Vorschlag, Entscheidung liegt bei Philipp):**
**Selbst bauen mit der Methodik aus Abschnitt 3–5**, und *optional* ein günstiges Tool (z. B. Otterly ab $29/Monat) als **Plausibilitäts-Gegenprobe** dazunehmen — nicht als Quelle der Kundenzahl. Vorteil: jede ausgewiesene Zahl ist im Zweifel von uns nachrechenbar.

---

## 8. Umfang / Aufwand / Kosten

- **Prompt-Set:** 30 Prompts × 3 Cluster (Fixierung + Review: ~½ Tag)
- **Mess-Lauf:** 600 Antworten/Woche → API-Kosten je nach Engine (vor dem Bau mit echten Preisen belegen, keine Schätzung in der Doku)
- **Auswertung/Scoring:** Erwähnung + Zitation + Empfehlung automatisierbar; Sentiment braucht einen dokumentierten Klassifikator (Modell + Prompt + Version)
- **Dashboard-Anzeige:** Kacheln mit Nennern + Noise-Band + Hinweis auf Abschnitt 5
- **Vorlauf bis zur ersten Kundenaussage:** 4 Wochen (Baseline), danach wöchentliche Serie

---

## 9. Offene Punkte für Philipp (vor dem Bau)

1. ✅ **ENTSCIEDEN 29.09. (Philipp): SELBST BAUEN** (Abschnitt 7, kein Tool-Kauf).
2. **Welche Engines?** — Google AI Overviews bleibt als **lockere Stichprobe** mit dabei (keine Serie), klar getrennt ausgewiesen. *(Default 29.09., Widerspruch möglich)*
3. **Wettbewerber-Set für Share-of-Voice:** ✅ **GEKLÄRT 29.09.** → `P14_WETTBEWERBER_SET.md` (3 Gruppen: DACH-Manufakturen, Carp-Austria-Aussteller 2026, internationale Marktführer). **Wichtig:** der SoV-Nenner ist **dynamisch** (alle Marken-Erwähnungen in den Antworttexten, kein Filter) — die Liste steuert nur das Detail-Dashboard. Offen: die Top-N für die Detail-Ansicht (Abschnitt 5 der Wettbewerber-Datei).
4. ✅ **ENTSCIEDEN 29.09. (Philipp): n = 5 reicht** (600 Antworten/Woche). Nach den 4 Baseline-Wochen wird am Noise-Band geprüft, ob eine höhere Wiederholungszahl nötig ist.
5. **Scoring Sentiment:** automatisches KI-Scoring (dokumentierter Klassifikator) **plus** manuelle Stichprobe von 20 Antworten pro Monat als Kontrolle. *(Default 29.09., Widerspruch möglich)*

---

## Quellen (Abruf 29.09.2026)

- LLM Pulse — *How to Measure AI Visibility Without Fooling Yourself*: llmpulse.ai/blog/measuring-ai-visibility-methodology
- arXiv:2609.05059 — *Measuring Brand and Source Discovery under Repeated LLM Queries: A Finite-Sample Audit*: arxiv.org/html/2609.05059v2
- arXiv:2408.04667v5 — *Non-Determinism of "Deterministic" LLM Settings*
- Shadow — *How to Measure AI Share of Voice* (5 Metriken, Prompt-Library 15–50): shadow.inc/resources/how-to-measure-ai-share-of-voice
- authoritytech.io — *AI Share of Voice: Definition, Formula, and How to Measure* (Studie 112 Startups / 2.240 Queries; Marken- vs. Kategorie-Lücke 99,4 % → 3,32 %)
- ellevate.fr — *Share of Model* (Fishkin-Zitate, INSEAD/Ariel-Befund)
- llmpulse.ai — *Share of Voice Glossary* (Spotlight-Analyse 2,4 Mio. Antworten: Zitations-Links 77 % Perplexity vs. 31 % ChatGPT)
- southasiadigital.com — *7 Most Accurate AI Visibility Tools 2026 (Methodology Compared)* (Peec: keine veröffentlichte Stichprobengröße)
- Brainlabs — *Your AI Visibility Data Is Wrong (And That's Okay)* (4 Ansätze zur Prompt-Volume-Schätzung im Markt)
