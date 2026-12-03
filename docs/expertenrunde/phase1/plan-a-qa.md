# Experte A (QA/Testing) — Bewertung & Idealplan CI/CD

> **Rolle:** Senior QA/Testing-Engineerin — Teststrategie, Qualitätsgates, Developer-Velocity, Wartungskosten  
> **Haltung:** Over-Engineering-kritisch, ROI pro Teststufe, Budget: max. 2–4 h/Woche Wartung  
> **Datum:** 2026-11-01 | **Projekt:** AEO Hub V2

---

## Bewertung des Bestehenden

Legende: **1** = katastrophal · **2** = rudimentär · **3** = solide Grundlage · **4** = nahe Industriestandard · **5** = Industriestandard

### Teststrategie — Note: 2

**Begründung:** Es existiert EINE Teststufe: PHPUnit `--testsuite unit` ohne Datenbank. Das ist die unterste Sprosse der Testpyramide — notwendig, aber bei weitem nicht hinreichend. Keine Kernel-Tests (Service-Container, Entity-API, Form-Validation, Hooks). Keine Functional-Tests (HTTP-Layer, Routing, Controller). Keine Integrationstests gegen das reale Modulsystem. Kein Coverage-Threshold.

**Beweisbezug:** `ci.yml` Zeile 64: `vendor/bin/phpunit --testsuite unit` — und sonst nichts. Die Unit-Tests laufen ohne `KernelTestBase`, d.h. kein Drupal-Bootstrap. Jeder Hook, jedes Form-Alter, jede Route, jede Config-Entity-Interaktion ist ungetestet.

**Gegenargumente, die ich antizipiere (und entkräfte):**
- *„163 Produkt-Nodes, Beta-Phase, wenig Traffic — wozu der Aufwand?"* → Die fünf dokumentierten Pipeline-Zwischenfälle beweisen das Gegenteil: Drei davon (#1 curl-56, #4 WSOD /produkte, #5 kein Staging) wären durch rudimentäre Integrationstests aufgefallen, BEVOR sie Prod erreichten. Ein Kernel-Test der `/produkte`-Route mit SQLite hätte die WSOD in < 2 Minuten gefunden.
- *„MySQL 5.7 nicht von extern erreichbar."* → SQLite-In-Memory im CI-Runner ist der Standard-Workaround. KernelTestBase unterstützt das seit Drupal 8.
- *„Unit-Tests reichen für die Logik."* → Drupals Logik steckt zu 70 % in Hooks, Plugins, Services und Entity-Typen — allesamt abhängig vom Container. Unit-Tests ohne Bootstrap testen vielleicht 15 % der relevanten Codepfade.

### CI-Gates — Note: 3

**Begründung:** Die statische Analyse ist auf solidem Niveau: PHPStan Level 6 + Baseline, PHPCS Drupal + DrupalPractice, PHP Lint, Composer Validate + Audit. Matrix-Test gegen PHP 8.4/8.5 mit `fail-fast: false`. Alle Actions SHA-gepinnt. Das ist besser als 80 % der Drupal-Projekte da draußen.

**ABER:** Es fehlt JEDE Form von Branch Protection. Kein Ruleset auf `master`, keine required status checks, kein CODEOWNERS, kein Conventional-Commits-Enforcement. Ein versehentlicher `git push --force` auf `master` oder ein Merge ohne CI-Durchlauf ist technisch möglich — das ist der Unterschied zwischen „CI läuft" und „CI schützt".

**Beweisbezug:** Weder `.github/CODEOWNERS` noch GitHub Ruleset existieren. Der CI-Workflow läuft bei Push, aber nichts hindert einen Merge, wenn er rot ist. Das ist ein Prozess-, kein Tool-Problem.

**Korrektur an bestehenden Docs:** Die Behauptung in `PIPELINE-SECURITY-COMPLIANCE-2026.md`, SHA-Pinning fehle, ist falsch — alle 7 Actions in beiden Workflows sind auf Commit-SHA gepinnt (live verifiziert). Ebenso ist `permissions: contents: read` bereits auf Workflow-Ebene gesetzt.

### Deploy-Zuverlässigkeit — Note: 3

