# Expertin C: Application Security & Compliance — Bewertung und Plan

> **Rolle:** Application-Security-Engineerin + Compliance-Advisorin  
> **Fokus:** Supply-Chain-Sicherheit, Secrets-Management, Schwachstellen-Scanning, DSGVO/NIS2, Auditierbarkeit  
> **Haltung:** Verhältnismäßigkeit ist Pflicht — aber drei schnelle Schläge sind nicht verhandelbar.  
> **Budget:** 0 € | **Team:** 1 Maintainer + AI-Agent | **Phase:** Beta, wenig Traffic

---

## Bewertung des Bestehenden

### 1. Supply-Chain-Hardening — Note 2

**Was läuft (gut):**
- Alle 7 GitHub Actions sind auf vollständige 40-Hex-Commit-SHAs gepinnt — nicht auf Tags, nicht auf Branches. Das ist der Goldstandard und schützt vor Supply-Chain-Angriffen vom Typ tj-actions CVE-2025-30066. Die SHAs sind in beiden Workflows (`ci.yml`, `deploy-releases.yml`) konsistent und dokumentiert.
- `composer validate --strict` + `composer audit --locked` im CI als hartes Gate.
- `composer install`, nie `composer update` in der Pipeline — Content-Hash des Locks wird respektiert.
- Kein Dependabot/Renovate für Action-Updates — die SHAs liegen statisch und werden nicht automatisch aktualisiert.

**Was fehlt:**
- Kein Dependabot für `github-actions` — veraltete SHAs bleiben unbemerkt (z. B. `checkout@11d5960` ist v4, aber nicht die neueste v4-SHA).
- Kein SBOM (CycloneDX/SPDX) — kein maschinenlesbarer Nachweis, was deployed wurde.
- Kein `roave/security-advisories:dev-latest` als Composer-Metapaket — verhindert nicht das Require verwundbarer Pakete.
- Kein `audit.block-insecure` in `composer.json`.
- Kein Nightly-Composer-Audit gegen neue CVEs nach Merge.

**Begründung Note 2:** SHA-Pinning ist exzellent umgesetzt (besser als 90 % der Projekte). Die fehlende Automatisierung der SHA-Updates und das fehlende SBOM drücken die Note — beides ist aber mit geringem Aufwand nachholbar.

---

### 2. Secrets-Management — Note 4 (mangelhaft)

**Was läuft (ausreichend):**
- Environment-Secrets `SSH_DEPLOY_KEY` und `DEPLOY_KNOWN_HOSTS` im `production`-Environment getrennt vom Repo.
- `workflow_dispatch` mit `confirm='deploy'`-Guard — verhindert versehentliche Deploys.
- `.gitleaks.toml` existiert mit Allowlist für Drupal-Core/Vendor-Fehlalarme.

**Was fehlt (kritisch):**
- **Kein Gitleaks im CI.** Die `.gitleaks.toml`-Datei liegt im Repo, aber kein Workflow nutzt sie. Secrets, die versehentlich committed werden, bleiben unentdeckt.
- **Kein Pre-Commit-Hook** mit Gitleaks — Secrets können lokal committed und gepusht werden.
- **Shopify-API-Secret liegt in der DB** als `aeo_hub.shopify_api_secret` — nicht im Drupal-Key-Modul mit Environment-Provider. Bei DB-Dump-Leak ist das Secret kompromittiert.
- **Kein dokumentierter Secret-Rotation-Plan** — der Deploy-Key existiert seit Setup. Kein Expiry, kein Rotation-Trigger.
- **Kein Secret-Exposure-Playbook** (kein `docs/SECRET-EXPOSURE-PLAYBOOK.md`).
- **Kein TruffleHog Full-History-Scan** — falls jemals Secrets in der Git-History liegen, bleiben sie dort.

**Begründung Note 4:** Secrets-Scanning ist die größte Einzellücke. Das Shopify-Secret in der DB ist ein reales Risiko — ein DB-Dump-Leak (Backup, Staging-Kopie, Admin-Fehler) exponiert das Secret sofort. Gitleaks-Tooling ist vorbereitet, aber nicht aktiviert. Das ist, als hätte man einen Rauchmelder in der Schublade.

