# Expertin C (Security/Compliance) — Runde 2: Debatten-Stellungnahme

> **Datum:** 2026-11-01 | **Rolle:** Application-Security-Engineerin + Compliance-Advisorin
> **Haltung:** Verhältnismäßigkeit ist mein Fach — ich muss selbst anwenden, was ich predige.

---

## Zustimmung (wo A und B recht haben — mit Begründung, ggf. Meinungsänderung)

### 1. A hat recht: Semgrep ist Tool-Fetischismus in unserem Setup

**A's Argument:** „Ein SAST-Tool, das alles kann: PHPStan Level 6 + Extensions. Psalm Taint-Analyse ist der EINZIGE legitime Zusatz."

**Ich ändere meine Meinung.** Ich hatte Semgrep in P2.2 (2h) mit dem Argument „OWASP Top-10-Regeln für PHP/Drupal" eingeplant. Aber:

- Psalm Taint-Analysis deckt Injection-Schwachstellen (SQLi, XSS, Command Injection) über Datenflussanalyse ab — das ist die Kernkompetenz von Semgrep für PHP.
- PHPStan Level 6 + `strict-rules` deckt Type-Safety und logische Fehler ab.
- Die Semgrep-PHP-Regeln überschneiden sich zu ~70% mit dem, was Psalm Taint + PHPStan bereits finden.
- Bei 1 Maintainer + 2–4h/Woche Wartungsbudget sind 3 SAST-Tools nicht wartbar.

**Meinungsänderung:** Semgrep (P2.2) streiche ich ersatzlos. Das Budget von 2h geht in Psalm-Baseline-Bereinigung (P1.1), damit Psalm von Warn-Gate auf Block-Gate hochgestuft werden kann — das bringt mehr Sicherheitswert als ein drittes Tool mit redundanten Findings.

**ABER — was Semgrep NICHT ist und ich NICHT aufgebe:** Secrets-Scanning. A erwähnt Gitleaks in ihrem Plan (P0.2) und hat es als legitimes P0-Tool akzeptiert. Das ist korrekt: Gitleaks ist KEIN SAST, sondern Secrets-Detection. Das ist eine andere Problemklasse und nicht redundant zu PHPStan/Psalm.

### 2. B hat recht: Content-Marker-Probes sind ein Sicherheits-Gate

**B's Argument:** „Proben prüfen NUR HTTP-Statuscodes. Eine 200 mit leerem Body ist ein PASS."

**A's Argument (deckungsgleich):** „Ein HTTP 200 mit leerem `<body>` oder falschem Template ist ein erfolgreicher Probe."

**Volle Zustimmung an beide.** Aus Security-Perspektive geht es hier nicht nur um QA — eine leere 200 kann ein Indikator für eine erfolgreiche Code-Injection, ein defaced Template oder einen kaputten Cache nach Deploy sein. Drei Security-Szenarien, die ein reiner Statuscode-Check NIE erkennt:

1. **Defacement/Injection:** Angreifer injiziert `<?php die(); ?>` in ein Template → HTTP 200, Body leer → Statuscode-Probe: GRÜN. Content-Marker-Probe: ROT.
2. **OPcache-Poisoning:** Alter Code bleibt im Cache nach Symlink-Switch → HTTP 200, aber alte (potenziell verwundbare) Version → Content-Marker auf neue Version (z.B. neues `<meta>`-Tag) würde fehlschlagen.
3. **Supply-Chain-Kompromittierung:** Ein kompromittiertes Composer-Paket liefert leeres Template → HTTP 200 → Statuscode-Probe: GRÜN.

**Aktion:** Ich übernehme B's P0.1 (Content-Marker) und P0.2 (/produkte in Pfade) in meine eigene Prioritätenliste. Das ist nicht nur QA — das ist ein Sicherheits-Gate. Die 1,5h sind in meinem P0-Budget bereits enthalten (mein P0 ist 4h15m von maximal 1 Tag).

### 3. A und B haben beide recht: Staging ist wichtig, aber A's Ressourcen-Argument wiegt schwer

