# TruffleHog Full-History-Scan — AEO Hub V2 (P0.6b, 2026-11-01)

**Tool:** trufflehog 3.99.7 (`git file://.`, Full History, 1.046 Commits, ~40 MB)
**Ergebnis:** 2 Findings, beide `verified: false` = keine validen Secrets.

| # | Detector | Datei | Commit | Bewertung |
|---|----------|-------|--------|-----------|
| 1 | Shortcut | `config/sync/language/en/navigation.block_layout.yml` (Z. 7) | cd0442c6 | False Positive — Navigations-URL in Config-Datei, kein Secret |
| 2 | URI | `web/sites/default/default.settings.php` (Z. 346) | c39668d8 | False Positive — Drupal-Default-Template mit Beispiel-URL, kein Secret |

**Fazit:** Git-History ist secret-frei. Kombination aus Gitleaks (CI, laufend, `no leaks found`) + TruffleHog (Einmal, Full History) = Secrets-Scan-Grundlage für P0.2 abgeschlossen.

**Wiederholung:** Kein Nightly-TruffleHog nötig (Experten-Kompromiss: Einmal-Scan reicht, laufende Detektion übernimmt Gitleaks im CI + Pre-Commit).