---

### 3. Schwachstellen-Scanning (SAST/DAST) — Note 4 (mangelhaft)

**Was läuft (Basis):**
- PHPStan Level 6 mit Baseline als SAST-Basis.
- PHPCS mit Drupal + DrupalPractice als Coding-Standard-Enforcer.
- `composer audit --locked` als Dependency-Scanner.
- PHP Lint als Syntax-Gate.

**Was fehlt:**
- **Kein Psalm mit Taint-Analysis** — kein Erkennen von SQLi/XSS/Command-Injection über Datenflüsse. PHPStan allein analysiert Typen, nicht Taint.
- **Kein Semgrep** — keine OWASP-Top-10-Regeln für PHP/Drupal.
- **Kein DAST** — kein OWASP ZAP Baseline Scan, kein Nuclei. Null automatisierte Prüfung des laufenden Systems.
- **Kein Drupal Security Review Modul** (`drush security-review`) im CI oder als Scheduled Job.
- **Keine SARIF-Integration** — PHPStan-Ergebnisse landen nicht im GitHub Security Tab.
- **Kein CodeQL** — Free-Tier erlaubt kein CodeQL für private Repos, daher strukturelle Lücke (nicht behebbar ohne Budget).

**Begründung Note 4:** PHPStan ist solide, aber allein kein SAST-Programm. Ohne Taint-Analysis und DAST fliegen Injection-Schwachstellen und Konfigurationsfehler unter dem Radar. Der Sprung von Note 4 auf Note 2 kostet ~2 Stunden (Psalm + Security Review), der Sprung auf Note 1 bräuchte ZAP + Semgrep (~4 h).

---

### 4. Workflow-Hardening — Note 3

**Was läuft (gut):**
- `permissions: contents: read` auf Workflow-Level in beiden Pipelines — minimales Scope.
- `concurrency: {group: deploy-production, cancel-in-progress: false}` — verhindert parallele Deploys.
- `environment: production` im Deploy-Job — separiert Secrets.
- `timeout-minutes: 30` — begrenzt Hanging-Jobs.
- `if: inputs.confirm == 'deploy'` — manuelle Deploy-Bestätigung.
- `on: pull_request` (nicht `pull_request_target`) — sicheres PR-Triggering.
- Health Probes mit 3-fachem Retry + 5s Delay — reduziert False-Positive-Rollbacks.
- Cleanup mit `|| true` isoliert (Commit `27f7aac` bestätigt).

**Was fehlt:**
- **Kein `persist-credentials: false`** bei `actions/checkout` — das GITHUB_TOKEN bleibt im Checkout persistent. Im aktuellen Setup mit `contents: read` ist das Risiko begrenzt, aber Best Practice ist es nicht.
- **Branch Protection nicht verifiziert** — keine Required Status Checks, keine Required Linear History, kein Squash-Merge-Enforcement. Kann von hier aus nicht geprüft werden (GitHub Settings), aber die Doku erwähnt nichts.
- **Kein zizmor Workflow-Linting** — keine automatisierte Prüfung der Workflow-Dateien auf Anti-Patterns.
- **Kein CODEOWNERS** — keine definierten Reviewer für kritische Pfade.
- **Kein `workflow_call`-Absicherung** — `ci.yml` ist als `workflow_call` triggerbar, aber ohne Input-Validierung.
- **Keine Deployment-Branch-Restriction** im Environment `production` — könnte auf `master` eingeschränkt werden (Free-Tier-kompatibel).

**Begründung Note 3:** Die Basis ist solide (Permissions, Concurrency, Guard). Die fehlende Branch Protection ist das größte Manko — ohne Required Status Checks kann Code mit fehlgeschlagenem CI auf `master` landen. `persist-credentials: false` ist ein 1-Zeilen-Fix. zizmor und CODEOWNERS sind Quick-Wins.

---

### 5. Auditierbarkeit — Note 4 (mangelhaft)

