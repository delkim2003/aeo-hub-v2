# AEO Hub V2 — CI-Perfektion: Soll-Checkliste vs. Industrie-Standard 2025/2026

> **Stand:** 2026-11-01 | **Stack:** Drupal 11.4, PHP 8.2, MySQL 5.7, GitHub Actions Free, World4You Shared Hosting
> **Budget:** 0 € | **DSGVO:** strikt (keine US-SaaS mit Personendaten) | **Sprache:** DE

---

## 0. IST-Zustand (bereits vorhanden)

| Kategorie | Was läuft | Tool/Befehl |
|-----------|-----------|-------------|
| Composer | Validate + Audit | `composer validate --strict`, `composer audit --locked` |
| Syntax | PHP Lint Custom-Code | `find … php -l` |
| Coding Standards | PHPCS Drupal + DrupalPractice | `vendor/bin/phpcs --standard=phpcs.xml.dist` |
| Statische Analyse | PHPStan Level 6 + Baseline | `php vendor/phpstan/phpstan/phpstan.phar analyse` |
| Unit-Tests | PHPUnit unit (ohne DB) | `vendor/bin/phpunit --testsuite unit` |
| PHP-Matrix | 8.4 + 8.5 | Matrix-Job mit `fail-fast: false` |
| Cache | Composer-Cache via `hashFiles('composer.lock')` | `actions/cache@v4` |

**Bewertung IST:** Solides Fundament. ~60 % Abdeckung des Industrie-Standards. Fehlende Teile: siehe unten.

---

## 1. Soll-Checkliste: Die „perfekte CI" für AEO Hub V2

Legende:
- **P0** = Kritisch, sofort umsetzen (Sicherheits-/Qualitätslücke)
- **P1** = Hoch, nächster Sprint
- **P2** = Mittel, nächste 3 Monate
- **P3** = Niedrig / Nice-to-have
- ✅ = Auf Shared Hosting direkt machbar
- 🔧 = Mit Workaround machbar
- ❌ = Nicht machbar (Shared-Hosting-Limit)

---

### 1.1 Static Analysis (SAST)