**Begründung:** Die Architektur (`workflow_dispatch` + `confirm='deploy'`-Guard + Concurrency + `environment:production` + Capistrano-Muster + atomarer Switch + Rollback) ist fachlich richtig. Die fünf historischen Zwischenfälle wurden analysiert und sind behoben. Die Proben haben jetzt 3 Retries mit 5s Backoff.

**ABER:** Die Proben prüfen NUR HTTP-Statuscodes auf vier Pfaden (`/de`, `/llms.txt`, `/robots.txt`, `/sitemap.xml`). Keine Content-Marker, keine `/produkte`-Seite, keine Watchdog-Prüfung, keine Config-Status-Prüfung. Ein HTTP 200 mit leerem `<body>` oder eine WSOD auf `/produkte` (geschäftskritischste Seite!) würde durchrutschen.

**Beweisbezug:** `deploy-releases.yml` Zeile 183: `PATHS="/de /llms.txt /robots.txt /sitemap.xml"`. Kein `/produkte`. Zeile 199: `CODE=$(curl -s -o /dev/null -w '%{http_code}' ...)` — nur Statuscode. Das ist eine Schale ohne Inhalt.

### Security-Layer — Note: 2

**Begründung:** SHA-Pinning und `contents: read` sind gut — das sind die Basics. Aber es gibt KEIN Secret-Scanning (gitleaks), KEINE SAST über PHPStan hinaus (kein Psalm Taint, kein Semgrep), KEIN DAST (kein ZAP, kein Nuclei), KEINE SBOM, KEIN OpenSSF Scorecard. Kein Incident-Response-Playbook.

Der CI-Workflow hat 2 von 10 OWASP-CICD-SEC-Kontrollen. Der Deploy-Workflow hat 3 von 10.

**Beweisbezug:** Kein `gitleaks/gitleaks-action` in den Workflows. Kein `zaproxy/action-baseline`. Kein `ossf/scorecard-action`. Die `PIPELINE-SECURITY-COMPLIANCE-2026.md` listet das alles — umgesetzt ist fast nichts davon.

**Realismus-Check:** Die 3 Stunden Quick-Wins aus der Security-Research (gitleaks, Scorecard, IR-Playbook) kosten 0 € und verhindern die peinlichsten Vorfälle. Die nicht umzusetzen, ist fahrlässig, nicht budget-bedingt.

### Observability — Note: 2

**Begründung:** Es gibt einen Telegram-Heartbeat während des Deploys. Das ist nett, aber das ist kein Monitoring. Keine DORA-Metriken (Deploy-Frequenz, Change Failure Rate, MTTR). Keine Watchdog-Prüfung nach Deploy. Keine Uptime-Checks außerhalb der Deploy-Proben. Kein Alerting bei Produktionsfehlern zwischen Deploys.

Der Deploy selbst ist observierbar (Logs im Workflow), aber die PRODUKTION nach dem Deploy ist eine Blackbox. Die Pipeline weiß nicht, ob die App eine Stunde später noch läuft.

**Beweisbezug:** `deploy-releases.yml` Zeile 101: Telegram-Heartbeat existiert. Aber kein Cron-Job für regelmäßige Health-Checks, kein Watchdog-Scan, nichts.

### Wartbarkeit — Note: 3

**Begründung:** Die Workflows sind sauber geschrieben, kommentiert und strukturiert. Die SHA-Pins sind dokumentiert (`SEC-003`, `SEC-004`, `SEC-005`). Die Trennung CI/Deploy ist klar. Die Incidents sind analysiert und dokumentiert.

**ABER:** SHA-Pinning ohne Dependabot/Renovate bedeutet manuelle Updates bei jeder neuen Action-Version. Das ist Wartungsaufwand, der sich summiert. Kein `.github/dependabot.yml`. Außerdem: Der `composer audit` läuft nur bei Push — ein Nightly-Schedule, der CVEs erkennt, die NACH dem letzten Push publiziert wurden, fehlt.

---

## Mein Plan (P0–P3)

Jede Aktion mit: konkretem Schritt, geschätztem Aufwand (Stunden), Akzeptanzkriterium (BEWEIS), und ob Hermes es allein umsetzen kann.

