# Debatte Runde 2 — Experte B (SRE/Deployment-Reliability)

**Datum:** 2026-11-01 | **Vorlage:** Pläne A (QA), B (SRE), C (Security) aus Phase 1

---

## Zustimmung (wo A und C recht haben — mit Begründung, ggf. Meinungsänderung)

### A.1 — Staging auf W4Y-Shared-Hosting ist gefährlich (A hat recht)

**A's Argument:** „Shared Hosting hat KEINE Environment-Isolation — Staging teilt denselben PHP-FPM-Pool, dieselbe MySQL-Instanz, dieselben Ressourcen. Ein Staging-Deploy, der 100 % CPU zieht, killt PROD gleich mit."

**Meine Meinungsänderung:** Ich ziehe P1.1 (Staging auf W4Y-Subdomain) zurück. A hat einen Punkt, den ich in meiner Planung übersehen habe: Environment-Parity ist auf Shared Hosting ein zweischneidiges Schwert. Ja, man will PHP/MySQL-Versionen identisch haben — aber wenn der Staging-`drush cr` den gemeinsam genutzten OPcache leert oder ein `drush updb` die geteilte MySQL-Last treibt, leidet PROD. Das ist kein Staging — das ist ein zweiter Angriffsvektor auf die Produktion.

**Was stattdessen:** Eine DEV-Instanz, die W4Y-Produktion NACHAHMT (gleiche PHP 8.2, MySQL 5.7 via Docker oder dedizierter VM), plus Kernel-Tests mit SQLite im CI (A's P0.5). Diese Kombination — nennen wir sie **„Staging-Lite"** — kostet 0 €, braucht keine Subdomain, und kann Game-Days, DB-Restore-Tests und synthetische Transaktionen aufnehmen. Der Preis: keine 100%ige W4Y-Identität (CGI-Jail, lsphp). Aber: das ist der Preis für Shared Hosting — und Kernel-Tests fangen 80 % der Überraschungen.

**Neue Position:** Staging auf W4Y entfällt. P1.1 wird: **DEV-Staging-Lite** (PHP 8.2 + MySQL 5.7 im DEV-Server, PROD-Dump-Anonymisierung, Kernel-Tests mit SQLite). Aufwand: 3h statt 4h. A's P0.5 + B's P0.4 (DB-Restore-Test) + C's P3.5 (Staging) → neuer Konsens-Punkt: **P1: Staging-Lite auf DEV**.

### A.2 — DORA-Metriken-Baseline bei 2 Deploys/Woche ist statistisch wertlos (A hat recht)

**A's Argument:** „Bei 2 Deploys/Woche und 0,2 Failures/Woche brauche ich 6 Monate Daten für statistische Signifikanz."

**Meine Meinungsänderung:** Ich ziehe P1.4 (DORA-Metriken-Baseline) zurück. A's mathematisches Argument ist korrekt. Eine Baseline aus 3 Deploys in 30 Tagen mit einer Change Failure Rate von „33 % (1 Rollback)" ist keine Metrik — das ist eine Anekdote. Die Zahl wird bei jedem weiteren Deploy wild schwanken und suggeriert eine Präzision, die nicht existiert.

**Was stattdessen:** Mein P1.3 (Deploy-Audit-Trail auf Server) BLEIBT — ein einfaches `revisions.log` mit SHA, Timestamp, Status, Dauer. Das ist kein DORA-Dashboard, sondern ein Betriebstagebuch. Es beantwortet die operative Frage „Welcher Commit läuft wann?" ohne statistische Prätention. Das DORA-Dashboard (P3.1 bei A, P3.4 bei C, P3.1 bei mir) bleibt Quartalsziel — wenn genug Datenpunkte da sind.

**Neue Position:** P1.4 (DORA-Baseline) → gestrichen. P1.3 (Audit-Trail) → bleibt. C's P2.8 (Deployment-Audit-Trail) deckt dasselbe — hier sind wir drei uns faktisch einig, nur mit unterschiedlichen Prioritäten. **Konsens: Deploy-Log in P1, DORA-Dashboard in P3.**

### C.1 — DSGVO-Bedenken bei US-SaaS-Monitoring sind berechtigt (C hat recht, aber die Lösung ist einfach)

**C's Position:** Warnt vor US-SaaS (UptimeRobot = US). **Meine Anpassung:** Ich stimme zu, dass wir kein US-SaaS für Monitoring brauchen. Aber C's implizite Schlussfolgerung („dann halt kein externes Monitoring") lehne ich ab. Die Lösung ist nicht Verzicht, sondern Alternativen (siehe unten: Kompromissvorschläge).

### C.2 — Shopify-Secret gehört ins Key-Modul, nicht in die DB (C hat recht)

**C's P2.6:** „DB-Dump-Leak exponiert das Secret sofort." Das habe ich nicht auf dem Schirm gehabt. Mein Fokus lag auf Backup/Restore — C hat recht, dass gerade WEIL wir DB-Dumps kopieren (DEV, Restore-Tests, Staging-Lite), das Secret in der DB ein Multiplikator-Risiko ist. Unterstütze P2.6 voll. Kein Konflikt — Ergänzung meines Plans.

---

## Widerspruch (Punkt für Punkt gegen A und C — mit Argumenten und Beweisen)

### Gegen A: Kernel-Tests ersetzen NICHT 80 % eines Staging (A's Kernbehauptung)

**A's Position:** „Kernel-Tests + Functional-Tests mit SQLite im CI fangen 80 % der Fehler, die ein Staging fangen würde."

**Mein Widerspruch:** Diese Zahl ist geraten. Kernel-Tests mit SQLite testen Drupals Container-Bootstrap — sie beweisen nicht, dass:

1. **OPcache auf W4Y den neuen Code ausliefert.** Fehlermodus #5 (Stale-Code nach Symlink-Switch) ist NUR auf PROD reproduzierbar. Ein Kernel-Test im CI-Runner mit SQLite hat keinen OPcache.
2. **W4Y's CGI-Jail bestimmte PHP-Funktionen blockiert.** `proc_open`, `exec`, `shell_exec` — auf DEV funktionieren sie, auf W4Y nicht. Kernel-Tests rufen keine shell-execs auf.
3. **MySQL 5.7 migrationsspezifische Fallstricke hat.** SQLite verhält sich anders als MySQL 5.7 — kein `utf8mb4_0900_ai_ci`, kein `ONLY_FULL_GROUP_BY` (W4Y Default!), keine Storage-Engine-Unterschiede.
4. **Der Symlink-Switch selbst funktioniert.** Kein CI-Test simuliert atomares `mv -T`.

**Meine realistischere Schätzung:** Kernel-Tests + Functional-Tests fangen ~50 % der PROD-spezifischen Fehler. Die anderen 50 % sind Environment-spezifisch und brauchen eine W4Y-ähnliche Umgebung. Deshalb mein Kompromiss: **Staging-Lite auf DEV** (mit W4Y-ähnlichem Stack) + Kernel-Tests. Kein volles Staging, aber mehr als nur CI-Tests.

**Beweis aus den Fehlermodi:** Fehler #5 (OPcache-Stale nach Deploy) wäre durch KEINEN CI-Test gefunden worden. Fehler #1 (curl-56 = Runner-Netzwerk) ebenso wenig. Fehler #4 (/produkte-WSOD) hätten Kernel-Tests gefunden — das stimmt. Also: 1 von 4 relevanten Fehlermodi durch Kernel-Tests abgedeckt (~25 %), nicht 80 %.

### Gegen A: Staging-Manuell-Test-Overhead ist ein Strohmann

**A's Argument:** „Der Maintainer muss Staging manuell bespielen, testen, freigeben — 30–60 Minuten PRO DEPLOY."

**Mein Widerspruch:** Das unterstellt einen manuellen QA-Prozess, den NIEMAND fordert. Mein P1.1 spezifiziert: Deploy-Pipeline mit `environment: staging` — das ist automatisiert. Kein manuelles „bespielen". Die Proben laufen automatisch auf Staging. Der einzige menschliche Schritt: Blick auf die Probe-Ergebnisse vor PROD-Deploy (30 Sekunden). Der „30–60 Min"-Strohmann beschreibt einen Prozess, den wir nie bauen würden.

### Gegen C: Externes Monitoring in P3 parken ist fahrlässig

**C's Position:** Externes Monitoring nicht explizit im Plan, nur DSGVO-Warnung bei US-SaaS.

**Mein Widerspruch:** Monitoring in P3 bedeutet: bis zu 3 Monate kein Alarm, wenn die Site um 3 Uhr nachts stirbt. In der Beta-Phase mit 0 € Budget ist genau DAS der Unterschied zwischen „5 Min Wartung tolerierbar" und „Site 8 Stunden down, niemand merkt's". Fehlermodus #4 (/produkte-WSOD) blieb stundenlang unentdeckt — das ist der Beweis, dass wir Monitoring BRAUCHEN.

C's DSGVO-Einwand ist valide, aber die Schlussfolgerung (kein Monitoring) ist falsch. Es gibt drei DSGVO-konforme, 0-€-Optionen (siehe Kompromissvorschläge). Monitoring ist P1, nicht P3 — aber mit DSGVO-konformer Implementierung.

### Gegen A: „Kein Staging" + „ZAP auf PROD" ist ein Widerspruch

**A's Position:** Kein Staging (P2), aber Uptime-Monitoring (P2.5) und ZAP (nicht in A's Plan, aber C's P2.1).

**Mein Widerspruch:** A lehnt Staging ab, weil es Overhead verursacht — aber wo sollen dann ZAP-Scans, synthetische Transaktionen und Game-Days laufen? Auf PROD? ZAP auf PROD ist gefährlich (aktive Scans modifizieren Daten). Ohne Staging ist C's gesamtes P2 (ZAP, Semgrep-verified, Security Review gegen Live-System) nur halb wirksam. **Daher Kompromiss:** Staging-Lite auf DEV für alle Tests, die nicht auf PROD laufen können. A und C sollten das gemeinsam unterstützen.

### Gegen C: Staging in P3 parken untergräbt C's eigenen Plan

**C's P2.1:** „OWASP ZAP Baseline Scan — nach Staging-Deploy (oder nach PROD-Deploy als Warn-Gate)." Aber C parkt Staging selbst in P3.5. Das ist ein Selbstwiderspruch: P2-Aktionen, die Staging voraussetzen, vor dem Staging einzuplanen. Entweder Staging hochpriorisieren (→ P1/P2) oder ZAP auf PROD laufen lassen (riskant). **Mein Vorschlag:** Staging-Lite in P1 (B + A + C einig), ZAP Baseline passiv auf PROD in P2 (C's Expertise).

---

## Kompromissvorschläge (konkrete Formulierungen, die alle drei akzeptieren könnten)

### Kompromiss 1: Staging — „Staging-Lite auf DEV"

**Formulierung für den Gesamtplan:**
> **P1: Environment-Parity auf DEV herstellen.** DEV-Server wird auf PHP 8.2 + MySQL 5.7 (Docker oder nativ) umgestellt, um W4Y-Produktion nachzuahmen. Ein anonymer PROD-Dump (ohne Shopify-Daten, ohne User-Mails) wird als Test-DB verwendet. Kernel-Tests mit SQLite (A's P0.5) laufen im CI als erstes Gate. DEV dient als Ziel für DB-Restore-Tests (B's P0.4) und Game-Days (B's P0.5). Aufwand: 3h (statt 4h für Voll-Staging oder 8h für A's P2.1).

**Warum A zustimmen kann:** Kein Shared-Hosting-Staging, keine PROD-Ressourcen-Konkurrenz, Kernel-Tests bleiben das primäre Gate.
**Warum C zustimmen kann:** Staging für Sicherheitsscans existiert (ZAP Baseline kann gegen DEV laufen, bevor PROD), Staging nicht erst in P3.
**Warum ich zustimme:** Kein volles Staging, aber Environment-Parity für die kritischen Tests. Besser als DEV-Status quo.

### Kompromiss 2: DB-Restore — „Manuell mit Hermes-Assistenz, nicht automatisch"

**Formulierung für den Gesamtplan:**
> **P2: DB-Restore-Entscheidungs-Assistent.** Bei einem fehlgeschlagenen Deploy, das `drush updb` oder `drush cim` ausgeführt hat, wird KEIN automatischer DB-Restore durchgeführt. Stattdessen:
> 1. Hermes prüft: Wurde DB geändert? (Deployment-Typ-Marker)
> 2. Hermes prüft: Wurden Webhooks im Deploy-Fenster empfangen? (Queue-Länge)
> 3. Hermes sendet Telegram-Nachricht mit: „Rollback erforderlich. DB-Änderungen: ja. Webhooks im Fenster: 0. Empfehlung: DB-Restore aus Dump X."
> 4. Philipp entscheidet (`/confirm` oder `/skip`).
> 5. DB-Restore-Skript existiert und ist GETESTET (P0.4), aber läuft NIE automatisch.
>
> Voraussetzung: Webhook-Backlog (P2.3 aus B's Plan) muss VORHER implementiert sein, damit wir die Queue-Länge messen können. Aufwand: 3h (statt 4h für P2.1 auto).

**Warum das sicherer ist:** Kein automatischer Datenverlust durch voreiligen DB-Restore. Der Maintainer behält die Kontrolle. Hermes liefert die Entscheidungsgrundlage.
**Warum ich zustimme:** Der ursprüngliche P2.1 (auto DB-Restore) war tatsächlich zu aggressiv. Der Kompromiss ist sicherer und pragmatischer.

### Kompromiss 3: Externes Uptime-Monitoring — „Uptime Kuma auf DEV + Telegram-Alert"

**Formulierung für den Gesamtplan:**
> **P1: Self-hosted Uptime-Monitoring mit Uptime Kuma.** Auf dem DEV-Server (der extern zu W4Y ist) wird Uptime Kuma via Docker installiert. 3 Monitore (ein HTTP-Check pro Hub auf `/de` + Content-Marker `<main`), 60-Sekunden-Intervall. Alert per Telegram nach 3 konsekutiven Fehlern. Keine US-SaaS, keine Personendaten, 0 € Kosten, DSGVO-konform. Alternativ: Healthchecks.io EU-Instance als Fallback (kostenloser Tier: 20 Checks).
>
> Aufwand: 1,5h (statt 1h für UptimeRobot-Setup).

**Warum C zustimmen kann:** Kein Drittlandtransfer, self-hosted oder EU-SaaS. DSGVO-konform.
**Warum A zustimmen kann:** P1-Priorität passt (A hat es in P2.5), aber die Dringlichkeit („Site down nachts → niemand merkt's") rechtfertigt P1.
**Warum ich zustimme:** Nicht UptimeRobot, aber externes Monitoring. Funktional äquivalent, DSGVO-sicher.

### Kompromiss 4: DORA — „Deploy-Log jetzt, Dashboard später"

**Formulierung für den Gesamtplan:**
> **P1: Deployment-Audit-Trail (`revisions.log`).** Nach jedem Deploy: `echo "$TIMESTAMP $SHA $STATUS $DURATION" >> ~/web/.releases/deploy.log`. Max. 100 Zeilen, automatisch rotiert. Git- SHA ist per `git rev-parse HEAD` im Workflow verfügbar.
>
> **P3: DORA-Dashboard.** Wenn ≥ 20 Datenpunkte gesammelt sind: GitHub Pages Dashboard mit Deployment Frequency, Change Failure Rate, MTTR.
>
> Aufwand P1: 0,5h | Aufwand P3: 6h.

**Warum A zustimmen kann:** DORA-Overhead entfällt in P1, simples Log statt Dashboard.
**Warum C zustimmen kann:** C's P2.8 (Deployment-Audit-Trail) deckt dasselbe — P1-Priorität ist der einzige Unterschied.
**Warum ich zustimme:** Mein P1.4 war überambitioniert. Das Deploy-Log (mein P1.3) ist der richtige erste Schritt.

### Kompromiss 5: Proben-Tiefe — gemeinsame Position mit A (Content-Marker + dynamische Pfade)

**Formulierung für den Gesamtplan (Angebot an A):**
> **P0: Proben auf Content-Marker + dynamische Pfade erweitern.** Jede Probe prüft nicht nur HTTP-Status, sondern auch semantische Content-Marker:
> - `/de` → `<main` oder `<article`
> - `/de/produkte` → `views-row` oder `product--teaser`
> - `/jsonapi/node/product` → `"data":[{` (nicht-leeres JSON-Array)
> - `/llms.txt` → Dateigröße > 0 Bytes (Minimal-Check)
> - `/sitemap.xml` → `<urlset` (XML-Struktur)
>
> Fehlgeschlagener Content-Marker = FAIL (Rollback). Fehlgeschlagener Watchdog-Check (neue Errors seit Deploy) = WARN (kein Rollback, aber Telegram-Info).
>
> Aufwand: 1,5h (A's P0.1 + B's P0.1/P0.2/P0.3 kombiniert).

**Das ist faktisch A's Position + meine Präzisierung.** Kein Konflikt — wir sind uns hier vollständig einig. C's Plan erwähnt Proben nicht — hier kann C unserer gemeinsamen Position beitreten.

---

## Meine roten Linien (maximal 3!)

### 🔴 Rote Linie 1: Content-Marker in Proben sind P0 — nicht verhandelbar

**Warum:** Fehlermodus #4 (/produkte-WSOD) hat BEWIESEN, dass HTTP-200-Proben blind sind. Ein Template-Fehler, der eine weiße Seite liefert, ist ein PASS im aktuellen System. Das ist inakzeptabel für eine Site mit Live-Traffic. Content-Marker kosten 10 Zeilen Shell und schließen diese Lücke permanent. **A stimmt zu.** Kein Kompromiss nötig.

### 🔴 Rote Linie 2: Externes Monitoring ab P1 — nicht verhandelbar

**Warum:** Hermes-Cron oder GitHub-Actions-Monitoring auf W4Y ist wertlos als Ausfall-Detektor — beides läuft in der gleichen Failure-Domain. Wenn W4Y down ist, ist W4Y-Cron auch down. Monitoring muss VON AUSSEN kommen. Die DSGVO-Bedenken (C) sind lösbar (Uptime Kuma, Healthchecks.io EU). Die Kosten-Frage ist lösbar (0 €). Was NICHT lösbar ist: ein Ausfall, der nicht erkannt wird. MTTR ohne Monitoring = „bis jemand manuell draufschaut". Das haben wir mit Fehlermodus #4 bewiesen.

### 🔴 Rote Linie 3: Rollback-Game-Day (Dry-Run) in P0 — nicht verhandelbar

**Warum:** Die Pipeline hatte 5 dokumentierte Fehlermodi — drei davon (Rollback-Ziel, Cleanup, DB-Restore) betreffen den Rollback-Pfad direkt. Der Rollback-Pfad ist ANDERER Code als der Deploy-Pfad. Ein grüner Deploy sagt NULL über Rollback. Ohne Game-Day wissen wir nicht, ob der Rollback IM ERNSTFALL funktioniert. Das ist, als würde man Feuerlöscher kaufen, aber nie den PIN ziehen. Game-Day in DEV ist risikofrei und beweist die Kette: Fehlerinjektion → Auto-Rollback → Site wieder online → gemessene Dauer. Ohne diesen Beweis ist jede Rollback-Diskussion (mein P2.1, C's IR-Playbook) theoretisch.

---

## Was ich für Konsens opfere

| # | Mein ursprünglicher Punkt | Geopfert / Geändert | Begründung |
|---|--------------------------|--------------------|------------|
| 1 | **Staging auf W4Y (P1.1)** | → Staging-Lite auf DEV | A's Shared-Hosting-Isolations-Argument ist durchschlagend. Gleicher PHP-FPM-Pool = Gefahr für PROD. |
| 2 | **DORA-Baseline (P1.4)** | → Einfaches Deploy-Log (P1.3) | A's Statistik-Argument: 3 Datenpunkte sind keine Baseline. Deploy-Log als Betriebstagebuch reicht. |
| 3 | **Auto-DB-Restore im Rollback (P2.1)** | → Manuell mit Hermes-Assistenz | Selbstkritisch: Shopify-Webhook-Datenverlust im Fenster ist real. Maintainer-Entscheidung > Automatismus. |
| 4 | **UptimeRobot/HetrixTools (P1.2)** | → Uptime Kuma self-hosted | C's DSGVO-Bedenken sind valide. Self-hosted ist DSGVO-sicher und 0 €. |
| 5 | **Webhook-Backlog (P2.3)** | → Bleibt, aber gekoppelt an DB-Restore-Assistent | Ohne Backlog-Messung kann Hermes die Queue-Länge nicht prüfen. Reihenfolge: P2.3 → DB-Restore-Assistent. |

**Nicht geopfert:**
- Content-Marker in Proben (P0) — A stimmt zu, essentiell
- Externes Monitoring (P1, jetzt self-hosted) — essentiell, DSGVO-konform
- Game-Day (P0) — essentiell, kein Widerspruch von A oder C
- Watchdog-Prüfung (P0/P1) — A hat P1.2, deckungsgleich
- OPcache-Reset (P1) — kein Widerspruch

---

## Korrigierte Version meiner Top-5-Maßnahmen (nach der Debatte)

### P0 (diese Woche, 6h)

| # | Aktion | h | Änderung zu Phase 1 |
|---|--------|---|---------------------|
| **P0.1** | **Content-Marker + dynamische Pfade in Proben** (konsolidiert mit A's P0.1) | 1,5h | War B's P0.1 + P0.2 getrennt → jetzt ein Block mit A's Semantik |
| **P0.2** | **Watchdog-Diff nach Deploy** (wie B's P0.3, deckt A's P1.2) | 1h | Unverändert, aber P0 statt P1 weil es mit P0.1 zusammengehört |
| **P0.3** | **DB-Restore-Test in DEV** (wie B's P0.4) | 2h | Unverändert — zentral für Vertrauen in Restore-Pfad |
| **P0.4** | **Rollback-Game-Day in DEV** (wie B's P0.5) | 2h | Unverändert — rote Linie |
| **P0.5** | **Gitleaks im CI aktivieren** (übernehme von C's P0.1) | 0,5h | NEU aufgenommen — C hat recht: existierende `.gitleaks.toml` ohne CI-Job ist Rauchmelder in der Schublade |
| **P0.6** | **Branch Protection** (übernehme von A's P0.3 / C's P0.3) | 0,25h | NEU aufgenommen — `gh api`-Befehl für Philipp, dauert 30 Sekunden |

**Summe P0: 7,25h** (war 6,5h — +Gitleaks +Branch Protection, -Auftrennung der Proben)

### P1 (nächste Woche, 7h)

| # | Aktion | h | Änderung zu Phase 1 |
|---|--------|---|---------------------|
| **P1.1** | **Staging-Lite auf DEV** (PHP 8.2 + MySQL 5.7 + PROD-Dump anonymisiert) | 3h | War: Staging auf W4Y (4h). Jetzt: DEV-Stack angleichen. Kein Shared-Hosting-Risiko. |
| **P1.2** | **Self-hosted Uptime Kuma auf DEV** (3 Monitore, 60s, Telegram-Alert) | 1,5h | War: UptimeRobot (1h). Jetzt: DSGVO-konform, self-hosted. |
| **P1.3** | **Deploy-Audit-Trail auf Server** (`revisions.log`) | 0,5h | Unverändert — deckt C's P2.8 mit höherer Prio |
| **P1.4** | **OPcache-Reset instrumentieren** (`.user.ini` + temp script) | 1,5h | Unverändert |
| **P1.5** | **Kernel-Tests mit SQLite** (übernehme von A's P0.5 — P1 weil abhängig von DEV-Stack) | 0,5h | NEU — A's Arbeit, ich stelle nur DEV-Stack bereit |

**Summe P1: 7h** (war 9,5h — DORA-Baseline gestrichen [-2h], Staging-Lite statt Voll-Staging [-1h], Uptime Kuma [+0,5h])

### P2 (dieser Monat)

| # | Aktion | h | Änderung zu Phase 1 |
|---|--------|---|---------------------|
| **P2.1** | **Webhook-Backlog** (Datei-Queue, wie B's P2.3) | 4h | Unverändert, aber VORAUSSETZUNG für P2.2 |
| **P2.2** | **DB-Restore-Entscheidungs-Assistent** (manuell, nicht auto) | 3h | War: Auto-DB-Restore (4h). Jetzt: Hermes-Assistent mit Queue-Prüfung. |
| **P2.3** | **`dump:post` nach erfolgreichem Deploy** (wie B's P2.2) | 1h | Unverändert |
| **P2.4** | **Shopify-Secret → Key-Modul** (übernehme von C's P2.6) | 1h | NEU — Hermes-Anteil (Modul-Installation, Migration-Skript). Philipp: `.env`-Update. |
| **P2.5** | **`pub/`-Backup-Integritäts-Check** (wie B's P2.6) | 1h | Unverändert |

**Summe P2: 10h** (war 13,5h — Multi-Location-Proben gestrichen [deckt Uptime Kuma], Plattenplatz-Monitoring in Uptime Kuma integriert)

---

## Abschließende Bewertung der Debatte

**Größte Erkenntnis:** Mein Plan war zu sehr auf „perfekte Infrastruktur" ausgelegt und hat die Shared-Hosting-Realität unterschätzt. A's pragmatischer „was fängt Fehler am billigsten?"-Ansatz und C's „Sicherheit in der Tiefe der Kette" haben meinen Plan an den entscheidenden Stellen korrigiert.

**Was besser wurde:**
1. Staging → Staging-Lite: kein Shared-Hosting-Risiko, gleiche Test-Abdeckung
2. Auto-DB-Restore → Assistent: sicherer, Maintainer behält Kontrolle
3. DORA-Baseline → Deploy-Log: ehrlicher über Datenqualität
4. UptimeRobot → Uptime Kuma: DSGVO-sicher ohne Funktionsverlust
5. Plan um Security-Quick-Wins ergänzt (Gitleaks, Branch Protection, Key-Modul)

**Der Plan ist jetzt ein ECHTER Konsens-Entwurf:** A's Test-Pyramide (P0), B's Infrastruktur-Absicherung (P1), C's Security-Hardening (P0/P1/P2) — in dieser Reihenfolge, ohne dass eine Disziplin die andere blockiert.

---

*Ende Runde 2 — Experte B (SRE)*