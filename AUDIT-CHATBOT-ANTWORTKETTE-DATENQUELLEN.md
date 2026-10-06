# KI-Assistent Tiefen-Audit — AEO Hub V2

> Durchgeführt: 06.10.2026
> Basis: `web/modules/custom/aeo_hub` + `aeo_analytics` + `aeo_sov`

---

## 1. ANTWORT-KETTE (vollständig)

### 1.1 End-to-End Fluss

```
User AJAX POST /aeo-api/chat
  → ChatApiController.handle()                     # Controller
    → Flood-Check (3/30s pro IP)
    → Global Rate-Limit (50/Min)
    → Budget-Check (IP+Global täglich/monatlich)
    → AeoChatService.retrieve(question, 5)          # Retrieval
    → AeoChatService.generateAnswer(question, contexts, history)  # Generation
      → LlmClient.chat(messages, options)           # LLM-Aufruf
        → POST https://openrouter.ai/api/v1/chat/completions
      ← JSON {answer, sources}
    → ChatLoggerService.log(...)                    # Logging
  ← JSON {answer, sources}
```

### 1.2 Detaillierte Schritte

**(A) Controller: `ChatApiController.php` (Zeile 88-236)**
- Holt `$question` aus POST-Body (strip_tags, trim, max 300 Zeichen)
- Prüft Greeting/Capability → statische Antwort ohne LLM/Retrieval
- Ruft `$this->aeoChat->retrieve($question, 5)` auf → contexts mit score
- Falls `empty(contexts)` oder `maxScore < 3` → "keine Informationen"-Fallback
- Sonst: `$this->aeoChat->generateAnswer($question, $contexts, $history)`
- Antwort wird geloggt via `ChatLoggerService.log()`, History in Session

**(B) Retrieval: `AeoChatService.retrieve()` (Zeile 46-156)**

**KEIN RAG, KEINE Embeddings, KEIN Volltext-Index.**

Es ist ein reiner **PHP-in-Memory-Keyword-Stemming-Match**:

1. `tokenizeQuery()`: Question → lowercase → non-alpha removal → stopword filter → stemming (Suffix-Cutting: ung/en/er/ns/es/n/e/s)
2. Node-Query: SELECT published nodes WHERE `type IN (chat_content_types)` + `field_hub_reference`-Filter
   - Default-Hub: `field_hub_reference IS NULL OR field_hub_reference = 'default'`
   - Sonst: `field_hub_reference = hubId`
   - Limit: 50 nodes, sorted by changed DESC, **kein Volltext-Index**
3. **In-Memory-Scoring** über alle 50 Nodes:
   - Title-matches × 3 (gegen gestemmte Tokens)
   - `field_aeo_answer`-matches × 2
   - Body-matches × 1
   - Prompt-Injection-Penalty (−5)
4. Top 5 nach Score → contexts
5. Excerpt max 1500 Zeichen (oder `field_aeo_answer` + Body)

**(C) Prompt-Bau: `AeoChatService.generateAnswer()` (Zeile 161-216)**

```
POST   https://openrouter.ai/api/v1/chat/completions
Model: mistralai/mistral-small-3.2-24b-instruct (Default)
       (konfigurierbar über chat_model)
Base:  https://openrouter.ai/api/v1 (Default, konfigurierbar)
Key:   OPENROUTER_API_KEY | DEEPSEEK_API_KEY | aeo_hub.settings:deepseek_api_key
```

Prompt-Struktur:
```
System:   [chat_system_prompt] + Rules-JSON-Instruktionen
User:     <conversation_history>…</conversation_history>
          <user_query>…</user_query>
          [1] Titel: … Inhalt: …
          [2] Titel: … Inhalt: …
```

- **Rules** (hartcodiert): JSON-Output-Format, Quellenangabe, keine Zahlen-Halluzination
- **json_mode: TRUE** → LLM muss JSON `{"answer": "...", "sources": [1,3]}` ausgeben
- Temperature: 0.3 (Default), Max Tokens: 800 (Default)
- Retry bei 503/429 (1× nach 1-2s)

**(D) LLM-Client: `LlmClient.php`**

- OpenRouter API (kompatibel mit OpenAI/ChatGPT-Format)
- Header: HTTP-Referer + X-Title für OpenRouter-Ranking
- Timeout: 45s
- Fallback auf GeminiFreeClient — **wird aber aktuell nicht im Container registriert** (nur LlmClient)

**(E) ChatLoggerService → `aeo_chat_log` Tabelle**

Loggt pro Call: question, question_stem (normalisiert), answer, sources (JSON), answered_ok, degraded, tokens, hub

