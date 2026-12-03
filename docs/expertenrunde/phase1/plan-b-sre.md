# Experte B: SRE/Deployment-Reliability — Bewertung + Idealplan

**Rolle:** Principal SRE/Deployment-Reliability-Engineer  
**Projekt:** AEO Hub V2 (Drupal 11.4.7, World4You Shared Hosting, 3 Hubs, 163 Produkte, Shopify-Webhooks)  
**Budget:** 0 € | **DSGVO:** strikt | **Maintainer:** 1 Person + AI-Agent | **Beta-Phase:** 5–10 Min. Wartung tolerierbar

---

## Bewertung des Bestehenden

### 1. Release-Architektur — Note 3/5

**Was läuft:** Capistrano-Muster mit `releases/<ts>`, atomarem `mv -T`-Symlink-Switch, `shared/`-Dirs für `pub/`, `settings.php`, `.env`. Deployer 8 als Engine. Build auf Runner → rsync R1+R2 → Deployer-Rezept → Proben → Cleanup.

**Was fehlt:**

- **Kein Release-Log mit SHA-Verknüpfung auf dem Server.** `ls -t releases/` ist das einzige Inventar. Ein Audit-Trail (welcher Commit läuft wann?) existiert nur im GitHub-Run-Log — wenn der Run älter als 90 Tage ist, verschwindet er. Keine `revisions.log` nach Capistrano-Vorbild.
- **Upload-Phase ist eine Attrappe** („Schritt bewusst leer" — Zeilen 136–141). Das Deployer-Rezept übernimmt `deploy:update_code`, aber die Logik dahinter ist in einer PHP-Datei versteckt, die der CI-Runner nicht auditieren kann. Kein separater rsync-Dry-Run im Workflow sichtbar.
- **`keep_releases=5` ist dokumentiert, aber der Cleanup läuft im Deployer-Rezept**, nicht im Workflow selbst. Damit ist der Cleanup eine Blackbox für den Pipeline-Audit.
- **Kein OPcache-Reset-Mechanismus sichtbar.** Die Research-Docs empfehlen `.user.ini` mit `revalidate_path=1` oder `cachetool`, aber in der Pipeline ist nichts davon instrumentiert. Stale-Code nach Symlink-Switch ist möglich.

**Bezug zu Fehlermodi:** Die Architektur selbst ist robust — Fehler #2 (Rollback auf zweitneuestes Release) war ein Logikfehler, kein Architekturdefekt. Fehler #3 (Cleanup-Permission-Denied) ist ein Implementierungsdetail.

**Was eine 5/5 bräuchte:** Release-Audit-Trail auf dem Server (SHA+Timestamp+Status), sichtbare rsync-Phasen mit Dry-Run im Workflow, instrumentierter OPcache-Reset, Cleanup-Logik im Workflow (nicht nur in Deployer-Blackbox).

---

### 2. Rollback-Sicherheit — Note 3/5

**Was läuft:** Auto-Rollback bei Proben-Fehlern. BAD_RELEASE-Marker für fehlgeschlagene Releases. PREVIOUS_RELEASE-Anker statt `ls -t` (laut Doku gefixt). Deployer-internes Rollback.

**Was fehlt:**

- **Rollback wurde nie END-TO-END BEWIESEN.** Die Dokumente sagen: „Kette bewiesen: grüner End-to-End-Lauf mit 16/16 Proben + live Auto-Rollback". Aber: (a) DB-Restore ist nie getestet (Fehlermodus #6). (b) Es gab kein intentionales Game-Day-Szenario (kaputtes Release deployen → Auto-Rollback beobachten → messen, ob die Site innerhalb der SLO wieder da war). (c) Ein erfolgreicher Deploy-Lauf sagt nichts über den Rollback-Pfad — der ist ein ANDERER Codepfad.
- **Kein DB-Restore im Rollback.** Die Pipeline dumped die DB (`dump:pre`), aber es gibt keinen Code, der diesen Dump im Rollback-Fall einspielt. Heißt: Ein Rollback stellt NUR den Code wieder her, nicht die DB. Wenn das fehlgeschlagene Deploy `drush updb` oder `cim` ausgeführt hat, bleibt der DB-Stand auf der neuen Version — der alte Code läuft gegen eine inkompatible DB. **Das ist die größte Einzel-Lücke.**
- **Kein Partial-Rollback-Konzept.** Es gibt nur „alles oder nichts". Bei einem reinen CSS-Fix, der keinen `updb`/`cim` braucht, sollte der Rollback ohne DB-Restore möglich sein. Die Pipeline hat keine Logik, um zwischen Code-Only- und DB-ändernden Deployments zu unterscheiden.
- **Rollback testet keine Proben danach.** Die Doku sagt: „Health-Check → Rollback-Entscheidung". Aber nach EINEM Rollback wird nicht nochmal geprüft, ob das vorherige Release überhaupt gesund ist.

**Bezug zu Fehlermodi:** Fehler #1 (curl-56 = Rollback) und #2 (falsches Rollback-Ziel) sind gefixt. Aber Fehler #6 (DB-Restore nie getestet) ist offen und potenziell katastrophal.

**Was eine 5/5 bräuchte:** DB-Restore im Rollback-Pfad (mit getestetem Dump), Game-Day-Beweis, Partial-Rollback-Entscheidungslogik, Post-Rollback-Probe.

---

### 3. Proben-/Verifikationstiefe — Note 3/5

**Was läuft:** 16 Proben (4 Hubs × 4 Pfade), 3 Retries mit 5s Pause, erwartete HTTP-Codes aus `probe-expectations.txt`. Retry-Logik mit unterscheidbaren Meldungen (RETRY vs. FAIL).

**Was fehlt:**

- **KEINE Content-Marker-Prüfung.** Die Proben prüfen NUR HTTP-Statuscodes. Eine 200 mit leerem Body (White-Screen) ist ein PASS. Fehlermodus #4 (/produkte-WSOD) war ein 500er — das wäre heute erkannt. Aber ein Template-Fehler, der eine leere Seite mit 200 liefert, würde durchrutschen. Die Research-Docs fordern: „Homepage enthält `<main>` oder `<article>`". Implementiert: nein.
- **Proben-Deckung ist NUR statische Pfade.** `/de`, `/llms.txt`, `/robots.txt`, `/sitemap.xml`. Keine dynamischen Content-Seiten: `/produkte`, `/jsonapi/node/product`, `/suche`. `/llms.txt` und `/robots.txt` sind reine Textdateien — sie beweisen nicht, dass die Datenbank lebt oder Drupal richtig rendert.
- **Kein Drupal-interner Health-Check.** Die Research-Docs empfehlen: `drush core:requirements --severity=2` (leer = OK), `drush config:status` („No differences"). Nichts davon läuft in den Proben.
- **Keine Watchdog-Prüfung.** `drush watchdog:show --severity-min=Error --count=50` nach dem Deploy — implementiert: nein. PHP-Fatals, die keinen 5xx werfen, bleiben unsichtbar.
- **Proben laufen NUR vom Runner.** Der Runner ist in einem US-Rechenzentrum. Netzwerk-Partitionen, DNS-Probleme oder GitHub-Infrastruktur-Ausfälle können die Proben killen, während die Site selbst gesund ist. Keine Multi-Location-Validierung (z. B. externer Uptime-Monitor als zweite Meinung).

**Bezug zu Fehlermodi:** Fehler #4 (/produkte-WSOD) wäre heute noch nicht gefangen (kein `/produkte` in den Pfaden). Fehler #1 (curl-56) ist durch Retry abgemildert, aber ein Runner-seitiger Netzwerk-Ausfall (curl-6, DNS) würde immer noch alle Proben killen.

**Was eine 5/5 bräuchte:** Content-Marker für `/de` und `/produkte`, Drupal-interner Health-Check via SSH/Drush, Watchdog-Diff (neue Fehler seit Deploy), Multi-Location-Validierung (externer Uptime-Monitor), modulare Proben (BLOCKER vs. WARN).

---

### 4. Daten-Sicherheit / Backup-Strategie — Note 2/5

**Was läuft:** `dump:pre` vor dem Symlink-Switch (via Deployer-Rezept). DB-Dump im Zeitstempel-Backup. Hoster-Backup als Bonus (DB täglich, Dateien unregelmäßig).

**Was fehlt:**

- **DB-Dump wird NIE zurückgespielt getestet.** Fehlermodus #6. Der Dump existiert, aber niemand weiß, ob `zcat dump.sql.gz | drush sql:cli` auf diesem Server mit dieser MySQL-Version funktioniert. Collation-Mismatch (W4Y = MySQL 5.7, Dump kann `utf8mb4_0900_ai_ci` enthalten) ist ein bekannter Pitfall aus dem Shared-Hosting-Skill.
- **Kein `dump:post` nach erfolgreichem Deploy.** Der Pre-Deploy-Dump ist die Baseline für Rollback — aber wenn der nächste Deploy 3 Wochen später kommt, ist die Baseline veraltet. Nach einem erfolgreichen Deploy sollte ein neuer Dump die neue Baseline sein.
- **Datei-Backup unvollständig.** Die Pipeline sichert den Code (via releases/), aber nicht explizit `shared/pub/` (User-Uploads). Der Hoster macht unregelmäßige Datei-Backups (2 in 5 Tagen). Ein `rsync --delete`-Fehler (bekannt aus Pitfall: alle Bilder weg am 25.10.) kann Tage unentdeckt bleiben.
- **Kein Backup-Integritäts-Check.** Existenz ≠ Integrität. Der Dump könnte 0 Bytes haben, die `pub/`-Sicherung könnte unvollständig sein. Kein Check, ob der Dump > N Bytes ist oder ob die Dateianzahl in `pub/` plausibel ist.
- **Shopify-Webhooks während Deploy.** Das Deploy-Fenster (Wartungsmodus → updb/cim/cr → Switch) ist 2–5 Minuten. In dieser Zeit eingehende Shopify-Webhooks schlagen fehl, weil die Site im Wartungsmodus ist. Es gibt keinen Webhook-Backlog (Datei-Queue), der sie abfängt und nach dem Deploy abspielt. Das ist Datenverlust — Produkt-Updates von Shopify gehen verloren.

**Bezug zu Fehlermodi:** Fehler #6 (DB-Restore nie getestet) ist direkt diese Kategorie. Fehler #3 (Cleanup-Permission-Denied) tangiert Backup indirekt — wenn Alt-Releases nicht gelöscht werden können, wächst der Plattenverbrauch.

**Was eine 5/5 bräuchte:** DB-Restore-Test (automatisch, z. B. in eine Temp-DB oder in Staging), `dump:post` nach erfolgreichem Deploy, Backup-Integritäts-Check (Dump-Größe > 10 KB, Dateianzahl in `pub/` plausibel), Webhook-Backlog (Datei-basiert, einfach), `pub/`-Sicherung vor jedem Deploy mit Read-Back.

---

### 5. Observability / Metriken — Note 1/5

**Was läuft:** Telegram-Heartbeat alle 5 Minuten während des Deploy-Laufs. Exit-Code des Workflows wird sichtbar. Das war's.

**Was fehlt:**

- **Keine DORA-Metriken.** Keine Messung von Deployment Frequency, Lead Time, Change Failure Rate, Failed Deployment Recovery Time. Man kann nicht sagen, ob die Pipeline besser oder schlechter wird.
- **Kein Deploy-Log mit Dauer.** Wie lange dauert Phase X? Gibt's Drift über Zeit? Keine Messung.
- **Kein Server-seitiges Monitoring.** CPU-Last, Memory, Plattenplatz, MySQL-Slow-Queries, PHP-FPM-Worker-Auslastung — nichts davon wird gemessen. Der einzige Indikator für „Site lebt" ist der HTTP-Statuscode.
- **Kein Uptime-Monitoring außerhalb von Deploys.** Die Site hat 24/7 Traffic (auch in Beta). Ein Ausfall außerhalb eines Deploy-Fensters wird nicht automatisch erkannt.
- **Kein Alerting.** Wenn die Site um 3 Uhr nachts stirbt, erfährt es der Maintainer erst am Morgen.

**Bezug zu Fehlermodi:** Fehler #4 (/produkte-WSOD) blieb stundenlang unentdeckt — das ist ein MTTR-Problem (Mean Time to Recovery/Detection). Ohne Observability ist MTTR = „bis jemand manuell draufschaut".

**Was eine 5/5 bräuchte:** Externes Uptime-Monitoring (kostenlos: UptimeRobot, HetrixTools), DORA-Metriken aus GitHub-Workflow-Runs (täglich via API, in SQLite), Server-seitiger Health-Check (Cron alle 5 Min: HTTP + DB + Plattenplatz), Telegram-Alert bei Ausfall, Deploy-Dauer-Tracking.

---

### 6. Staging / Environments — Note 1/5

**Was läuft:** DEV auf `100.93.250.103:8088` (interner Server, leerer Shopify-Daten). Kein Staging.

**Was fehlt:**

- **Kein Staging-Server.** Fehlermodus #5. Jeder Deploy geht blind auf PROD. DEV hat andere DB-Daten, andere PHP-Version, kein W4Y — DEV-Tauglichkeit beweist nicht PROD-Tauglichkeit.
- **Kein Environment-Parity.** DEV ist kein W4Y-Shared-Hosting. PHP-CLI-Version, MySQL-Version, OPcache-Verhalten, Filesystem-Rechte, CGI-Jail — alles anders.
- **Kein Pre-Deploy-Smoke-Test.** Die CI prüft nur Code-Qualität (PHP Lint, PHPStan, Composer). Kein `drush updb --dry-run`, kein `drush cim --preview`, kein Drupal-Bootstrap im CI.

**Was eine 5/5 bräuchte:** Staging auf W4Y (Subdomain `staging.watercraft-fishing.com`, gleicher Server, gleiche PHP/MySQL-Version), Pre-Deploy-Smoke (Drupal-Bootstrap mit SQLite im CI), Environment-Parity zwischen Staging und PROD.

---

### Gesamtnote: 2,5/5

Die Pipeline hat das richtige Fundament (Capistrano-Muster, atomarer Switch, Retry-Logik). Die fünf dokumentierten Fehlermodi adressieren konkrete Implementierungsdefekte — die meisten sind gefixt. Aber die proaktive SRE-Schicht fehlt fast vollständig: kein DB-Restore-Test, kein Staging, keine Observability, keine Content-Marker. Die Pipeline kann heute ein technisch korrektes Deploy durchführen, aber sie kann nicht BEWEISEN, dass die Site danach funktioniert.

---

## Mein Plan (P0–P3)

Jede Aktion: konkreter Schritt, Aufwand in Stunden, Akzeptanzkriterium (BEWEIS der Erledigung), umsetzbar durch Hermes allein (🤖) oder mit Philips Entscheidung (👤).

### P0 — < 1 Tag (kritische Lücken schließen)

| # | Aktion | Aufwand | Akzeptanzkriterium | Wer |
|---|--------|---------|-------------------|-----|
| **P0.1** | **Content-Marker in Proben einbauen.** Für `/de` auf allen Hubs: nach HTTP 200 den Body auf `<main` oder `<article` prüfen. FAIL wenn Status 200 aber Body leer/ohne Marker. | 1h | Proben-Lauf zeigt: HTTP 200 ohne Content-Marker → FAIL (beweisbar durch temporären kaputten Endpoint). | 🤖 |
| **P0.2** | **`/produkte` in Proben-Pfade aufnehmen.** Auf `www.watercraft-fishing.com/de/produkte`: HTTP 200 + Content-Marker `product--teaser` oder `views-row`. Analog für tackle/boilies. | 0,5h | Proben-Lauf zeigt `/produkte` im Output, grün bei gesunder Site, rot bei WSOD (Beweis: kaputten Dummy-Endpoint probehalber eintragen). | 🤖 |
| **P0.3** | **Watchdog-Diff nach Deploy.** Nach `drush cr`: `drush watchdog:show --severity-min=Error --count=50` via SSH, mit Deploy-Timestamp vergleichen. Neue Errors = WARN (kein Rollback). | 1h | Proben-Output zeigt Watchdog-Sektion mit Zählung neuer Fehler. Beweis: absichtlichen PHP-Fehler in DEV provozieren, muss als „new error" erscheinen. | 🤖 |
| **P0.4** | **DB-Restore-Test in DEV.** `dump:pre` vom PROD-Dump nehmen, in DEV-DB einspielen, `drush cr`, `/de` curlen. Beweist: Dump ist valide, Restore-Pfad funktioniert. | 2h | Skript `scripts/test-db-restore.sh` existiert und läuft grün in DEV mit einem PROD-Dump. Output: „Restore OK: 163 nodes, Drupal boot Successful". | 🤖 |
| **P0.5** | **Rollback-Game-Day (Dry-Run).** In DEV oder Staging: normales Deploy, dann absichtlichen Fehler injizieren → Auto-Rollback triggern → messen: Site wieder online in < 60s, Symlink zeigt auf PREVIOUS_RELEASE. | 2h | Game-Day-Report in `docs/expertenrunde/phase1/game-day-rollback.md` mit Timestamps, Proben-Ergebnissen, Time-to-Recovery. | 🤖 |

**Summe P0: 6,5h**

---

### P1 — < 1 Woche (Struktur-Schließer)

| # | Aktion | Aufwand | Akzeptanzkriterium | Wer |
|---|--------|---------|-------------------|-----|
| **P1.1** | **Staging auf W4Y einrichten.** Subdomain `staging.watercraft-fishing.com`, gleicher Server, eigener Docroot, eigene DB (Kopie von PROD, ohne Shopify-Daten). Deploy-Pipeline mit `environment: staging`. Beta-Gate für Staging (403 für anonym). | 4h | Staging-Site liefert 403 auf `/de` via `curl -H "Host: staging.watercraft-fishing.com"`. Deploy-Workflow hat `environment: staging`. | 👤 |
| **P1.2** | **Externes Uptime-Monitoring.** UptimeRobot (kostenlos, 50 Monitore) oder HetrixTools (kostenlos, 15 Monitore). 1 Monitor pro Hub (3× `/de`). Alert per Telegram bei Downtime > 60s. | 1h | UptimeRobot-Dashboard zeigt 3 Monitore, alle „up". Test-Alert: Monitor pausieren → Telegram-Nachricht kommt an. | 👤 |
| **P1.3** | **Deploy-Audit-Trail auf Server.** Nach jedem Deploy: `echo "$TIMESTAMP $SHA $STATUS $DURATION" >> ~/web/.releases/deploy.log`. Max. 100 Zeilen, rotiert. | 0,5h | `ssh user@host 'tail -5 ~/web/.releases/deploy.log'` zeigt die letzten 5 Deploys mit SHA und Status. | 🤖 |
| **P1.4** | **DORA-Metriken-Baseline.** Einmalig: GitHub-Workflow-Runs der letzten 90 Tage auswerten (Deployment Frequency, Change Failure Rate, Median Deploy-Dauer). In `docs/dora-baseline.md` ablegen. | 2h | Datei existiert mit konkreten Zahlen: „DF: 3 deploys/30d, CFR: 33% (1 Rollback bei 3 Deploys), Median Deploy-Dauer: 8 Min". | 🤖 |
| **P1.5** | **`/jsonapi/node/product` in Proben.** JSON:API-Endpoint prüfen: HTTP 200, `data[]` nicht leer. Beweist: Entity-API + Serialisierung intakt. | 0,5h | Proben-Output zeigt `/jsonapi/node/product` mit „data count: N". | 🤖 |
| **P1.6** | **OPcache-Reset instrumentieren.** `.user.ini` mit `revalidate_path=1` + `revalidate_freq=0` im Webroot. Nach Symlink-Switch: `curl https://www.watercraft-fishing.com/opcache-reset.php?token=...` (Token aus `.env`). Skript existiert nur während Deploy und löscht sich selbst nach Aufruf. | 1,5h | Nach Deploy: `curl -I https://www.watercraft-fishing.com/opcache-reset.php` → 404 (gelöscht). `php -r 'var_dump(opcache_get_status());'` zeigt leeren Cache kurz nach Switch. | 🤖 |

**Summe P1: 9,5h**

---

### P2 — < 1 Monat (Reifegrad erhöhen)

| # | Aktion | Aufwand | Akzeptanzkriterium | Wer |
|---|--------|---------|-------------------|-----|
| **P2.1** | **DB-Restore im Rollback-Pfad.** Wenn Deploy `drush updb` oder `drush cim` ausgeführt hat → Rollback MUSS DB-Restore aus `dump:pre` enthalten. Unterscheidung: Deployment-Typ-Marker („db-changing" vs. „code-only") im Deploy-Log. | 4h | Game-Day: Deploy mit DB-Änderung → Fehlerinjektion → Auto-Rollback enthält DB-Restore. Beweis: `drush sqlq "SELECT COUNT(*) FROM node"` vor/nach Rollback identisch. | 🤖 |
| **P2.2** | **`dump:post` nach erfolgreichem Deploy.** Nach allen grünen Proben: DB-Dump als neue Baseline für den NÄCHSTEN Rollback. Dump mit SHA benennen. Alte Dumps > 30 Tage löschen. | 1h | `ssh user@host 'ls -lt ~/backups/*post*'` zeigt Dump mit aktuellem Datum. Dump > 100 KB. | 🤖 |
| **P2.3** | **Webhook-Backlog (Datei-Queue).** Während Wartungsmodus: eingehende Shopify-Webhooks in JSON-Dateien in `shared/webhook-queue/` schreiben. Einfach: Apache RewriteRule auf `webhook-catcher.php` während `maintenance.enable` existiert. Nach Deploy: Queue abspielen per Cron. | 4h | Test: Webhook an PROD senden während Wartungsmodus → Datei in Queue. Nach Deploy: Datei verarbeitet, Produkt aktualisiert. | 👤 |
| **P2.4** | **Multi-Location-Proben.** Zweiten Probe-Standort (z. B. externer Cron auf DigitalOcean oder VPS-Minimum) einrichten, der die gleichen Proben fährt und nur alarmiert, wenn BEIDE Standorte übereinstimmend Fehler melden. | 3h | Bei Runner-Netzwerk-Partition: Proben-Lauf grün (weil externer Standort grün). Bei echtem Ausfall: beide Standorte melden FAIL → Rollback. | 👤 |
| **P2.5** | **Plattenplatz-Überwachung.** W4Y-Quota regelmäßig prüfen (Panel zeigt Limit). Alle 6h per Cron: `df -h ~` + Telegram-Warnung bei > 80%. | 0,5h | `ssh user@host 'df -h ~'` zeigt Nutzung. Telegram-Nachricht bei > 80%. | 🤖 |
| **P2.6** | **`pub/`-Backup-Integritäts-Check.** Vor jedem Deploy: Dateianzahl in `shared/pub/` zählen und mit DB-Einträgen (`file_managed`-Tabelle) abgleichen. Abweichung > 5% → WARN. | 1h | Proben-Output zeigt: „pub/ files: 391, file_managed rows: 389 — OK". | 🤖 |

**Summe P2: 13,5h**

---

### P3 — Quartal (Elite-Performer-Niveau)

| # | Aktion | Aufwand | Akzeptanzkriterium | Wer |
|---|--------|---------|-------------------|-----|
| **P3.1** | **DORA-Dashboard (GitHub Pages).** Täglicher GitHub-Action-Job: DORA-Metriken aus Workflow-Runs + GitHub-Issues berechnen → JSON → Charts.js-Dashboard → GitHub Pages deployen. | 8h | Dashboard-URL zeigt 4 Metriken mit Zeitreihen (30d/90d). CFR < 10%, MTTR < 30 Min. | 🤖 |
| **P3.2** | **Synthetische Transaktion (Playwright).** Kritischer User-Pfad: Landingpage → /produkte → Produkt-Detail → Suche. Read-only, in Staging nach jedem Deploy. | 8h | Playwright-Script läuft in GitHub Actions gegen Staging, Output: „3/3 Szenarien OK, Dauer: 12s". | 🤖 |
| **P3.3** | **Server-seitiger Health-Daemon.** Cron (alle 5 Min) auf W4Y: `drush core:requirements --severity=2` + HTTP-Probe `/de` + `df -h`. Nur bei Fehler: Telegram-Alert. Sonst still. | 3h | Script existiert und ist via Cron eingetragen. Nach 24h: keine Telegram-Nachricht = OK. Test: absichtlich DB-Passwort falsch setzen → Telegram-Nachricht kommt. | 🤖 |
| **P3.4** | **Feature-Flag-System.** Drupal-Modul `feature_toggle` installieren. Ein Flag: `aeo_hub_search_v2`. Trennt Deploy (Flag-Code ist da) von Release (Flag wird aktiviert). Kill-Switch ohne Deploy. | 8h | Flag in Admin-UI sichtbar. `drush sset feature_toggle.aeo_hub_search_v2 1` → Feature aktiv. Auf 0 → Feature aus. Kein Symlink-Swap nötig. | 👤 |

**Summe P3: 27h**

---

### Gesamtsumme: 56,5h (P0: 6,5h, P1: 9,5h, P2: 13,5h, P3: 27h)

---

## Erwartete Kontroversen

### Kontroverse 1: Staging auf W4Y vs. kein Staging bei 0 € Budget

**Meine Position:** Staging ist P1 und NICHT optional, auch bei 0 €.

**Warum:** Das Projekt hat 163 Produkte, Shopify-Webhooks und eine Live-DB. Jedes Deploy ohne Staging ist ein Blindflug. Staging kostet auf W4Y nichts extra — es ist der gleiche Shared-Hosting-Account, nur eine Subdomain mit eigenem Docroot. Der einzige „Preis" ist Einrichtungszeit (~4h). Ohne Staging wird jeder P2/P3-Plan zur Makulatur: Game-Days, synthetische Transaktionen, DB-Restore-Tests — alles braucht eine Nicht-PROD-Umgebung mit PROD-ähnlichem Verhalten.

**Erwarteter Widerspruch:** Andere Experten könnten argumentieren, dass DEV (interner Server) als Staging ausreicht — oder dass man bei Beta-Phase ohne zahlende Kunden das Risiko eingehen kann.

**Meine Antwort:** DEV hat andere PHP/MySQL-Versionen und keine W4Y-Eigenheiten (CGI-Jail, lsphp, OPcache-Mangel). Das ist, als würde man ein Auto auf einer Rennstrecke testen und dann auf einer Schotterpiste fahren. Die fünf Fehlermodi sind Beweis genug, dass DEV-Tauglichkeit ≠ PROD-Tauglichkeit. Beta-Phase heißt nicht „Ausfälle sind egal" — jeder Ausfall ist verlorenes Vertrauen.

---

### Kontroverse 2: Auto-Rollback-Tiefe: Nur Code oder auch DB?

**Meine Position:** DB-Restore MUSS Teil des Auto-Rollbacks sein, sobald das Deployment DB-Änderungen hatte.

**Warum:** Die jetzige Pipeline rollt nur Code zurück (Symlink-Swap). Wenn `drush updb` oder `drush cim` lief und fehlschlägt, bleibt die DB im neuen Zustand — der alte Code läuft gegen eine inkompatible DB. Das ist kein Rollback, das ist eine Zeitbombe.

**Erwarteter Widerspruch:** DB-Restore im Auto-Rollback ist gefährlich — es löscht Live-Daten (Shopify-Webhooks, die während des Deploy-Fensters eingingen). Ein voreiliger DB-Restore könnte mehr kaputtmachen als das fehlgeschlagene Deploy.

**Meine Antwort:** Deshalb P2.1: „NUR wenn DB-Änderungen im Deployment". Ein reiner CSS-Fix ohne `updb`/`cim` rollt nur Code zurück. Aber: Besser ein kontrollierter Datenverlust von 2 Minuten Webhook-Queue als eine kaputte Site für Stunden. Der Kompromiss ist: DB-Restore nur bei Deployments mit DB-Änderungen (gekennzeichnet im Deploy-Manifest), und NUR wenn Webhook-Backlog (P2.3) vorher implementiert wurde. Reihenfolge: P2.3 vor P2.1.

---

### Kontroverse 3: Wie viele Proben sind genug?

**Meine Position:** 16 statische HTTP-Code-Proben sind zu wenig. Wir brauchen Content-Marker + Drupal-internen Health-Check + synthetische Transaktion.

**Warum:** Die jetzigen Proben würden eine 200 mit leerem Body (White-Screen) durchlassen. `/llms.txt` und `/robots.txt` beweisen nichts über Drupals Gesundheit — sie sind statische Dateien, die auch ohne DB ausgeliefert werden. Ein kaputter Cache, eine fehlende Config, ein Template-Fehler — alles unsichtbar.

**Erwarteter Widerspruch:** Jede zusätzliche Probe erhöht die False-Positive-Rate und verlängert das Deploy-Fenster. Bei 0 € Budget und 1 Maintainer ist „gut genug" besser als „perfekt".

**Meine Antwort:** Content-Marker (P0.1) erhöhen die False-Positive-Rate NICHT. Ein kaputter Content-Marker ist ein echter Fehler. Die Proben-Dauer steigt um ~2 Sekunden pro Pfad. Drupal-interner Health-Check (P0.3 Watchdog) ist optional (WARN, nicht BLOCKER). Die Kosten-Nutzen-Rechnung: 2 Sekunden mehr Deploy-Dauer vs. „nie wieder die unbemerkte 500". Die Antwort ist eindeutig.

---

### Kontroverse 4: Hermes-Cron vs. externes Monitoring

**Meine Position:** Externes Uptime-Monitoring (UptimeRobot/HetrixTools) ist P1. Ein Hermes-Cron auf dem gleichen Server ist wertlos als Ausfall-Detektor.

**Warum:** Ein Cron auf W4Y kann nicht melden, dass W4Y down ist — er ist selbst down. Ein GitHub-Actions-Workflow kann nicht melden, dass GitHub Actions down ist. Monitoring muss EXTERN sein, sonst versagt es genau dann, wenn es gebraucht wird.

**Erwarteter Widerspruch:** Externe Dienste kosten Geld (UptimeRobot Free = 50 Monitore, aber mit 5-Minuten-Intervall) oder verletzen DSGVO (US-SaaS mit Telemetrie). Ein Hermes-Cron ist DSGVO-konform und kostenlos.

**Meine Antwort:** UptimeRobot ist DSGVO-konform (EU-Server verfügbar, Auftragsverarbeitungsvertrag). HetrixTools ebenso (Kanada/EU). Der Zweck: HTTP-Statuscode + Content-Marker prüfen — keine Personendaten. Die Alternative (Hermes-Cron) erzeugt falsche Sicherheit, weil sie im gleichen Failure-Domain läuft. Die 5-Minuten-Latenz von UptimeRobot Free ist für eine Beta-Phase akzeptabel. Wenn DSGVO-Bedenken bestehen: Self-hosted Blackbox-Exporter auf einem billigen externen VPS (2,50 €/Monat).

---

### Kontroverse 5: Webhook-Backlog over-engineered für Beta?

**Meine Position:** Webhook-Backlog ist P2, nicht P0. Aber: Es ist der EINZIGE Schutz gegen Shopify-Datenverlust während Deploys.

**Warum:** Shopify pusht Produkt-Updates in Echtzeit. Während Wartungsmodus (~2–5 Minuten) kommen 0–N Webhooks an, je nach Tageszeit. Ohne Backlog sind diese Updates verloren. Das Produkt hat dann veraltete Daten — kein kritischer Fehler, aber inkonsistente DB.

**Erwarteter Widerspruch:** Bei 163 Produkten und Beta-Phase ist die Wahrscheinlichkeit eines Webhooks genau im Deploy-Fenster gering. Ein Backlog ist Komplexität für ein Randproblem.

**Meine Antwort:** Statistisch korrekt. Aber: Die Implementation ist trivial (RewriteRule auf Catcher-Script + Datei-Queue, ~50 Zeilen Code). Die Alternative (Datenverlust) ist ein nicht-monotoner Fehler — er akkumuliert über Deploys. Nach 10 Deploys können 10 Webhooks fehlen, und niemand weiß welche. Der Aufwand (4h) ist geringer als die Debugging-Kosten des ersten „Produktdaten-weichen-ab"-Bugs.

---

## Offene Fragen an Philipp

1. **Staging-Subdomain:** Soll `staging.watercraft-fishing.com` auf dem gleichen W4Y-Account liegen oder auf dem internen DEV-Server? Gleicher Account = PROD-identisch (PHP 8.2 Web, MySQL 5.7), aber teilt Server-Ressourcen mit PROD. DEV-Server = isoliert, aber andere Umgebung. Meine Empfehlung: W4Y.

2. **DB-Restore-Test:** Darf Hermes einen PROD-Dump in die DEV-DB einspielen (P0.4)? Oder soll der Test NUR mit einem DEV-eigenen Dump laufen? Der PROD-Dump hat Shopify-Daten — DSGVO-Relevanz prüfen.

3. **OPcache-Reset-Script mit Token:** Soll das `opcache-reset.php`-Skript dauerhaft existieren (geschützt durch `.env`-Token) oder NUR temporär während Deploy? Temporär = sicherer (kein Angriffsvektor), aber komplexer (muss per SSH angelegt/gelöscht werden). Permanent = einfacher, aber potenzieller Missbrauch.

4. **Externes Monitoring:** UptimeRobot (50 Monitore kostenlos, 5-Min-Intervall, DSGVO-konform) oder HetrixTools (15 Monitore kostenlos, 1-Min-Intervall, Kanada)? Oder Self-hosted (Blackbox-Exporter auf Billig-VPS, vollständige Kontrolle)?

5. **Webhook-Backlog-Priorität:** Soll P2.3 (Webhook-Backlog) vor P2.1 (DB-Restore im Rollback) kommen? Meine Empfehlung: Ja. DB-Restore löscht potenziell Webhook-Daten. Backlog schützt sie. Backlog zuerst.

6. **DORA-Dashboard (P3.1):** Soll das öffentlich auf GitHub Pages liegen oder nur team-intern? Enthält es Metriken, die für Externe sichtbar sein sollen/dürfen?

7. **Telegram-Alerting:** Soll JEDER Deploy eine Telegram-Nachricht senden (Status + Dauer) oder nur Fehler? Meine Empfehlung: Jeder Deploy (INFO) + Fehler (ALERT). Transparenz > Stille.

---

*Erstellt: 2026-11-01 | Experte B (SRE/Deployment-Reliability) | Quellenbasis: 6 Research-Dokumente (150 KB) + Pipeline-Workflow + Deployer-Rezept + Probe-Expectations + 2 Skills (cicd-pipelines, shared-hosting-deployment)*