### P0 — < 1 Tag (sofort, diese Woche)

| # | Aktion | h | Akzeptanzkriterium | Hermes? |
|---|--------|---|---------------------|---------|
| **P0.1** | **Health-Probes um Content-Marker + /produkte erweitern** | 1,0 | `curl /produkte \| grep -qP 'views-row\|product--teaser'` liefert Exit 0. Proben-Datei enthält Regex-Erwartungen, nicht nur Statuscodes. | ✅ Ja — reiner Workflow-Patch |
| **P0.2** | **Gitleaks Secret-Scanning im CI** | 0,5 | `gitleaks/gitleaks-action@v2` im CI-Workflow, SARIF-Upload. `git log --all \| gitleaks detect` zeigt 0 Findings. | ✅ Ja |
| **P0.3** | **GitHub Branch Protection Ruleset auf `master`** | 0,25 | `static` + `matrix` Jobs als Required Status Checks. `gh api /repos/{owner}/{repo}/rulesets` zeigt aktiven Ruleset. | ⚠️ Nein — Philipp muss in GitHub Settings klicken (kein API-Zugriff für Rulesets im Free-Tier sicher) |
| **P0.4** | **OpenSSF Scorecard Action** | 0,5 | Workflow `scorecard.yml` läuft wöchentlich, Badge im README sichtbar, Score ≥ 6.0. | ✅ Ja |
| **P0.5** | **Kernel-Tests mit SQLite (Basis-Suite)** | 3,0 | `vendor/bin/phpunit --testsuite kernel` läuft grün im CI. Mindestens: `AeoHubTest::testHubAccess()`, `ProductNodeTest::testProductPage()`. `phpunit.xml.dist` hat `--testsuite kernel`-Konfiguration. | ✅ Ja — Hermes kann phpunit.xml + Test-Klassen schreiben |

**P0-Gesamt:** 5,25 h. Hermes kann 4 von 5 allein.

### P1 — < 1 Woche

| # | Aktion | h | Akzeptanzkriterium | Hermes? |
|---|--------|---|---------------------|---------|
| **P1.1** | **Nightly `composer audit` Schedule** | 0,5 | Workflow `security-nightly.yml` läuft täglich um 03:00 UTC. Exit-Code ≠ 0 erzeugt Issue via `gh issue create`. | ✅ Ja |
| **P1.2** | **Watchdog-Prüfung in Deploy-Proben** | 1,5 | `drush watchdog:show --severity-min=Error --count=20 --since="@$DEPLOY_TS"` → leere Ausgabe = Erfolg. Neue Errors seit Deploy = Warnung (kein Rollback). | ✅ Ja, wenn SSH-Drush möglich |
| **P1.3** | **`composer audit.block-insecure` + Roave Security Advisories** | 0,5 | `composer.json`: `config.audit.block-insecure: true` + `require-dev: roave/security-advisories:dev-latest`. `composer audit --locked` schlägt bei bekannten CVEs fehl. | ✅ Ja |
| **P1.4** | **CODEOWNERS + Commitlint** | 1,0 | `.github/CODEOWNERS` definiert `/web/modules/custom/**` → @philipp. `commitlint`-Workflow läuft bei PR. | ✅ Ja |
| **P1.5** | **Dependabot für Action-Updates** | 0,5 | `.github/dependabot.yml` mit `package-ecosystem: github-actions`, `schedule.interval: weekly`. Erster Auto-PR innerhalb 7 Tage. | ✅ Ja |
| **P1.6** | **Code Coverage Threshold (≥40 %)** | 2,0 | `phpunit --coverage-clover=coverage.xml --coverage-text`. CI schlägt fehl bei < 40 % Line Coverage. Coverage-Report im Job-Summary. | ✅ Ja |

**P1-Gesamt:** 6,0 h. Hermes kann alles allein.

### P2 — < 1 Monat

