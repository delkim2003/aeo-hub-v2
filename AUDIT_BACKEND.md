# Backend-Audit: AEO Hub V2

**Datum:** 2026-09-17
**Umfang:** Alle Service-Dateien in `web/modules/custom/*/src/Service/`
**Dateien geprüft:** 23 konkrete Services, 18 Interfaces, 4 Service-Definitionen

---

## 1. `\Drupal::` Static Calls

**9 Fundstellen in 3 Dateien** — verstoßen gegen Drupal Best Practices (erschweren Testing, koppeln an globale Infrastruktur).

### NotificationService.php (5× `\Drupal::logger`)
| Datei | Zeile | Call |
|---|---|---|
| `aeo_challenges/src/Service/NotificationService.php` | 35 | `\Drupal::logger('aeo_challenges')->error(...)` |
| `aeo_challenges/src/Service/NotificationService.php` | 54 | `\Drupal::logger('aeo_challenges')->error(...)` |
| `aeo_challenges/src/Service/NotificationService.php` | 73 | `\Drupal::logger('aeo_challenges')->error(...)` |
| `aeo_challenges/src/Service/NotificationService.php` | 92 | `\Drupal::logger('aeo_challenges')->error(...)` |
| `aeo_challenges/src/Service/NotificationService.php` | 113 | `\Drupal::logger('aeo_challenges')->error(...)` |

### ChatAnalyticsService.php (1× `\Drupal::logger`)
| Datei | Zeile | Call |
|---|---|---|
| `aeo_analytics/src/Service/ChatAnalyticsService.php` | 519 | `\Drupal::logger('aeo_analytics')->warning(...)` |

### JsonLdGenerator.php (3× gemischte Statics)
| Datei | Zeile | Call |
|---|---|---|
| `aeo_hub/src/Service/JsonLdGenerator.php` | 205 | `\Drupal::service('path.matcher')->isFrontPage()` |
| `aeo_hub/src/Service/JsonLdGenerator.php` | 681 | `\Drupal::entityQuery('node')` |
| `aeo_hub/src/Service/JsonLdGenerator.php` | 691 | `\Drupal::entityTypeManager()->getStorage('node')->loadMultiple(...)` |

---

## 2. Fehlende Dependency Injection

### Kritisch — Service nutzt `\Drupal::` statt injiziertem Dependency

| Service | Fehlendes DI | Betroffene Static Calls |
|---|---|---|
| `NotificationService` | `LoggerChannelFactoryInterface` | 5× `\Drupal::logger()` |
| `ChatAnalyticsService` | `LoggerChannelFactoryInterface` | 1× `\Drupal::logger()` |
| `JsonLdGenerator` | `PathMatcherInterface` | 1× `\Drupal::service('path.matcher')` |

### JsonLdGenerator — Doppeltes Entity-Interface

`JsonLdGenerator` hat `EntityTypeManagerInterface` als Constructor-Dependency, nutzt aber in `generateProductListJsonLd()` (Zeile 681/691) trotzdem `\Drupal::entityQuery()` und `\Drupal::entityTypeManager()`. Muss auf `$this->entityTypeManager` umgestellt werden.

### Services ohne Interface-Abstraktion

| Service | Anmerkung |
|---|---|
| `LeaderboardService` | Kein Interface, kein `*.services.yml`-Alias — nicht austauschbar/mockbar |
| `AeoMultihubServiceInterface` | Interface existiert, aber keine Implementierung im Codebase |
| `AeoAnalyticsServiceInterface` | Interface existiert, aber keine Implementierung im Codebase |

### HubResolver — Fehlende `readonly`-Properties

`HubResolver` (Zeile 55–58) verwendet `private EntityTypeManagerInterface` statt `private readonly` — inkonsistent mit allen anderen Services.

---

## 3. Exception-Handling

### Bewertungsskala
- ✅ = Solides Exception-Handling
- ⚠️ = Teilweise / Verbesserungswürdig
- ❌ = Kein oder unzureichendes Exception-Handling

