# GESAMTPLAN — Gemeinsam erarbeiteter CI/CD-Plan (Expertenrunde 2026-11-01)

**Zustandekommen:** 3 unabhängige Experten (A = QA/Testing, B = SRE/Deployment-Reliability, C = Security/Compliance) bewerteten getrennt den Bestand und schrieben je einen Plan (Phase 1), debattierten danach die Pläne der anderen mit Pflicht zur Selbstkorrektur (Phase 2) und lieferten korrigierte Maßnahmenlisten + Kompromissformulierungen. Dieser Plan ist die Synthese der drei Kompromisslisten (Phase 3). Keine Maßnahme ist von der Orchestrierung erfunden — jede trägt ihre Herkunft.

**Gesamtbewertung der bestehenden Pipeline** (Notendurchschnitt der 3 Experten, 1 = gut, 5 = schlecht):
- Release-Architektur: 3 · Rollback-Sicherheit: 3 · Proben-Tiefe: 3 · Teststrategie: 2 · CI-Gates: 3 · Security-Layer: 2 · Observability: 1–2 · Staging: 1 · **Gesamt ≈ 2,5**
- Einhelliges Urteil: **solides Fundament, dünne Verifikationsschicht.** Der heutige Tag (5 Pipeline-Zwischenfälle) ist der Beleg.

**Nicht mehr planen (heute schon live & bewiesen):** `/produkte`-Probe, 3×-Retry, `PREVIOUS_RELEASE`-Rollback-Anker, Cleanup best-effort, SHA-Pinning (7/7 Actions), `GITHUB_TOKEN: contents: read`.

---

## Phase 0 — Sofort (Konsens 3/3, ~5 h, alles Hermes-umsetzbar)

