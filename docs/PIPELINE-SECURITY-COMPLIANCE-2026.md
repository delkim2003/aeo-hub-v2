# AEO Hub V2 — Pipeline-Sicherheit & Compliance: Industrie-Standard 2025/2026

> **Research-Projekt:** Gap-Analyse, Security-Baseline und Compliance-Check gegen eine GitHub-Actions-Free-Pipeline auf Shared Hosting.
> **Setup:** Drupal 11.4 · GitHub Actions Free · Deployer 8 · rsync/SSH · World4You Shared Hosting · Österreich/DSGVO · 0-€-Budget

---

## A. Security-Baseline-Checkliste: „Perfekte Pipeline-Sicherheit"

Kategorien: 🔴 P0 = kritisch (sofort/Lücken-Schließer), 🟠 P1 = wichtig (sollte zeitnah), 🟡 P2 = wünschenswert (mit Budget/Roadmap). Spalte „Umsetzbarkeit": ✅ direkt · ⚠️ Workaround · ❌ nicht möglich

### 1. Supply-Chain-Hardening

| # | Item | Prio | Tool/Config | Umsetzbarkeit |
|---|------|------|-------------|---------------|
| 1.1 | Actions auf Commit-SHA pinnen (keine Tags/Branches) | 🔴 P0 | `uses: org/repo@<full-sha>` + Renovate/Dependabot-Auto-Updates | ✅ `gh api repos/org/repo/git/ref/tags/vX` → SHA |
| 1.2 | `composer validate --strict` + `composer audit --locked` im CI | 🔴 P0 | CI-Job vor jedem Build | ✅ bereits im CI (skill cicd-pipeline-setup) |
| 1.3 | composer.lock Content-Hash prüfen (kein composer update im CI) | 🔴 P0 | Nur `composer install --no-dev`, nie `composer update` in Pipeline | ✅ bereits praktiziert |
| 1.4 | Private Composer-Repos als kanonisch deklarieren | 🟡 P2 | `composer.json`: `{"repositories": [{"type": "composer", "url": "...", "canonical": true}]}` | ⚠️ nur relevant wenn private Packages |
| 1.5 | SBOM generieren (CycloneDX/SPDX) | 🟠 P1 | `composer require --dev cyclonedx/cyclonedx-php-composer` → `composer CycloneDX:make-sbom` | ✅ kostenlos, rein Composer |
| 1.6 | SLSA Provenienz/Attestierung (Build Level 2) | 🟡 P2 | `actions/attest-build-provenance@v2`, `permissions: id-token: write, attestations: write` | ✅ GitHub Free unterstützt dies |
| 1.7 | SLSA Build Level 3 (Reusable Workflow + Signierung) | 🟡 P2 | Build-Workflow als `workflow_call` + `actions/attest` im Called Workflow | ✅ reorganisierbar, kein Budget-Blocker |
| 1.8 | Cosign/Sigstore Artefakt-Signierung | 🟡 P2 | `cosign sign-blob` + `gh attestation verify` vor Deployment | ✅ keyless via OIDC, keine Infra nötig |
| 1.9 | Action-Allowlisting (nur vertrauenswürdige Actions) | 🟠 P1 | GitHub Org-Level Policy (seit Aug 2025) → SHA-Pinning Enforcement | ⚠️ Org-Level benötigt GitHub Org (nicht nur User-Account) |
| 1.10 | Dependency-Pinning mit Renovate/Dependabot (auto-PR für Action-Updates) | 🟡 P2 | Dependabot `package-ecosystem: github-actions` + `versioning-strategy: increase` | ✅ Free, built-in |

**Quellen:**
- SLSA Build Track v1.2: <https://slsa.dev/spec/v1.2/build-track-basics>
- GitHub Artifact Attestations: <https://docs.github.com/en/actions/concepts/security/artifact-attestations>
- SHA-Pinning Enforcement (Aug 2025): <https://github.blog/changelog/2025-08-15-github-actions-policy-now-supports-blocking-and-sha-pinning-actions/>
- Ozark Security Labs SHA-Pinning Guide (annotated vs lightweight): <https://docs.ozarksecuritylabs.com/supply-chain/tier-1-baseline/sha-pin-actions/>
- CISA Alert tj-actions CVE-2025-30066: <https://www.cisa.gov/news-events/alerts/2025/03/18/supply-chain-compromise-third-party-tj-actionschanged-files-cve-2025-30066-and-reviewdogaction>
- Dependency Confusion 2025: <https://protsenko.dev/2025/04/30/dependency-confusion-detection-mitigation-2025/>
- composer.lock Reproducible Builds: <https://www.mironsoft.de/en/blog/php-composer-lock-file-reproducible-builds>
- OpenSSF DruBOM: <https://openssf.org/blog/2024/05/08/drubom-an-sbom-for-drupal/>
- CycloneDX PHP Composer: <https://github.com/CycloneDX/cyclonedx-php-composer>
- SLSA L3 mit GitHub: <https://docs.github.com/en/actions/how-tos/secure-your-work/use-artifact-attestations/increase-security-rating>
- Sigstore Cosign Keyless: <https://docs.sigstore.dev/cosign/signing/overview>