**Was läuft (minimal):**
- GitHub Actions Logs (90 Tage Retention) als impliziter Audit-Trail.
- `workflow_dispatch` mit manuellem Trigger hinterlässt eine Spur (wer hat deployt).
- Commit-Historie im Git-Log.

**Was fehlt:**
- **Kein OpenSSF Scorecard** — kein messbarer Security-Score, kein Badge für Kunden.
- **Kein Deployment-Audit-Trail** — kein revisions.log, kein strukturiertes Deploy-Log mit SHA, Timestamp, Erfolg/Fehler.
- **Keine signierten Commits** — keine kryptografische Absicherung der Code-Herkunft (GPG/SSH/Sigstore).
- **Kein SBOM** — kein Nachweis, was in welcher Version deployed wurde.
- **Keine DORA-Metriken** — keine Deploy-Frequenz, Change Failure Rate, MTTR.
- **Kein OWASP SAMM Self-Assessment** — kein Reifegradnachweis.
- **Kein Incident-Response-Playbook** (kein `docs/INCIDENT-RESPONSE.md`).

**Begründung Note 4:** Auditierbarkeit ist die schwächste Kategorie. Es gibt keinen strukturierten Nachweis, wer wann was deployed hat — im Ernstfall (Incident, Kunden-Audit) müsste man Logs manuell durchsuchen. OpenSSF Scorecard (30 Min.) und Signed Commits (Setup + Prozess) wären die schnellsten Hebel.

---

### 6. DSGVO/NIS2-Compliance — Note 3

**Was läuft (Basis):**
- Keine US-SaaS mit Personendaten — DSGVO-Grundsatz eingehalten.
- GitHub Actions als Auftragsverarbeiter (EU-Standardvertragsklauseln greifen).
- Hosting in Österreich (World4You) — kein Drittlandtransfer.
- Beta-Sperre (403 anonym) — Datensparsamkeit.

**Was fehlt:**
- **Server-Logs-DSGVO nicht dokumentiert** — keine Aussage zu Retention, Rechtsgrundlage, IP-Behandlung in der Datenschutzerklärung.
- **Drupal-Watchdog speichert Besucher-IPs** — keine dokumentierte Löschroutine (Watchdog-Truncate-Cron).
- **GitHub Actions Logs enthalten IPs** des Workflow-Triggers — Retention (90 Tage) und Rechtsgrundlage nicht dokumentiert.
- **Keine NIS2/NISG-2026-Selbstdeklaration** vorbereitet — für Kunden, die NISG-pflichtig sind und Supply-Chain-Nachweise verlangen.
- **Keine Auftragsverarbeitungs-Dokumentation** für GitHub (AV-Vertrag).

**Begründung Note 3:** DSGVO-Verstöße sind unwahrscheinlich (keine US-SaaS, wenig Traffic, Beta), aber die Dokumentationslücken sind real. Eine Datenschutzerklärungs-Ergänzung (1 h) und Watchdog-Truncate-Cron (30 Min.) schließen die wichtigsten Lücken. NIS2 ist keine Pflicht, aber Vorbereitung kostet nichts.

---

### Gesamtnote: 3,3 (ausreichend mit kritischen Einzellücken)

Die Pipeline hat ein solides Fundament (SHA-Pinning, Permissions-Scoping, Composer-Gates). Die drei kritischen Lücken sind Secrets-Scanning (Note 4), SAST/DAST (Note 4) und Auditierbarkeit (Note 4). Alle drei sind mit 0 € und geringem Aufwand schließbar. Die größte strukturelle Schwachstelle — kein Staging — liegt außerhalb meiner Zuständigkeit, ist aber ein Multiplikator für alle Sicherheitsrisiken.

---

## Mein Plan (P0–P3)

### P0 — Sofort (< 1 Tag, ~5 h) — Nicht verhandelbar

