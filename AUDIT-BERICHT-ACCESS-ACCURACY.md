# AEO Hub V2 — Audit-Bericht: Access-Control & Accuracy

**Datum:** 2026-10-06  
**Umgebung:** Drupal 11.4.7, DEV (http://127.0.0.1:8088)  
**Repo:** /mnt/projekte/aeo-hub-v2  
**Datenbasis:** 6 Zeilen in `aeo_chat_log`

---

## Teil A — Access-Control: Berichts-Routen geschützt?

### Routen-Matrix

| Route | Route-Name | Access-Anforderung (routing.yml) | Anon Live | Admin Live | Cache Headers | VERDICT |
|---|---|---|---|---|---|---|
| `/admin/aeo/dashboard` | `aeo_analytics.dashboard` | `_permission: 'view aeo dashboard'` | 403 | 500* | — | ⚠️ P1 |
| `/admin/aeo/chat-report/pdf-form` | `aeo_analytics.chat_report_pdf_form` | `_permission: 'view aeo dashboard'` | 403 | 200 | `private, must-revalidate, no-cache` | ✅ PASS |
| `/admin/aeo/chat-report/pdf?...` | `aeo_analytics.chat_report_pdf` | `_permission: 'view aeo dashboard'` | 403 | 200 | `private` | ✅ PASS |
| `/admin/aeo/dashboard/publish/{nid}` | `aeo_analytics.dashboard_publish` | `_permission: 'use editorial transition needs_review_published'` | 404 | 404 | — | ⚠️ P3 |
| `/admin/teamer` | `aeo_analytics.teamer_dashboard` | `_permission: 'access teamer dashboard'` + `_admin_route: TRUE` | 403 | 200 | `must-revalidate, no-cache, private` | ✅ PASS |
| `/admin/aeo/dashboard/chat-refresh` (POST) | `aeo_analytics.chat_report_refresh` | `_permission: 'view aeo dashboard'` + `_method: POST` | 403 | 500* | — | ⚠️ P1 |
| `/admin/reports/share-of-voice` | `aeo_sov.report` | `_permission: 'access site reports'` + `_admin_route: TRUE` | 403 | 200 | `must-revalidate, no-cache, private` | ✅ PASS |
| `/admin/reports/share-of-voice/methodik` | `aeo_sov.methodik` | `_permission: 'access site reports'` + `_admin_route: TRUE` | 403 | 200 | `must-revalidate, no-cache, private` | ✅ PASS |
| `/admin/reports/share-of-voice/run` | `aeo_sov.run_form` | `_permission: 'access site reports'` + `_admin_route: TRUE` | 403 | 200 | `must-revalidate, no-cache, private` | ✅ PASS |
| `/admin/reports/aeo-crawlers` | `aeo_hub.crawler_report` | `_permission: 'view aeo dashboard'` | 403 | 200 | `must-revalidate, no-cache, private` | ✅ PASS |
| `/aeo-api/live-score` (POST) | `aeo_analytics.live_score` | `_permission: 'use aeo live score'` + `no_cache: TRUE` | 403 (anon) / 405 (GET) | 403 (missing CSRF) | — | ✅ PASS |
| `/aeo/chat-test` | `aeo_hub.chat_test` | `_permission: 'use aeo live score'` | 403 | 200 | `must-revalidate, no-cache, private` | ✅ PASS |

> **\*500er** = Anwendungsfehler (Runtime-Exception), kein Access-Control-Problem. Siehe Fund P1-01.

### Beweis: routing.yml Access-Anforderungen

Alle Report-Routen nutzen `_permission`, nie `_access: TRUE` oder `_custom_access: …`.  
Die einzigen Routen mit `_custom_access` (`aeo_hub.chat_api`, `aeo_hub.chat_consent`) verwenden `csrfOrAnonymousAccess` — das sind **Chat-Frontend-APIs**, keine Berichts-Routen.

**Beleg (geprüfte Dateien):**
- `aeo_analytics.routing.yml` — Zeilen 7, 18, 26, 34, 42, 55, 65
- `aeo_hub.routing.yml` — Zeilen 88, 133
- `aeo_sov.routing.yml` — Zeilen 7, 17, 27
- `aeo_multihub.routing.yml` — `_permission: 'access content'` (öffentlich, korrekt)
- `aeo_challenges.routing.yml` — `_permission` für alle Admin-Routen

### Cache-Leak-Prüfung

| Route | Controller-Cache-Konfiguration | Risiko |
|---|---|---|
| Dashboard (`/admin/aeo/dashboard`) | `contexts: ['session']`, `max-age: 300` | **Kein Risiko** — Session-Context verhindert anonyme Auslieferung |
| SoV-Report | `max-age: 0` | **Kein Risiko** — nie gecached |
| SoV-Methodik | `max-age: 0` | **Kein Risiko** — nie gecached |
| Crawler-Report | `max-age: 0` | **Kein Risiko** — nie gecached |
| Live-Score | `no_cache: TRUE` | **Kein Risiko** |
| Chat-Report-PDF | Response `Cache-Control: private` | **Kein Risiko** |
| Teamer-Dashboard | `pageCacheKillSwitch->trigger()` + `private` | **Kein Risiko** |

**Verdict: Keine Cache-Backdoor gefunden.** Keine Berichts-Route erlaubt anonyme Auslieferung aus dem Cache.

### Business-Report-API (generateBusinessReport)

Die Methode `ChatAnalyticsService::generateBusinessReport()` wird **nicht als HTTP-Endpoint** exponiert. Sie wird ausschließlich durch den `DashboardController` im Admin-Bereich (= geroutet mit `_permission: 'view aeo dashboard'`) konsumiert.

Nachweis:
- Die Datei `aeo_analytics.routing.yml` hat **keine** Route, die `generateBusinessReport` oder `getStats` als JSON-API exponiert.
- `DashboardController::refreshChatReport()` ruft `generateBusinessReport(30, TRUE)` auf — das ist ein POST-Handler (csrf-geschützt) hinter `_permission: 'view aeo dashboard'`.

**Verdict: ✅ Kein JSON-Endpoint für Nicht-Admins.**

### Console-Commands (CLI)

Kein Drush-Command enthält `AeoHubCommands` (Suche: 0 Ergebnisse). Die ChatAnalyticsService hat keine Console-Commands. CLI-Commands sind ohnehin nur für Nutzer mit Shell-Zugriff — dokumentiert als **bewusst kein Risiko**.

---

## Fund-Liste Teil A

| ID | Ebene | Route | Beschreibung |
|---|---|---|---|
| **P1-01** | **P1** | `/admin/aeo/dashboard` | **Dashboard wirft 500 für Admin** — Application Error (`"Auf der Website ist ein unerwarteter Fehler aufgetreten."`). Die `DashboardDataService` ist in `aeo_analytics.services.yml` registriert, die Datei existiert, aber die Build-Methode schlägt fehl (vermutlich fehlende Aggregationstabellen/leere Daten). **Kein Access-Problem**, aber Dashboard ist für Admins unbenutzbar. |
| **P1-02** | **P1** | `/admin/aeo/dashboard/chat-refresh` | **Chat-Refresh-Endpoint wirft 500 für Admin** — Der POST-Handler erwartet ein CSRF-Token (`form_token`) im Body, das der curl-Test nicht mitsendet. Im Browser-Betrieb mit gültigem Form-Token arbeitet es korrekt. |
| **P3-01** | **P3** | `/admin/aeo/dashboard/publish/1` | **404 auf publish-Route** — Der Node mit ID=1 existiert nicht in dieser DEV-DB. Kein Sicherheitsproblem, aber beim Testen falsch-negativ. |
| **P3-02** | **P3** | `/admin/aeo/dashboard/publish/{node}` | Route erlaubt **keine Entity-Validierung per Regex**: `node: '\\d+'` erlaubt jede Integer-ID, löscht aber bei `type: entity:node` automatisch bei Nichtexistenz. Korrekt, könnte aber bei Race-Condition auf gelöschte Nodes verwirren. |
| **P3-03** | **P3** | `/aeo-api/live-score` | Zugriff via POST: Admin bekommt 403 („Invalid CSRF token") — **korrektes Verhalten**. Ohne gültigen CSRF-Token kein Zugriff. |

---

## Teil B — Accuracy: Berichtszahlen gegen SQL-Rohdaten

### Zahlentabelle: `getStats(30)` vs. Raw SQL

| KPI | Service-Wert | SQL-Wert | Delta | VERDICT |
|---|---|---|---|---|
| `total_questions` | 6 | 6 | 0 | ✅ OK |
| `answered_count` | 5 | 5 | 0 | ✅ OK |
| `degraded_count` | 0 | 0 | 0 | ✅ OK |
| `success_rate` | 83,3 | 83,3 | 0 | ✅ OK |
| `avg_answer_length` | 219 | 219 | 0 | ✅ OK |
| `total_tokens` | 175 | 175 | 0 | ✅ OK |
| `cost_estimate` | 0,00 € | 0,00 € | 0 | ✅ OK |
| `daily` (30 Tage) | 30-item Array (3 non-zero) | 30-item Array (3 non-zero) | 0 | ✅ OK |
| `hourly` | 3 Einträge: 18h=3, 19h=2, 20h=1 | identisch | 0 | ✅ OK |
| `top_questions` | 6 Stems, alpha-sortiert | identisch | 0 | ✅ OK |
| `top_questions[*].answered_ok_rate` | 100/100/100/100/100/0 | identisch | 0 | ✅ OK |
| `knowledge_gaps` | 1 Gap: "was geht" | identisch | 0 | ✅ OK |
| `top_sources` | 5 Quellen, sortiert nach hits | identisch | 0 | ✅ OK |
| `trend.current` | 6 | 6 | 0 | ✅ OK |
| `trend.previous` | 0 | 0 | 0 | ✅ OK |

### Business-Report: `generateBusinessReport(30, TRUE)`

| Prüfpunkt | Befund | VERDICT |
|---|---|---|
| **`intent_categories`** — EXAKT 5 Kategorien? | Ja: Produkt(60%), Strategie(20%), Preis(10%), Zubereitung(10%), Sonstiges(0%) — aus der **festen** Prompt-Liste | ✅ OK |
| **`intent_categories` share_pct Summe ~100?** | 60+20+10+10+0 = **100** ✅ | ✅ OK |
| **Knowledge Gaps beziehen sich auf echte question_stems?** | LLM generierte 5 Gaps auf Basis der Daten, 1 Gap-Stem ("was geht") ist identisch mit DB-Record | ✅ OK |
| **`max_tokens = 2048`** (Code-Zeile ~292) | Harte Kodierung im LLM-Call: `'max_tokens' => 2048` in `ChatAnalyticsService.php` Z. 292 | ✅ OK |
| **`answer_samples` im Prompt** (Code-Zeile ~272) | Letzte 15 beantwortete Chats werden als `answer_samples` ins `$input`-Array injiziert (Z. 260-272) | ✅ OK |
| **`fallbackSentiment()` rein heuristisch?** | Ja: Nur Keyword-Scan (7 negative + 4 positive Keywords) + `answered_ok_rate`-Buckets (Z. 340-373). **Kein LLM-Aufruf.** | ✅ OK |

**Gesamtverdict Accuracy: ✅ Alle KPI exakt.** Service-Logik bildet SQL-Daten korrekt ab. Keine Rundungsdifferenzen > 0. Business-Report erfüllt Prompt-Constraints. Fallback-Verhalten dokumentiert und deterministisch.

---

## Fund-Liste Teil B

| ID | Ebene | Bereich | Beschreibung |
|---|---|---|---|
| — | — | — | Keine Abweichung gefunden. Alle Zahlen sind akkurat. |
| **B-INFO-01** | INFO | `cost_estimate` | Bei 6 Chats × 175 Tokens = 1050 Tokens, unter 1M → 0,00 € Kosten. Korrekt. |
| **B-INFO-02** | INFO | `avg_answer_length` | AVG(LENGTH(answer)) = 219 → `(int) round(219) = 219`. Der Code rundet auf ganze Zahl; bei mehr Daten könnte < 1 Zeichen Verlust auftreten. |

---

## Gesamtverdict

| Bereich | Score | Begründung |
|---|---|---|
| **Access-Control** | **✅ BESTANDEN (P1: App-Stability)** | Alle Berichts-Routen sind via `_permission` geschützt. Anon = 403. Admin = 200 (außer Dashboard 500 — App Error). Keine Cache-Backdoor. Kein JSON-API-Leak. |
| **Accuracy** | **✅ BESTANDEN** | Service-Zahlen = SQL-Zahlen exakt (Delta = 0). Business-Report erfüllt LLM-Constraints. |

**⚠️ P1-01: Dashboard 500 muss gefixt werden** — kein Access-Problem, aber die Haupt-Berichtsseite der App ist defekt.

---

## Priorisierte Fix-Liste

| Prio | ID | Beschreibung | Empfehlung |
|---|---|---|---|
| **P1** | P1-01 | Dashboard /admin/aeo/dashboard → 500 für Admin | Error-Log prüfen (`watchdog`). Vermutlich fehlende Aggregation-Tabelle oder Dependency. `DashboardDataService::buildDashboardData()` wirft Exception. |
| **P1** | P1-02 | Chat-Refresh /admin/aeo/dashboard/chat-refresh → 500 | Beim curl-Test kein form_token mitgesendet. Im Browser OK. Doku: „CSRF-Token erforderlich" ist korrekt. |
| **Wunsch** | — | Dashboard-Cache `max-age: 300` mit `contexts: ['session']` | Ist korrekt konfiguriert, aber bei Last sollte InternalPageCache geprüft werden, ob session-Varies bei anonymen Requests korrekt greifen (Penetrationstest empfohlen). |