### 2. Secrets-Management

| # | Item | Prio | Tool/Config | Umsetzbarkeit |
|---|------|------|-------------|---------------|
| 2.1 | Environment-Secrets pro Umgebung (DEV/PROD getrennt) | 🔴 P0 | GitHub Settings → Environments → `production` + `development` | ✅ bereits praktiziert |
| 2.2 | Deploy-Key-Rotation jährlich/bei Personalwechsel | 🔴 P0 | `ssh-keygen -t rsa -b 4096` → Panel-Registrierung → GitHub Secret updaten | ✅ manuell, aber durchführbar |
| 2.3 | Secret-Scanning mit gitleaks (pre-commit + CI) | 🔴 P0 | Pre-commit: `gitleaks protect --staged` · CI: `gitleaks/gitleaks-action@v2` + SARIF | ✅ kostenlos, kein GHAS nötig |
| 2.4 | GITHUB_TOKEN auf minimale Permissions setzen | 🔴 P0 | `permissions: contents: read` (pro Job, nicht nur Workflow-Level) | ✅ trivial |
| 2.5 | Drupal Key-Modul + Environment-Provider für App-Secrets | 🟠 P1 | `drupal/key` + Provider `environment` → lesen aus `$_ENV`/`getenv()` | ✅ Drupal-Standard |
| 2.6 | Drupal Easy Encryption für DB-Secrets | 🟡 P2 | `drupal/easy_encryption` → Libsodium Sealed Boxes, Key-Rotation per Drush | ✅ installierbar |
| 2.7 | Secret-Exposure-Playbook dokumentieren | 🟠 P1 | Playbook als `docs/SECRET-EXPOSURE-PLAYBOOK.md` im Repo | ✅ Dokumentation, 0 € |
| 2.8 | GitHub Secret Scanning Push Protection | 🟡 P2 | Nur bei GHAS-Lizenz für private Repos → kostenpflichtig | ❌ Free-Tier-Limit |
| 2.9 | OIDC/Federated Identity für Deployment | 🟡 P2 | GitHub OIDC → Cloud-Provider, aber Shared Hosting unterstützt kein OIDC | ❌ Hosting-Limit |
| 2.10 | SOPS für Config-Dateien mit Secrets | 🟡 P2 | `sops` mit age-Key → verschlüsselte Dateien im Repo | ⚠️ overkill für Drupal, Key-Modul ist nativ |

**Quellen:**
- GitHub Actions Secrets Docs: <https://docs.github.com/en/actions/concepts/security/secrets>
- HashiCorp Vault + GitHub Actions: <https://developer.hashicorp.com/well-architected-framework/secure-systems/secure-applications/ci-cd-secrets/github-actions>
- Doppler Secret-Rotation Guide (Jul 2025): <https://www.doppler.com/blog/managing-secrets-ci-cd-environments-github-actions-advanced-techniques>
- Neova Secret-Security 2025: <https://www.neovasolutions.com/2025/02/06/github-actions-how-to-secure-secrets-and-credentials-in-ci-cd/>
- GitHub OIDC Docs: <https://docs.github.com/en/actions/concepts/security/openid-connect>
- Gitleaks: <https://github.com/gitleaks/gitleaks>
- GitHub Push Protection (GA, kostenlos public repos): <https://github.blog/news-insights/product-news/push-protection-is-generally-available-and-free-for-all-public-repositories>
- Drupal Key Module: <https://www.drupal.org/project/key>
- Drupal Easy Encryption: <https://www.drupal.org/project/easy_encryption>
- SOPS: <https://github.com/getsops/sops>
- Secret Remediation Playbook: <https://docs.github.com/en/code-security/tutorials/remediate-leaked-secrets/remediating-a-leaked-secret>
- Cloud Credential IR Playbook: <https://github.com/0x9reedark/cloud-credential-incident-response-playbook>

### 3. Least-Privilege & Workflow-Hardening

| # | Item | Prio | Tool/Config | Umsetzbarkeit |
|---|------|------|-------------|---------------|
| 3.1 | `permissions: {}` als Default (leer, dann pro Job aufstocken) | 🔴 P0 | `permissions: {}` auf Workflow-Level → pro Job explizit setzen | ✅ trivial |
| 3.2 | `pull_request` statt `pull_request_target` für PR-Builds | 🔴 P0 | Trigger `on: pull_request`, nie `pull_request_target` ohne triftigen Grund | ✅ Standard, kein Secret nötig in PRs |
| 3.3 | `persist-credentials: false` bei actions/checkout | 🔴 P0 | `actions/checkout@v4` mit `persist-credentials: false` | ✅ trivial |
| 3.4 | Workflow-Dispatch-Absicherung (nur Maintainer) | 🔴 P0 | Workflow Execution Protections (GitHub Public Preview Jun 2026) → Actor-Rules | ⚠️ benötigt Org oder GH Pro? → prüfen |
| 3.5 | Environment Protection: Deployment-Branch-Restriction | 🟠 P1 | Environment Settings → „Deployment branches: main" | ✅ Free-Tier-kompatibel |
| 3.6 | `concurrency` Group mit `cancel-in-progress: false` | 🟠 P1 | `concurrency: {group: deploy-production, cancel-in-progress: false}` | ✅ bereits im skill beschrieben |
| 3.7 | Artifact-Retention kurz halten (5–14 Tage) | 🟡 P2 | `retention-days: 5` in `upload-artifact@v4` | ✅ kostensenkend + sicherer |
| 3.8 | Workflow-Linting mit zizmor | 🟠 P1 | `zizmor --format sarif .github/workflows/*.yml` → GitHub Security Tab | ✅ kostenlos, Open-Source |
| 3.9 | Branch Protection: Signed Commits required | 🟡 P2 | Settings → Branches → „Require signed commits" | ✅ Free-Tier-kompatibel |
| 3.10 | Environment Required Reviewers | 🟠 P1 | Environment → „Required reviewers" (bis 6) | ❌ Free-Tier: NUR für public repos |

