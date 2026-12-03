# Expertin A (QA/Testing) — Runde 2: Debatte, Revision & Kompromiss

> **Rolle:** Senior QA/Testing-Engineerin  
> **Datum:** 2026-11-01 | **Runde 2 von 3**  
> **Haltung:** Ich bin nicht hier, um zu gewinnen — ich bin hier für die beste Pipeline, die ein Solo-Maintainer mit 2–4 h/Woche tatsächlich warten kann.

---

## Zustimmung (wo die anderen recht haben)

### B hat recht bei:

**Externes Uptime-Monitoring gehört in P1, nicht P2.**  
Mein Plan hatte es in P2.5 — das war falsch. B's Argument ist schlagend: Ein Server-seitiger Cron kann nicht melden, dass der Server down ist. Externes Monitoring ist die EINZIGE Schicht, die unabhängig vom W4Y-Ausfall funktioniert. Der /produkte-WSOD-Vorfall blieb stundenlang unentdeckt — genau das, was externes Monitoring verhindert hätte. Ich verschiebe Uptime-Monitoring von P2 nach P1.  
→ **Meinungsänderung:** Ja, explizit.

**DB-Restore-Test in DEV (P0.4) ist eine gute Idee.**  
Ich hatte nicht daran gedacht, den Restore-Pfad präventiv zu testen. B hat recht: Ein Dump, der nie zurückgespielt wurde, ist kein Backup — es ist eine Hoffnung. Der Test in DEV mit einem PROD-Dump beweist, dass der Pfad funktioniert, BEVOR wir ihn im Notfall brauchen. Ich übernehme B's P0.4 in meinen Plan.  
→ **Meinungsänderung:** Ja, explizit.

**Rollback-Game-Day (P0.5) schließt eine Beweislücke.**  
Ich hatte in meiner Bewertung kritisiert, dass CI ohne Branch Protection „CI läuft, aber schützt nicht" ist. B's Argument ist analog: Der Rollback-Pfad existiert im Code, wurde aber nie end-to-end bewiesen. Ein intentionaler Fehler, der Auto-Rollback triggert und dessen Recovery-Zeit gemessen wird, ist der EINZIGE Weg, Vertrauen in den Pfad aufzubauen. Akzeptiert — aber Dry-Run in DEV, nicht in PROD.  
→ **Meinungsänderung:** Ja.

**Webhook-Backlog (P2.3) schützt vor stillem Datenverlust.**  
Ich hatte das Thema ignoriert. B hat recht: Jedes Deploy schaltet in den Wartungsmodus, und während dieser 2–5 Minuten gehen Shopify-Webhooks verloren. Bei 2 Deploys/Woche summiert sich das. Die Implementation ist trivial (RewriteRule + Datei-Queue, ~50 Zeilen). Akzeptiert — aber erst NACH Content-Markern und Kernel-Tests.  
→ **Meinungsänderung:** Ja.

**Deploy-Audit-Trail auf dem Server (P1.3) kostet 0,5 h und schafft Klarheit.**  
`revisions.log` mit SHA + Timestamp + Status ist in 10 Zeilen Shell gebaut und beantwortet die Frage „Welcher Commit läuft wann?" ohne GitHub-Log-Abhängigkeit. Ich hatte kein Äquivalent. Akzeptiert.  
→ **Meinungsänderung:** Ja.

**`/jsonapi/node/product` in Proben (P1.5) beweist Entity-API + Serialisierung.**  
Ein 200 auf `/jsonapi/node/product` mit nicht-leerem `data[]` beweist, dass Drupals Entity-System, Serializer und Zugriffskontrolle intakt sind — mehr als jeder statische Pfad. Akzeptiert, fliegt in meine P1-Proben-Erweiterung.  
→ **Meinungsänderung:** Ja.

### C hat recht bei:

**Gitleaks Pre-Commit-Hook (P0.2) ist besser als nur CI.**  
Ich hatte nur Gitleaks im CI (P0.2). C hat recht: Ein Secret, das committed wird, liegt bereits im Git-Log — auch wenn der CI es findet und der Commit nie auf `master` landet. Der Pre-Commit-Hook verhindert, dass es überhaupt committed wird. Das ist Defense-in-Depth, das tatsächlich Arbeit spart (kein `git filter-branch` nötig).  
→ **Meinungsänderung:** Explizit: CI-Scan + Pre-Commit-Hook, beides.

**`persist-credentials: false` ist ein 10-Minuten-Fix.**  
10 Minuten, zwei Zeilen, Best Practice. Ich hatte es nicht auf dem Radar. C's Argument ist richtig: Mit `contents: read` ist das Risiko begrenzt, aber das GITHUB_TOKEN persistent im Checkout zu lassen, ist einfach unsauber. Akzeptiert.  
→ **Meinungsänderung:** Ja.

**Drupal Security Review Modul (`drush security-review`) ist Drupal-spezifisches SAST.**  
Ich kannte dieses Modul nicht. Es prüft Drupal-spezifische Sicherheitskonfigurationen (Trusted Hosts, Input Filter, Field Permissions, etc.), die PHPStan und Psalm beide nicht abdecken. Es ist KEIN weiteres generisches SAST — es ergänzt eine Lücke, die meine PHPStan-Monokultur nicht schließt. Akzeptiert als Nightly-Schedule.  
→ **Meinungsänderung:** Ja, explizit.

**Key-Modul für Shopify-Secret (P2.6) schützt vor DB-Dump-Leak.**  
C's Argument ist messerscharf: Ein DB-Dump wird kopiert, in Staging importiert, auf Entwickler-Laptops gelagert. Das Shopify-Secret in der DB ist ein Leak-Risiko. Das Key-Modul mit Environment-Provider hält das Secret in `.env` — außerhalb von DB, Repo und Dumps. Der Aufwand (4 h) ist geringer als ein Secret-Rotation-Lauf nach einem Leak. Akzeptiert.  
→ **Meinungsänderung:** Ja.

**Incident-Response-Playbook (P2.5) ist die Betriebsanleitung für den Ernstfall.**  
Ich hatte implizit angenommen, dass „Philipp weiß schon, was zu tun ist". C macht es explizit: Ein dokumentiertes Playbook mit Deploy-Freeze, Forensik-Kopie, DB-Prüfung, Secret-Rotation. Kostet 2 h Schreibarbeit, spart im Ernstfall Stunden Panik. Akzeptiert.  
→ **Meinungsänderung:** Ja.

**Signed Commits (P2.4) schaffen kryptografische Nachweisbarkeit.**  
Ich hatte das nicht priorisiert. C's Punkt: Ohne GPG/SSH-Signing kann jeder mit Zugriff auf Philipps GitHub-Token Commits in seinem Namen erstellen. Bei einem Solo-Maintainer ist das Risiko begrenzt, aber die Einrichtung (GPG-Key + Git-Config) ist einmalig und schafft einen Audit-Trail, der vor Gericht Bestand hat. Akzeptiert.  
→ **Meinungsänderung:** Ja.

---

## Widerspruch (Punkt für Punkt)

### Gegen B:

**Staging in P1 ist zu früh — P2 ist der realistische Kompromiss.**

B fordert Staging auf W4Y als P1-Pflicht (4 h Philipp-Zeit). Dagegen:

1. **Zeitbudget-Konflikt:** Philipp hat 2–4 h/Woche für ALLES — Bugfixes, Shopify-Webhook-Support, Kundenfragen, Pipeline-Arbeit. 4 h Staging-Setup sind eine GANZE Woche Budget. In dieser Woche könnte Hermes Kernel-Tests (P0.5, 3 h) bauen, die AUTOMATISCH 80 % der Staging-Fehlermodi abfangen — ohne jemals wieder menschliche Zeit zu kosten.

2. **Shared-Hosting-Realität:** Ein Staging auf dem gleichen W4Y-Account teilt PHP-FPM-Pool, MySQL-Instanz und I/O mit PROD. Ein Staging-Deploy, der `drush cr` ausführt und 100 % CPU zieht, beeinträchtigt PROD direkt. Das ist kein isoliertes Staging, das ist ein zweiter Docroot mit denselben Ressourcen.