| # | Aktion | h | Akzeptanzkriterium | Hermes? |
|---|--------|---|---------------------|---------|
| **P2.1** | **Staging-Umgebung auf W4Y (Subdomain staging.*)** | 8,0 | `staging.watercraft-fishing.com` erreichbar. Deploy-Workflow hat `environment: staging` als Pflicht-Gate VOR `production`. DB ist Kopie von PROD (anonymisiert). | ⚠️ Nein — Philipp muss Hosting/DNS/DB einrichten |
| **P2.2** | **Psalm Taint-Analyse (parallel zu PHPStan)** | 2,0 | `vendor/bin/psalm --taint-analysis --output-format=github` läuft als separater CI-Job. | ✅ Ja |
| **P2.3** | **Functional Tests (BrowserTestBase + SQLite)** | 6,0 | Mindestens: `testHomepageLoads()`, `testProductListingLoads()`, `testContactFormRenders()`. Alle drei grün im CI. | ✅ Ja |
| **P2.4** | **SARIF-Upload (PHPStan + Psalm → GitHub Security Tab)** | 1,0 | GitHub Security Tab zeigt Findings aus PHPStan + Psalm. Kein CodeQL nötig. | ✅ Ja |
| **P2.5** | **Uptime-Monitoring (extern, 5-Minuten-Intervall)** | 2,0 | UptimeRobot oder HetrixTools Free (DSGVO-konform). Alert bei 3 konsekutiven Fehlern via Telegram. `/produkte` ist Teil der Monitor-URLs. | ⚠️ Nein — Philipp muss Account einrichten (externe SaaS-Entscheidung) |
| **P2.6** | **Config-Export-Validierung im CI** | 2,0 | `drush cim --preview --no-interaction` + `drush cex --no-interaction` + `git diff --exit-code` → kein Diff = Config synchron. | ✅ Ja (mit SQLite-Bootstrap) |

**P2-Gesamt:** 21,0 h. Hermes kann 4 von 6 allein.

### P3 — Quartal (optional, niedrige Priorität)

| # | Aktion | h | Akzeptanzkriterium | Hermes? |
|---|--------|---|---------------------|---------|
| **P3.1** | **DORA-Metriken-Dashboard (GitHub Pages + SQLite)** | 6,0 | GitHub Pages zeigt: Deploy-Frequenz (letzte 30d), Change Failure Rate, MTTR. Aktualisiert via täglichem Workflow. | ✅ Ja |
| **P3.2** | **Playwright E2E Smoke-Tests (CI, gegen Staging)** | 8,0 | Critical User Journey: Home → Produkte → Produkt-Detail → Suche → Kontakt. 3 Browser (Chromium). Läuft in < 5 Min. | ✅ Ja |
| **P3.3** | **Feature-Flag-System (Drupal-Modul `feature_toggle`)** | 12,0 | `drush feature:enable mein-feature` aktiviert Feature ohne Deploy. Kill-Switch für problematische Features. | ⚠️ Nein — Philipp muss Drupal-Modul-Entscheidung treffen |
| **P3.4** | **SBOM-Generierung (CycloneDX) + Attestierung** | 4,0 | `composer CycloneDX:make-sbom` im CI. SBOM als Release-Artefakt. SLSA Build Level 2 via `actions/attest-build-provenance@v2`. | ✅ Ja |

**P3-Gesamt:** 30,0 h. Hermes kann 3 von 4 allein.

---

## Erwartete Kontroversen

Diese Punkte werde ich gegen die anderen Experten (Security, DevOps, Architektur) verteidigen — und ich erwarte Widerspruch:

### 1. „Staging ist Overkill für ein Beta-Projekt mit einem Maintainer"

**Meine Position:** Ein dedizierter Staging-Server (P2, 8 h) ist der falsche Hebel. Der ROI ist negativ, weil:
- Shared Hosting hat KEINE Environment-Isolation — Staging teilt denselben PHP-FPM-Pool, dieselbe MySQL-Instanz, dieselben Ressourcen. Ein Staging-Deploy, der 100 % CPU zieht, killt PROD gleich mit.
- Der Maintainer (1 Person) muss Staging manuell bespielen, testen, freigeben — das sind 30–60 Minuten PRO DEPLOY. Bei 2 Deploys/Woche sind das 4–8 h/Monat zusätzliche Arbeit. Unser Wartungsbudget ist 2–4 h/Woche GESAMT.
- Die Alternative ist VIEL billiger: Kernel-Tests + Functional-Tests mit SQLite im CI (P0 + P2, 9 h) fangen 80 % der Fehler, die ein Staging fangen würde — automatisch, ohne menschliche Zeit.