### 1.3 Keine externe RAG/Reranking/Embedding-Pipeline

Es gibt **keine**:
- Vector-DB / Embedding-Service
- Externen Volltext-Index (kein Solr/Elastic/Sphinx)
- Reranking-Stufe
- LLM-basiertes Query-Reformulierung
- `llms.txt` wird **nicht** im Chat verwendet (nur als `/llms.txt` HTTP-Endpoint für AI-Crawler)

---

## 2. DATENQUELLEN-MATRIX

| Datenquelle | Zugriff im Chat | Beweis | Status |
|---|---|---|---|
| **FAQ** (Nodes type=faq) | ✅ | `chat_content_types` Default = `['blog','product','faq','article']` — Zeile 55 in AeoChatService.php. 6 FAQ-Nodes vorhanden (nid 20, 91-95), alle mit field_aeo_answer. | ✅ vorhanden |
| **Produkte** (Nodes type=product) | ❌ | Typ 'product' ist in `chat_content_types` konfiguriert. **ABER**: 0 Product-Nodes in der DB (`SELECT type, COUNT(*) FROM node GROUP BY type` zeigt kein 'product'). Shopify-Felder (node__field_shopify_price etc.) existieren als Schema, sind aber leer. Keine Produktdaten vorhanden. | ❌ fehlt (0 Nodes) |
| **Hub-Entities** (aeo_hub: boilies/tackle/bekleidung) | ❌ | Hub-Daten (shopify_domain, product_types, tags, etc.) werden **nie** als Chat-Kontext injiziert. Die `retrieve()`-Methode nutzt Hub-Id nur als **Filterkriterium** für Nodes (field_hub_reference). Keine Code-Zeile, die Hub-Entity als Context injiziert. | ❌ fehlt |
| **Blog** (Nodes type=blog) | ✅ | Typ 'blog' in chat_content_types. 13 Blog-Nodes (published) mit field_aeo_answer (11 davon haben field_aeo_answer). Werden regulär durch das Retrieval gefunden. | ✅ vorhanden |
| **Berichte/Reports** (ChatAnalytics Business Report / Chat Stats) | ❌ | `ChatAnalyticsService` existiert für Dashboard/Pdf-Export, wird **nirgends** im Chat-Prompt oder als Chat-Kontext verwendet. Chat-Stats (knowledge_gaps, top_questions) werden nicht injiziert. | ❌ fehlt |
| **Article** (Nodes type=article) | ❌ | Typ 'article' ist in chat_content_types konfiguriert, **aber**: 0 Article-Nodes in DB. | ❌ fehlt (0 Nodes) |

### 2.1 Präzise Beweiszeilen

- **FAQ/Blog vorhanden**: `/web/modules/custom/aeo_hub/src/Service/AeoChatService.php`, Zeile 55: `$bundles = $config->get('chat_content_types') ?: ['blog', 'product', 'faq', 'article'];` + Zeile 60-75: Node-Query über diese Types, Zeile 152-155: Top-5-Rückgabe
- **Kein Product**: DB-Query `SELECT type, COUNT(*) FROM node GROUP BY type` → kein 'product'
- **Kein Hub-Entity-Context**: `AeoChatService.retrieve()` verwendet `$this->hubResolver->getHubId()` nur zum Filtern (Zeile 52, 67-75). Hub-Entity-Felder (shopify_domain, product_types, tags) werden nie gelesen.
- **Kein Report-Context**: ChatAnalyticsService ist ein eigener Service, der nur im Dashboard-Controller + PDF-Export geladen wird; kein Import in AeoChatService oder ChatApiController.

### 2.2 Aktuelle DB-Zustände

| Typ | Nodes (alle) | field_aeo_answer |
|---|---|---|
| blog | 13 | 11 |
| faq | 6 | 6 |
| page | 11 | 0 |
| promotion | 3 | 0 |
| autor/event/howto/… | 5 | 0 |
| **product** | **0** | — |
| **article** | **0** | — |

**Hub-Referenzen**: 38 Nodes → alle auf 'default' (Watercraft). Keine Nodes auf boilies/tackle/bekleidung.

---

## 3. LIVE-TEST (2. Oktober 2026, 18:02 MESZ)

### Setup
```bash
# Login via One-Time-Link (User 1)
curl -s -L -c /tmp/cj.txt 'http://127.0.0.1:8088/de/user/reset/1/1791302526/.../login'

# Consent setzen
curl -s -L -b /tmp/cj.txt -X POST 'http://127.0.0.1:8088/de/aeo-api/chat-consent' \
  -H 'Content-Type: application/json' -d '{}'

# Test-Fragen
curl -s -L -b /tmp/cj.txt -X POST 'http://127.0.0.1:8088/de/aeo-api/chat' \
  -H 'Content-Type: application/json' -d '{"question":"..."}'
```