**Quellen:**
- GITHUB_TOKEN Permissions Guide (Sep 2026): <https://craci.com/blog/github-token-permissions>
- pull_request_target Security: <https://docs.github.com/en/actions/reference/security/securely-using-pull_request_target>
- Secure Use Reference: <https://docs.github.com/en/actions/reference/security/secure-use>
- Compromised Runners: <https://docs.github.com/en/actions/concepts/security/compromised-runners>
- Workflow Execution Protections (Jun 2026): <https://github.blog/changelog/2026-06-18-control-who-and-what-triggers-github-actions-workflows/>
- Environment Protection Docs: <https://docs.github.com/en/actions/how-tos/deploy/configure-and-manage-deployments/control-deployments>
- Artifact Retention: <https://docs.github.com/en/actions/how-tos/manage-workflow-runs/remove-workflow-artifacts>
- OWASP GitHub Actions Security Cheat Sheet: <https://cheatsheetseries.owasp.org/cheatsheets/GitHub_Actions_Security_Cheat_Sheet.html>
- Wiz Blog Attacks on GitHub Actions 2025: <https://www.wiz.io/blog/github-actions-security-guide>

### 4. SAST / DAST / IAST für PHP/Drupal

| # | Item | Prio | Tool/Config | Umsetzbarkeit |
|---|------|------|-------------|---------------|
| 4.1 | composer audit im CI (Drupal Advisories + PHP Packages) | 🔴 P0 | `composer audit` (Exit-Code = Anzahl Advisories) → Build fail | ✅ bereits im CI |
| 4.2 | PHPStan Level 6 + Drupal-Plugin | 🔴 P0 | `phpstan/phpstan-drupal`, `--generate-baseline` für Altlasten | ✅ bereits praktiziert |
| 4.3 | Psalm mit Taint-Analysis (SQLi/XSS/CMD-Injection) | 🟠 P1 | `vimeo/psalm` + `psalm/plugin-drupal` → CI-Job parallel zu PHPStan | ✅ kostenlos, ergänzt PHPStan |
| 4.4 | OWASP ZAP Baseline Scan im CI | 🟠 P1 | `zaproxy/action-baseline@v0.15.0` → gegen Staging-URL nach Deploy | ✅ GitHub Action, Docker-basiert |
| 4.5 | Gitleaks im CI (Secret-Scanning) | 🔴 P0 | `gitleaks/gitleaks-action@v2` + SARIF-Upload → GitHub Security Tab | ✅ kostenlos |
| 4.6 | CodeQL Default Setup | 🟡 P2 | GitHub Settings → CodeQL analysis | ❌ Free-Tier: nur public repos |
| 4.7 | Drupal Security Review Modul (drush security-review) | 🟠 P1 | `drupal/security_review` installieren → `drush security-review --results --store` | ✅ Contrib-Modul |
| 4.8 | Drupal Steward WAF | 🟡 P2 | DNS-basierte WAF der Drupal Association, ab $15/Monat | ❌ Budget |
| 4.9 | Nuclei + Nikto Scans (post-Deploy) | 🟡 P2 | Docker `projectdiscovery/nuclei` + `sullo/nikto` gegen Staging-URL | ✅ Docker-on-Runner, kostenlos |
| 4.10 | IAST für PHP (Contrast/HCL/Invicti) | 🟡 P2 | Agent-basierte Runtime-Instrumentierung | ❌ kommerziell, Budget |

**Quellen:**
- OWASP ZAP Baseline Action: <https://github.com/zaproxy/action-baseline>
- Nuclei: <https://github.com/projectdiscovery/nuclei>
- Security Review Module: <https://www.drupal.org/project/security_review>
- Drupal Steward: <https://www.drupal.org/steward>
- PHPStan vs Psalm (Taint Analysis): <https://appsecsanta.com/sast-tools/phpstan-vs-psalm>
- OWASP ASVS 5.0 (Mai 2025): <https://github.com/OWASP/ASVS>
- IAST PHP Agents (Contrast): <https://docs.contrastsecurity.com/en/assess.html>
- Composer Audit — Packagist Blog: <https://blog.packagist.com/discover-security-advisories-with-composers-audit-command>
- Lullabot ADR Composer Audit: <https://architecture.lullabot.com/adr/20260410-composer-audit>
- Gitleaks vs TruffleHog: <https://www.latchkey.dev/learn/tool-comparisons/gitleaks-vs-trufflehog>
- CodeQL Default vs Advanced: <https://devops-daily.com/guides/sast-tools/04-codeql>

