# AEO-DASHBOARD — KOMPLETT-AUDIT 23.12.2026 (12 Experten, 2 Batches)

**Scope:** `/admin/aeo/dashboard` (Modul `aeo_analytics`) + zuliefernde Module (`aeo_sov`, `aeo_challenges`, `aeo_hub`-Services)
**Methode:** 6+6 Experten (statisch, READ-ONLY) + eigene Live-Tests auf PROD (Browser, Vision, SQL-Read-Back) + SAST (PHPStan L6, PHPCS)
**Verifikation:** Alle ROT-/ORANGE-Funde von Hermes gegengeprüft (read_file/grep) — Kennzeichnung siehe unten.

## Gesamtergebnis

| Bereich | Batch | Verdict | ROT | ORANGE | GELB |
|---|---|---|---|---|---|
| Security/Access (aeo_analytics) | 1 | PROCEED 98% | 0 | 0 | 3 |
| Dashboard-Rendering | 1 | PAUSE 90% | 1 ✅ | 3 | 5 |
| Daten-Service | 1 | PROCEED 92% | 0 | 0 | 4 |
| Chat + PDF-Kette | 1 | PAUSE 92% | 0 | 2 | 7 |
| Score-Logik + Tests | 1 | PAUSE 94% | 1 ✅ | 2 | 3 |
| Frontend/Teamer/Hooks | 1 | PROCEED 92% | 0 | 4 | 4 |
| Sov-Datenfluss | 2 | PROCEED 92% | 0 | 0 | 3 |
| Sov-Engine | 2 | PROCEED 92% | 0 | 1 ✅ | 6 |
| Challenge-Admin | 2 | PROCEED 95% | 2→ORANGE | 2 | 2 |
| Challenge-Teamer/Access | 2 | PROCEED 97% | 0 | 0 | 1 |
| LLM-Client | 2 | PROCEED 90% | 1→ORANGE | 2 | 2 |
| Generatoren (JSON-LD/llms.txt/Sitemap) | 2 | PAUSE 95% | 0 | 1 | 5 |