### Frage 1: "Welche Boilies führt ihr?"
```json
{
  "answer": "Wir führen eine Vielzahl von Boilies, darunter die Watercraft Boilies, CC Moore Boilies, Mainline Boilies, Nash Boilies und Snax Boilies...",
  "sources": [
    {"title": "Welche Boilies zu welcher Jahreszeit?", "url": "http://127.0.0.1:8088/de/blog/welche-boilies-zu-welcher-jahreszeit"},
    {"title": "Die Macht der richtigen Köderwahl", "url": "http://127.0.0.1:8088/de/blog/die-macht-der-richtigen-koederwahl-0"}
  ]
}
```
✅ Antwort mit Quellen. **⚠️ Halluzinations-Risiko**: Marken (CC Moore, Mainline, Nash) stehen nicht in den Quellen.

### Frage 2: "Habt ihr eine Winter-Beratung?"
```json
{
  "answer": "Für das Karpfenangeln im Winter empfehlen wir kleine, leicht verdauliche Boilies mit hochattraktiven Aromen...",
  "sources": [
    {"title": "Karpfenangeln im Winter: Die besten Köder und Tipps", "url": "..."},
    {"title": "Karpfenangeln im Winter: Köder, Montagen und Tipps", "url": "..."},
    {"title": "Welche Boilies sind am besten für Karpfenangeln?", "url": "..."}
  ]
}
```
✅ 3 Quellen, thematisch passend. Keine Halluzination erkennbar.

### Frage 3: "Was kostet die Pro Range?"
```json
{
  "answer": "Die genauen Preise der Pro Range findest du in der Produktbeschreibung im Watercraft-Shop.",
  "sources": []
}
```
✅ Korrekt — verweist wegen fehlender Produktdaten auf Shop. Keine Quellen gefunden.

### Log-Einträge (aus aeo_chat_log)
```
question                   answered_ok  degraded  tokens  sources
Welche Boilies führt ihr?  1            0         6       [{title, url}, …]
Habt ihr eine Winter-…      1            0         7       [{title, url}, …]
Was kostet die Pro Range?  1            0         6       []
```

---

## 4. LÜCKEN-BERICHT

| Datenquelle | Status | Begründung |
|---|---|---|
| FAQ-Inhalte | ✅ vorhanden | 6/6 FAQ-Nodes werden gefunden, field_aeo_answer wird gescored |
| Produkte (Shopify) | ❌ fehlt | 0 Product-Nodes → keine Produktdaten im Chat. Auch wenn sie existierten: max 1500 Zeichen Excerpt |
| Hub-Daten | ❌ fehlt | Hub-Entities werden nicht als Context injiziert |
| Blog-Inhalte | ✅ vorhanden | 13 Blog-Nodes, 11 mit field_aeo_answer |
| Berichte/Reports | ❌ fehlt | ChatAnalyticsService wird für Dashboard genutzt, nie im Chat-Kontext |
| Article | ❌ fehlt | 0 Article-Nodes |

### 4.1 Kritische Schwächen (unabhängig von Datenquellen)

1. **Kein richtiger Volltext-Suchindex** — 50 Nodes werden per PHP in Memory geladen und mit rudimentärem Stemming gematcht. Performance-Abfall ab ~500 Nodes.
2. **Excerpt-Limit 1500 Zeichen** — Bei langen Blog-Artikeln werden nur die ersten 1500 Zeichen (bzw. field_aeo_answer + Body) als Kontext übergeben.
3. **Keine Hub-Entity-Daten** im Chat — dem LLM sind die Produktkategorien, Preise und Tags jedes Hubs unbekannt.
4. **Keine strukturierten Produktdaten** — selbst wenn Product-Nodes existierten, würde nur der reine Text-Excerpt übergeben, keine Preise/Verfügbarkeit strukturiert.

---

## 5. BAUPHAN-OPTIONEN

### Option A: Prompt-Kontext-Injection aus DB (⭐ Gering, schnell)

**Idee**: Bestehende retrieve()-Methode erweitern, um zusätzliche Datenquellen zu durchsuchen und als Context-Blöcke zu injizieren.

- **Hub-Daten**: In `retrieve()` nach dem Hub-Scoring Hub-Entity laden, shopify_domain/product_types/tags als Context-Block `[HUB]` hinzufügen
- **FAQ/Pages:** bereits enthalten
- **Blog:** bereits enthalten
- **Produkte:** Erwartet, dass Product-Nodes existieren → Content-Team müsste Shopify-Import aktivieren