### 5. Audit & Compliance

| # | Item | Prio | Tool/Config | Umsetzbarkeit |
|---|------|------|-------------|---------------|
| 5.1 | OpenSSF Scorecard für Repo-Sicherheits-Score | 🔴 P0 | `ossf/scorecard-action@v2.4.1` → Badge → Transparenz für Kunden | ✅ kostenlos |
| 5.2 | Deployment-Audit-Trail dokumentieren (wer, wann, was) | 🟠 P1 | GitHub Deployment API + Org Audit Log (180 Tage) + Log-Streaming | ✅ REST API abfragbar |
| 5.3 | Git-Signed-Commits (GPG/SSH/Sigstore) | 🟠 P1 | `git config commit.gpgsign true` + SSH-Key → GitHub Verified Badge | ✅ kostenlos, setup nötig |
| 5.4 | DSGVO: Log-Retention dokumentieren + IP-Pseudonymisierung | 🔴 P0 | Datenschutzerklärung: Zweck + Dauer der CI/Server-Logs, IPs kürzen wo möglich | ✅ Dokumentation + Config |
| 5.5 | NIS2/NISG 2026 Selbstdeklaration vorbereiten | 🟡 P2 | Strukturierte Checkliste nach NISG §33 (bin ich betroffen? Kunde betroffen?) | ✅ Dokumentation |
| 5.6 | OWASP SAMM Self-Assessment | 🟡 P2 | SAMMwise Toolbox → Reifegrad-Score + Roadmap | ✅ kostenlos, manuell |
| 5.7 | NIST SSDF Mapping (SP 800-218r1) | 🟡 P2 | Abgleich der bestehenden Praktiken gegen SSDF Task-List | ✅ Dokumentation |
| 5.8 | OWASP Top 10 CI/CD Security Risks Gap-Analyse | 🟠 P1 | Checkliste der 10 CICD-SEC-Risiken + Status pro Item | ✅ manuelles Assessment |

**Quellen:**
- NIST SSDF Draft v1.2: <https://csrc.nist.gov/News/2025/draft-ssdf-version-1-2>
- OWASP SAMM v2.1: <https://owaspsamm.org/model>
- WKO NISG 2026 Übersicht: <https://wko.at/it-sicherheit/nis2-uebersicht>
- Dr. DSGVO IP-Logging: <https://dr-dsgvo.de/protokollierung-von-ip-adressen-in-server-logs-erlaubt-oder-nicht/>
- GitHub Org Audit Log: <https://docs.github.com/en/organizations/keeping-your-organization-secure/managing-security-settings-for-your-organization/reviewing-the-audit-log-for-your-organization>
- NISG 2026 Leitfaden: <https://mariokoerbler.com/en/neuigkeiten/nis2-oesterreich-nisg-2026-leitfaden>
- OpenSSF Scorecard: <https://github.com/ossf/scorecard>
- OWASP Top 10 CI/CD Risks: <https://owasp.org/www-project-top-10-ci-cd-security-risks/>
- GitHub Log/Artifact Retention: <https://docs.github.com/en/organizations/managing-organization-settings/configuring-the-retention-period-for-github-actions-artifacts-and-logs-in-your-organization>

### 6. Incident Response

| # | Item | Prio | Tool/Config | Umsetzbarkeit |
|---|------|------|-------------|---------------|
| 6.1 | Secret-Exposure-Playbook dokumentiert + getestet | 🔴 P0 | `docs/INCIDENT-RESPONSE.md` → 9-Schritte-Protokoll nach GitHub-Vorlage | ✅ Dokumentation |
| 6.2 | Backup-Integrität regelmäßig testen (Restore-Drill) | 🔴 P0 | DB-Dump → isolierte Test-Wiederherstellung → App-Checks → Bestätigung | ✅ Drush, manuell |
| 6.3 | Git History-Audit nach Kompromittierung | 🟠 P1 | `git log --all --full-history -- <path>` + `git fsck --full` | ✅ Bordmittel |
| 6.4 | WAF als kompensierende Kontrolle (Cloudflare Free) | 🟠 P1 | Cloudflare Free Managed Ruleset → Schutz vor High-Impact-Exploits | ✅ DNS-Änderung, 0 € |
| 6.5 | Drupal-Härtung nach Hack: Forensik-Kopie + DB-Prüfung | 🟠 P1 | Drupal.org Leitfaden → drush archive:dump → user-1/Audit/Content-Scan | ✅ Drupal-Standard |
| 6.6 | GitHub Actions Log-Review nach Incident | 🟡 P2 | Log-Download via API/gh CLI → auf Secrets-Dumps prüfen | ✅ Automatisierbar |
| 6.7 | Deploy-Freeze-Prozedur nach Kompromittierung | 🟠 P1 | Branch-Protection aktivieren + workflow_dispatch manuell blockieren | ✅ GitHub Settings |

