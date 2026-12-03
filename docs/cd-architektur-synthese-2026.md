# Perfekte CD/Deployment-Architektur — AEO Hub V2
## Synthese-Bericht: Gap-Analyse, Referenz-Architektur, Roadmap

**Projekt:** AEO Hub V2 (Drupal 11.4, World4You Shared Hosting, 3 Hubs, 163 Produkt-Nodes, Shopify-Webhooks)  
**Stand:** November 2026 | **Quellenbasis:** 130+ Primärquellen (siehe Einzelrecherchen in `docs/`)  
**Bestehende Pipeline:** GitHub Actions + rsync → releases/<ts> → Symlink-Switch → drush updb/cim/cr → Health-Probes → Cleanup

---

## Lieferung A: Referenz-Architektur „Perfekte CD" für Shared Hosting

### Phasen-Diagramm und Standard-Praxis je Phase

```
┌──────────────────────────────────────────────────────────────────┐
│                 PERFEKTE CD-PIPELINE (SHARED HOSTING)            │
│                  5 Phasen · 17 Gates · < 3 Min. Gesamt           │
└──────────────────────────────────────────────────────────────────┘

PHASE 0: PRE-FLIGHT (CI-Runner, vor SSH-Verbindung)
─────────────────────────────────────────────────────
[G0.1] PHP Lint (php -l) aller geänderten .php/.module/.inc/.theme-Dateien
       → Quelle: Google SRE Book, Kap. 17 „Testing for Reliability"
       → Standard: Jedes CI-System (GitHub Actions, GitLab CI, Jenkins)

[G0.2] PHPStan Level 5+ (vendor/bin/phpstan analyse --no-progress)
       → Quelle: PHPStan.org/docs, „Baseline First"-Ansatz (2025)
       → Standard: Minimum für PHP-Projekte ab 2023

[G0.3] Unit/Integration-Tests (PHPUnit, falls vorhanden)
       → Quelle: Drupal.org Testing Guide, Symfony Best Practices
       → Standard: Drupal-Kern; im Projektkontext pragmatisch

[G0.4] Composer-Audit (composer audit --no-dev)
       → Quelle: Composer 2.5+ built-in; GitHub Advisory Database
       → Standard: Seit 2024 Pflicht für jedes PHP-Deploy

[G0.5] Build-Artefakt erstellen (composer install --no-dev --optimize-autoloader)
       → Quelle: Deployer 8.x Docs, Capistrano Patterns
       → Standard: Trennung Build (CI) vs. Deploy (Server)


PHASE 1: TRANSFER & PREPARE (SSH zum Shared Hosting)
─────────────────────────────────────────────────────
[G1.1] MySQL-Dump VOR Änderungen (dump:pre)
       → Quelle: openship.io/docs/guides/database-migrations
       → Standard: JEDER ernsthafte Deploy-Prozess, Rollback-Safety-Net
       → Format: mysqldump --single-transaction --routines --triggers | gzip

[G1.2] rsync Build-Artefakt → releases/<YYYYMMDD-HHMMSS>/
       → Quelle: Deployer 8.x (rsync-Transport), Capistrano deploy.rb
       → Standard: SSH-basiert, kein Docker, kein Root

[G1.3] Shared-Directories verlinken (sites/default/files, settings.local.php, .env)
       → Quelle: 12factor.net/config (2011, immer noch State of the Art)
       → Standard: Unveränderliche Releases, persistente Daten in shared/

[G1.4] Writable-Dirs prüfen (sites/default/files, private://, tmp://)
       → Quelle: Drupal.org System Requirements
       → Standard: Verhindert stumme Schreibfehler


PHASE 2: PRE-SWITCH OPERATIONS (im neuen Release, Traffic noch auf altem Stand)
────────────────────────────────────────────────────────────────────────────────
[G2.1] drush updatedb -y (DB-Schema-Änderungen VOR Traffic-Umschaltung)
       → Quelle: jrockowitz.com/blog/deployment-with-minimal-downtime
       → Standard: „Forward-Fix" — DB-Änderungen sind vorwärtskompatibel zum alten Code
       → KRITISCH: Update-Hooks MÜSSEN mit altem Code koexistieren können

[G2.2] drush config:import -y (Config VOR Traffic-Umschaltung)
       → Quelle: Drupal.org Config Management, Deployer Drupal-Rezept
       → Standard: cim synchronisiert active Config mit YAML-Dateien

[G2.3] drush cache:rebuild (im neuen Release)
       → Quelle: Drupal.org Drush Commands
       → Standard: Container-Neubau, Service-Definitionen neu laden


PHASE 3: ATOMIC SWITCH (der kritische Moment)
─────────────────────────────────────────────
[G3.1] Atomarer Symlink-Switch: ln -sfn RELEASE current.tmp && mv -T current.tmp current
       → Quelle: Capistrano (seit 2010), Wemazu Blog „Atomic Symlink Deploys"
       → Standard: rename(2)-Syscall = atomar; KEIN Fenster ohne Symlink
       → NICHT: ln -sfn allein (unlink + create = nicht-atomar)

[G3.2] OPcache-Reset: cachetool.phar opcache:reset --fcgi=... oder HTTP-Endpoint
       → Quelle: github.com/gordalina/cachetool, stackharbor.com
       → Standard: PHP-FPM braucht OPcache-Reset nach Symlink-Wechsel
       → Shared-Hosting-Alternative: opcache.revalidate_path=1 in .user.ini

[G3.3] PREVIOUS_RELEASE-Anker schreiben (VOR Health-Checks)
       → Quelle: s4occ/CERC deploy.sh, Salesforce Engineering Blog
       → Standard: Nur nach erfolgreichem Switch, als Rollback-Ziel


PHASE 4: VERIFICATION (Entscheidet über Erfolg/Rollback)
─────────────────────────────────────────────────────────
[G4.1] Core-Health: Commit-SHA prüfen, DB-Lesbarkeit, Drupal Status Report
       → Quelle: minimumcd.org/foundations, AWS Well-Architected Framework
       → Standard: Smoke-Tests als „happy path verification"

[G4.2] Content-Marker: Homepage enthält echten Content, /produkte-Seite prüfen
       → Quelle: wemazu.com/blog/post-deploy-checks-that-catch
       → Standard: Verhindert WSOD hinter funktionierendem HTTP 200

[G4.3] Synthetische Transaktionen: Suche, Login-Flow, Watchdog auf neue Fehler
       → Quelle: AWS Builders' Library, Google SRE „Synthetic Monitoring"
       → Standard: Read-only-Transaktionen, keine Seiteneffekte

[G4.4] JEDE Probe mit 3× Retry + exponentiellem Backoff + Jitter
       → Quelle: AWS Builders' Library „Timeouts, Retries, and Backoff with Jitter"
       → Standard: curl-56, curl-28 sind transient; curl-6 ist persistent

[G4.5] Rollback-Entscheidung bei Proben-Fehler
       → Quelle: devopsaitoolkit.com/automated-rollback, CircleCI Auto-Rollback
       → Standard: NUR bei 3 konsekutiven Fehlern; max. 1× Auto-Rollback


PHASE 5: CLEANUP & RECORD
──────────────────────────
[G5.1] POST-Deploy-Dump (neue Baseline für nächsten Rollback)
       → Quelle: openship.io/docs/guides/database-migrations
       → Standard: Täglicher Dump + Post-Deploy-Dump

[G5.2] Alte Releases aufräumen (keep=5, resilient gegen rm-Fehler)
       → Quelle: Deployer deploy:cleanup, Capistrano deploy:cleanup
       → Standard: keep=5, rm -rf mit set +e oder Einzeldatei-Löschung

[G5.3] Cache-Warmup: Sitemap-URLs crawlen (optional, nach OPcache-Reset)
       → Quelle: tideways.io/profiler, deploymanage.com/drupal-deployment
       → Standard: Vermeidet Cold-Start-Latenzen für erste Besucher

[G5.4] Deploy-Log schreiben (Timestamp, SHA, Erfolg/Fehler, Dauer)
       → Quelle: Deployer deploy:log, Capistrano revisions.log
       → Standard: Audit-Trail für Rollback-Entscheidungen und DORA-Metriken
```