**Korrigierte Klassifizierungen (Hermes-Review):**
- ChallengeAdmin R1/R2 (statische `\Drupal::service()`-Aufrufe): Experte ROT → **ORANGE** (Architektur-/CI-Verstoß, kein Sicherheits-/Datenrisiko)
- LlmClient F001 (API-Key Config-Fallback): Experte ROT → **ORANGE** (Key-Priorität ist bereits settings.php → ENV → Config; Config ist nur letzte, als „veraltet" markierte Stufe — Exposure nur bei config:export ohne settings.php)

## 🔴 ROT (2, beide von Hermes verifiziert)

1. **Kein try/catch um `buildDashboardData()`** — `DashboardController.php:49` — Exception = WSOD der gesamten Seite. VERIFIZIERT.
2. **`extractJsonBlock` ohne String-Kontext** — `LiveScoreService.php:108-129` — `{` in LLM-Strings korrumpiert Depth-Zähler → Live-Score stirbt still. VERIFIZIERT.

## 🟠 ORANGE (15)

aeo_analytics:
1. PII nur als Zahlen maskiert, Namen/E-Mails/Telefon gehen an OpenRouter — `ChatAnalyticsService.php:239` ✅VERIFIZIERT (DSGVO, höchste Dringlichkeit)
2. PublishNodeForm ohne Eigentümer-Prüfung (fremde Nodes publishbar) — `PublishNodeForm.php:82` ✅VERIFIZIERT
3. Statischer `\Drupal::database()` — `TeamerDashboardController.php:192` ✅VERIFIZIERT
4. Statischer `User::load()` — `TeamerDashboardController.php:258`
5. CSS-Injection via querySelector-Template-Literal — `live-score.js:90`
6. Unescaped Kategorie-Namen (Business-Report-Fallback) — `DashboardController.php:473`
7. 3× stille Catch-Blöcke (Challenges-Sektion) — `DashboardController.php:875-893` ✅VERIFIZIERT
8. Stiller Catch maskiert SoV-Fehler („Fehler" = „keine Daten") — `DashboardController.php:1031`
9. Race Condition Refresh-Throttle — `ChatRefreshForm.php:74`
10. Race Condition Report-Key-Register — `ChatAnalyticsService.php:586`
11. Boundary-Tests fehlen (factorAnswer/factorTitle-Grenzen) — `ScoreCalculatorTest.php`

Module:
12. Gemini-Pfad ohne Retry (Log behauptet „nach Retry") — `SovRunner.php:277-308` ✅VERIFIZIERT
13. User-Query + History ungefiltert in LLM-Prompt (Prompt-Injection) — `AeoChatService.php:429/433`
14. Statische `\Drupal::service()` in ChallengeAdminController — `:194` (form_builder), `:498` (file_url_generator)
15. N+1 Queries + kein Cache in SitemapGenerator — `SitemapGenerator.php:82-133`

## 🟡 GELB (Höhepunkte, ~35 gesamt)

- **Zahlen-Widerspruch PROD** (Live-Fund): Übersicht „228 veröffentlicht" vs. Hubs-Summe 217 — 11 Blogs `moderation_state=published` + `status=0` → nicht erreichbar, aber als live gezählt (`DashboardDataService::getStats()` vs `getHubs()`)
- **PHPCS: 113 Errors in ScoreCalculatorTest.php** (leere Doc-Comments) — reißt die CI-Gate bei jeder Änderung
- ~25 fehlende `?? 0`-Null-Checks (DashboardController)
- getStats-JOIN ohne `revision_id`+`langcode` (Zähl-Inflation mehrsprachig) — `DashboardDataService.php:110`
- `sources` ohne PII-Anonymisierung — `ChatLoggerService.php:34`
- API-Key Config-Fallback (deprecated) — `LlmClient.php:45`; User-Antwort stumm '' bei fehlendem choices-Key — `LlmClient.php:80`; Timeout hart 45s — `:74`
- Gemini-Free: sleep(10) blockiert, kein Rate-Limit/Timeout für LlmClient — `SovRunner.php:110-115`
- SovScorer: json_decode ohne Fehlerprüfung, mentions ohne String-Filter, Leerstring-Sentiment — `SovScorer.php:84/86/112`
- Regex `planned:(\d+)` ohne Whitespace-Toleranz — `SovRunState.php:35`; tote Variable `$allRunIds` — `SovAggregator.php:73`
- ChallengeAdmin: Dead Code `$slaNotice`, 7 Hooks ohne Return-Type (CI!), 10× globales `t()`, accessCheck(FALSE) ohne Kommentar
- ChallengeTeamer: CSRF-Token unescaped konkateniert — `:344`
- Generatoren: Markdown-Link-Titel mit `[`/`]` bricht Syntax — `LlmsTxtGenerator.php:80`; HTML-Entities in Descriptions — `:169/247`; Breadcrumb ohne urldecode — `JsonLdGenerator.php:760`; 2× Dead Code — `:645/:1029`
- „Punktzahl 0" statt „—" für unscorete Bundles (Anzeige)

## Count-0-Features (Scope-Frage an Philipp)
Crawler-Aktivität (0 erfasst), Share of Voice (keine Messdaten), LLM Analytics (2 alte Calls) — tot oder ausbauen?

## Widerlegte Verdachte (50+)
CSRF live-score ✅ · keine offenen Redirects ✅ · kein XSS im JS (textContent) ✅ · JS-Race durch abortController ✅ · keine Division durch Null ✅ · PDF-Escaping korrekt ✅ · Permissions definiert ✅ · kein IDOR in Teamer-Controllern (Ownership-Checks da) ✅ · SocialDownload ohne Traversal ✅ · SQL überall parameterisiert ✅ · JSON-LD-Injection via JSON_HEX_TAG geschützt ✅ · Sitemap ohne Titel-Injection ✅ · Score-Gewichtungen konsistent ✅

## Meine Live-Funde (ergänzend)
- DEV-500er (Template-Rename ohne `drush cr`) — behoben, PROD sicher durch Deploy-Rebuild
- PATCH-PLAN-Status stale („PATCH-HOCH bauen ⏳" obwohl deployed)
- Alle 13 Dashboard-Sektionen rendern auf PROD (visuell + DOM verifiziert), 232 Nodes