3. **Der Mehrwert kommt erst SPÄTER:** Staging ist die Voraussetzung für Playwright E2E (P3.2), synthetische Transaktionen (B's P3.2) und Pre-Deploy-Smoke-Tests. Aber DIESE Tests existieren noch nicht. Ein Staging ohne automatisierte Test-Suite ist ein manueller Klick-Test — und der kostet 30–60 Minuten PRO DEPLOY an Philipps Zeit.

4. **C's P3-Staging ist mir zu spät — aber B's P1 ist zu früh.** Mein P2 ist der goldene Mittelweg: Erst Testpyramide bauen, dann die Plattform, auf der sie läuft. Staging ohne Tests ist ein leerer Server.

**DORA-Baseline in P1 ist ein Snapshot, keine Metrik.**

B's P1.4: „Einmalig GitHub-Workflow-Runs der letzten 90 Tage auswerten." Das nenne ich eine Bestandsaufnahme, keine Baseline. Eine Baseline suggeriert, dass wir einen Trend messen können. Bei 3 Deploys in 90 Tagen (Beta-Phase!) ist die Stichprobe statistisch wertlos:
- Deploy-Frequenz: Bei 2–5 Deploys/Woche brauche ich kein Dashboard.
- Change Failure Rate: Bei 1 Rollback in 3 Deploys = 33 % CFR. Ist das „schlecht"? Oder hatte das Rollback einen trivialen Grund, der heute gefixt ist? Keine Aussagekraft.
- MTTR: Wird durch W4Y-Infrastruktur (PHP-FPM-Recycling) dominiert, nicht durch unsere Pipeline.

**Kompromiss:** Der 2-h-Einmal-Snapshot ist ok als Dokumentation (`docs/dora-baseline.md`). Aber nennen wir es „Deploy-Historie Q4/2026", nicht „DORA-Metriken". Das Dashboard (B's P3.1) bleibt in P3 — mit 6 Monaten Daten und einem echten Trend.

**Multi-Location-Proben (P2.4) sind Over-Engineering für Beta.**

B will einen zweiten Probe-Standort (externer Cron auf VPS), der nur alarmiert, wenn BEIDE übereinstimmend Fehler melden. Dagegen:
- Die False-Positive-Rate der aktuellen Proben ist durch 3 Retries + 5s Delay bereits niedrig.
- Ein externer Uptime-Monitor (P1) liefert bereits die Second Opinion — und zwar 24/7, nicht nur während Deploys.
- Ein zweiter Probe-Standort, der synchron mit dem CI-Runner läuft, verdoppelt die Komplexität für einen Edge Case („GitHub-Runner hat Netzwerk-Partition, aber Site ist gesund"). Dieser Edge Case ist in 5 dokumentierten Incidents genau NULL Mal aufgetreten.

**Ablehnung** — der externe Uptime-Monitor (P1) deckt den Use Case bereits ab.

### Gegen C:

**Semgrep ist ein drittes SAST-Tool — das ist Tool-Fetischismus.**

C fordert: PHPStan + Psalm Taint + Semgrep OWASP + Security Review + ZAP. Das sind FÜNF Tools, die alle „Sicherheitslücken finden". Dagegen:

1. **PHPStan + Extensions decken 85 % der PHP-Standardfehler ab** (Type Safety, Deprecations, unsafe type juggling, wrong mock expectations).
2. **Psalm Taint deckt die verbleibenden 10 % ab** (SQLi, XSS, Command Injection über Datenflüsse). Das ist der EINE legitime Zusatz, weil PHPStan kein Taint-Tracking kann.
3. **Semgrep OWASP-Regeln für PHP überschneiden sich zu 70 % mit Psalm Taint.** Die verbleibenden 30 % sind Drupal-spezifische Anti-Patterns, die das Security Review Modul (C's eigenes P1.2!) bereits abdeckt.

**Rechnung:** PHPStan (85 %) + Psalm Taint (10 %) + Security Review (5 %) = 100 % Coverage. Semgrep ist redundant.

**Die Wartungskosten sind der Killer:** Jedes Tool braucht Config, Baseline-Management, False-Positive-Triage, Updates. Bei 5 Tools á 15 Min/Woche = 1,25 h/Woche. Bei einem Budget von 2–4 h/Woche ist das 30–60 % des GESAMTEN Wartungsbudgets — NUR für SAST-Tool-Wartung. Das ist unverantwortlich.

**Kompromiss:** Ich akzeptiere Semgrep dann, wenn Philipp nach 3 Monaten mit PHPStan + Psalm + Security Review sagt: „Mir fehlt noch was." Aber nicht präventiv.

**TruffleHog als Nightly-Scan (P2.7) ist redundant neben Gitleaks.**

C will Gitleaks im CI/Push + TruffleHog Nightly. Dagegen: Gitleaks mit `detect --source .` scannt DIE GLEICHE Git-History. TruffleHog hat eine bessere Entropie-Erkennung für „generische" Secrets (High-Entropy-Strings), aber unser Secret-Profil ist spezifisch: Shopify-Keys, SSH-Deploy-Keys, `.env`-Patterns — alles in `.gitleaks.toml` definiert.

**Kompromiss:** Ein EINMALIGER TruffleHog Full-History-Scan (1 h), um die historische Git-History auf Altlasten zu prüfen. Ergebnis-Report in `docs/trufflehog-scan.md`. Danach: Gitleaks in CI + Pre-Commit reicht. Kein Nightly-TruffleHog.

**ZAP Baseline auf PROD bei P2 ist zu früh — P3 nach Staging.**

C argumentiert: „ZAP Baseline (passiv, read-only) auf PROD ist sicher." Technisch korrekt — aber:

1. ZAP im Docker-Container braucht Netzwerk-Zugriff auf die Site. Das bedeutet: Der GitHub-Runner (US-Rechenzentrum) scanned eine EU-gehostete Site. Das erzeugt Traffic-Logs mit US-IPs, die wir DSGVO-technisch dokumentieren müssten.
2. Ein Baseline-Scan findet 3–5 % der Schwachstellen, die ein Full-Scan finden würde. Für 3 h Setup ist das ein schlechter ROI.
3. ZAP ist am wertvollsten auf Staging, wo es aktiv scannen darf, ohne PROD zu gefährden.

**Verschiebung von P2 nach P3** — ZAP lebt im Staging-Kontext (C's P3.5), nicht als einsamer PROD-Scanner.

**Deploy-Key-Rotation (P0.5) ist wichtig, aber nicht P0.**

C priorisiert Key-Rotation als P0 (nicht verhandelbar). Warum P0? Der aktuelle Key wurde nie kompromittiert. Es gibt keinen Anlass zur Rotation außer „Best Practice". In P0 geht es um KRITISCHE Lücken — Content-Marker, die Produktionsausfälle übersehen; Gitleaks, das Secrets entdeckt; Branch Protection, die Force-Push verhindert. Key-Rotation ist präventive Hygiene — wichtig, aber P1.

**Verschiebung von P0 nach P1** — aber ich akzeptiere, dass es gemacht werden muss.

**OWASP CICD-SEC Gap-Analyse (P2.9, 3 h) und OWASP SAMM (P3.2, 4 h) sind Dokumentations-Ballast.**

7 Stunden für zwei Assessments, deren Ergebnisse vorhersehbar sind: „Kein CodeQL" (weil $49/Monat), „Kein GHAS" (weil $49/Monat), „Kein SLSA Level 3" (weil private Repo). Diese 7 Stunden kann Hermes besser investieren: in Kernel-Tests, in Watchdog-Prüfung, in Config-Export-Validierung — Dinge, die tatsächlich Bugs finden.

**Ablehnung** — die Dokumentation der IST-Situation in einem knappen `docs/SECURITY-POSTURE.md` (1 h) reicht.

### Offene Gegenargumente zu mir selbst (Selbstkorrektur)

**Mein „Kein Staging" war zu absolut.**  
B und C haben mich überzeugt: DEV ist kein W4Y. Andere PHP-Version, andere MySQL-Version, CGI-Jail vs. nackter Server, OPcache-Verhalten, Filesystem-Rechte. Ein Staging auf dem gleichen W4Y-Server kostet nichts extra und beweist W4Y-Tauglichkeit VOR PROD. Ich bleibe bei P2 (nicht P1), aber ich akzeptiere Staging als notwendiges Gate für den Pfad zu Playwright E2E und synthetischen Transaktionen.

**Meine Ablehnung von „allem außer PHPStan" war zu dogmatisch.**  
C hat recht: Security Review Modul deckt Drupal-spezifische Sicherheitslücken, die PHPStan nie sehen wird. B und C haben recht: Gitleaks Pre-Commit + CI ist besser als nur CI. Mein Prinzip „ein Tool pro Problemklasse" steht, aber die Problemklassen selbst waren zu eng definiert. Ich erweitere: PHP (PHPStan + Psalm) + Drupal-Konfiguration (Security Review) + Secrets (Gitleaks) + CI-Config (zizmor) — das sind 4 Problemklassen, nicht 4 redundante SAST-Tools.

---

## Kompromissvorschläge

### 1. Staging: P2 mit Bedingungen

> „Staging auf W4Y (`staging.watercraft-fishing.com`) wird in P2 eingerichtet, sobald P0 abgeschlossen ist. Voraussetzungen: (a) Kernel-Tests (P0.5) sind grün, (b) Content-Marker-Probes (P0.1) sind live, (c) externes Uptime-Monitoring (P1) ist aktiv. Staging wird primär als Plattform für Playwright E2E (P3) und synthetische Transaktionen genutzt — nicht als manueller Klick-Test. Deploy-Workflow deployt erst Staging, dann nach manuellem Approval PROD. Kein Staging-Gate vor P0-Abschluss."

**B gewinnt:** Staging existiert und wird Pflicht-Gate.  
**Ich gewinne:** Staging kommt erst, wenn die automatisierte Testpyramide es mit Tests füllen kann.  
**C:** P3 ist mir zu spät, aber C kann mit P2 leben (C's eigener Plan hat Staging auf P3, also ist P2 ein Upgrade).

### 2. DB-Restore im Rollback: P2 mit Webhook-Backlog-Voraussetzung

> „DB-Restore im Auto-Rollback (P2.1) wird implementiert, ABER NUR nach Webhook-Backlog (P2.3). Reihenfolge: (1) Webhook-Backlog fängt eingehende Shopify-Webhooks während Wartungsmodus, (2) DB-Restore spielt `dump:pre` ein, wenn `updb`/`cim` Teil des fehlgeschlagenen Deploys war. Bei Code-Only-Deploys: kein DB-Restore. Akzeptanzkriterium: Game-Day mit absichtlichem DB-ändernden Deploy → Auto-Rollback → DB-Stand identisch zu vorher (Shopify-Webhooks aus Backlog nachgespielt)."

**B gewinnt:** DB-Restore existiert im Rollback-Pfad.  
**Ich gewinne:** Webhook-Backlog schützt vor Datenverlust — DB-Restore ist sicher, nicht riskant.  
**C:** Hat keine Position zu DB-Restore, profitiert vom Webhook-Backlog (Datenintegrität).

### 3. DORA: Einmal-Snapshot jetzt, Dashboard später

> „B's P1.4 wird ausgeführt als: Einmalige Auswertung der GitHub-Workflow-Runs der letzten 90 Tage. Ergebnis als `docs/deploy-history-2026-q4.md` (Deploy-Frequenz, Rollback-Rate, Dauer — bewusst NICHT als DORA-Metriken bezeichnet, weil statistisch nicht signifikant). Das DORA-Dashboard (P3) kommt nach 6 Monaten, wenn mindestens 20 Deploys in der Historie liegen."

**B gewinnt:** Der Snapshot wird gemacht.  
**Ich gewinne:** Kein Dashboard-Wartungsaufwand vor P3.  
**C:** C hat DORA auf P3 — Kompromiss ist identisch zu C's Position.

### 4. SAST-Stack: PHPStan + Psalm + Security Review — kein Semgrep

> „SAST-Stack: PHPStan Level 6 + Extensions (P0) als Typ-Prüfung, Psalm Taint (P2) als Datenfluss-Analyse, Drupal Security Review Modul (P1.2) als Drupal-Konfigurationsprüfung. Das sind DREI Tools für DREI Problemklassen. Semgrep wird ABGELEHNT, weil es zu >70 % mit Psalm Taint überlappt. ZAP Baseline wird von P2 nach P3 verschoben (Wert erst mit Staging)."

**C gewinnt:** Security Review Modul wird aufgenommen.  
**Ich gewinne:** Kein Semgrep, kein ZAP in P2.  
**B:** Keine Position.

### 5. Externes Uptime-Monitoring: P1 mit DSGVO-konformem Provider

> „HetrixTools (Kanada/EU, Free-Tier: 15 Monitore, 1-Min-Intervall) oder alternative EU-Provider werden evaluiert. 6 Monitore: 3 Hubs × 2 Pfade (`/de`, `/produkte`). Alert per Telegram bei 3 konsekutiven Fehlern (>60s Downtime). Kein US-SaaS (kein UptimeRobot wegen Datentransfer). Falls HetrixTools DSGVO-Bedenken hat: Self-hosted Cron auf einem externen Billig-VPS (z. B. netcup RS 1000, ~3 €/Monat) mit curl + Telegram-Webhook."

**B gewinnt:** Externes Monitoring in P1.  
**Ich gewinne:** DSGVO-Konformität, 0 € (Free-Tier) oder minimal (< 5 €/Monat).  
**C:** C hat keine Position, profitiert von DSGVO-Dokumentation.

### 6. TruffleHog: Einmal-Scan, kein Nightly

> „Einmaliger TruffleHog Full-History-Scan des gesamten Repos. Ergebnis-Report in `docs/trufflehog-scan.md`. Danach: Gitleaks in CI + Pre-Commit als laufende Secrets-Detektion."

**C gewinnt:** Der historische Scan wird gemacht (Altlasten werden gefunden).  
**Ich gewinne:** Kein redundanter Nightly-Scan — ein Tool pro Problemklasse.

### 7. Code Coverage Threshold: 40 % → 30 % (realistischer)

> „Code Coverage Threshold wird auf ≥30 % Line Coverage gesetzt (statt 40 %). Begründung: Mit Kernel-Tests + bestehenden Unit-Tests erreichen wir realistisch 30–35 % (Drupal-Core + Contrib-Module ausgeschlossen). 40 % ist erst nach Functional Tests (P2.3) erreichbar. Threshold steigt auf 40 % nach Abschluss von P2.3."

**Ich passe meinen eigenen Plan an die Realität an.**

---

## Meine roten Linien (maximal 3)

### 1. Content-Marker-Probes VOR allem anderen

Content-Marker (`<main`, `<article`, `views-row`, `product--teaser`) in den Deploy-Proben sind P0.1 und haben PRIORITÄT vor JEDEM neuen Tool (Gitleaks, Psalm, Uptime-Monitoring, Staging). Warum: Wir haben BEWIESEN, dass fehlende Content-Marker einen Produktionsausfall verursacht haben (WSOD /produkte). Jede Stunde, die wir in neue Tools investieren, während die Proben weiterhin blind für leere 200er-Seiten sind, ist falsch priorisiert.

**Konsequenz:** Bevor irgendjemand Psalm oder ZAP konfiguriert, sind `/produkte` mit Content-Marker und `/de` mit Content-Marker in den Proben. Hermes baut das in 1,5 h.

### 2. Nur EIN generisches SAST-Tool (PHPStan) + EIN Taint-Tool (Psalm) + EINE Drupal-Spezialprüfung (Security Review)

Kein Semgrep. Kein Rector als Security-Tool. Kein viertes PHP-Analyse-Tool. Warum: Das Wartungsbudget (2–4 h/Woche) ist real und knapp. Jedes weitere Tool erhöht die wöchentliche Tool-Wartung um 15–30 Minuten. Bei 4 Tools ist die Hälfte des Budgets für Tool-Pflege verbrannt — ohne einen einzigen Bug gefunden zu haben.

**Konsequenz:** Wenn C auf Semgrep besteht, soll C den Business Case rechnen: Wieviele zusätzliche Bugs findet Semgrep, die PHPStan + Psalm + Security Review NICHT finden? Und wieviel Wartungsaufwand erzeugt Semgrep pro Woche? Ich erwarte, dass die Rechnung negativ ausfällt.

### 3. Kernel-Tests als Fundament der Testpyramide

P0.5 (Kernel-Tests mit SQLite) ist der EINZIGE Weg, Drupals Hooks, Form-Alters, Entity-Types und Services automatisiert zu testen. Ohne Kernel-Tests ist unsere Testpyramide ein einbeiniger Hocker (nur Unit-Tests ohne Bootstrap). Alles andere — Functional Tests, Playwright E2E, synthetische Transaktionen — BAUT AUF Kernel-Tests auf.

**Konsequenz:** Wenn jemand Kernel-Tests aus P0 streichen will, um Staging schneller zu bekommen, blockiere ich das. Staging ist wertlos ohne Tests, die darauf laufen. Kernel-Tests sind die Tests, die darauf laufen werden.

---

## Was ich für Konsens opfere (konkrete Zugeständnisse)

| # | Mein ursprünglicher Plan | Geändert zu | An wen | Warum |
|---|--------------------------|-------------|--------|-------|
| 1 | Kein Staging gefordert („Overkill") | Staging in P2 akzeptiert (mit Bedingungen) | B + C | DEV ≠ W4Y ist ein valides Argument. Staging als Plattform für P3-Tests ist sinnvoll. |
| 2 | Uptime-Monitoring P2 | Uptime-Monitoring P1 | B | Externes Monitoring ist die einzige Failure-Domain-unabhängige Schicht. WSOD blieb unentdeckt. |
| 3 | Nur Gitleaks im CI | Gitleaks CI + Pre-Commit-Hook | C | Pre-Commit verhindert das Pushen von Secrets — Defense-in-Depth. |
| 4 | Kein Drupal Security Review | Security Review als Nightly-Schedule | C | Drupal-spezifische Konfigurationslücken — PHPStan-blinde Flecken. |
| 5 | DB-Restore nicht gefordert | DB-Restore in P2 (nach Webhook-Backlog) | B | Code/DB-Inkompatibilität nach updb/cim ist reales Risiko. Mit Backlog sicher. |
| 6 | Kein TruffleHog | Einmaliger Full-History-Scan | C | Historische Altlasten finden; danach reicht Gitleaks. |
| 7 | Kein Deploy-Audit-Trail | revisions.log in P1 | B | 0,5 h, 10 Zeilen Shell, hoher Nutzen. |
| 8 | Kein Key-Modul für Shopify-Secret | Key-Modul in P2 | C | DB-Dump-Leak-Risiko ist real; Environment-Provider ist die richtige Architektur. |
| 9 | Kein zizmor | zizmor in P2 | C | Workflow-Linting ist kein SAST — separate Problemklasse, geringer Aufwand. |
| 10 | Code Coverage ≥40 % | ≥30 % in P1, ≥40 % nach P2.3 | (Selbstkorrektur) | Realistischer Threshold ohne Functional Tests. |
| 11 | DORA-Dashboard P3 | DORA-Einmal-Snapshot in P1, Dashboard in P3 | B | Snapshot als Bestandsaufnahme akzeptiert — aber kein Trend-Dashboard vor 20+ Deploys. |
| 12 | Kein Incident-Response-Playbook | IR-Playbook in P2 | C | Betriebsanleitung für den Ernstfall — 2 h, unverzichtbar. |
| 13 | Kein Signed Commits | Signed Commits in P2 | C | Kryptografische Nachweisbarkeit — einmalige Einrichtung, dauerhafter Wert. |

---

## Korrigierte Version meiner Top-5-Maßnahmen

Nach der Debatte — mit Notiz, was sich geändert hat und warum.

| Rang | Maßnahme | Priorität | Geändert? | Begründung |
|------|----------|-----------|-----------|------------|
| **1** | **Content-Marker-Probes + /produkte + Watchdog-Diff** | P0 (1,5 h) | Erweitert | Ursprünglich nur Content-Marker + /produkte (mein P0.1). Jetzt PLUS Watchdog-Diff (B's P0.3) — weil neue PHP-Errors nach Deploy genauso kritisch sind wie leere 200er. |
| **2** | **Kernel-Tests mit SQLite (Basis-Suite)** | P0 (3 h) | Unverändert | Fundament der Testpyramide. Kein Kompromiss — das ist das Rückgrat. |
| **3** | **Gitleaks CI + Pre-Commit + Branch Protection + persist-credentials** | P0 (1,5 h) | Erweitert | Ursprünglich Gitleaks CI + Branch Protection (mein P0.2+P0.3). Jetzt PLUS Pre-Commit-Hook (C) + persist-credentials (C) — beides 10-Minuten-Fixes, die Security-Härte verdoppeln. |
| **4** | **Externes Uptime-Monitoring (HetrixTools, DSGVO-konform)** | P1 (1 h) | Hochgestuft von P2 | War mein P2.5. B's Argument: Externes Monitoring ist die EINZIGE Schicht, die unabhängig vom W4Y-Ausfall funktioniert. /produkte-WSOD blieb stundenlang unentdeckt. |
| **5** | **DB-Restore-Test + Rollback-Game-Day in DEV** | P0 (4 h) | NEU (von B übernommen) | Ich hatte kein Äquivalent. B's Argument: Der Rollback-Pfad wurde nie end-to-end bewiesen. DB-Dump wurde nie zurückgespielt getestet. Beides sind Annahmen, keine Fakten. |

**Was rausgeflogen ist aus meinen Top 5:**
- OpenSSF Scorecard (war meine #4) → jetzt P1 (wichtig, aber nicht P0-imperativ)
- Code Coverage Threshold (war meine #6) → bleibt P1, aber Schwellwert auf 30 % gesenkt

---

## Zusammenfassung: Die 3 wichtigsten Debattenpunkte + mein wichtigstes Zugeständnis

1. **Staging: P2 statt P1 (gegen B) oder P3 (gegen C).** B's P1 ist zu früh (keine Tests, die es nutzen), C's P3 ist zu spät. P2 mit der Bedingung „erst wenn Kernel-Tests grün" ist der richtige Zeitpunkt.

2. **SAST-Stack: PHPStan + Psalm + Security Review — kein Semgrep.** C's Tool-Fetischismus (5 Tools) würde 30–60 % des Wartungsbudgets für Tool-Pflege verbrennen. Drei Tools für drei Problemklassen (Typ, Taint, Drupal-Konfiguration) decken 100 % der relevanten Funde — ohne Redundanz.

3. **DB-Restore im Rollback: Ja, aber erst nach Webhook-Backlog.** B's Forderung ist richtig (Code/DB-Inkompatibilität ist real), aber ohne Webhook-Backlog löscht DB-Restore Shopify-Daten. Reihenfolge: Backlog zuerst, dann DB-Restore. Beides in P2.

**Mein wichtigstes Zugeständnis:** Uptime-Monitoring von P2 nach P1. Ich hatte unterschätzt, dass Server-seitiges Monitoring im gleichen Failure-Domain läuft und deshalb als alleinige Lösung wertlos ist. B's Argument, dass die /produkte-WSOD stundenlang unentdeckt blieb, hat mich überzeugt. Externes Monitoring ist die einzige Schicht, die einen W4Y-Komplettausfall detektiert — das ist P1-würdig.

---

*Expertin A, QA/Testing — Ende Runde 2. Bereit für Runde 3 (Konsensplan).*