**Quellen:**
- GitHub Secret Remediation: <https://docs.github.com/en/code-security/tutorials/remediate-leaked-secrets/remediating-a-leaked-secret>
- Cloud Credential IR Playbook: <https://github.com/0x9reedark/cloud-credential-incident-response-playbook>
- tj-actions CVE-2025-30066 Forensik: <https://thehackernews.com/2025/03/github-action-compromise-puts-cicd.html>
- Signed Commits (OWASP DevSecOps): <https://owasp.github.io/DevSecOpsGuideline/2-Process/2-2-Develop/2-2-1-Pre-commit/2-2-1-4-Repository-Hardening/>
- Cloudflare WAF Free: <https://developers.cloudflare.com/waf/managed-rules>
- Backup-Verifikation Checklist: <https://www.stacklocked.com/blog/ransomware-recovery-testing-a-checklist-for-aws-and-azure/>
- Drupal Hack Recovery Guide: <https://www.drupal.org/docs/develop/security/your-drupal-site-got-hacked-now-what>
- Drupal Backup/Restore mit Drush: <https://www.drupal.org/docs/updating-drupal/how-to-back-up-your-drupal-site>
- GitHub Internal Hack (Mai 2026): <https://github.blog/security/investigating-unauthorized-access-to-githubs-internal-repositories/>

---

## B. Gap-Analyse: Die 10 wichtigsten Lücken

Gemessen an den OWASP Top 10 CI/CD Security Risks 2025, NIST SSDF und SLSA, gewichtet nach Risiko für unser Setup (GitHub Free + Shared Hosting + 0-€-Budget):

| # | Lücke | OWASP CICD-SEC | Risiko | Impact |
|---|-------|----------------|--------|--------|
| 1 | **Kein SHA-Pinning von Actions** — Tags (`@v4`, `@main`) statt Commit-SHA → bei Action-Kompromittierung (wie tj-actions CVE-2025-30066) sofort betroffen | SEC-3 | 🔴 kritisch | Deploy-Secrets kompromittierbar |
| 2 | **GITHUB_TOKEN ohne Permissions-Scoping** — Default = read/write → jeder Job kann Code pushen, Secrets lesen | SEC-1, SEC-2 | 🔴 kritisch | Volle Repo-Kontrolle durch einen Job |
| 3 | **Kein gitleaks/Secret-Scanning** — SSH-Keys, Tokens könnten unentdeckt im Git-Verlauf liegen | SEC-6 | 🔴 kritisch | Secret-Exposure in Git-History |
| 4 | **Kein Deployment-Audit-Trail** — Wer deployete was wann? Kein Log-Streaming, kein SIEM, keine Audit-Doku | SEC-10 | 🟠 hoch | Kein Nachweis bei Incident, DSGVO-Verstoß |
| 5 | **Keine SAST/DAST in der Pipeline** — Kein ZAP/Nuclei/PHPStan-Security → Vulnerabilities unentdeckt | — | 🟠 hoch | Schwachstellen überleben bis Produktion |
| 6 | **Keine SBOM/Provenienz** — Kein maschinenlesbarer Nachweis, was deployed wurde | SEC-9 | 🟡 mittel | Kunden-Audit fragt danach, kein Nachweis |
| 7 | **Workflow-Dispatch nicht eingeschränkt** — Jeder mit Write-Zugriff kann Production deployen | SEC-1 | 🟠 hoch | Unbefugte Deployments |
| 8 | **Keine Signierten Commits** — Keine kryptografische Absicherung der Code-Herkunft | SEC-5 | 🟡 mittel | Repo-Takeover würde unbemerkt bleiben |
| 9 | **Kein Secret-Rotation-Plan** — Deploy-Key liegt seit Setup unverändert | SEC-6 | 🟡 mittel | Key-Kompromittierung hat langen Wirkzeitraum |
| 10 | **DSGVO-Log-Compliance nicht dokumentiert** — Retention, IP-Behandlung, Rechtsgrundlage nicht festgehalten | — | 🟡 mittel | Bußgeldrisiko bei Prüfung |

### Priorisierungs-Roadmap

- **Sprint 1 (sofort):** Lücken 1, 2, 3 schließen (SHA-Pinning, Permissions-Scoping, Gitleaks) — < 2 Stunden Aufwand
- **Sprint 2 (diese Woche):** Lücke 4, 7, 9 dokumentieren/konfigurieren — 4 Stunden
- **Sprint 3 (dieser Monat):** Lücke 5 (ZAP + Security Review) + 6 (SBOM) + 8 (Signed Commits) — 1 Tag
- **Sprint 4 (kontinuierlich):** Lücke 10 (DSGVO-Doku) + OWASP SAMM + NIST SSDF Mapping

---

## C. Compliance-Übersicht: Realitätscheck (keine Panik)