| # | Aktion | Aufwand | Akzeptanzkriterium (BEWEIS) | Umsetzbar durch |
|---|--------|---------|-----------------------------|-----------------|
| **P0.1** | **Gitleaks in CI aktivieren** — Workflow `gitleaks.yml` mit `gitleaks/gitleaks-action@v2` + SARIF-Upload. Nutzt vorhandene `.gitleaks.toml`. | 45 Min. | `gitleaks`-Job läuft bei jedem Push/PR; SARIF-Ergebnisse im Security Tab. Hermes: Workflow-Datei erstellen + PR öffnen. | Hermes (Datei + GitHub CLI) |
| **P0.2** | **Gitleaks Pre-Commit-Hook** — `.git/hooks/pre-commit` mit `gitleaks protect --staged`. Doku in `README.md`. | 30 Min. | `git commit` blockiert bei Secret im Diff. Hermes: Hook-Datei + Installationsskript. | Hermes (Datei) + Philipp (lokale Installation) |
| **P0.3** | **Branch Protection aktivieren** — Ruleset auf `master`: Required Status Checks (`static`, `matrix`), Required Linear History, Block Force Push. | 30 Min. | `gh api repos/.../rulesets` zeigt aktives Ruleset. Hermes: `gh api`-Befehl dokumentieren (GitHub Settings nur via UI). | Philipp (GitHub Settings UI) + Hermes (Doku/Anleitung) |
| **P0.4** | **`persist-credentials: false`** in beiden Workflows bei `actions/checkout`. | 10 Min. | `grep persist-credentials .github/workflows/*.yml` zeigt `false`. Hermes: Patch in beiden Dateien. | Hermes (Patch) |
| **P0.5** | **Deploy-Key-Rotation** — neuen Key generieren, im W4Y-Panel registrieren, GitHub Secret updaten, alten Key invalidieren. | 60 Min. | Neuer Key-Fingerprint im Panel sichtbar; Deploy nach Rotation erfolgreich. **Nur Philipp** (Panel-Zugriff + Secret-Schreibrecht). | Philipp (Panel + Secrets) + Hermes (Anleitung, Key-Generierung) |
| **P0.6** | **Secret-Exposure-Playbook** — `docs/SECRET-EXPOSURE-PLAYBOOK.md` nach GitHub-Vorlage (9-Schritte-Protokoll). | 60 Min. | Datei existiert; enthält Schritte: Identifikation → Rotation → History-Cleanup → Benachrichtigung. | Hermes (Datei) |

**P0-Gesamtaufwand:** ~4 h 15 Min. | **Hermes-Anteil:** ~2 h 25 Min. | **Philipp-Anteil:** ~1 h 50 Min.

---

### P1 — Diese Woche (< 1 Woche, ~8 h)

| # | Aktion | Aufwand | Akzeptanzkriterium (BEWEIS) | Umsetzbar durch |
|---|--------|---------|-----------------------------|-----------------|
| **P1.1** | **Psalm Taint-Analysis im CI** — `vimeo/psalm` + `psalm/plugin-drupal` als separater Job parallel zu PHPStan. Zunächst als Warn-Gate (continue-on-error), dann als Block-Gate nach Baseline-Bereinigung. | 2 h | `psalm`-Job im CI; `--taint-analysis`-Output sichtbar in Logs. SARIF-Upload wenn Findings. | Hermes (Workflow + composer require) |
| **P1.2** | **Drupal Security Review** — `drupal/security_review` installieren, `drush security-review --results --store` als Nightly-Schedule-Job. | 1,5 h | Scheduled Workflow läuft täglich 3 Uhr; Ergebnisse als Issue oder Summary. | Hermes (Workflow + Modul-Config) |
| **P1.3** | **OpenSSF Scorecard** — `ossf/scorecard-action@v2.4.1` im CI, Badge ins README. | 30 Min. | Scorecard-Badge im README sichtbar; Score sichtbar auf `security/scorecard`. | Hermes (Workflow + README-Patch) |
| **P1.4** | **Dependabot für Actions** — `.github/dependabot.yml` mit `package-ecosystem: github-actions`, weekly Schedule. | 15 Min. | Dependabot öffnet PRs für veraltete Action-SHAs. | Hermes (Datei) |
| **P1.5** | **CODEOWNERS** — `.github/CODEOWNERS` für `.github/workflows/`, `web/modules/custom/`, `composer.json`. | 15 Min. | PRs in geschützten Pfaden fordern Philipp als Reviewer an. | Hermes (Datei) |
| **P1.6** | **Nightly Composer Audit** — Scheduled Workflow `security-nightly.yml`: `composer audit --locked` + Issue-Erstellung bei neuen CVEs. | 45 Min. | Workflow läuft täglich; Issue bei neuen Advisories. | Hermes (Workflow) |
| **P1.7** | **`roave/security-advisories` + `audit.block-insecure`** — in `composer.json` eintragen. | 15 Min. | `composer require` blockiert verwundbare Pakete; `composer audit` exit ≠ 0 bei CVEs blockiert Build. | Hermes (composer.json-Patch) |
| **P1.8** | **SBOM-Generierung** — `cyclonedx/cyclonedx-php-composer` im Build-Job, SBOM als Build-Artefakt ablegen. | 1 h | `aeo-hub-sbom.cdx.json` im Build-Artefakt; `retention-days: 90` für Audit-Trail. | Hermes (Workflow-Ergänzung) |
| **P1.9** | **DSGVO-Dokumentation** — Datenschutzerklärung um Server-Logs + Watchdog-Truncate-Cron. | 1,5 h | Datenschutzerklärungs-Updates deployed; Watchdog-Truncate läuft als Cron-Job. | Hermes (Doku-Entwurf) + Philipp (Final + Deploy) |

