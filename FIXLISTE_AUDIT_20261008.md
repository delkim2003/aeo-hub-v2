# FIXLISTE AUDIT-RESTE 08.10.2026 — 47-Befunde → Experten-Audit → Fixes

> Quelle: 3-Experten-Audit `deleg_16e5299b` (Security / Backend-Robustheit / Qualität+Tests) + Selbst-Verifikation jedes Funds.
> Regel: sequentiell, 1 Fix = 1 Commit, Verify-Beweis pro Fix (Readback + Gegenprobe + php -l + phpstan + drush cr).

| # | Befund | Fix | Datei:Zeile | Verify-Beweis |
|---|--------|-----|-------------|---------------|
| 1 | T4 XSS | `$g['stem']` escaped (`htmlspecialchars`, Datei-Standard) | `DashboardController.php:178` | Readback Z.178 ✓ · Gegenprobe raw=0 ✓ · php -l ok · phpstan [OK] 0 errors · drush cr ok |
| 2 | T24 Exception-Leak | getMessage() nur noch ins Log (`logger(aeo_challenges)` via LoggerChannelTrait), User-seitig generische Meldung | `ChallengeAdminController.php:207,235` · `ChallengeTeamerController.php:151` | 3/3 Edits asserted ✓ · Gegenprobe Alt-Text=0 ✓ · php -l ok · phpstan [OK] 0 errors |