### NIS2 / NISG 2026 (Österreich)

**Sind wir direkt betroffen? NEIN.** Die NISG-2026-Schwellenwerte (≥50 MA oder >10 Mio. € Umsatz/Bilanzsumme) werden von einer kleinen Webagentur/Drupal-Hoster nicht erreicht. In Kraft seit 01.10.2026.

**Indirekte Betroffenheit möglich:** Wenn ein KUNDE NISG-pflichtig ist (z.B. Energieversorger, Gesundheitswesen, IKT-Dienstleister), kann er vertragliche Sicherheitsanforderungen durchreichen (Supply-Chain-Pflicht §32 NISG). Konkret:
- Der Kunde könnte einen **Fragebogen zu Sicherheitsmaßnahmen** verlangen (→ OpenSSF Scorecard + diese Baseline-Checkliste = Antwort)
- Der Kunde könnte **Auditrechte** vertraglich fordern (→ dann Nachweis über Deployment-Audit-Trail + Signed Builds)
- Kein SOC2/ISAE-3402-Audit nötig — strukturierte Selbstdeklaration reicht

**Was jetzt tun?** Nichts. Diese Baseline-Checkliste + OpenSSF Scorecard-Badge sind bereits ein starkes Signal. Falls ein Kunde fragt: Scorecard-Badge zeigen + Selbstdeklaration nach NISG §33 (Checkliste dieser Baseline).

Quellen: WKO <https://wko.at/it-sicherheit/nis2-uebersicht>, NISG-Leitfaden <https://mariokoerbler.com/en/neuigkeiten/nis2-oesterreich-nisg-2026-leitfaden>

---

### DSGVO & CI/CD-Logs

**Was ist das Problem?**
- GitHub Actions Logs enthalten IP-Adressen des Workflow-Triggers (wer hat den Deploy gestartet?)
- Server-Logs (World4You) enthalten IP-Adressen aller Besucher und SSH-Logins
- Beides sind **personenbezogene Daten** nach Art. 4 Nr. 1 DSGVO

**Was fordert die DSGVO?**
- **Rechtsgrundlage** (Art. 6): Für CI/CD-Logs = berechtigtes Interesse (Art. 6 Abs. 1 lit. f) → dokumentieren!
- **Zweckbindung** (Art. 5 Abs. 1 lit. b): Wofür werden Logs gespeichert? → Sicherheitsüberwachung, Incident-Response, Debugging
- **Speicherbegrenzung** (Art. 5 Abs. 1 lit. e): Wie lange? → GitHub Default 90 Tage, Server-Logs: 14–30 Tage
- **Transparenz** (Art. 13/14): Steht die Log-Speicherung in der Datenschutzerklärung? → NEIN? → Nachpflegen!

**Praktische Empfehlungen:**
1. Datenschutzerklärung um Passus „Server-Logfiles" + „CI/CD-Logs" ergänzen (Zweck, Dauer, Rechtsgrundlage)
2. GitHub Actions Log-Retention auf 90 Tage (Default) belassen — zweckangemessen
3. Server-Logs (World4You) Retention dokumentieren (was der Hoster bietet) — beim Hoster erfragen
4. IP-Adressen wo möglich pseudonymisieren (letztes Oktett kürzen) — in eigenen Log-Ausgaben, in GitHub Logs nicht kontrollierbar
5. Drupal-Logs (Watchdog): Keine IP-Adressen von Besuchern unbegrenzt speichern → Watchdog-Truncate-Cron

**Fazit:** Kein Panik-Thema. Dokumentation + Retention-Policy + Datenschutzerklärung-Update = compliant. Keine teuren Tools nötig.

Quellen: Dr. DSGVO <https://dr-dsgvo.de/protokollierung-von-ip-adressen-in-server-logs-erlaubt-oder-nicht/>, GitHub Retention <https://docs.github.com/en/organizations/managing-organization-settings/configuring-the-retention-period-for-github-actions-artifacts-and-logs-in-your-organization>

---

### NIST SSDF (SP 800-218r1)

**Was ist es?** Das Secure Software Development Framework der NIST — ein US-Standard, aber international als Best-Practice-Referenz anerkannt. 4 Praxis-Gruppen mit konkreten Tasks.

**Was fordert es von uns?** Keine Pflicht (US-Standard, kein EU-Recht). Aber: SSDF ist eine **hervorragende Roadmap**, weil es risikobasiert skalierbar ist:

| SSDF Praxis-Gruppe | AEO Hub V2 Status |
|--------------------|-------------------|
| **Prepare** (PO): Sicherheitsanforderungen, Rollen, Tooling | ⚠️ Teilweise: CI-Tooling da, keine formale Policy |
| **Protect** (PS): Code schützen, Secrets, Build-Integrität | ⚠️ Teilweise: Environment-Secrets, aber kein SHA-Pinning, kein gitleaks |
| **Produce** (PW): Sicher bauen, testen, advisories tracken | 🟢 Gut: composer audit + PHPStan + CI-Gates |
| **Respond** (RV): Vulnerabilities behandeln, Incidents responden | 🔴 Schwach: Kein dokumentiertes IR-Playbook |