**P1-Gesamtaufwand:** ~8 h | **Hermes-Anteil:** ~7 h | **Philipp-Anteil:** ~1 h

---

### P2 — Dieser Monat (< 1 Monat, ~20 h)

| # | Aktion | Aufwand | Akzeptanzkriterium (BEWEIS) | Umsetzbar durch |
|---|--------|---------|-----------------------------|-----------------|
| **P2.1** | **OWASP ZAP Baseline Scan** — `zaproxy/action-baseline@v0.15.0` nach Staging-Deploy (oder nach PROD-Deploy als Warn-Gate). Docker-basiert, läuft im Runner. | 3 h | ZAP-Report als Artefakt; High-Risk-Findings als Issue. | Hermes (Workflow) + Philipp (Staging-URL) |
| **P2.2** | **Semgrep OWASP Top-10** — `semgrep/semgrep` mit PHP/Drupal-Regelsatz im CI, SARIF-Upload. | 2 h | `semgrep`-Job im CI; Findings im Security Tab. | Hermes (Workflow) |
| **P2.3** | **Zizmor Workflow-Linting** — `zizmor --format sarif` im CI, SARIF-Upload. | 30 Min. | `zizmor`-Job im CI; Anti-Patterns im Security Tab. | Hermes (Workflow) |
| **P2.4** | **Signed Commits** — GPG/SSH-Signing einrichten, `.github/signing-policy.md` dokumentieren. Branch Protection: Required Signed Commits. | 2 h | `git log --show-signature` zeigt Verified; GitHub Badge „Verified" auf Commits. | Philipp (GPG-Key) + Hermes (Doku) |
| **P2.5** | **Incident-Response-Playbook** — `docs/INCIDENT-RESPONSE.md`: Deploy-Freeze, Forensik-Kopie, DB-Prüfung, Secret-Rotation nach Kompromittierung. | 2 h | Datei existiert; IR-Schritte sind konkret und ausführbar. | Hermes (Datei) |
| **P2.6** | **Drupal-Key-Modul für Shopify-Secret** — `drupal/key` + Provider `environment` → Secret aus `$_ENV` statt DB. Migration: DB-Wert → `.env` → Key-Modul. | 4 h | `drush ev "print \Drupal::service('key.repository')->getKey('shopify_api')->getKeyValue()"` gibt Secret zurück. DB-Eintrag `aeo_hub.shopify_api_secret` ist leer/nicht mehr genutzt. | Hermes (Modul-Installation + Migration) + Philipp (`.env`-Update + Deploy) |
| **P2.7** | **TruffleHog Full-History Scan** — Nightly `trufflehog filesystem` gegen gesamtes Repo, alert bei verified Secrets. | 1 h | Nightly Workflow; Issue bei Funden. | Hermes (Workflow) |
| **P2.8** | **Deployment-Audit-Trail** — `revisions.log` auf PROD schreiben (SHA, Timestamp, Erfolg/Fehler, Dauer). Deploy-Workflow ergänzt. | 2 h | `cat ~/web/revisions.log` zeigt strukturierte Einträge pro Deploy. | Hermes (Workflow-Ergänzung) |
| **P2.9** | **OWASP Top 10 CI/CD Risks Gap-Analyse** — Checkliste der 10 CICD-SEC-Risiken mit Status pro Item. | 3 h | `docs/CICD-SEC-RISKS.md` existiert; alle 10 Risiken bewertet. | Hermes (Datei) |