**Erwarteter Widerspruch:** Architektur-Experte wird argumentieren, dass kein Staging = kein DORA-Elite-Performer-Niveau. DevOps wird die DORA-Studien zitieren.

**Meine Antwort:** DORA-Elite ist für Teams mit 10+ Entwicklern und 100+ Deploys/Woche relevant. Ein Solo-Maintainer mit 2 Deploys/Woche braucht kein Staging, sondern eine Testpyramide, die im CI läuft. Staging ist das teuerste Quality Gate pro gefundenem Fehler.

### 2. „Mutation Testing (Infection) ist akademischer Unsinn für dieses Projekt"

**Meine Position:** Mutation Testing (P3 in `ci-perfektion-soll-checkliste.md`) kostet 10–30 Minuten CI-Zeit pro Run, erzeugt Hunderte von „Mutanten", von denen 80 % false positives sind (weil Drupals Test-Infrastruktur nicht für MSI designt ist), und liefert null geschäftlichen Mehrwert für ein 163-Node-Projekt.

**Was STATTDESSEN 10× mehr ROI bringt:** `phpstan-strict-rules` + `phpstan/phpstan-phpunit` (30 Minuten Einrichtung). Das fängt echte Bugs — fehlende Return-Types, unsichere Type-Juggling, falsche Mock-Erwartungen — ohne CI-Zeit zu verbrennen.

**Erwarteter Widerspruch:** QA-Puristen werden MSI als „echten Testqualitäts-Maßstab" verteidigen.

**Meine Antwort:** MSI ist ein tolles akademisches Werkzeug für Bibliotheken mit 100 % Coverage und kleinen Codebasen. Für ein Drupal-Projekt mit 30+ Contrib-Modulen, MySQL-Integration und Shopify-Webhooks ist es ein CO2-Emissionsgenerator mit hübschem Dashboard. Wir messen Testqualität an „Production Incidents Prevented", nicht an „Mutants Killed".

### 3. „Proben mit Content-Markern sind wichtiger als 100 % Test-Coverage"

**Meine Position:** Der INDUSTRIESTANDARD für Post-Deploy-Verifikation (MinimumCD, Wemazu, AWS Well-Architected) sagt: Prüfe Content, nicht nur Statuscodes. Unsere aktuellen Proben prüfen 4 Pfade × Statuscode — das ist auf dem Niveau von 2015. Ein HTTP 200 mit leerem `<body>` oder falschem Template ist ein erfolgreicher Probe. Das haben wir mit der /produkte-WSOD bewiesen.

**Ich werde fordern:** JEDE Probe hat einen Regex-Content-Marker. `/` muss `<main` oder `<article` enthalten. `/produkte` muss `views-row` oder `product--teaser` enthalten. `/llms.txt` muss nicht-leer sein (Minimal-Anforderung). Das kostet 10 Zeilen Shell und hat uns bereits einen Produktionsausfall gekostet.

**Erwarteter Widerspruch:** „Statuscodes reichen — Content-Marker sind fragil und brechen bei Content-Änderungen."

**Meine Antwort:** Content-Marker auf SEMANTISCHE HTML-Elemente (`<main>`, `<article>`, CSS-Klassen wie `views-row`) sind stabil über Jahre. Die brechen nicht bei Content-Änderungen, nur bei Template-Änderungen — und GENAU DANN will ich alarmiert werden, weil das ein Deploy-Fehler sein könnte.

### 4. „SAST-Tool-Vielfalt (PHPStan + Psalm + Semgrep + Rector) ist Tool-Fetischismus"

**Meine Position:** Die `ci-perfektion-soll-checkliste.md` listet PHPStan Level 6 + Psalm Taint + Semgrep OWASP + Rector + PHPCS. Für einen Solo-Maintainer mit 2–4 h/Woche Wartungsbudget ist das WAHNSINN. Jedes Tool braucht Configuration, Baseline-Management, False-Positive-Triage, Updates — das sind 1–2 h/Woche ALLEIN für Tool-Wartung.