**B's Position:** Staging P1, nicht optional. „Jedes Deploy ohne Staging ist ein Blindflug."

**A's Position:** Staging auf Shared Hosting ist gefährlich, weil es Ressourcen mit PROD teilt. Ein Staging-Deploy, der CPU frisst, killt PROD mit.

**Meine Sicherheitsbewertung:** Ich hatte Staging in P3.5 (12h) — der falsche Kompromiss. Hier ist meine neue Position, begründet aus Security-Sicht:

- **Staging ist security-relevant für:** ZAP Active Scans (P2.1 wird sonst auf Baseline-Scans limitiert), CSP/CORS-Config-Tests, Penetration-Tests vor Go-Live, DB-Restore-Tests (B's P0.4).
- **Staging ist security-IRRELEVANT für:** SAST (läuft offline im CI), Secrets-Scanning (läuft im Repo), Dependency-Audit (läuft im CI), Workflow-Hardening.
- **A's Shared-Hosting-Warnung ist REAL:** Ein Staging auf dem gleichen W4Y-Account teilt PHP-FPM-Pool und MySQL-Instanz. Ein `drush cr` auf Staging kann PROD kurzzeitig ausbremsen. Das ist kein theoretisches Risiko — das ist W4Y-Architektur.

**Kompromiss-Position (siehe unten):** Staging von P3 auf P2 vorziehen — aber NUR als isolierte Umgebung (separater W4Y-Account oder DEV-Server mit PROD-ähnlichem Stack). NICHT P1, weil der Aufwand (12h + Hosting-Einrichtung) das P1-Budget sprengt und P0/P1-Security-Gates Vorrang haben. Staging ohne Gitleaks im CI zu bauen, wäre falsche Priorisierung.

### 4. B hat recht: Externes Uptime-Monitoring ist DSGVO-unproblematisch

**B's Argument:** „Externes Monitoring (UptimeRobot/HetrixTools) ist P1. Ein Cron auf dem gleichen Server ist wertlos."

**Ich überdenke meine DSGVO-Position.** In meinem Plan schrieb ich zu DSGVO: „Server-Logs-DSGVO nicht dokumentiert" und „Watchdog speichert Besucher-IPs" — das sind die ECHTEN DSGVO-Probleme. Externes Uptime-Monitoring, das NUR HTTP-Statuscodes + Content-Marker prüft, verarbeitet KEINE personenbezogenen Daten:

- Der Monitor ruft `/de` auf und prüft `<main` im Body. Keine Cookies, keine IP-Speicherung (UptimeRobot speichert Response-Times, nicht IPs der Besucher), kein Tracking.
- UptimeRobot hat EU-Server und einen Auftragsverarbeitungsvertrag. HetrixTools ebenso (Kanada mit Angemessenheitsbeschluss).
- Selbst wenn man die IP des Monitors als „personenbezogen" einstufen wollte: Der Monitor ruft die SITE auf, nicht umgekehrt. Die Site erhebt die IP nicht aktiv — sie erscheint im Access-Log, das ohnehin existiert.

**Meinungsänderung:** Ich nehme meine latenten DSGVO-Bedenken gegen externes Monitoring zurück. Das ist kein DSGVO-Problem. Die echten DSGVO-Probleme sind Watchdog-IP-Speicherung, Server-Log-Retention und fehlende Datenschutzerklärungs-Updates (mein P1.9) — die bleiben bestehen.

### 5. A hat recht: PHPStan-Extensions statt Tool-Vielfalt

**A's Empfehlung:** `phpstan/phpstan-strict-rules` + `phpstan/phpstan-phpunit` + `phpstan/phpstan-deprecation-rules`.

Das hatte ich in meinem Plan nicht adressiert — ich war auf Psalm, Semgrep, zizmor fixiert. A hat recht: Bevor wir neue Tools einführen, sollten wir das vorhandene Tool (PHPStan) maximieren. Die Extensions kosten 30 Minuten und bringen:

- `strict-rules`: Fängt unsichere Type-Juggling, fehlende Return-Types — das sind reale Security-Bugs (Typ-Juggling führt zu unerwarteten Boolean-Vergleichen in Auth-Checks).
- `deprecation-rules`: Warnt vor deprecated APIs, die in künftigen Drupal-Versionen entfernt werden → verhindert Security-Lücken durch ungepatchte Alt-APIs.
- `phpunit-rules`: Fängt falsche Mock-Erwartungen → verhindert, dass Security-Tests fälschlich grün sind.

**Aktion:** Ich füge PHPStan-Extensions in meinen Plan ein (P1, 0.5h, zusätzlich zu Psalm Taint).

---

## Widerspruch (Punkt für Punkt gegen A und B — mit Argumenten und Beweisen)

### Gegen A: „Branch Protection ist ein Prozess-, kein Tool-Problem"

**A schreibt:** „Kein Ruleset auf `master`, keine required status checks [...] Ein versehentlicher `git push --force` auf `master` oder ein Merge ohne CI-Durchlauf ist technisch möglich."

A hat das als Note 3 erkannt und in P0.3 aufgenommen — aber sie unterschätzt die Security-Dimension:

- **Ohne Required Status Checks kann Code mit FEHLGESCHLAGENEM CI auf `master` landen.** Das ist kein Prozessproblem, das ist ein technischer Schutz, der fehlt. Ein Maintainer, der um 23 Uhr müde ist und den roten CI-Job übersieht, deployt verwundbaren Code.
- **Ohne Required Linear History sind Force-Pushes möglich.** Ein Angreifer mit kurzzeitigem Zugriff (kompromittierter Laptop, gestohlener Token) kann die Commit-Historie umschreiben und Backdoors einschleusen, die in der PR-Review nicht sichtbar waren — weil der PR gemerged wurde, dann der History-Rewrite kam.
- **Ohne Block Force Push kann `master` direkt überschrieben werden.** Kein Audit-Trail, kein Rollback möglich.

A's P0.3 (Branch Protection, 0.25h) ist richtig priorisiert, aber ich widerspreche der Charakterisierung als „nice-to-have". Das ist P0, nicht verhandelbar, und ich halte daran fest.

### Gegen A: „Gitleaks im CI reicht, Pre-Commit-Hook ist optional"

A hat Gitleaks im CI als P0.2 (0.5h) — gut. Aber sie fragt Philipp (Frage 4), ob Pre-Commit-Hook nötig ist. Meine Antwort: JA.

**Warum Pre-Commit ZUSÄTZLICH zum CI:**

- CI fängt Secrets NACH dem Push. Das Secret ist dann bereits im GitHub-Repo (wenn auch nur kurz). GitHub speichert alle Pushes — auch gelöschte Branches, auch force-pushed History — für 90 Tage in der Reflog. Ein Angreifer, der die GitHub-Events überwacht, kann das Secret in den Sekunden zwischen Push und CI-Failure abgreifen.
- Pre-Commit verhindert, dass das Secret überhaupt das lokale Repo verlässt. Defense-in-Depth: Pre-Commit = Prevention, CI = Detection.
- Der Aufwand: 30 Minuten für Hook-Datei + Installationsskript. Der Nutzen: Verhindert den „Oh shit, ich hab gerade das Shopify-Secret in den Commit gehauen und jetzt muss ich es rotieren"-Moment.

**Ich bleibe bei P0.2 (Pre-Commit) zusätzlich zu P0.1 (CI).**

### Gegen B: Staging P1 ist falsch priorisiert — Security-Gates zuerst

**B will Staging in P1 (4h Einrichtung).** Ich widerspreche der Priorisierung, nicht dem Wert.

**Begründung:** Staging ist wertvoll (siehe Zustimmung #3), aber es ist kein Security-Grundstein. Bevor ich ZAP-Scans gegen Staging fahre, muss ich:

1. **Gitleaks im CI haben (P0)** — sonst deployed mein Staging-Deploy vielleicht Secrets mit.
2. **Branch Protection haben (P0)** — sonst kann kaputter Code auf Staging landen und ich debugge falsche Positive.
3. **Psalm Taint haben (P1)** — sonst scannen meine ZAP-Scans gegen verwundbaren Code, den SAST längst gefunden hätte (günstiger, schneller).

**Die Reihenfolge muss sein:** SAST → Secrets-Scanning → Pipeline-Hardening → Staging → DAST. Nicht umgekehrt. ZAP-Scans ohne SAST sind wie eine Alarmanlage in einem Haus mit offener Tür.

**Kompromiss:** Staging in P2 (vorziehen von P3, siehe unten), aber Security-Fundamente in P0/P1 haben Vorrang.

### Gegen B: DB-Restore im Auto-Rollback (P2.1) ist riskant ohne Webhook-Backlog

**B's Reihenfolge:** P2.3 (Webhook-Backlog) vor P2.1 (DB-Restore). Er schreibt das selbst als Frage an Philipp.

**Ich gehe weiter:** DB-Restore im Rollback trägt ein REALES Risiko des Datenverlusts, das B unterschätzt:

- Shopify-Webhooks kommen asynchron. Ein Webhook, der 30 Sekunden VOR dem Deploy eintraf und in der Warteschlange hing, wird durch einen DB-Restore auf den Pre-Deploy-Stand gelöscht — inklusive des verarbeiteten Webhooks.
- Der Pre-Deploy-Dump enthält den DB-Stand VOR dem Webhook. Der Webhook hat sein Update in der DB gespeichert, dann kam der Deploy, dann das Rollback → Webhook-Daten sind weg, aber Shopify denkt, sie wurden zugestellt.
- Das ist KEIN hypothetisches Szenario. Bei 163 Produkten und Shopify-Webhooks für inventory, price, product-update kommen an einem aktiven Tag 10–50 Webhooks.

**Meine Position:** B's P2.1 (DB-Restore) MUSS hinter folgenden Gates durch:
1. Webhook-Backlog (B's P2.3) MUSS VORHER implementiert sein.
2. DB-Dump-Granularität muss dokumentiert sein (wie alt ist der Dump? Maximal 5 Minuten?).
3. Auto-Rollback NUR bei Deployments MIT `drush updb`/`drush cim` (B's eigener Vorschlag — dem stimme ich zu).

Ohne diese Gates ist DB-Restore gefährlicher als kein DB-Restore.

### Gegen A: „Kernel-Tests statt Staging" greift zu kurz für Security

**A argumentiert:** „Kernel-Tests + Functional-Tests mit SQLite im CI fangen 80% der Fehler, die ein Staging fangen würde."

Aus QA-Sicht: ja. Aus Security-Sicht: nein. Was Kernel-Tests NICHT fangen:

- **OPcache-Verhalten:** Kernel-Tests laufen mit PHP-CLI — kein OPcache. Stale-Code nach Symlink-Switch (B's P1.6) ist ein PROD-only-Problem, das nur in einer PROD-ähnlichen Umgebung sichtbar wird.
- **CSP/CORS/Security-Header:** Kernel-Tests testen keine HTTP-Response-Header. Ein fehlender `Content-Security-Policy`-Header ist ein Security-Gap, den nur echte HTTP-Requests (gegen Staging) zeigen.
- **`.htaccess`-Fehler:** W4Y nutzt Apache mit `.htaccess`. Ein falsch konfiguriertes `.htaccess` kann `web/sites/default/files/` öffentlich machen. Kernel-Tests testen das nicht — das ist ein Webserver-Problem.
- **TLS-Konfiguration:** Kernel-Tests testen kein HTTPS.

**Meine Position:** Kernel-Tests (A's P0.5) sind WERTVOLL und ich unterstütze sie. Aber sie ersetzen Staging NICHT für Security-Tests. Beide sind nötig, in dieser Reihenfolge: Tests → Staging → DAST.

---

## Kompromissvorschläge (konkrete Formulierungen, die alle drei akzeptieren könnten)

### Kompromiss 1: SAST-Stack — PHPStan+Extensions + Psalm Taint, KEIN Semgrep

```
SAST-Stack = {
  "PHPStan Level 6 + Baseline": "bestehend, P0",
  "+ phpstan-strict-rules": "P1, 0.5h (A's Vorschlag)",  
  "+ phpstan-deprecation-rules": "P1, 0.5h (A's Vorschlag)",
  "+ phpstan-phpunit": "P1, 0.5h (A's Vorschlag)",
  "+ Psalm Taint-Analysis": "P1, 2h (C's Vorschlag, A akzeptiert)",
  "SARIF-Upload beider Tools": "P1, 1h (A's P2.4 vorgezogen)",
  "Semgrep": "GESTRICHEN (C zieht zurück)"
}
```

**Begründung für alle:** Ein Tool-Stack, eine Problemklasse, maximale Abdeckung bei minimaler Wartung. A bekommt ihre PHPStan-Extensions, C bekommt Psalm Taint, niemand bekommt Tool-Bloat.

### Kompromiss 2: Staging — P2 statt P3 oder P1

```
Staging-Pipeline = {
  "P2.x": "Staging auf W4Y (separater Account oder DEV mit PROD-Stack)",
  "P2.y": "Staging-Deploy als Pflicht-Gate vor PROD",
  "P2.z": "ZAP Baseline Scan gegen Staging (C's P2.1)",
  "NICHT P1": "Ressourcen-Risiko (A) + Security-Grundlagen zuerst (C)",
  "NICHT P3": "Zu spät für Security-Tests vor Beta-Ende (B + C)"
}
```

**Begründung für alle:** B bekommt Staging vor P3, A's Shared-Hosting-Bedenken werden adressiert (separater Account), C bekommt eine sichere Umgebung für ZAP-Scans.

### Kompromiss 3: DORA — Baseline P1 (B), Dashboard P3 (A + C)

```
DORA = {
  "P1": "Baseline: 90-Tage-Analyse der Workflow-Runs → docs/dora-baseline.md (B's P1.4, 2h)",
  "P3": "Dashboard: GitHub Pages mit Charts.js (B's P3.1, 8h)",
  "KPI für Security": "Change Failure Rate ≥ 20% → Security-Review-Pflicht (C's Ergänzung)"
}
```

**Security-Begründung für Baseline:** B hat mich überzeugt — die Change Failure Rate IST ein Security-Indikator. Wenn 33% der Deploys fehlschlagen (B's Schätzung), dann ist jeder dritte Deploy ein potenzielles Security-Incident (kaputter Code = unpatchierte Schwachstelle, Rollback = alte Version mit bekannten CVEs). Wir MÜSSEN das messen, um zu wissen, ob unsere Security-Gates wirken.

### Kompromiss 4: Monitoring — extern (B) + DSGVO-Doku (C), A schweigt

```
Monitoring = {
  "P1": "Externes Uptime-Monitoring (UptimeRobot/HetrixTools, B's P1.2)",
  "P1": "Watchdog-Truncate-Cron + Datenschutzerklärungs-Update (C's P1.9)",
  "DSGVO-Check": "Externes Monitoring verarbeitet KEINE personenbezogenen Daten (C bestätigt nach Prüfung)",
  "DSGVO-Problem": "Server-Logs + Watchdog-IPs — das sind die ECHTEN Baustellen (C's P1.9)"
}
```

### Kompromiss 5: Shopify-Secret — P2 (C), aber mit Migrations-Schutz

```
Shopify-Secret-Migration = {
  "P2": "Drupal-Key-Modul + Environment-Provider (C's P2.6, 4h)",
  "VORHER": "Webhook-Signatur-Validierung mit BOTH Secrets für Übergangszeit (Grace Period)",
  "Migrations-Pfad": [
    "1. Key-Modul installieren, Environment-Provider konfigurieren",
    "2. Webhook-Validierung: BOTH DB-Secret UND Key-Modul-Secret akzeptieren",
    "3. Shopify-Webhook-Secret auf neuen Wert rotieren? NEIN — nur Storage-Wechsel, kein Wert-Wechsel",
    "4. DB-Eintrag leeren, nur noch Key-Modul",
    "5. Nach 7 Tagen: Fallback-Logik entfernen"
  ],
  "WARUM P2 und nicht P0": "Kein aktiver Leak, kein aktiver Exploit. DB-Dumps sind nicht öffentlich. Aber: strukturelle Schwäche, die vor Beta-Ende behoben sein muss."
}
```

**Was A und B übersehen:** Das Shopify-Secret validiert Webhook-Signaturen. Wenn die Validierung fehlschlägt, werden ALLE Webhooks abgelehnt → Produkt-Updates von Shopify stoppen → veraltete Preise, Bestände, Produktdaten. Das ist ein Business-Impact, den weder A (QA) noch B (SRE) in ihren Plänen adressiert haben. Die Migration ist heikel und braucht den obigen Migrationspfad, nicht einen harten Cut-Over.

---

## Meine roten Linien (maximal 3)

### 1. Gitleaks im CI + Pre-Commit-Hook (P0)

**Nicht verhandelbar, weil:** Secrets-Scanning ist die unterste Schicht der Sicherheitspyramide. Ohne das ist alles andere (SAST, DAST, Staging, DORA) eine Fassade. Ein einziges committed Secret macht Monate von Security-Arbeit zunichte.

**Was ich konkret verlange:**
- `gitleaks/gitleaks-action@v2` im CI-Workflow (P0.1)
- Pre-Commit-Hook mit `gitleaks protect --staged` (P0.2)
- `.gitleaks.toml` existiert bereits — null Konfigurationsaufwand

**Warum CI ALLEIN nicht reicht:** Siehe Widerspruch gegen A oben. Pre-Commit verhindert den Push, CI fängt ihn nur. Defense-in-Depth.

### 2. Branch Protection + `persist-credentials: false` (P0)

**Nicht verhandelbar, weil:** Ohne Required Status Checks ist CI dekorativ — kaputter Code kann trotz rotem CI auf `master` landen und deployt werden. Ohne Force-Push-Schutz kann `master` überschrieben werden. Bei einem 1-Maintainer-Team ist das Risiko eines versehentlichen Force-Pushs oder Direct-Commits REAL (Müdigkeit, Zeitdruck).

**Was ich konkret verlange:**
- Ruleset auf `master`: Required Status Checks (`static`, `matrix`), Required Linear History, Block Force Push
- `persist-credentials: false` bei `actions/checkout` in beiden Workflows

**Kosten:** 40 Minuten (30 Min Ruleset + 10 Min Patch). Nutzen: Garantie, dass nur getesteter Code auf `master` kommt.

### 3. Shopify-Secret aus der DB in Key-Modul (P2)

**Nicht verhandelbar, weil:** Ein DB-Dump-Leak exponiert das Secret unwiderruflich. DB-Dumps werden routinemäßig kopiert (Backups, Staging-Import, Entwickler-Laptops). Das Secret in der DB zu lassen, heißt: JEDE Person mit Zugriff auf IRGENDEINEN DB-Dump hat das Shopify-API-Secret. Das ist eine unkontrollierbare Angriffsfläche.

**Warum P2 und nicht P0:**
- Kein aktiver Leak, kein aktiver Exploit. Risiko = potenziell, nicht akut.
- Migration braucht Sorgfalt (Grace Period, siehe Kompromiss 5) — 4h ist realistisch.
- P0 ist für „brennt"-Probleme reserviert. Gitleaks-Lücke brennt (jeder Commit kann ein Secret enthalten). Shopify-Secret in DB ist ein Schwelbrand — ernst, aber nicht akut.

---

## Was ich für Konsens opfere

| # | Was ich aufgebe | Warum | Wohin es geht |
|---|-----------------|-------|---------------|
| 1 | **Semgrep OWASP Top-10 (P2.2, 2h)** | Redundant zu Psalm Taint + PHPStan. A hat recht: kein drittes SAST-Tool. | Gestrichen. Budget geht in Psalm-Baseline-Bereinigung. |
| 2 | **TruffleHog Full-History-Scan (P2.7, 1h)** | Gitleaks CI + Pre-Commit fangen neue Secrets. History-Scan ist für „wurde JE ein Secret committed?" — das können wir mit einmaligem manuellem Scan klären. Nightly ist Overkill. | P3 oder einmaliger manueller Scan. |
| 3 | **zizmor Workflow-Linting (P2.3, 0.5h)** | Nützlich, aber nicht kritisch. Workflows sind bereits gehärtet (SHA-Pins, Permissions, Concurrency). | P3. |
| 4 | **NISG-2026-Selbstdeklaration (P3.3, 3h)** | Für ein Kleinstunternehmen ohne direkte NIS2-Pflicht ist das nice-to-have, nicht P3-pflichtig. | Optional, nach Bedarf (Kunden-Audit-Anfrage). |
| 5 | **SLSA Build Level 2 (P3.1, 2h)** | Wichtig für Supply-Chain, aber ohne Staging + SBOM (die VORHER kommen müssen) nicht sinnvoll. | P3, aber NACH Staging + SBOM. |
| 6 | **Staging in P3** | B hat recht: P3 ist zu spät. A hat recht: Shared-Hosting-Isolation ist kritisch. Kompromiss: P2 mit isolierter Umgebung. | P2 (siehe Kompromiss 2). |

---

## Korrigierte Version meiner Top-5-Maßnahmen (nach der Debatte)

### P0 — Sofort (< 1 Tag, ~6h)

| # | Aktion | h | Änderung zu Phase 1 | Begründung |
|---|--------|---|---------------------|------------|
| **P0.1** | **Gitleaks CI + Pre-Commit** (CI-Workflow + Hook + SARIF) | 1,25 | Unverändert von C-P0.1 + C-P0.2 | Rote Linie #1. A unterstützt CI (A-P0.2). |
| **P0.2** | **Branch Protection + persist-credentials** (Ruleset + Workflow-Patch) | 0,75 | Unverändert von C-P0.3 + C-P0.4 | Rote Linie #2. A + B fordern es ebenfalls. |
| **P0.3** | **Content-Marker-Probes + /produkte in Pfade** (Workflow-Patch) | 1,5 | **NEU — von B-P0.1 + B-P0.2 + A-P0.1 übernommen** | B und A haben mich überzeugt: Security-Gate, nicht nur QA. |
| **P0.4** | **Deploy-Key-Rotation** (Key-Generierung + Panel + Secret-Update) | 1,0 | Unverändert von C-P0.5 | Key existiert seit Setup ohne Rotation. |
| **P0.5** | **Secret-Exposure-Playbook** (9-Schritte-Dokumentation) | 1,0 | Unverändert von C-P0.6 | Ohne Playbook ist Key-Rotation planlos. |
| **P0.6** | **OpenSSF Scorecard** (Workflow + Badge) | 0,5 | **Vorgezogen von C-P1.3 — A-P0.4** | Quick-Win, 30 Min, messbarer Security-Score. |

**P0-Gesamt: ~6h** (vorher 4h15m). Content-Marker + Scorecard kamen dazu, beides von A/B übernommen.

### P1 — Diese Woche (< 1 Woche, ~9h)

| # | Aktion | h | Änderung zu Phase 1 | Begründung |
|---|--------|---|---------------------|------------|
| **P1.1** | **Psalm Taint + PHPStan-Extensions + SARIF** | 3,5 | Erweitert: PHPStan-Extensions (A) + SARIF (A-P2.4 vorgezogen) | SAST-Stack-Kompromiss. |
| **P1.2** | **Nightly Composer Audit + Dependabot** | 1,0 | Unverändert C-P1.6 + C-P1.4 | Von A-P1.1 + A-P1.5 bestätigt. |
| **P1.3** | **Drupal Security Review (Nightly Schedule)** | 1,5 | Unverändert C-P1.2 | Drupal-spezifische Security-Checks. |
| **P1.4** | **roave/security-advisories + audit.block-insecure** | 0,25 | Unverändert C-P1.7 | Blockiert verwundbare Pakete. A-P1.3 bestätigt. |
| **P1.5** | **SBOM-Generierung (CycloneDX)** | 1,0 | Unverändert C-P1.8 | Auditierbarkeit. A in P3, aber C hält P1 für angemessen. |
| **P1.6** | **DSGVO-Doku + Watchdog-Truncate-Cron** | 1,5 | Unverändert C-P1.9 | Echte DSGVO-Lücken, nicht Monitoring. |
| **P1.7** | **DORA-Baseline (90d Analyse)** | 0,5 | **NEU — von B-P1.4 übernommen (reduziert auf 0.5h via API)** | B hat mich überzeugt: CFR ist Security-Indikator. |

**P1-Gesamt: ~9h** (vorher 8h). PHPStan-Extensions + DORA-Baseline kamen dazu.

### Warum diese Änderungen?

1. **Content-Marker in P0 statt QA-only:** B und A argumentieren beide überzeugend, dass das ein Sicherheits-Gate ist. Ich habe meine QA-vs-Security-Brille korrigiert.

2. **PHPStan-Extensions statt Semgrep:** A hat recht: maximiere das vorhandene Tool, bevor du neue einführst. Die Extensions kosten 0.5h statt 2h (Semgrep) und bringen 80% des Werts.

3. **Semgrep gestrichen:** Mein eigenes Argument „Verhältnismäßigkeit" auf mich selbst angewendet. Psalm Taint + PHPStan-Strict decken die OWASP-Top-10 für PHP ausreichend ab.

4. **DORA-Baseline in P1:** B's Argument, dass wir nicht wissen, ob die Pipeline besser oder schlechter wird, ist stichhaltig. Eine Baseline kostet 0.5h und gibt uns eine Messlatte.

5. **Staging von P3 auf P2:** B's Argument (Blindflug ohne PROD-ähnliche Umgebung) ist richtig, aber A's Ressourcen-Warnung (Shared Hosting) erfordert Sorgfalt. P2 gibt uns Zeit für isoliertes Setup.

6. **Externes Monitoring akzeptiert:** Meine DSGVO-Bedenken waren überzogen. HTTP-Status+Content-Marker-Prüfung verarbeitet keine personenbezogenen Daten.

---

## Zusammenfassung: Meine 3 wichtigsten Debattenpunkte + wichtigstes Zugeständnis

**1. Semgrep geopfert, SAST auf PHPStan+Psalm konsolidiert.** A's „ein Tool pro Problemklasse" ist richtig. 3 SAST-Tools bei 2–4h/Woche Wartungsbudget ist nicht verhältnismäßig — und Verhältnismäßigkeit ist MEIN Fach. PHPStan-Extensions (30 Min) + Psalm Taint (2h) decken den Bedarf.

**2. Content-Marker sind Security, nicht nur QA.** B und A haben mich überzeugt: Eine leere 200 nach Deploy kann Injection, Defacement oder Cache-Poisoning bedeuten. Statuscode-Probes sind blind für diese Angriffsvektoren. Content-Marker in P0 aufgenommen.

**3. Shopify-Secret in DB ist eine tickende Zeitbombe, die keiner sonst sieht.** Weder A noch B haben es adressiert. Webhook-Signatur-Validierung hängt daran. Meine rote Linie: Migration in P2 mit Grace-Period (Dual-Validation während Übergang), nicht harter Cut-Over.

**Wichtigstes Zugeständnis:** Ich habe Semgrep, TruffleHog-Nightly, zizmor und SLSA-Level-2 aus meinem Plan gestrichen oder nach P3 verschoben — insgesamt ~5.5h an Tooling, das ich in Phase 1 für essenziell hielt. Die Debatte hat mir gezeigt, dass ich selbst in den „Checklisten-Vollständigkeits"-Reflex verfallen bin, den ich anderen vorwerfe. Ein 0-€-Projekt mit 163 Produkten in Beta ist keine Bank. Priorisiere nach REALISTISCHEM Risiko, nicht nach vollständiger Tool-Abdeckung.

---

*Expertin C, Security/Compliance — Ende Runde 2.*