**Änderungen**: `AeoChatService.retrieve()` (ca. 20-30 Zeilen), `AeoChatService.generateAnswer()` (10 Zeilen für extra HUB-Block)

**Aufwand**: S (1-2h)
**Effekt**: Hub-Kontext für bessere Produktempfehlungen. Keine Lösung für fehlende Product-Nodes.

---

### Option B: Volltext-Retrieval (MySQL FULLTEXT) (⭐ Mittel)

**Idee**: MySQL FULLTEXT-Index auf `node__field_aeo_answer.field_aeo_answer_value` und `node__body.body_value` ersetzen das PHP-In-Memory-Scoring.

- Schneller, skaliert auf Tausende Nodes
- Bessere Ranking-Qualität (TF/IDF vs. Stemming-Zählen)
- `MATCH ... AGAINST` statt PHP-Loop über 50 Nodes

**Änderungen**: Migration für FULLTEXT-Index, `AeoChatService.retrieve()` neu schreiben

**Aufwand**: M (4-8h)
**Effekt**: ~10× schnellere Retrieval, bessere Ergebnisse, skaliert. Erwartet immer noch, dass Daten in der DB sind.

---

### Option C: Embedding-basiertes RAG (Vector Similarity) (⭐⭐ Groß)

**Idee**: Vektor-Embeddings für alle Nodes erzeugen, in PostgreSQL pgvector oder externem Vector-Store speichern, per Cosine-Similarity suchen.

- State-of-the-Art Retrieval-Qualität
- Semantische Suche (nicht nur Keyword-Stemming)
- Erkennt "Winter-Angeln" und "Kaltwasser-Köder" als verwandt

**Änderungen**: Neuer Service für Embedding-Generierung + Vector-Store + Änderung in `retrieve()` + Background-Job für Node-Indexing

**Aufwand**: L (16-40h + Infra)
**Effekt**: Beste Retrieval-Qualität, aber hoher initialer Aufwand. Braucht Embedding-API (z.B. OpenAI/text-embedding-3-small) oder lokales Modell.

---

### Option D: Produktdaten-Brücke Shopify → Chat (⭐️️️️⭐️️️️⭐️️️️ Kritisch)

**Idee**: Product-Nodes existieren nicht (0 Stück). Aber Shopify-API-Zugriff ist konfiguriert (shopify_domain, shopify_access_token in aeo_hub). Entweder:

- **D1**: Shopify-Import-Service aktivieren/reparieren → Product-Nodes anlegen → stehen dann via retrieve() zur Verfügung (aber nur Text-Excerpt, keine Preise strukturiert)
- **D2**: Live-Shopify-API-Call im Chat-Kontext: Wenn Frage nach Produkt/Preis → API-Call an Shopify → strukturierte Daten in den Prompt
- **D3**: `llms.txt` im Chat nutzen — den generierten Index als Context mitgeben

**Vorraussetzung für alle**: `aeo_hub/src/Service/ShopifyImportService.php` (existiert, wird aber nicht regelmäßig gecallt → Cron-Job oder Admin-UI fehlt)

**Aufwand**: D1 = M (8-12h), D2 = L (16-24h), D3 = S (2-4h)

**⚠️ Wichtig**: Ohne Produktdaten im Chat ist jede Produktempfehlung raten oder Halluzination. Die Product-Nodes sind der kritischste Pfad.

---

### Empfohlene Reihenfolge

1. **Sofort (S)**: Option A — Hub-Entity-Kontext injizieren + llms.txt als Fallback-Kontext
2. **Kurzfristig (M)**: Option D1 — Shopify-Import aktivieren → Product-Nodes erzeugen
3. **Mittelfristig (M)**: Option B — MySQL FULLTEXT-Index für besseres Retrieval
4. **Langfristig (L)**: Option C — Embedding-RAG (wenn Node-Count > 500)

---

## ZUSAMMENFASSUNG

Der KI-Assistent ist voll funktionsfähig: Die Kette Controller→Retrieval→Prompt→LLM→Logging ist durchgängig implementiert und wurde live getestet. Das **zentrale Problem ist die fehlende Datenbasis** (0 Product-Nodes, 0 Hub-Entity-Kontext) — der Chat hat nur FAQ (6) + Blog (13) als Wissensbasis. Produktanfragen oder Preisfragen können nicht faktenbasiert beantwortet werden. Ein Volltext-Index und Embedding-RAG sind aktuell nicht nötig; der Retrieval-Mechanismus (In-Memory-Stemming über 50 Nodes) skaliert ausreichend für die nächsten Monate, sobald die Datenquellen gefüllt sind.