**Roadmap:** SSDF als Reifegrad-Framework nutzen — die Tasks von PS (Protect) sind die dringendsten (→ Gap-Analyse Lücken 1–3), dann RV (Respond, → Lücken 4, 9).

Quelle: <https://csrc.nist.gov/News/2025/draft-ssdf-version-1-2>

---

### OWASP SAMM v2.1 (Self-Assessment)

**Was ist es?** Das Software Assurance Maturity Model — ein Reifegradmodell mit 15 Security Practices in 3 Maturity Levels.

**Quick-Assessment AEO Hub V2:**

| Practice | Maturity | Begründung |
|----------|----------|------------|
| Strategy & Metrics | 1 (initial) | Keine formale Security-Roadmap |
| Education & Guidance | 1 (initial) | Drupal-Security-Patterns-Skill existiert, aber kein Schulungsprogramm |
| Threat Assessment | 1 (initial) | Keine formale Threat-Modeling-Praxis |
| Security Requirements | 1 (initial) | Implizit durch Coding-Patterns |
| Secure Build | 2 (structured) | CI/CD mit Audit + PHPStan + composer validate |
| Secure Deployment | 2 (structured) | workflow_dispatch + Environment-Secrets + Auto-Rollback |
| Defect Management | 1 (initial) | Issues existieren, kein formaler Triage-Prozess |
| Architecture Assessment | 0 (none) | — |
| Code Review | 1 (initial) | Pre-Commit-Checkliste, aber kein formaler Code-Review |
| Security Testing | 1 (initial) | PHPStan, kein SAST/DAST |
| Operational Management | 1 (initial) | Shared Hosting → Hoster managed Runtime |
| Incident Management | 0 (none) | Kein dokumentiertes IR-Playbook |

**Gesamt-Score:** ~Maturity Level 1 (initial) mit einzelnen Level-2-Praktiken. Ziel: Level 2 (structured) für Verification + Operations Practices innerhalb 6 Monate.

Quelle: <https://owaspsamm.org/model>

---

## D. Quick-Wins: Top 5 Sofortmaßnahmen

1. **Actions auf SHA pinnen** → `uses: actions/checkout@<full-sha>` (nicht `@v4`)
2. **GITHUB_TOKEN-Permissions einschränken** → `permissions: contents: read` pro Job
3. **Gitleaks installieren** → pre-commit hook + CI-Job + SARIF-Upload
4. **OpenSSF Scorecard einbinden** → Badge im README → Transparenz für Kunden
5. **Incident-Response-Playbook schreiben** → `docs/INCIDENT-RESPONSE.md` (Vorlage von GitHub kopieren)

**Gesamtaufwand:** ~3 Stunden. **Kosten:** 0 €.

---

## E. Quellenverzeichnis (chronologisch)