**P2-Gesamtaufwand:** ~19,5 h | **Hermes-Anteil:** ~15 h | **Philipp-Anteil:** ~4,5 h

---

### P3 — Quartalsziel (< 3 Monate, ~30 h)

| # | Aktion | Aufwand | Akzeptanzkriterium (BEWEIS) | Umsetzbar durch |
|---|--------|---------|-----------------------------|-----------------|
| **P3.1** | **SLSA Build Level 2** — `actions/attest-build-provenance@v2` für Build-Artefakte. `permissions: id-token: write, attestations: write` im Build-Job. | 2 h | `gh attestation verify` bestätigt Provenienz des Artefakts. | Hermes (Workflow) |
| **P3.2** | **OWASP SAMM Self-Assessment** — Strukturiertes Assessment aller 15 Practices mit Score + Roadmap. | 4 h | `docs/SAMM-ASSESSMENT.md` mit Maturity Levels und Ziel-Roadmap. | Hermes (Datei) |
| **P3.3** | **NISG-2026-Selbstdeklaration** — Strukturierte Checkliste nach NISG §33 für Kunden-Audits. | 3 h | `docs/NISG-2026-SELBSTDEKLARATION.md` mit Status pro Anforderung. | Hermes (Datei) |
| **P3.4** | **DORA-Metriken-Dashboard** — Deploy-Frequenz, Change Failure Rate, MTTR via GitHub API + SQLite + GitHub Pages. | 8 h | Dashboard unter `aeo-hub.github.io/dora` mit aktuellen Metriken. | Hermes (Workflow + Pages) |
| **P3.5** | **Staging-Umgebung** — Subdomain `staging.watercraft-fishing.com` auf W4Y, kopierte DB (anonymisiert), identischer Stack. CD-Pipeline deployt erst Staging, dann nach manuellem Approval PROD. | 12 h | Staging-URL liefert inhaltsgleiche Seite (andere DB); Deploy-Pipeline zeigt Staging→PROD-Flow. | Philipp (Hosting-Setup) + Hermes (Pipeline-Umbau) |
| **P3.6** | **Cloudflare Free WAF** — DNS-Proxy + Managed Ruleset als kompensierende Kontrolle. | 1 h | Cloudflare-Dashboard zeigt aktive WAF-Regeln; Traffic läuft über CF-Proxy. | Philipp (DNS-Änderung) |

**P3-Gesamtaufwand:** ~30 h | **Hermes-Anteil:** ~16 h | **Philipp-Anteil:** ~14 h

---

## Erwartete Kontroversen

### 1. „SAST/DAST bringt nichts ohne Staging" vs. „Scans sind auch direkt auf PROD wertvoll"

Die anderen Experten werden argumentieren, dass SAST/DAST ohne Staging-Umgebung nur halb so wirksam ist — und sie haben recht. ZAP gegen PROD laufen zu lassen, ist riskant (aktive Scans können Seiten modifizieren), und Baseline-Scans (passiv) finden nur einen Bruchteil. **Meine Position:** ZAP Baseline (passiv, read-only) auf PROD ist sicher und besser als nichts. Psalm + Semgrep laufen sowieso offline im CI. Das Staging-Argument ist kein Grund, SAST/DAST aufzuschieben — es ist ein Grund, Staging zu priorisieren (P3.5).

### 2. „Alles absichern" vs. 0-€-Realität (CodeQL, GHAS, Drupal Steward)