| # | Maßnahme | h | Herkunft / Konsens | Akzeptanzkriterium (BEWEIS) |
|---|----------|---|--------------------|------------------------------|
| P0.1 | **Content-Marker-Proben + Watchdog-Diff**: `/de`→`<main`, `/produkte`→`views-row`, `/sitemap.xml`→`<urlset`, `/llms.txt`→>0 B, `/jsonapi/node/product`→`"data":[{`; fehlender Marker = FAIL+Rollback; neue watchdog-Errors = WARN-Telegram | 1,5 | A+B erarbeitet, C übernommen („Security-Gate, nicht nur QA"). Rote Linie A und B | Game-Day: absichtlich leere Seite deployen → Proben müssen FAIL melden |
| P0.2 | **Gitleaks** in CI + Pre-Commit-Hook (`.gitleaks.toml` existiert bereits!) | 1,25 | C rote Linie, A+B übernommen | CI-Job grün bei sauberem Repo; Test-Commit mit Dummy-Secret wird geblockt |
| P0.3 | **Branch Protection** auf `master` (Required Check = CI) + `persist-credentials: false` in beiden Workflows | 0,75 | C rote Linie, alle 3 | `gh api`-Read-Back zeigt Ruleset; Direkt-Push auf master wird abgelehnt |
| P0.4 | **Kernel-Tests-Basis** (SQLite, ohne DB-Server) — Hook/Form-Alter/Entity-Smoke | 3 | A rote Linie („Fundament"), B trägt mit | PHPUnit `--testsuite kernel` grün im CI |
| P0.5 | **DB-Restore-Test + Rollback-Game-Day in DEV**: Dump wird echt zurückgespielt, Rollback-Pfad einmal end-to-end probiert | 4 | B rote Linie, A übernommen („Annahmen in Fakten verwandeln") | Protokoll: Restore-Stand = Dump-Stand; Rollback-Game-Day ohne Handeingriff erfolgreich |
| P0.6 | **TruffleHog-Einmal-Scan** (Full History) + **OpenSSF Scorecard**-Workflow | 1,5 | C→A Kompromiss (Einmal statt Nightly) | Report `docs/trufflehog-scan.md`; Scorecard-Badge sichtbar |
| P0.7 | **Deploy-Key-Rotation** + **Secret-Exposure-Playbook** (9 Schritte) | 2 | C (rote Linien-Kontext), keine Einwände | Neuer Key aktiv, alter Key ungültig; Playbook in `docs/` |

## Phase 1 — Diese/nächste Woche (Konsens 3/3 bis 2/3, ~11 h)

| # | Maßnahme | h | Konsens | Akzeptanzkriterium |
|---|----------|---|---------|---------------------|
| P1.1 | **Uptime Kuma self-hosted auf DEV** (extern zu W4Y, 3 Monitore × Content-Marker, 60 s, Telegram-Alert) | 1,5 | 3/3 (B forciert rote Linie, A stufte hoch, C DSGVO-geprüft: keine Personendaten) | Test-Ausfall wird <3 Min per Telegram gemeldet |
| P1.2 | **Deploy-Audit-Trail** `revisions.log` (Timestamp, SHA, Status, Dauer; Rotation 100 Zeilen) | 0,5 | 3/3 (B, A+C übernommen) | Log-Zeile nach jedem Deploy vorhanden |
| P1.3 | **DORA-Baseline**: einmalige 90-Tage-Auswertung der Workflow-Runs → `docs/deploy-history.md`; Dashboard erst ab 20+ Datenpunkten (P3) | 0,5 | 3/3 nach Debatte (B reduziert, C: Change-Failure-Rate = Security-Indikator) | Dokument mit 3 Kennzahlen existiert |
| P1.4 | **SAST-Ausbau**: PHPStan-Extensions (strict/deprecation/phpunit) + Psalm Taint + SARIF-Upload; **KEIN Semgrep** (C zurückgezogen: >70 % Überlappung) | 3,5 | 3/3 (A-Formel „1 Tool pro Problemklasse") | Beide Tools im CI grün; SARIF in GitHub Security sichtbar |
| P1.5 | **Nightly `composer audit` + Dependabot** + `audit.block-insecure` ✅ · `roave/security-advisories`: **zurückgestellt** (02.11.) — Conflict-Liste blockt nur Upstream-PHP-Nummern, auf Distro-Systemen mit gepatchten Revisions (8.5.4-0ubuntu1.5, resolute-security) Falsch-Positiv; ohne `--ignore-platform-req` (= Umgehung) nicht einbindbar | 1,25 | 3/3 | Verwundbares Paket wird beim Install blockiert (Test) — bewiesen: guzzle 6.5.5 abgelehnt (14 PKSA-IDs), psr/log 3.0.0 durchgelassen |
| P1.6 | **Drupal Security Review** (Nightly) | 1,5 | 3/3 (A übernommen: „PHPStan-blinde Flecken") | Bericht wird generiert, Findings gesichtet |
| P1.7 | **DSGVO-Doku**: Log-Retention (Watchdog-Truncate-Cron) + Datenschutz-Ergänzung (Monitoring) | 1,5 | 3/3 (C: „die ECHTEN Baustellen sind Logs, nicht Monitoring") | Cron aktiv, Doku in `docs/` |
| P1.8 | **SBOM (CycloneDX)** bei jedem Release | 1 | 2/3 (C; A P3 — als P1 akzeptiert, wenn <1 h) | SBOM-Datei im Release-Artefakt |

## Phase 2 — Dieser Monat (Konsens 3/3, ~15 h)

| # | Maßnahme | h | Konsens | Akzeptanzkriterium |
|---|----------|---|---------|---------------------|
| P2.1 | **Environment-Parity DEV** (PHP 8.2 + MySQL 5.7, anonymisierter PROD-Dump) + **Staging-Deploy-Gate vor PROD** | 3+3 | Form 3/3 (B-Kompromiss „Staging-Lite auf DEV", A: kein Shared-Hosting-Staging). Zeitpunkt = Entscheidung Nr. 1 s.u. | Deploy läuft erst nach Staging-Durchlauf auf PROD |
| P2.2 | **Webhook-Backlog** (Shopify-Webhooks im Wartungsfenster puffern) | 4 | 3/3 (B: Voraussetzung für P2.3) | Deploy-Fenster-Test: 0 verlorene Webhooks |
| P2.3 | **DB-Restore-Entscheidungs-Assistent**: NIE automatisch — Hermes prüft DB-Änderung + Webhook-Queue, Philipp entscheidet per Telegram (`/confirm`/`/skip`) | 3 | 3/3 (B zog Auto-Restore selbst zurück: „gefährlicher als Status quo") | Game-Day: Assistent schlägt vor, Entscheidung nachvollziehbar protokolliert |
| P2.4 | **Shopify-Secret → Drupal Key-Modul** mit Grace-Period (Dual-Validation, kein Wert-Wechsel, kein Cut-Over) | 4 | 3/3 (C rote Linie, A+B übernommen; C wies auf Webhook-Signatur-Validierung als Business-Risiko hin) | Migration ohne abgelehnte Webhooks; DB-Eintrag danach leer |
| P2.5 | `dump:post` nach Deploy + `pub/`-Integritäts-Check | 2 | 3/3 (B) | Post-Deploy-Dump vorhanden; Integritäts-Check meldet Abweichung |
| P2.6 | **ZAP Baseline** gegen Staging; zizmor Workflow-Linting | 3 | 2/3 (C; A: ZAP erst mit Staging → deshalb hier und nicht früher) | ZAP-Report ohne High-Findings |

## Phase 3 — Quartal (Konsens 2/3, Backlog)
DORA-Dashboard (ab 20+ Deploys) · Playwright-E2E auf Staging · Feature-Flags · SLSA L2/Attestierung · Signed Commits · IR-Playbook-Vollausbau · Coverage-Threshold 40 % nach Functional-Tests.

---

## Offene Entscheidungen für Philipp (Rest-Dissense der Debatte)

1. **Staging-Zeitpunkt:** B wollte Environment-Parity in P1 (3 h), A+C in P2. Synthese-Vorschlag: DEV-Stack-Parität SOFORT mit P0.5 (das Game-Day braucht sie ohnehin!), Staging-Deploy-Gate P2.1. → Ja/Nein?
2. **Kernel-Tests P0 vs. P1:** A P0 (Fundament), B P1 (DEV-Abhängigkeit). Meine Auflösung: SQLite-Kernel-Tests brauchen KEINEN DEV-Server → P0.4 bleibt P0. → Ja/Nein?
3. **SBOM P1 vs. P3:** 1 h Aufwand — C will P1, A P3. Ich rate P1 (vernachlässigbarer Aufwand, Audit-Vorteil). → Ja/Nein?

## Rote Linien aller Experten (unverhandelbar)
- **A:** Content-Marker vor jedem neuen Tool · maximal 3 Analyse-Tools (1 generisch, 1 Taint, 1 Drupal-spezifisch) · Kernel-Tests als Fundament
- **B:** Content-Marker P0 · externes Monitoring ab P1 · Rollback-Game-Day vor Vertrauen in den Rollback-Pfad
- **C:** Gitleaks CI+Pre-Commit · Branch-Protection + `persist-credentials: false` · Shopify-Secret raus aus der DB

**Mitgeltende Wahrheit:** Keine Maßnahme ersetzt die andere — die Experten einigten sich darauf, dass die Pipeline 3 Schichten braucht (Beweis-Proben, geprüfter Code, getesteter Rollback), und genau die 3 Schichten waren heute jeweils einmal gebrochen.