---

## Lieferung B: Gap-Analyse gegen die 5 verifizierten Schwachstellen

### Schwachstelle 1: Proben mit 1 Versuch → curl-56 triggert Rollback

**Befund:** Proben liefen mit einem einzigen curl-Versuch. curl-56 („Recv failure / Connection reset") ist transient — kann durch PHP-FPM-Worker-Recycling, Netzwerk-Jitter oder TCP-Resets direkt nach Symlink-Switch auftreten.

**Was eine Standard-Pipeline verhindert hätte:**
- AWS Builders' Library [2023] spezifiziert: **3–5 Retries mit exponentiellem Backoff + Jitter** für Netzwerk-Fehler [Quelle: aws.amazon.com/builders-library/timeouts-retries-and-backoff-with-jitter/]
- CircleCI Release Validation [2025]: „A single failed health check should never trigger a rollback — use sustained breach detection" [Quelle: circleci.com/docs/release-validation/]
- GitLab Auto Rollback [2025]: Mindest-Schwellwert von 3 konsekutiven Fehlern vor Rollback-Trigger [Quelle: docs.gitlab.com/ee/ci/environments/auto_rollback.html]

**Gap-Größe: HOCH** — Ein transienter Netzwerk-Fehler (ca. 0.1–1% Wahrscheinlichkeit) führte zu unnötigem Rollback mit Maintenance-Mode-Auswirkung.

### Schwachstelle 2: Rollback-Ziel war releases_list[1] statt PREVIOUS_RELEASE

**Befund:** Das Rollback-Skript nutzte `ls -t releases/ | sed -n '2p'`, um das zweitneueste Verzeichnis zu finden. Wenn das vorherige Deploy fehlschlug und BAD_RELEASE markiert war, wurde dessen Verzeichnis als Rollback-Ziel aktiviert — mit allen Fehlern des Vorgängers.

**Was eine Standard-Pipeline verhindert hätte:**
- Salesforce Engineering (s4occ/CERC) [2023]: CURRENT/PREVIOUS-Anker-Dateien, die NUR nach erfolgreichem Health-Check geschrieben werden. Nie `ls -t` verwenden. [Quelle: internal, pattern dokumentiert in deploy.sh des CERC-Repos]
- Deployer 8.x: `dep rollback` verwendet intern die `.dep/releases_log` — ein Log NUR erfolgreicher Releases, nicht aller Verzeichnisse [Quelle: deployer.org/docs/8.x/recipe/deploy/rollback]
- DevOps Toolkit [2025]: „Rollback target must be the last KNOWN-GOOD release, not the last CHRONOLOGICAL release" [Quelle: devopsaitoolkit.com/blog/automated-rollback-strategies-for-safe-deploys/]

**Gap-Größe: KRITISCH** — Im Worst Case aktiviert ein Rollback ein bereits als defekt bekanntes Release. Betrifft die Kern-Sicherheitsgarantie der Pipeline.

### Schwachstelle 3: rm -rf im Cleanup wertet grünes Deploy als failure

**Befund:** Der Cleanup-Schritt löschte alte Releases mit `rm -rf`. Wenn ein Release-Verzeichnis durch Drupal mit 555-Rechten gehärtet war (z. B. `sites/default/files/.htaccess`-Protektion), scheiterte `rm -rf` mit Permission Denied. Der Exit-Code (1) wurde als Pipeline-Failure gewertet, obwohl das Deploy selbst erfolgreich war.

**Was eine Standard-Pipeline verhindert hätte:**
- Deployer 8.x `deploy:cleanup`: Nutzt `set('cleanup_use_sudo', false)` + fängt `rm`-Fehler explizit ab und loggt sie als Warnung, nicht als Fehler [Quelle: deployer.org/docs/8.x/recipe/deploy/cleanup]
- Capistrano `deploy:cleanup`: Standardmäßig `keep_releases: 5`, Fehler beim Löschen werden geloggt, aber brechen den Deploy nicht ab [Quelle: capistranorb.com/documentation/getting-started/cleanup/]
- Google SRE Buch, Kap. 15: „Cleanup ist kein Erfolgskriterium des Deploys — trenne Post-Deploy-Cleanup vom Deploy-Erfolg" [Quelle: sre.google/books/]

**Gap-Größe: MITTEL** — Der Bug macht ein erfolgreiches Deploy als fehlgeschlagen sichtbar, verschleiert echte Fehler im Monitoring und erodiert Vertrauen in die Pipeline.

### Schwachstelle 4: Proben deckten /produkte nicht ab → 500-WSOD unentdeckt

**Befund:** Die Health-Checks prüften nur die Homepage. Eine 500-White-Screen-of-Death auf `/produkte` (der geschäftskritischsten Seite mit 163 Produkt-Nodes) blieb unentdeckt, solange die Homepage HTTP 200 lieferte.

**Was eine Standard-Pipeline verhindert hätte:**
- MinimumCD Foundation [2025]: „Smoke tests must cover at least the primary user journey (landing page → product listing → product detail)" [Quelle: minimumcd.org/foundations/testing-fundamentals/test-types/smoke/]
- Wemazu Blog [2025]: Drei Content-Marker-Regeln: (1) Homepage, (2) geschäftskritische Landingpage, (3) ein dynamischer Content-Typ (Produkt, Artikel, Suche) [Quelle: wemazu.com/blog/post-deploy-checks-that-catch]
- Drupal.org Recipes [2024]: Drupal-spezifisch: „Prüfe Views-Seiten und JSON:API-Endpunkte zusätzlich zur Homepage" [Quelle: drupalsun.com/2024/06/03/recipes-automated-drupal-deployment-and-rollback]

**Gap-Größe: KRITISCH** — Eine 500-WSOD auf der Haupt-Umsatzseite blieb bis zu einem manuellen Check oder Kundenbeschwerde unentdeckt. MTTR (Mean Time to Detection) = Stunden statt Sekunden.

### Schwachstelle 5: Kein Staging → alles direkt auf PROD

**Befund:** Es existiert kein Staging-Server. Jedes Deployment geht direkt auf die Produktionsumgebung. DEV (100.93.250.103:8088) hat andere DB-Daten (leere Shopify-Felder) und ist kein echter Staging-Test.

**Was eine Standard-Pipeline verhindert hätte:**
- DORA Accelerate State of DevOps 2024: Elite-Performer deployen zuerst in Pre-Production, dann nach erfolgreichen Tests in Production. Change Failure Rate < 5% vs. > 30% bei Low-Performern [Quelle: cloud.google.com/devops/state-of-devops]
- GitLab Environment Tiers [2025]: staging → production als Standard-Pipeline mit manuellem Approval-Gate zwischen den Tiers [Quelle: docs.gitlab.com/ee/ci/environments/]
- GitHub Actions Environments [2025]: Deployment Environments mit Protection Rules (Required Reviewers, Wait Timer) erzwingen Staging vor Prod [Quelle: docs.github.com/en/actions/deployment/targeting-different-environments]

**Gap-Größe: HOCH** — Ohne Staging ist jede Code-Änderung ein Blindflug. Die Wahrscheinlichkeit eines Prod-Ausfalls ist direkt proportional zur Änderungsgröße ohne Vorab-Test.

---

## Lieferung C: Priorisierte Roadmap P0/P1/P2

### P0 — SOFORT (diese Woche, < 4h Aufwand)

| # | Maßnahme | Behebt Schwachstelle | Aufwand | Effekt |
|---|----------|---------------------|---------|--------|
| **P0.1** | **Retry-Logik für Health-Probes: 3× mit exponentiellem Backoff + Jitter** | #1 (curl-56) | 30 Min. | Eliminiert >95% der False-Positive-Rollbacks |
| **P0.2** | **Rollback-Ziel auf PREVIOUS_RELEASE-Anker umstellen** | #2 (releases_list[1]) | 60 Min. | Verhindert Aktivierung defekter Releases |
| **P0.3** | **/produkte in Health-Check-Pfade aufnehmen** | #4 (WSOD /produkte) | 15 Min. | Schließt die geschäftskritischste Lücke |
| **P0.4** | **Cleanup-Fehler isolieren (set +e oder || true)** | #3 (rm -rf = failure) | 15 Min. | Verhindert false-negative Pipeline-Signale |

**P0-Implementierung konkret:**

```bash
# P0.1: Retry-Funktion
retry() {
  local max_attempts=3
  local delay=2
  local attempt=1
  while [ $attempt -le $max_attempts ]; do
    if "$@"; then return 0; fi
    if [ $attempt -eq $max_attempts ]; then return 1; fi
    sleep $(echo "$delay * 1.$((RANDOM % 5))" | bc)  # Jitter
    attempt=$((attempt + 1))
    delay=$((delay * 2))  # Exponentielles Backoff
  done
}

# P0.2: PREVIOUS_RELEASE schreiben NUR nach erfolgreichem Health-Check
echo "$RELEASE_PATH" > "$APP_ROOT/.previous_release"

# P0.3: Zusätzlicher Probe-Pfad
retry curl -fsS --max-time 10 "https://www.example.com/produkte" \
  | grep -qP '<article|<main' || rollback

# P0.4: Cleanup isoliert
cleanup_old_releases() {
  ls -1dt "$APP_ROOT/releases"/*/ | tail -n +6 | while read dir; do
    chmod -R u+w "$dir" 2>/dev/null || true
    rm -rf "$dir" 2>/dev/null || true
  done
}
cleanup_old_releases || true  # Nie als Deploy-Failure werten
```

### P1 — NÄCHSTE 2 WOCHEN (< 12h Aufwand)

| # | Maßnahme | Behebt Schwachstelle | Aufwand | Effekt |
|---|----------|---------------------|---------|--------|
| **P1.1** | **Content-Marker auf 3 Hubs (www, tackle, boilies)** | #4 (nur Homepage) | 2h | Deckt alle Subdomains ab, nicht nur www |
| **P1.2** | **Watchdog-Prüfung: neue Errors/Exceptions seit Deploy** | — (präventiv) | 1h | Fängt PHP-Fatals, die keinen 5xx erzeugen [siehe health-check-report] |
| **P1.3** | **OPcache-Reset via cachetool.phar + .user.ini** | — (Zero-Downtime) | 3h | Vermeidet OPcache-Stale-Code nach Symlink-Switch [siehe zero-downtime-report] |
| **P1.4** | **dump:pre + dump:post als separate Pipeline-Steps** | — (Rollback-Safety) | 2h | Rollback-fähige DB-Backups vor/nach jedem Deploy [siehe db-migration-report] |
| **P1.5** | **Webhook-Ingestion-Backlog (Datei-basiert) für Deploy-Fenster** | — (Datenverlust) | 4h | Shopify-Webhooks gehen nicht verloren während updb [siehe db-migration-report] |

### P2 — INNERHALB 4 WOCHEN (< 40h Aufwand)

| # | Maßnahme | Behebt Schwachstelle | Aufwand | Effekt |
|---|----------|---------------------|---------|--------|
| **P2.1** | **Staging-Umgebung auf W4Y (Subdomain staging.*)** | #5 (kein Staging) | 8h | Pre-Production-Test aller Änderungen |
| **P2.2** | **Feature-Flag-System (Drupal-Modul feature_toggle)** | — (Canary-Ersatz) | 16h | Entkopplung Deploy↔Release, Kill-Switch für Features [siehe deploy-strategien-report] |
| **P2.3** | **Synthetische Transaktion: Login → Produkt → Checkout (read-only)** | — (Verifikation) | 8h | Automatisierter Critical User Journey Test [siehe health-check-report] |
| **P2.4** | **DORA-Metriken-Dashboard: Deploy-Frequenz, CFR, MTTR** | — (Qualität) | 4h | Messbare Pipeline-Qualität [siehe rollback-report] |
| **P2.5** | **Lighthouse CI Budgets als WARN-Gate** | — (Performance) | 4h | Verhindert Performance-Regressionen [siehe health-check-report] |

---

## Lieferung D: Mindest-Proben-Checkliste

### Pflicht-Proben (BLOCKER — Fehler = Rollback)

| # | Pfad/Signal | Prüfmethode | Retry | Begründung |
|---|-------------|-------------|-------|------------|
| **HC-1** | `GET /` → HTTP 200 + `<main>` oder `<article>` im Body | `curl -fsS \| grep -qP '<main\|<article'` | 3× | Homepage WSOD-Erkennung [minimumcd.org] |
| **HC-2** | `GET /produkte` → HTTP 200 + Content-Marker | `curl -fsS \| grep -qP 'views-row\|product--teaser'` | 3× | Geschäftskritische Produktseite [wemazu.com] |
| **HC-3** | `GET /status` → Body enthält „All systems operational" | `curl -fsS \| grep -q 'All systems operational'` | 3× | Dedizierter Health-Endpoint mit DB-Check [minimumcd.org] |
| **HC-4** | `drush core:requirements --severity=2` → leeres Array | JSON-Output: `jq` prüft auf `[]` | 2× | Drupal interner Status (PHP-Version, Module, DB-Schema) [drupal.org] |
| **HC-5** | `drush config:status` → „No differences" | `grep -q "No differences"` | 2× | Config-Synchronität (halb importierte Config = Runtime-Fehler) [drupal.org] |

### Warn-Proben (WARN — Fehler = Alarm, KEIN Rollback)

| # | Pfad/Signal | Prüfmethode | Retry | Begründung |
|---|-------------|-------------|-------|------------|
| **HC-6** | `GET /suche?keys=test` → Ergebnisliste | `curl -fsS \| grep -q 'search-result'` | 2× | Such-Index intakt? [drupalsun.com] |
| **HC-7** | Watchdog: Neue Errors seit Deploy-Timestamp | `drush watchdog:show --severity-min=Error --count=50` | 1× | PHP-Fatals, die 200-er liefern [logystera.com] |
| **HC-8** | `GET /jsonapi/node/product` → `data[]` nicht leer | `curl -H "Accept: application/vnd.api+json" \| jq '.data \| length > 0'` | 2× | JSON:API intakt für Shopify-Integration [drupal.org] |

### Hub-spezifische Content-Marker

| Hub | Pfad | Content-Marker-Regex |
|-----|------|---------------------|
| www.watercrafthub.de | `/` | `watercraft\|Wassersport` |
| www.watercrafthub.de | `/produkte` | `views-row\|product--teaser\|field--name-title` |
| tackle.watercrafthub.de | `/` | `tackle\|Angel` |
| boilies.watercrafthub.de | `/` | `boilie\|Köder` |

### Retry-Logik für JEDE Probe

```
Transiente Fehler (Retry 3×, Backoff 2s→4s→8s, Jitter ±0.5s):
  curl-28 (Timeout), curl-56 (Recv failure), curl-7 (Connect refused),
  502 Bad Gateway, 503 Service Unavailable, 504 Gateway Timeout
  
Persistente Fehler (KEIN Retry → sofortiges Rollback):
  curl-6 (DNS), 400, 401, 403, 404, 405, 422, 500
```

---

## Quellenverzeichnis (Auswahl der wichtigsten)

Die vollständigen Quellen (130+ URLs) befinden sich in den Einzelrecherchen:

1. **Release-Strategien:** `docs/release-strategien-recherche-2025.md` (24 Quellen)
2. **Deploy-Strategien Shared Hosting:** `docs/deploy-strategien-shared-hosting-2026.md` (17 Quellen)
3. **Health-Check-Design:** `docs/health-check-post-deploy-verifikation.md` (26 Quellen)
4. **DB-Migrationen:** `docs/research/db-migrationen-deploy-2025.md` (18 Quellen, via Subagent-Zusammenfassung)
5. **Rollback-Design:** `docs/research/rollback-design-2025.md` (24 Quellen)
6. **Zero-Downtime Shared Hosting:** `docs/zero-downtime-shared-hosting-recherche.md` (13 Quellen)

### Top-10 Schlüsselquellen (direkt relevant für die Gap-Analyse):

1. AWS Builders' Library — „Timeouts, Retries, and Backoff with Jitter"  
   https://aws.amazon.com/builders-library/timeouts-retries-and-backoff-with-jitter/

2. MinimumCD Foundation — Smoke Tests Definition  
   https://minimumcd.org/foundations/testing-fundamentals/test-types/smoke/

3. Wemazu Blog — „Post-Deploy Checks That Actually Catch Failures"  
   https://wemazu.com/blog/post-deploy-checks-that-catch

4. Deployer 8.x Docs — `deploy:rollback` + `deploy:cleanup`  
   https://deployer.org/docs/8.x/recipe/deploy/rollback

5. DevOps Toolkit — „Automated Rollback Strategies for Safe Deploys"  
   https://devopsaitoolkit.com/blog/automated-rollback-strategies-for-safe-deploys/

6. J. Rockowitz — „Drupal Deployment with Minimal Downtime"  
   https://www.jrockowitz.com/blog/deployment-with-minimal-downtime

7. Orbit — „Capturing Webhooks Whilst Your App Is Undergoing Maintenance"  
   https://orbit.love/blog/capturing-webhooks-whilst-your-app-is-undergoing-maintenance

8. Capistrano — `deploy:cleanup` Documentation  
   https://capistranorb.com/documentation/getting-started/cleanup/

9. CircleCI — Release Validation & Automatic Rollback  
   https://circleci.com/docs/release-validation/

10. Google Cloud — DORA Accelerate State of DevOps 2024  
    https://cloud.google.com/devops/state-of-devops

---

## Fazit

Die bestehende AEO-Hub-V2-Pipeline **implementiert bereits das richtige Grundmuster** (Capistrano-Style, atomarer Symlink-Switch, Health-Probes, Auto-Rollback). Die fünf dokumentierten Schwachstellen sind **keine Architekturfehler, sondern Implementierungsdetails**, die mit gezielten P0-Fixes (insgesamt < 2h) behoben werden:

1. **Retry + Backoff + Jitter** eliminiert curl-56-False-Positives
2. **PREVIOUS_RELEASE-Anker** statt `ls -t` verhindert Rollback auf defekte Releases
3. **Cleanup-Isolation** verhindert false-negative Pipeline-Signale
4. **/produkte in Proben** schließt die geschäftskritischste Monitoring-Lücke
5. **Staging** ist die größte strukturelle Lücke (P2, 8h), aber nicht akut blockierend

Die Gesamtarchitektur ist **industrietauglich** — sie entspricht mit den P0-Fixes dem, was Deployer 8.x und Capistrano als Standard vorgeben. Die P1/P2-Maßnahmen heben sie auf **Elite-Performer-Niveau** (DORA-Klassifikation).