1. SLSA Build Track v1.2 — <https://slsa.dev/spec/v1.2/build-track-basics>
2. GitHub Artifact Attestations — <https://docs.github.com/en/actions/concepts/security/artifact-attestations>
3. SHA-Pinning Enforcement (Aug 2025) — <https://github.blog/changelog/2025-08-15-github-actions-policy-now-supports-blocking-and-sha-pinning-actions/>
4. Ozark SHA-Pinning Guide — <https://docs.ozarksecuritylabs.com/supply-chain/tier-1-baseline/sha-pin-actions/>
5. CISA Alert tj-actions CVE-2025-30066 — <https://www.cisa.gov/news-events/alerts/2025/03/18/supply-chain-compromise-third-party-tj-actionschanged-files-cve-2025-30066-and-reviewdogaction>
6. Dependency Confusion 2025 — <https://protsenko.dev/2025/04/30/dependency-confusion-detection-mitigation-2025/>
7. composer.lock Reproducible Builds — <https://www.mironsoft.de/en/blog/php-composer-lock-file-reproducible-builds>
8. OpenSSF DruBOM — <https://openssf.org/blog/2024/05/08/drubom-an-sbom-for-drupal/>
9. CycloneDX PHP Composer — <https://github.com/CycloneDX/cyclonedx-php-composer>
10. SLSA L3 mit GitHub — <https://docs.github.com/en/actions/how-tos/secure-your-work/use-artifact-attestations/increase-security-rating>
11. Sigstore Cosign Keyless — <https://docs.sigstore.dev/cosign/signing/overview>
12. GitHub Actions Secrets Docs — <https://docs.github.com/en/actions/concepts/security/secrets>
13. HashiCorp Vault + GitHub — <https://developer.hashicorp.com/well-architected-framework/secure-systems/secure-applications/ci-cd-secrets/github-actions>
14. Doppler Secret-Rotation Guide — <https://www.doppler.com/blog/managing-secrets-ci-cd-environments-github-actions-advanced-techniques>
15. Neova Secret-Security 2025 — <https://www.neovasolutions.com/2025/02/06/github-actions-how-to-secure-secrets-and-credentials-in-ci-cd/>
16. GitHub OIDC Docs — <https://docs.github.com/en/actions/concepts/security/openid-connect>
17. Gitleaks — <https://github.com/gitleaks/gitleaks>
18. GitHub Push Protection — <https://github.blog/news-insights/product-news/push-protection-is-generally-available-and-free-for-all-public-repositories>
19. Drupal Key Module — <https://www.drupal.org/project/key>
20. Drupal Easy Encryption — <https://www.drupal.org/project/easy_encryption>
21. SOPS — <https://github.com/getsops/sops>
22. GitHub Secret Remediation — <https://docs.github.com/en/code-security/tutorials/remediate-leaked-secrets/remediating-a-leaked-secret>
23. Cloud Credential IR Playbook — <https://github.com/0x9reedark/cloud-credential-incident-response-playbook>
24. GITHUB_TOKEN Permissions Guide — <https://craci.com/blog/github-token-permissions>
25. pull_request_target Security — <https://docs.github.com/en/actions/reference/security/securely-using-pull_request_target>
26. Secure Use Reference — <https://docs.github.com/en/actions/reference/security/secure-use>
27. Compromised Runners — <https://docs.github.com/en/actions/concepts/security/compromised-runners>
28. Workflow Execution Protections (Jun 2026) — <https://github.blog/changelog/2026-06-18-control-who-and-what-triggers-github-actions-workflows/>
29. Environment Protection Docs — <https://docs.github.com/en/actions/how-tos/deploy/configure-and-manage-deployments/control-deployments>
30. Artifact Retention — <https://docs.github.com/en/actions/how-tos/manage-workflow-runs/remove-workflow-artifacts>
31. OWASP GitHub Actions Security Cheat Sheet — <https://cheatsheetseries.owasp.org/cheatsheets/GitHub_Actions_Security_Cheat_Sheet.html>
32. Wiz Blog GH Actions Attacks — <https://www.wiz.io/blog/github-actions-security-guide>
33. OWASP ZAP Baseline Action — <https://github.com/zaproxy/action-baseline>
34. Nuclei — <https://github.com/projectdiscovery/nuclei>
35. Security Review Module — <https://www.drupal.org/project/security_review>
36. Drupal Steward — <https://www.drupal.org/steward>
37. PHPStan vs Psalm — <https://appsecsanta.com/sast-tools/phpstan-vs-psalm>
38. OWASP ASVS 5.0 — <https://github.com/OWASP/ASVS>
39. Contrast IAST PHP — <https://docs.contrastsecurity.com/en/assess.html>
40. Composer Audit — <https://blog.packagist.com/discover-security-advisories-with-composers-audit-command>
41. Lullabot ADR Composer Audit — <https://architecture.lullabot.com/adr/20260410-composer-audit>
42. Gitleaks vs TruffleHog — <https://www.latchkey.dev/learn/tool-comparisons/gitleaks-vs-trufflehog>
43. Zizmor Workflow Linting — in Scope of 32 (Wiz Blog)
44. CodeQL Default vs Advanced — <https://devops-daily.com/guides/sast-tools/04-codeql>
45. NIST SSDF Draft v1.2 — <https://csrc.nist.gov/News/2025/draft-ssdf-version-1-2>
46. OWASP SAMM v2.1 — <https://owaspsamm.org/model>
47. WKO NISG 2026 — <https://wko.at/it-sicherheit/nis2-uebersicht>
48. Dr. DSGVO IP-Logging — <https://dr-dsgvo.de/protokollierung-von-ip-adressen-in-server-logs-erlaubt-oder-nicht/>
49. GitHub Org Audit Log — <https://docs.github.com/en/organizations/keeping-your-organization-secure/managing-security-settings-for-your-organization/reviewing-the-audit-log-for-your-organization>
50. NISG 2026 Leitfaden — <https://mariokoerbler.com/en/neuigkeiten/nis2-oesterreich-nisg-2026-leitfaden>
51. OpenSSF Scorecard — <https://github.com/ossf/scorecard>
52. OWASP Top 10 CI/CD Risks — <https://owasp.org/www-project-top-10-ci-cd-security-risks/>
53. GitHub Log/Artifact Retention — <https://docs.github.com/en/organizations/managing-organization-settings/configuring-the-retention-period-for-github-actions-artifacts-and-logs-in-your-organization>
54. Signed Commits OWASP DevSecOps — <https://owasp.github.io/DevSecOpsGuideline/2-Process/2-2-Develop/2-2-1-Pre-commit/2-2-1-4-Repository-Hardening/>
55. Cloudflare WAF Free — <https://developers.cloudflare.com/waf/managed-rules>
56. Backup-Verifikation Checklist — <https://www.stacklocked.com/blog/ransomware-recovery-testing-a-checklist-for-aws-and-azure/>
57. Drupal Hack Recovery — <https://www.drupal.org/docs/develop/security/your-drupal-site-got-hacked-now-what>
58. Drupal Backup Drush — <https://www.drupal.org/docs/updating-drupal/how-to-back-up-your-drupal-site>
59. GitHub Internal Hack (Mai 2026) — <https://github.blog/security/investigating-unauthorized-access-to-githubs-internal-repositories/>