| Service | Status | Details |
|---|---|---|
| `ChallengeProgressService` | ⚠️ | Kein Try/Catch bei DB-Queries; Entity-Load-Fehler werden aber durch NULL-Check abgefangen |
| `NotificationService` | ✅ | Alle Methoden mit `try/catch (\Throwable)` + Logger-Output |
| `CreditService` | ❌ | `addCredits()`, `subtractCredits()`, `redeemCredits()`, `approveRedemption()`, `rejectRedemption()` — keine Exception-Handler bei DB-Operationen. `redeemCredits()` wirft generische `\Exception` statt Domain-Exception |
| `ChallengeCompletionService` | ❌ | `checkAndComplete()` — keine Fehlerbehandlung bei DB-/Entity-Operationen |
| `LeaderboardService` | ❌ | Kein Exception-Handling; DB-Fehler brechen ungehindert durch |
| `ChatLoggerService` | ⚠️ | `log()` hat kein Try/Catch; DB-Fehler brechen zum Aufrufer durch (akzeptabel wenn Caller es fängt) |
| `DashboardDataService` | ✅ | `getChatAnalytics()`, `getChatBusinessReport()`, `getLlmStats()`, `getLlmRecords()` mit `try/catch (\Throwable)`; `checkJsonLd()` desgleichen |
| `ChatAnalyticsService` | ✅ | `generateReport()` fängt `LlmException`, `\JsonException`, `\RuntimeException` ab; hat statistischen Fallback |
| `LiveScoreService` | ✅ | `analyze()` mit `try/catch (GuzzleException \| \Throwable)` |
| `ScoreCalculator` | ⚠️ | `evaluateJsonLd()` fängt Exception; andere Methoden nicht (niedriges Risiko) |
| `AeoSocialLinksService` | ✅ | Keine externen Aufrufe, reine Daten-Validierung |
| `HubResolver` | ✅ | Alle Entity-Loads mit `try/catch (\Throwable)` + Fallback |
| `ProductHubMapper` | ⚠️ | `resolveProduct()` hat kein Try/Catch; `mapProduct()` hat es implizit über `$hubId !== NULL`-Check |
| `LlmClient` | ✅ | Strukturierte Exception-Hierarchie: `RequestException` → `GuzzleException` → `\Throwable` → `LlmException` |
| `ShopifyImportService` | ⚠️ | `importProduct()` hat `finally`-Block für Lock-Release, aber kein Catch; `deleteProduct()` ohne Schutz |
| `SitemapGenerator` | ❌ | `generate()` hat kein Exception-Handling; Node-URL-Generierung kann fehlschlagen |
| `AeoChatService` | ✅ | `generateAnswer()` fängt `LlmException` (degraded response); `callWithRetry()` mit Retry-Logik; `retrieve()` mit Try/Catch für URL |
| `AnswerGenerator` | ✅ | Alle 3 Methoden mit `try/catch (LlmException \| \Throwable)` |
| `JsonLdGenerator` | ✅ | Alle Generatoren mit `try/catch (\Throwable)` + Logger |
| `LlmsTxtGenerator` | ⚠️ | `generate()` hat Try/Catch; `getLatestNodes()` hat leeren Catch-Block (kein Logging) |
| `ShopifyLockService` | ✅ | Delegate an LockBackendInterface — kein eigenes Handling nötig |
| `LlmTracker` | ⚠️ | `track()`, `getStats()`, `getRecords()` ohne Try/Catch; `trackRequest()` mit Flood-Schutz |
| `ChatBudgetService` | ❌ | `isAllowed()`, `increment()`, `getUsage()` — keine Exception-Handler bei State-Operationen |

### Empfehlungen

1. **CreditService** — `redeemCredits()` wirft `\Exception`. Sollte `CreditException` (Custom) oder `InsufficientCreditsException` sein.
2. **SitemapGenerator** — `node->toUrl()` kann bei korrupten Entities fehlschlagen → Try/Catch um die Schleife.
3. **LeaderboardService / ChallengeCompletionService / ChatBudgetService** — zumindest Logging bei DB-Fehlern ergänzen.
4. **LlmsTxtGenerator:156** — Leerer `catch (\Throwable)`-Block sollte geloggt werden.

---

## 4. Return-Types

### Fehlende Return-Type-Declarations

