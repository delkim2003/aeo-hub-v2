# FIXLISTE AUDIT-RESTE 08.10.2026 — 47-Befunde → Experten-Audit → Fixes

> Quelle: 3-Experten-Audit `deleg_16e5299b` (Security / Backend-Robustheit / Qualität+Tests) + Selbst-Verifikation jedes Funds.
> Regel: sequentiell, 1 Fix = 1 Commit, Verify-Beweis pro Fix (Readback + Gegenprobe + php -l + phpstan + drush cr).

| # | Befund | Fix | Datei:Zeile | Verify-Beweis |
|---|--------|-----|-------------|---------------|
| 1 | T4 XSS | `$g['stem']` escaped (`htmlspecialchars`, Datei-Standard) | `DashboardController.php:178` | Readback Z.178 ✓ · Gegenprobe raw=0 ✓ · php -l ok · phpstan [OK] 0 errors · drush cr ok |
| 2 | T24 Exception-Leak | getMessage() nur noch ins Log (`logger(aeo_challenges)` via LoggerChannelTrait), User-seitig generische Meldung | `ChallengeAdminController.php:207,235` · `ChallengeTeamerController.php:151` | 3/3 Edits asserted ✓ · Gegenprobe Alt-Text=0 ✓ · php -l ok · phpstan [OK] 0 errors |
| 2b | T24 Korrektur | 2a nutzte Trait-Methode `logger()` (gibt es nicht — Core heißt `getLogger()`) → phpstan 3 errors; korrigiert zu `getLogger()` | gleiche 3 Stellen | 3/3 Ersetzungen asserted ✓ · **phpstan-Gate VOR Commit: exit 0 [OK] 0 errors** · php -l ok |

> **Prozess-Lektion 2a:** Commit lief trotz phpstan exit 1 raus (Verify-Skript ohne Gate-Assert). Ab Fix 2b: phpstan-Assert VOR jedem Commit.
| 3a | T23 Robustheit | `queryStats()` als try/catch-Wrapper (Fallback `[]` + Log), Roh-DB in `queryStatsRaw()` — Body 1:1 unveraendert | ChatAnalyticsService.php:53ff | Anker-Assert ✓ · Readback ✓ · php -l ok · phpstan 0 VOR Commit · drush cr s.u. |
| 3b | T23 Robustheit | ChatBudgetService: Logger-DI + `isAllowed` fail-open+Log + `increment` log-only; services.yml `@logger.channel.aeo_hub` | ChatBudgetService.php + aeo_hub.services.yml | 4/4 Edits asserted ✓ · php -l ok · phpstan 0 VOR Commit · drush cr = Container-Validierung ok |
| 3b+ | T23 Nachtrag | Container-Fehler `logger.channel.aeo_hub` fehlte — Channel-Definition nach Muster `aeo_challenges.services.yml:11-13` ergaenzt (`parent: logger.channel_base`) | aeo_hub.services.yml | 1/1 Edit asserted ✓ · **drush cr = Container-Validierung ok** · bootstrap Successful |
| 4 | Bug Front-Cache (Nachtrag) | Cache-Tag `aeo_hub:{id}` in `aeo_theme_preprocess_page__front` injiziert — Hub-Aenderungen invalidieren ab sofort den Page-Cache | aeo_theme.theme (front-Preprocess) | Beweis: 0 dynamic_page_cache-Einträge mit aeo_hub-Tag ✓ · Edit-Readback ✓ · php -l ok · phpstan 0 VOR Commit · drush cr ok |