| Nr. | Item | Prio | Tool(s) | Industrie-Quelle | Shared Hosting |
|-----|------|------|---------|------------------|----------------|
| 1.1.1 | PHPStan Level 6+ (vorhanden) | ✅ P0 | mglaman/phpstan-drupal | [drupal.org](https://www.drupal.org/docs/develop/development-tools/phpstan) | ✅ Läuft |
| 1.1.2 | PHPStan Sicherheits-Regeln | P1 | phpstan/phpstan-phpunit, phpstan/phpstan-strict-rules | [phpstan.org](https://phpstan.org/user-guide/rule-lists) | ✅ Nur CI, kein Hosting-Bezug |
| 1.1.3 | Psalm Taint-Analyse (zusätzlich zu PHPStan) | P2 | vimeo/psalm --taint-analysis | [Secure-PHP-Development](https://github.com/armourinfosec/Secure-PHP-Development/blob/main/CI-CD/Security-Scanning.md) | ✅ Nur CI |
| 1.1.4 | Semgrep OWASP Top-10 + Drupal-Regeln | P2 | semgrep/semgrep | [camoa/claude-skills](https://github.com/camoa/claude-skills/blob/main/code-quality-tools/commands/security.md) | ✅ Nur CI |
| 1.1.5 | SARIF-Upload für GitHub Code Scanning | P1 | github/codeql-action/upload-sarif | [docs.github.com](https://docs.github.com/en/code-security/code-scanning/integrating-with-code-scanning/uploading-a-sarif-file-to-github) | ✅ Nur CI |

**Workflow-Snippet 1.1.3 (Psalm Taint):**
```yaml
psalm-security:
  runs-on: ubuntu-latest
  steps:
    - uses: actions/checkout@v4
    - uses: shivammathur/setup-php@v2
      with: { php-version: '8.5', coverage: none }
    - run: composer install --no-interaction --no-progress
    - run: vendor/bin/psalm --taint-analysis --output-format=github
```

---

### 1.2 Dependency & Supply-Chain Security (SCA)

| Nr. | Item | Prio | Tool(s) | Industrie-Quelle | Shared Hosting |
|-----|------|------|---------|------------------|----------------|
| 1.2.1 | `composer audit --locked` (vorhanden) | ✅ P0 | Composer 2.4+ | [Packagist Blog](https://blog.packagist.com/discover-security-advisories-with-composers-audit-command/) | ✅ |
| 1.2.2 | Roave Security Advisories (Metapaket, verhindert `require`/`update` verwundbarer Pakete) | P1 | roave/security-advisories:dev-latest | [Roave GitHub](https://github.com/Roave/SecurityAdvisories) | ✅ `composer.json`-Eintrag reicht |
| 1.2.3 | Composer 2.9 `audit.block-insecure` (aktiv seit Nov 2025) | P1 | Composer `config.audit.block-insecure: true` | [SymfonyCasts](https://symfonycasts.com/blog/composer-security-advisory) | ✅ `composer.json`-Config |
| 1.2.4 | `composer audit` im Nightly-Schedule (nicht nur bei Push) | P1 | `schedule: cron(0 3 * * *)` | [Secure-PHP-Development Lab](https://github.com/armourinfosec/Secure-PHP-Development/blob/main/Labs/Lab-CI-Pipeline-with-Security-Gates.md) | ✅ GitHub Actions |
| 1.2.5 | Abandoned-Package-Check | P1 | `composer audit --locked` (seit 2.7) | [Packagist Blog](https://blog.packagist.com/discover-security-advisories-with-composers-audit-command/) | ✅ |
| 1.2.6 | Lizenz-Compliance-Check (Allowlist) | P2 | madewithlove/license-checker-php | [madewithlove](https://github.com/madewithlove/license-checker-php) | ✅ Nur CI |
| 1.2.7 | Trivy Dependency Scanner (auch OS-Level) | P2 | aquasecurity/trivy-action | [camoa/security.md](https://github.com/camoa/claude-skills/blob/main/code-quality-tools/commands/security.md) | ✅ Nur CI |

**Workflow-Snippet 1.2.6 (Lizenz-Check):**
```yaml
license-check:
  runs-on: ubuntu-latest
  steps:
    - uses: actions/checkout@v4
    - run: composer install --no-interaction --prefer-dist
    - name: License Check
      id: check
      run: vendor/bin/license-checker check --format=sarif > license.sarif
      continue-on-error: true
    - uses: github/codeql-action/upload-sarif@v3
      with: { sarif_file: license.sarif, category: license }
    - if: steps.check.outcome == 'failure'
      run: exit 1
```

---

### 1.3 Secrets Scanning

| Nr. | Item | Prio | Tool(s) | Industrie-Quelle | Shared Hosting |
|-----|------|------|---------|------------------|----------------|
| 1.3.1 | Gitleaks (Pre-Commit + CI-Push-Gate) | P0 | gitleaks/gitleaks-action@v2 | [AppSecSanta 2026](https://appsecsanta.com/secret-scanning-tools) | ✅ Nur CI |
| 1.3.2 | TruffleHog Verified Scan (Nightly, Full History) | P1 | trufflesecurity/trufflehog | [TruffleHog GitHub](https://github.com/trufflesecurity/trufflehog) | ✅ Nur CI |
| 1.3.3 | `.gitleaks.toml` Custom Rules (Projekt-spezifisch) | P2 | Gitleaks TOML Config | [Gitleaks Docs](https://github.com/gitleaks/gitleaks#configuration) | ✅ |

**Workflow-Snippet 1.3.1 (Gitleaks):**
```yaml
gitleaks:
  runs-on: ubuntu-latest
  steps:
    - uses: actions/checkout@v4
      with: { fetch-depth: 0 }
    - uses: gitleaks/gitleaks-action@v2
      env:
        GITHUB_TOKEN: ${{ secrets.GITHUB_TOKEN }}
```

---

### 1.4 Testing Strategy (Test-Pyramide)

| Nr. | Item | Prio | Tool(s) | Industrie-Quelle | Shared Hosting |
|-----|------|------|---------|------------------|----------------|
| 1.4.1 | Unit-Tests (vorhanden) | ✅ P0 | PHPUnit --testsuite unit | [Drupal Testing Docs](https://www.drupal.org/docs/develop/automated-testing/types-of-tests) | ✅ |
| 1.4.2 | Kernel-Tests (mit SQLite-In-Memory im CI) | P0 | PHPUnit KernelTestBase + SQLite | [Drupal Kernel Tests](https://api.drupal.org/api/drupal/core%21core.api.php/group/testing/main) | 🔧 SQLite statt MySQL, kein Shared-Hosting-Bezug |
| 1.4.3 | Functional Tests (BrowserTestBase, ohne JS) | P1 | PHPUnit BrowserTestBase + SQLite | [Drupal Functional Tests](https://www.drupal.org/docs/develop/automated-testing/phpunit-in-drupal/creating-functional-tests-simulated-browser) | 🔧 SQLite, CI-only |
| 1.4.4 | FunctionalJavascript (Playwright/WebDriver) | P2 | Playwright oder Drupal WebDriverTestBase | [DrupalCon Playwright](https://events.drupal.org/prague2022/sessions/end-end-testing-playwright) | 🔧 CI-only, Chrome-Headless im Runner |
| 1.4.5 | Code Coverage Threshold (>60% Unit, >40% all) | P1 | phpunit/php-code-coverage + `--coverage-clover` | [Drupal Testing Gate](https://www.drupal.org/about/core/policies/core-change-policies/core-gates/testing) | ✅ Nur CI |
| 1.4.6 | Mutation Testing (Infection MSI) | P2 | infection/infection --min-msi=70 | [Infection PHP](https://infection.github.io/guide/) | ✅ Nur CI, aber langsam |
| 1.4.7 | Kernel-Tests: `#[RunTestsInSeparateProcesses]` (Drupal ≥11.3) | P1 | PHPUnit-Attribut | [Drupal Change Record](https://www.drupal.org/node/3548485) | ✅ |

**Workflow-Snippet 1.4.2 (Kernel-Tests mit SQLite):**
```yaml
kernel-tests:
  runs-on: ubuntu-latest
  steps:
    - uses: actions/checkout@v4
    - uses: shivammathur/setup-php@v2
      with: { php-version: '8.5', coverage: none, extensions: sqlite3 }
    - run: composer install --no-interaction --no-progress
    - name: Kernel Tests (SQLite)
      run: |
        cp web/sites/default/default.services.yml web/sites/default/services.yml
        vendor/bin/phpunit --testsuite kernel --configuration web/core/phpunit.xml.dist
```

> **Realistisch OHNE Datenbank im CI:** Unit-Tests + Kernel-Tests mit SQLite-In-Memory (kein MySQL nötig). Functional-Tests ebenfalls mit SQLite. MySQL 5.7 auf Shared Hosting kann nicht via CI erreicht werden — das ist der limitierende Faktor. Kernel-Tests gegen SQLite decken ~70 % der Logik ab, die sonst MySQL bräuchte.

---

### 1.5 Branch Protection & Qualitäts-Gates

| Nr. | Item | Prio | Tool(s) | Industrie-Quelle | Shared Hosting |
|-----|------|------|---------|------------------|----------------|
| 1.5.1 | Required Status Checks (Ruleset auf `master`) | P0 | GitHub Rulesets | [GitHub Docs](https://docs.github.com/en/repositories/configuring-branches-and-merges-in-your-repository/managing-rulesets/available-rules-for-rulesets) | ✅ Nur GitHub |
| 1.5.2 | CODEOWNERS (mind. 1 Reviewer für Critical Paths) | P1 | `.github/CODEOWNERS` | [GitHub Docs](https://docs.github.com/en/repositories/managing-your-repositorys-settings-and-features/customizing-your-repository/about-code-owners) | ✅ Nur GitHub |
| 1.5.3 | Conventional Commits Enforcement | P1 | wagoid/commitlint-github-action | [Conventional Commits](https://www.conventionalcommits.org/en/v1.0.0/) | ✅ Nur CI |
| 1.5.4 | Semantic Versioning + Auto-Changelog | P2 | semantic-release + @semantic-release/changelog | [semantic-release](https://github.com/semantic-release/semantic-release) | ✅ Nur CI |
| 1.5.5 | Trunk-Based Development (Short-Lived Feature Branches, max 1 Tag) | P1 | — (Prozess) | [Trunk-Based Dev](https://trunkbaseddevelopment.com/) | ✅ |
| 1.5.6 | Required Linear History (Squash-Merge auf `master`) | P1 | GitHub Ruleset: "Require linear history" | [GitHub Docs](https://docs.github.com/en/repositories/configuring-branches-and-merges-in-your-repository/managing-rulesets/available-rules-for-rulesets) | ✅ Nur GitHub |
| 1.5.7 | Merge Queue (Serialisiertes Mergen mit Re-Test) | P3 | GitHub Merge Queue | [GitHub Docs](https://docs.github.com/en/repositories/configuring-branches-and-merges-in-your-repository/managing-rulesets/available-rules-for-rulesets) | ✅ GitHub Free (limitierte Features) |

**Workflow-Snippet 1.5.3 (Commitlint):**
```yaml
commitlint:
  runs-on: ubuntu-latest
  steps:
    - uses: actions/checkout@v4
      with: { fetch-depth: 0 }
    - uses: wagoid/commitlint-github-action@v6
```

---

### 1.6 Build-Artefakte

| Nr. | Item | Prio | Tool(s) | Industrie-Quelle | Shared Hosting |
|-----|------|------|---------|------------------|----------------|
| 1.6.1 | `composer install --no-dev --optimize-autoloader --classmap-authoritative` | P0 | Composer | [egphp.com](https://egphp.com/help/composer-on-shared-hosting.php) | ✅ Im CI bauen, rsync zum Host |
| 1.6.2 | Vendor-Payload als Deploy-Artefakt (kein Composer-Lauf auf dem Host) | P0 | tar/zip + rsync | [Shared-Hosting-Deploy](https://jakubpradeniak.com/posts/devops/symfony-deployer-gitlab-ci-shared-hosting) | ✅ Im CI bauen |
| 1.6.3 | Config-Export-Validierung (`drush cim --preview` + `drush cex` Diff-Check) | P0 | Drush | [DrupalBook CI Config](https://drupalbook.org/blog/drupal-ci-driven-configuration-management-using-jenkins-and-gitlab-ci) | 🔧 Nur im CI mit Drupal-Bootstrap (SQLite) |
| 1.6.4 | `drush updb --dry-run` + `drush updatedb-status` | P1 | Drush | [DrupalBook CI Config](https://drupalbook.org/blog/drupal-ci-driven-configuration-management-using-jenkins-and-gitlab-ci) | 🔧 CI mit SQLite |
| 1.6.5 | Build-Reproduzierbarkeit: `composer.lock`-Hash als Artefakt-Signatur | P2 | `sha256sum composer.lock` | [Reproducible Builds](https://kokil.com.np/index.php/blog/reproducible-builds-why-and-how) | ✅ |
| 1.6.6 | Artefakt-Upload (5 Tage Retention) | P1 | `actions/upload-artifact@v4` | [GitHub Actions](https://docs.github.com/en/actions/using-workflows/storing-workflow-data-as-artifacts) | ✅ |

**Workflow-Snippet 1.6.1–1.6.2 (Build-Artefakt):**
```yaml
build-artifact:
  runs-on: ubuntu-latest
  needs: [static, matrix]
  if: github.ref == 'refs/heads/master'
  steps:
    - uses: actions/checkout@v4
    - uses: shivammathur/setup-php@v2
      with: { php-version: '8.5' }
    - name: Production Build
      run: |
        composer install --no-dev --no-interaction --optimize-autoloader --classmap-authoritative
        tar -czf aeo-hub-build.tar.gz \
          --exclude=.git --exclude=.github --exclude=tests --exclude=docs \
          vendor/ web/ composer.json composer.lock
    - uses: actions/upload-artifact@v4
      with: { name: aeo-hub-build, path: aeo-hub-build.tar.gz, retention-days: 5 }
```

---

### 1.7 DORA-Metriken & Observability (DSGVO-konform, ohne Extra-SaaS)

| Nr. | Item | Prio | Tool(s) | Industrie-Quelle | Shared Hosting |
|-----|------|------|---------|------------------|----------------|
| 1.7.1 | Deployment Frequency (Count Deploy-Workflow-Runs / 30d) | P2 | GitHub API + SQLite | [DORA Metrics GHA](https://dev.to/137foundry/setting-up-dora-metrics-in-github-actions-without-buying-anything-d0p) | ✅ GitHub API lokal |
| 1.7.2 | Lead Time for Changes (Commit-Author-Date → Deploy-Timestamp) | P2 | GitHub API + `git log` | [DORA Metrics Prometheus](https://devtocash.com/blog/2026-07-17-dora-metrics-github-actions-prometheus) | ✅ |
| 1.7.3 | Change Failure Rate (Rollback/Hotfix-Count / Total Deploys) | P2 | Manual Tagging + GitHub Issues | [GitDailies 2026](https://gitdailies.com/articles/dora-metrics) | ✅ |
| 1.7.4 | MTTR (Issue-Open → Issue-Closed für Incidents) | P2 | GitHub Issues API | [DORA Implementation 2026](https://stephane-robert.info/en/docs/devsecops/steering/dora-implementation) | ✅ Keine US-SaaS nötig |
| 1.7.5 | DORA-Dashboard (GitHub Pages + SQLite) | P3 | SQLite + Charts.js + GitHub Pages | [DORA Metrics GHA](https://dev.to/137foundry/setting-up-dora-metrics-in-github-actions-without-buying-anything-d0p) | ✅ |

**Workflow-Snippet 1.7.1–1.7.2 (DORA Metriken):**
```yaml
dora-metrics:
  runs-on: ubuntu-latest
  if: github.event_name == 'schedule'  # täglich
  steps:
    - uses: actions/checkout@v4
    - name: Compute DORA metrics
      env:
        GITHUB_TOKEN: ${{ secrets.GITHUB_TOKEN }}
      run: |
        # Deployment Frequency (letzte 30 Tage)
        DEPLOYS=$(gh run list -w deploy-releases.yml --status success --limit 100 --json createdAt \
          | jq '[.[] | select(.createdAt > (now - 2592000 | strftime("%Y-%m-%dT%H:%M:%SZ")))] | length')
        echo "deploys_30d=$DEPLOYS" >> $GITHUB_STEP_SUMMARY
        
        # Lead Time (Median Commit→Deploy der letzten Deploys)
        echo "## DORA Metrics (30d)" >> $GITHUB_STEP_SUMMARY
        echo "- Deploy Frequency: $((DEPLOYS * 10 / 30)) deploys/10d" >> $GITHUB_STEP_SUMMARY
```

> **DSGVO-Hinweis:** Alle DORA-Metriken arbeiten ausschließlich mit GitHub-eigenen Daten (API + Actions). Keine personenbezogenen Daten. Keine US-SaaS. Metriken sind Team-Level-Aggregate, keine Individual-Leistungsdaten.

---

### 1.8 CI-Performance & Runner-Optimierung

| Nr. | Item | Prio | Tool(s) | Industrie-Quelle | Shared Hosting |
|-----|------|------|---------|------------------|----------------|
| 1.8.1 | GitHub Actions Free: 2.000 min/Monat Budget-Tracking | P1 | `${{ github.action_run_minutes }}` (Sichtbar in Billing) | [GitHub Billing](https://docs.github.com/en/billing/managing-billing-for-your-products/managing-billing-for-github-actions/about-billing-for-github-actions) | ✅ |
| 1.8.2 | Cache-Key: Auch Partial-Restore (`restore-keys`) | P2 | actions/cache | [GitHub Cache](https://docs.github.com/en/actions/using-workflows/caching-dependencies-to-speed-up-workflows) | ✅ |
| 1.8.3 | Parallel Jobs (Security + Static + Test als separate Jobs) | P1 | `needs:` | [Secure-PHP Best Practice](https://github.com/armourinfosec/Secure-PHP-Development/blob/main/CI-CD/Security-Scanning.md) | ✅ |

---

## 2. Top-5 Quick-Wins (sortiert nach ROI)

| Rang | Quick-Win | Geschätzter Aufwand | Begründung |
|------|-----------|---------------------|------------|
| **1** | **Gitleaks Secrets Scanning in CI** | 30 min | 1 Datei `.github/workflows/gitleaks.yml` + 1 `.gitleaks.toml`. Verhindert das Push von Secrets. Industrie-Standard P0. |
| **2** | **Kernel-Tests mit SQLite im CI** | 2–4 h | Testet Services/Entities/Database-Logik ohne MySQL. `phpunit.xml.dist` um `--testsuite kernel` ergänzen, SQLite-Config für CI. Schließt die größte Testlücke. |
| **3** | **Branch Protection Ruleset + Required Status Checks** | 15 min | GitHub Settings UI: Ruleset auf `master` → Require `static` + `matrix` Jobs vor Merge. Kostet nichts, schützt `master` vor ungeprüftem Code. |
| **4** | **`composer audit` Nightly Schedule + Roave Security Advisories** | 30 min | 1 Workflow `security-nightly.yml` + `composer require --dev roave/security-advisories:dev-latest`. Fängt CVEs, die nach dem Merge publiziert werden. |
| **5** | **CODEOWNERS + Conventional Commits Enforcement** | 1 h | `.github/CODEOWNERS` für kritische Pfade + `commitlint`-Workflow. Strukturierte Commit-Historie, automatische Changelogs vorbereitet. |

---

## 3. Priorisierte Roadmap

### Phase 1: Jetzt (P0) — Sicherheit & Basisqualität

- [x] Composer Validate + Audit (vorhanden)
- [x] PHPCS Drupal + DrupalPractice (vorhanden)
- [x] PHPStan Level 6 + Baseline (vorhanden)
- [x] PHPUnit Unit-Tests (vorhanden)
- [ ] **Gitleaks Secrets Scanning** — Quick-Win #1
- [ ] **Branch Protection Ruleset** — Quick-Win #3
- [ ] **Kernel-Tests mit SQLite** — Quick-Win #2
- [ ] **Config-Export-Validierung im CI** (cim --preview + cex diff)
- [ ] **Build-Artefakt (vendor-Payload ohne --dev)**

### Phase 2: Nächster Sprint (P1)

- [ ] Roave Security Advisories + `audit.block-insecure`
- [ ] Nightly `composer audit` Schedule
- [ ] CODEOWNERS + Commitlint
- [ ] PHPStan Security Rules
- [ ] Code Coverage Threshold
- [ ] SARIF Upload (PHPStan + Psalm → GitHub Code Scanning)
- [ ] Conventional Commits + Semantic Release (Auto-Changelog)
- [ ] Trunk-Based Development (Prozess)
- [ ] Required Linear History (Squash-Merge)

### Phase 3: 3-Monats-Roadmap (P2)

- [ ] Psalm Taint-Analyse
- [ ] Semgrep OWASP Top-10
- [ ] Functional Tests (BrowserTestBase + SQLite)
- [ ] Mutation Testing (Infection MSI)
- [ ] DORA-Metriken (täglich via GitHub API)
- [ ] Lizenz-Compliance-Check
- [ ] TruffleHog Nightly Full-History Scan

### Phase 4: Future (P3)

- [ ] FunctionalJavascript (Playwright)
- [ ] DORA-Dashboard (GitHub Pages)
- [ ] GitHub Merge Queue

---

## 4. Shared-Hosting-Limits: Was geht NICHT

| Limit | Auswirkung | Workaround |
|-------|-----------|------------|
| MySQL 5.7 nicht von extern erreichbar | Keine Functional-Tests gegen echte DB im CI | SQLite-In-Memory für Kernel/Functional-Tests |
| Kein Composer auf dem Host (PHP-CLI 7.2/8.2 gemischt) | Kein `composer install` auf PROD | Vendor/ im CI bauen, als Artefakt rsyncen |
| Kein Root-Zugriff | Keine System-Pakete, kein Docker | Alles im GitHub Actions Runner |
| GitHub Free: 2.000 min/Monat | Matrix-Jobs + Kernel-Tests könnten Limit reißen | Parallel laufen lassen, nicht serialisieren; SQLite statt MySQL spart Zeit |
| GitHub Free: Keine Environment Protection (Reviewers, Wait Timer) | Keine automatische Freigabe-Hierarchie | Manueller `workflow_dispatch`-Trigger |
| Keine Container | Kein Docker im CI (nicht nötig — GitHub Actions Runner stellt Ubuntu) | — |
| DSGVO: Keine US-SaaS mit Personendaten | Kein Sentry, Datadog, SonarCloud etc. | Self-hosted Metriken (GitHub API + SQLite + GitHub Pages) |

---

## 5. Quellenverzeichnis (Primärquellen)

### Teststrategie Drupal/PHP
1. [Drupal.org: Types of Tests](https://www.drupal.org/docs/develop/automated-testing/types-of-tests)
2. [Drupal API: Automated Tests](https://api.drupal.org/api/drupal/core%21core.api.php/group/testing/main)
3. [Camoa: Drupal Test Authoring Guide](https://camoa.github.io/dev-guides/process-recipes/drupal/test-authoring/)
4. [Drupal Events: Inside the Test Pyramid](https://events.drupal.org/rotterdam2026/session/inside-pyramid-path-faster-clearer-drupal-testing)
5. [Drupal Core Testing Gates](https://www.drupal.org/about/core/policies/core-change-policies/core-gates/testing)
6. [Infection PHP Mutation Testing](https://infection.github.io/guide/)
7. [Stanza: PHP Mutation Testing Guide](https://www.stanza.dev/courses/php-testing/static-analysis/php-testing-mutation-testing)
8. [Drupal Change Record: RunTestsInSeparateProcesses](https://www.drupal.org/node/3548485)
9. [DrupalCon: Playwright E2E Testing](https://events.drupal.org/prague2022/sessions/end-end-testing-playwright)

### Security-Gates in CI
1. [Secure-PHP-Development: CI/CD Security Scanning](https://github.com/armourinfosec/Secure-PHP-Development/blob/main/CI-CD/Security-Scanning.md)
2. [Secure-PHP-Development: Lab CI Pipeline with Security Gates](https://github.com/armourinfosec/Secure-PHP-Development/blob/main/Labs/Lab-CI-Pipeline-with-Security-Gates.md)
3. [Packagist Blog: Composer Audit Command](https://blog.packagist.com/discover-security-advisories-with-composers-audit-command/)
4. [Roave SecurityAdvisories README](https://github.com/Roave/SecurityAdvisories/blob/latest/README.md)
5. [SymfonyCasts: Composer 2.9 Security Blocking](https://symfonycasts.com/blog/composer-security-advisory)
6. [MountainOfCode: Blocking Vulnerable Packages](https://www.mountainofcode.co.uk/composer-vulnerable-packages)
7. [AppSecSanta 2026: Secret Scanning Tools](https://appsecsanta.com/secret-scanning-tools)
8. [Tech-Insider: TruffleHog + Gitleaks Setup 2026](https://tech-insider.org/trufflehog-gitleaks-secret-scanning-setup-2026/)
9. [Camoa: Drupal Security Layers (10-layer)](https://github.com/camoa/claude-skills/blob/main/code-quality-tools/commands/security.md)

### Branch Protection & Qualitäts-Gates
1. [GitHub Docs: Available Rules for Rulesets](https://docs.github.com/en/repositories/configuring-branches-and-merges-in-your-repository/managing-rulesets/available-rules-for-rulesets)
2. [GitHub Docs: Managing Branch Protection Rules](https://docs.github.com/en/repositories/configuring-branches-and-merges-in-your-repository/managing-protected-branches/managing-a-branch-protection-rule)
3. [DEV Community: Branch Protection vs Rulesets](https://dev.to/piyushgaikwaad/branch-protection-rules-vs-rulesets-the-right-way-to-protect-your-git-repos-305m)
4. [Conventional Commits Spec](https://www.conventionalcommits.org/en/v1.0.0/)
5. [Semantic Release GitHub](https://github.com/semantic-release/semantic-release)
6. [DEV: Git Branching Strategies 2025](https://dev.to/karmpatel/git-branching-strategies-a-comprehensive-guide-24kh)
7. [Graphite: Release Management Strategies](https://graphite.dev/guides/release-management-strategies-in-a-monorepo)
8. [Microsoft Engineering Playbook: Git Guidance](https://microsoft.github.io/code-with-engineering-playbook/source-control/git-guidance/)

### Build-Artefakte
1. [egphp.com: Composer on Shared Hosting](https://egphp.com/help/composer-on-shared-hosting.php)
2. [Jakub Pradeniak: Symfony Deploy Shared Hosting](https://jakubpradeniak.com/posts/devops/symfony-deployer-gitlab-ci-shared-hosting)
3. [DrupalBook: CI-Driven Config Management](https://drupalbook.org/blog/drupal-ci-driven-configuration-management-using-jenkins-and-gitlab-ci)
4. [Camoa: Drupal Config Deployment Workflows](https://camoa.github.io/dev-guides/drupal/config-management/deployment-workflows)
5. [Kokil: Reproducible Builds 2026](https://kokil.com.np/index.php/blog/reproducible-builds-why-and-how)
6. [Pantheon: Drupal CI/CD Visual Regression](https://pantheon.io/learning-center/drupal/ci-cd)
7. [Acquia: Drupal Auto DevOps Jobs](https://docs.acquia.com/acquia-cloud-platform/add-ons/code-studio/drupal-auto-devops-jobs)
8. [Drupal.org: Optimizing Drupal Core CI](https://www.drupal.org/blog/optimizing-drupal-core-ci)

### DORA-Metriken
1. [DEV: DORA Metrics in GitHub Actions Without SaaS](https://dev.to/137foundry/setting-up-dora-metrics-in-github-actions-without-buying-anything-d0p)
2. [DevToCash: DORA Metrics with Prometheus](https://devtocash.com/blog/2026-07-17-dora-metrics-github-actions-prometheus)
3. [GitDailies 2026: DORA Metrics for GitHub Teams](https://gitdailies.com/articles/dora-metrics)
4. [Dash0: What Are DORA Metrics](https://dash0.com/knowledge/what-are-dora-metrics-and-how-do-you-measure-them)
5. [GitLab Docs: DORA Metrics](https://docs.gitlab.com/user/analytics/dora_metrics)
6. [LaunchDarkly: DORA Metrics Guide](https://launchdarkly.com/blog/dora-metrics)
7. [Stéphane Robert: DORA Implementation 2026](https://stephane-robert.info/en/docs/devsecops/steering/dora-implementation)
8. [GitHub Billing: Actions Free Limits](https://docs.github.com/en/billing/managing-billing-for-your-products/managing-billing-for-github-actions/about-billing-for-github-actions)

### Sonstige
- [Lendable: Composer License Checker](https://github.com/Lendable/composer-license-checker/)
- [madewithlove: License Checker PHP](https://github.com/madewithlove/license-checker-php)
- [GitHub Action: Gitleaks](https://github.com/gitleaks/gitleaks)
- [GitHub Action: TruffleHog](https://github.com/trufflesecurity/trufflehog)