| Service | Methode | Zeile | Fehlend |
|---|---|---|---|
| `LeaderboardService` | `getLeaderboard()` | 31 | `: array` (nur via PHPDoc) |
| `LeaderboardService` | `getUserRank()` | 67 | `: ?int` (nur via PHPDoc) |
| `ChatLoggerService` | `log()` | 17 | `: void` (implizit) |
| `ChatLoggerService` | `anonymizePii()` | 45 | `: string` (implizit) |
| `ChatLoggerService` | `buildQuestionStem()` | 59 | `: string` (implizit) |
| `DashboardDataService` | `buildDashboardData()` | 39 | `: array` |
| `DashboardDataService` | `getStats()` | 54 | `: array` |
| `DashboardDataService` | `getScoreDistribution()` | 141 | `: array` |
| `DashboardDataService` | `getCrawlerStats()` | 205 | `: array` |
| `DashboardDataService` | `getLatestNodes()` | 209 | `: array` |
| `DashboardDataService` | `getContentTypes()` | 254 | `: array` |
| `DashboardDataService` | `getHubs()` | 277 | `: array` |
| `DashboardDataService` | `getLlmStats()` | 412 | `: array` |
| `DashboardDataService` | `getLlmRecords()` | 424 | `: array` |
| `ChatAnalyticsService` | `getStats()` | 22 | `: array` |
| `ChatAnalyticsService` | `getStatsForRange()` | 31 | `: array` |
| `ChatAnalyticsService` | `generateBusinessReport()` | 180 | `: array` |
| `ChatAnalyticsService` | `generateBusinessReportForRange()` | 190 | `: array` |
| `LiveScoreService` | `analyze()` | 20 | `: array` |

### Unpräzise Return-Types

| Service | Methode | Problem |
|---|---|---|
| `CreditService` | `redeemCredits()` | Gibt `EntityInterface` zurück — sollte konkreter Typ sein (`TeamRedemption`) |
| `ChatAnalyticsService` | `getStats()` u.a. | Gibt `array` zurück ohne PHPDoc-Struktur-Typisierung |
| `DashboardDataService` | diverse | `array` ohne Struktur-Dokumentation |

### Positive Beispiele (gute Praxis)

| Service | Methode | Warum gut |
|---|---|---|
| `LlmClient` | `chat()` | PHPDoc `@return array{content: string, tokens_used: int, model: string}` |
| `AeoChatService` | `parseResponse()` | PHPDoc `@return array{answer: string, sources: list<...>}` |
| `LlmTracker` | `getRecords()` | PHPDoc `@return list<array{model: string, ...}>` |
| `DashboardDataService` | `getLlmRecords()` | PHPDoc `@return list<array{...}>` |

---

## 5. Zusammenfassung & Priorisierte Maßnahmen

### P0 — Sofort (Sicherheit / Korrektheit)

1. **JsonLdGenerator** — Static Calls entfernen (Zeile 205, 681, 691). `PathMatcherInterface` injizieren, `$this->entityTypeManager` statt `\Drupal::entityQuery()` nutzen.
2. **NotificationService** — `LoggerChannelFactoryInterface` injizieren, 5× `\Drupal::logger()` ersetzen.
3. **CreditService** — Exception-Handling für DB-Operationen ergänzen; `\Exception` durch Domain-Exception ersetzen.

### P1 — Bald (Wartbarkeit / Testbarkeit)

4. **ChatAnalyticsService** — `LoggerChannelFactoryInterface` injizieren (Zeile 519).
5. **LeaderboardService** — Interface erstellen, in `*.services.yml` als Alias registrieren.
6. **SitemapGenerator** — Try/Catch um Node-Verarbeitung in `generate()`.
7. **Return-Types** — Alle 19 fehlenden Return-Type-Declarations ergänzen (vor allem `DashboardDataService` und `ChatAnalyticsService`).

### P2 — Aufräumen (Code-Qualität)

8. **AeoMultihubServiceInterface / AeoAnalyticsServiceInterface** — Implementierungen erstellen oder Interfaces entfernen (toter Code).
9. **HubResolver** — `readonly`-Properties ergänzen (Konsistenz).
10. **LlmsTxtGenerator:156** — Leeren Catch-Block mit Logger versehen.
11. **ChatBudgetService** — Exception-Handling für State-Operationen ergänzen.

---

## 6. Dateiübersicht

| Modul | Services | Static Calls | DI-Fehler | Exc. Fehler | RT-Fehler |
|---|---|---|---|---|---|
| `aeo_challenges` | 5 | 5 | 1 | 2 | 0 |
| `aeo_analytics` | 5 | 1 | 1 | 1 | 14 |
| `aeo_multihub` | 3 | 0 | 0 | 1 | 0 |
| `aeo_hub` | 10 | 3 | 1 | 3 | 5 |
| **Gesamt** | **23** | **9** | **3** | **7** | **19** |