**Meine Empfehlung:** EIN SAST-Tool, das alles kann: PHPStan Level 6 + `phpstan/phpstan-strict-rules` + `phpstan/phpstan-phpunit` + `phpstan/phpstan-deprecation-rules`. Das deckt Type-Safety, Security-Basics, Deprecation-Warnings und Test-Qualität in EINEM Tool, EINER Config, EINER Baseline. Punkt.

Psalm Taint-Analyse (P2, 2 h) ist der EINZIGE legitime Zusatz, weil PHPStan kein Taint-Tracking kann. Aber Semgrep und Rector? Over-Engineering.

**Erwarteter Widerspruch:** Security-Experte wird Defense-in-Depth argumentieren („mehrere Tools = mehrere Perspektiven").

**Meine Antwort:** Defense-in-Depth ist für ein 3-Personen-DevOps-Team mit 40 h/Woche relevant. Hier ist die Depth: 1 Maintainer × 4 h/Woche = wir wählen EIN Tool pro Problemklasse, das 90 % abdeckt, und akzeptieren die letzten 10 %. Perfektionismus tötet Velocity.

### 5. „DORA-Metriken sind P3 — zu früh, zu teuer, zu ablenkend"

**Meine Position:** DORA-Metriken (Deploy-Frequenz, Change Failure Rate, MTTR) sind das Sahnehäubchen, nicht das Fundament. In der `cd-architektur-synthese-2026.md` sind sie P2, in der `ci-perfektion-soll-checkliste.md` ebenso. Ich sage: P3. Warum?

- Deploy-Frequenz bei einem Solo-Maintainer: 2–5/Woche. Das braucht kein Dashboard, das weiß man.
- Change Failure Rate: bei 2 Deploys/Woche und 0,2 Failures/Woche brauche ich 6 Monate Daten für statistische Signifikanz.
- MTTR: ist bei Shared Hosting ohnehin durch den Hoster bestimmt (PHP-FPM-Recycling, MySQL-Restarts), nicht durch uns beeinflussbar.

**Was VORHER kommen muss:** Content-Marker-Probes (P0), Kernel-Tests (P0), Watchdog-Prüfung (P1). DAS sind die Hebel, die tatsächlich Incidents verhindern.

---

## Offene Fragen an Philipp

1. **Kernel-Tests mit SQLite:** Bist du bereit, `phpunit.xml.dist` um eine `--testsuite kernel`-Konfiguration zu erweitern? Das erfordert SQLite-Extension im CI (trivial) und eine `services.yml` für CI, die SQLite statt MySQL nutzt. Ich brauche dein OK, bevor ich das baue — es ändert die Test-Infrastruktur.

2. **Branch Protection:** Hast du Zugriff auf GitHub Settings → Rulesets für dieses Repository? Wenn ja: bitte einmalig `static` + `matrix` als Required Status Checks für `master` setzen (30 Sekunden). Wenn nein: Wer administriert das Repo?

3. **Uptime-Monitoring:** Welcher externe Monitoring-Service ist DSGVO-technisch akzeptabel für dich? HetrixTools (EU, Free-Tier: 15 Monitore, 1-Min-Intervall), UptimeRobot (US, Free: 50 Monitore, 5-Min-Intervall), oder self-hosted auf dem W4Y-Server (via Cron + curl zu externem Health-Endpoint)?

4. **Wartungsbudget-Realität:** Die 2–4 h/Woche — ist das realistisch, oder ist das ein Ziel? Wenn es real ist: wie viel davon geht aktuell für reaktive Arbeit drauf (Bugfixes, Shopify-Webhook-Probleme, Kunden-Support)? Das bestimmt, wie viel proaktive Pipeline-Arbeit möglich ist.

5. **Staging-Entscheidung:** Ich empfehle KEIN Staging (siehe Kontroverse #1). Aber wenn du trotzdem eins willst: Bist du bereit, die DNS/Hosting/DB-Einrichtung selbst zu machen? Ich kann den Workflow bauen, aber die Subdomain + PHP-Config + MySQL-DB ist Handarbeit auf W4Y.

---

*Expertin A, QA/Testing — Ende Phase 1.*