Jemand wird einwenden, dass ohne CodeQL (GitHub Advanced Security, $49/Monat) und Drupal Steward ($15/Monat) die Pipeline nicht „perfekt" sein kann. **Meine Position:** Nein. Für ein Beta-Projekt mit wenig Traffic und 0 € Budget ist das unverhältnismäßig. Gitleaks (kostenlos) + Psalm (kostenlos) + ZAP Baseline (kostenlos) + Security Review (kostenlos) decken 80 % des Risikos zu 0 % der Kosten. Perfektion ist der Feind des Guten — und des Budgets.

### 3. „NIS2-Panik" vs. Verhältnismäßigkeit

Der Compliance-Reflex sagt: „NIS2/NISG 2026 kommt, wir müssen uns zertifizieren lassen!" **Meine Position:** Wir sind als Kleinstunternehmen nicht direkt betroffen. Was zählt, ist die indirekte Betroffenheit über Kunden. Dafür reicht eine strukturierte Selbstdeklaration (P3.3) + OpenSSF Scorecard (P1.3) + dieser Plan. Kein SOC2, kein ISAE 3402, kein externer Auditor. Die Selbstdeklaration kostet 3 h Schreibarbeit, nicht 30.000 €.

### 4. „Branch Protection schränkt Velocity ein" vs. „Master-Schutz ist nicht verhandelbar"

Das klassische Dev-Velocity-vs-Security-Dilemma. Required Status Checks + Required Linear History kosten im Alltag ~2 Min. pro PR (Warten auf CI) und verhindern, dass kaputter Code auf `master` landet. **Meine Position:** Bei einem 1-Maintainer-Team ist das kein Velocity-Problem — Philipp wartet sowieso auf grünes CI, bevor er merged. Die Branch Protection formalisiert nur, was bereits Praxis ist. Kosten: 0 Min. zusätzlich. Nutzen: Garantie, dass kein Force-Push oder versehentlicher Direct-Commit `master` korrumpiert.

### 5. „Shopify-Secret in der DB ist akzeptabel" vs. „Key-Modul ist Pflicht"

Das lässt sich hören: „Die DB ist doch auch gesichert, das Secret ist nicht im Repo." **Meine Position:** Die DB ist ein Backup-Artefakt — DB-Dumps werden kopiert, in Staging importiert, auf Entwickler-Laptops gelagert. Ein DB-Dump-Leak exponiert das Secret sofort und unwiderruflich. Das Key-Modul mit Environment-Provider hält das Secret in `.env` (außerhalb des Repos, außerhalb der DB, außerhalb von Dumps). Der Aufwand (P2.6, 4 h) ist geringer als ein Secret-Rotation-Lauf nach einem Leak (→ P0.6 + P0.5).

---

## Offene Fragen an Philipp

1. **Branch Protection:** Sind aktuell Branch Protection Rules oder Rulesets auf `master` aktiv? Falls nein: Darf ich die Konfiguration dokumentieren (P0.3), die du dann in den GitHub Settings umsetzt?

2. **Staging-Priorität:** Staging (P3.5, 12 h) ist der größte strukturelle Hebel für Sicherheit und Qualität. Soll ich das in P2 statt P3 einplanen, wenn du die Hosting-Kapazität dafür siehst? (W4Y Shared Hosting → zweite Subdomain + DB-Kopie.)

3. **Shopify-Secret-Migration:** Darf ich das Key-Modul + Migration vorbereiten (P2.6), oder gibt es einen Grund, warum das Secret in der DB bleiben muss (z. B. Webhook-Verarbeitung im selben Request ohne Bootstrap)?

4. **Gitleaks Pre-Commit:** Soll der Pre-Commit-Hook (P0.2) per Skript installiert werden, oder reicht die CI-Prüfung (P0.1) als Catch-All? Pre-Commit verhindert das Pushen, CI fängt es nach dem Push.

5. **CodeQL/Advanced Security:** Besteht die Möglichkeit, GitHub Advanced Security für dieses private Repo zu aktivieren? (Kosten: $49/Monat, bringt CodeQL + Secret Scanning Push Protection + Dependency Review.) Wenn Budget vorhanden: P0-Priorität.