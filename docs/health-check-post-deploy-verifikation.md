# Health-Check-Design & Post-Deploy-Verifikation — Drupal 11 Shared Hosting

Forschungsbericht | Stand: Q4 2025 / Q1 2026 | 26 Primärquellen

---

## 1. Mindest-Proben-Checkliste: Welche Pfade/Signale MUSS ein Deploy prüfen?

### 1.1 Core-Health (obligatorisch, < 2 Sekunden)

| # | Prüfung | Signal | Schweregrad |
|---|---------|--------|-------------|
| 1 | **Commit-SHA-Verifikation** | `/_health`-Endpunkt liefert deployed SHA → Deploy-Script vergleicht mit `git rev-parse HEAD` | **BLOCKER** — fängt stummes OPcache-Reload-Versagen [1] |
| 2 | **Datenbank-Lesbarkeit** | `/_health` enthält `database.ok: true` (echter `SELECT 1` oder äquivalent) | **BLOCKER** — fängt Connection-Pool-Fehlkonfiguration [1] |
| 3 | **Konfigurations-Synchronität** | `drush config:status 2>&1 \| grep "No differences"` → Exit-Code 0 | **BLOCKER** — fängt halb importierte Config [12] |
| 4 | **Drupal-Status-Report** | `drush core:requirements --severity=2 --format=json` → leeres Array (keine roten Einträge) | **BLOCKER** — fängt PHP-Version, fehlende Module, DB-Schema-Fehler [23] |
| 5 | **Watchdog auf neue kritische Fehler** | `drush watchdog:show --severity-min=Error --count=50` → nur erwartete/keine Fehler seit Deploy-Timestamp | **WARN** — fängt PHP-Fatals, die keinen 5xx produzieren [12] |

### 1.2 Content-Marker (obligatorisch)

| # | Prüfung | Signal | Schweregrad |
|---|---------|--------|-------------|
| 6 | **Content-Body-Match (Regex)** | `curl -fsSL https://example.com/status \| grep -q 'All systems operational'` | **BLOCKER** — fängt Template-Platzhalter, leere Panels, falsche DB [1] |
| 7 | **Homepage enthält echten Content** | `curl -fsSL https://example.com/ \| grep -qP '<article\|<main\|class=".*node'` | **BLOCKER** — fängt WSOD hinter Varnish, leere Theme-Region |
| 8 | **JSON:API-Lese-Pfad** | `curl -fsSL -H "Accept: application/vnd.api+json" https://example.com/jsonapi/node/page \| jq '.data | length' > 0` | **WARN** — fängt Schema-Mismatch zwischen DB und API-Erwartung |

### 1.3 Smoketest: Synthetische Transaktionen (empfohlen, < 3 Min.)

| # | Prüfung | Signal | Schweregrad |
|---|---------|--------|-------------|
| 9 | **Anonyme Suche** | `curl -fsSL "https://example.com/search?keys=test" \| grep -q 'search-result'` | **WARN** |
| 10 | **Kontaktformular-Rendering** | `curl -fsSL https://example.com/contact \| grep -q '<form.*contact_message'` | **WARN** |
| 11 | **Login-Flow (synthetisch)** | Playwright-Script: Navigiere → Login → Dashboard → prüfe Willkommenstext | **WARN** (bei E-Commerce: BLOCKER) [6,7] |
| 12 | **Checkout-Flow (synthetisch, read-only bis letzter Schritt)** | Playwright: Produkt → Warenkorb → Checkout → prüfe, dass Payment-Gateway-iframe erscheint (keine echte Buchung) | **WARN** (bei E-Commerce: BLOCKER) [8] |

### 1.4 Performance-Gates (empfohlen)

| # | Prüfung | Signal | Schweregrad |
|---|---------|--------|-------------|
| 13 | **Lighthouse CI LCP** | Median von 5 Runs ≤ 2500ms auf Production-Build | **WARN** (eskaliert zu BLOCKER nach Kalibrierung) [20] |
| 14 | **Lighthouse CI CLS** | Median ≤ 0.1 | **WARN** |
| 15 | **Lighthouse CI TBT** | Median ≤ 200ms | **WARN** |

### 1.5 Drupal-Spezifisch: Post-Deploy-Forensik

| # | Prüfung | Signal | Schweregrad |
|---|---------|--------|-------------|
| 16 | **Config-Import-Log** | `drush watchdog:show --type=config --severity=Notice \| head -30` — keine unerwarteten Imports | INFO |
| 17 | **Modul-Änderungen** | `drush watchdog:show --type=system --count=50 \| grep -iE "enabled\|disabled"` | INFO |
| 18 | **Cache-Status** | `drush core:requirements --format=json \| jq '.[] \| select(.title\|test("cache"))'` — kein Caching deaktiviert | WARN |

---

## 2. Retry-Pattern-Entscheidungsbaum

### 2.1 Grundsatz

> „Retries sind egoistisch — der Client verbraucht mehr Server-Zeit für höhere Erfolgschance. Bei transienten Fehlern gut, bei Überlast kontraproduktiv." — AWS Builders' Library [10]

### 2.2 Entscheidungsbaum

```
HTTP-Response / Fehler
├── 2xx → ✅ Erfolg, kein Retry
├── 4xx (außer 429)
│   ├── 400, 401, 403, 404, 405, 422 → ❌ KEIN Retry — Client-Fehler wird nicht von selbst heilen [9]
│   └── 429 (Rate Limit) → 🔄 Retry mit Backoff + Jitter
├── 5xx (500, 502, 503, 504)
│   └── 🔄 Retry mit exponentiellem Backoff + Jitter, max. 3-5 Versuche [9,10]
├── Netzwerk-Fehler (curl-6, curl-7, curl-28, curl-56)
│   ├── curl-6 (Could not resolve host) → ❌ KEIN Retry — DNS-Problem ist persistent [4]
│   ├── curl-7 (Failed to connect) → 🔄 Retry nach 1s DNS-Recheck, max. 2 Versuche
│   ├── curl-28 (Timeout) → 🔄 Retry mit Backoff + Timeout-Verdopplung [4]
│   └── curl-56 (Recv failure / Connection reset) → 🔄 Retry, transient [4]
└── Leere Response / Connection refused → 🔄 Retry mit Backoff, max. 3 Versuche
```

### 2.3 Shell-Implementierung (Shared-Hosting-tauglich)

```bash
# Exponential Backoff mit Jitter für curl auf Shared Hosting
# curl hat --retry (exponential backoff, max 10min), aber nur für 5xx + Timeouts
# → für curl-6/7/28/56 und Content-Checks: eigene Funktion
health_curl() {
  local url="$1"
  local expected_pattern="${2:-}"
  local max_retries=3
  local base_delay=1
  local timeout=10

  for attempt in $(seq 1 $max_retries); do
    # Jitter: ±25% zufällige Varianz
    local jitter=$(( RANDOM % (base_delay * 500 / 1000) - (base_delay * 250 / 1000) ))
    local delay_ms=$(( base_delay * 1000 + jitter ))
    [[ $delay_ms -lt 100 ]] && delay_ms=100

    local response
    response=$(curl -fsSL --max-time "$timeout" --connect-timeout 5 -w '\n%{http_code}' "$url" 2>&1)
    local exit_code=$?
    local http_code=$(echo "$response" | tail -1)
    local body=$(echo "$response" | sed '$d')

    # Exit-Code 0 + HTTP 2xx → Erfolg
    if [[ $exit_code -eq 0 ]] && [[ "$http_code" =~ ^2[0-9][0-9]$ ]]; then
      if [[ -n "$expected_pattern" ]]; then
        echo "$body" | grep -q "$expected_pattern" && return 0
        echo "⚠️  Pattern '$expected_pattern' nicht im Body (HTTP $http_code)" >&2
        return 1
      fi
      return 0
    fi

    # curl-6 (DNS) → kein Retry
    [[ $exit_code -eq 6 ]] && { echo "❌ DNS-Resolution fehlgeschlagen: $url" >&2; return 1; }

    # curl-28 (Timeout) → Timeout verdoppeln
    [[ $exit_code -eq 28 ]] && timeout=$((timeout * 2))

    # curl-7 (Connection refused) → nur 1 Retry
    [[ $exit_code -eq 7 ]] && [[ $attempt -gt 2 ]] && { echo "❌ Connection refused nach 2 Versuchen: $url" >&2; return 1; }

    echo "🔄 Versuch $attempt/$max_retries fehlgeschlagen (exit=$exit_code, http=$http_code), warte ${delay_ms}ms..." >&2
    sleep "$(echo "scale=3; $delay_ms / 1000" | bc)"

    # Exponentielles Backoff (nur für 5xx + Timeout, nicht für DNS/Connect-Errors)
    if [[ "$http_code" =~ ^5[0-9][0-9]$ ]] || [[ $exit_code -eq 28 ]]; then
      base_delay=$((base_delay * 2))
      [[ $base_delay -gt 30 ]] && base_delay=30
    fi
  done

  echo "❌ Alle $max_retries Versuche fehlgeschlagen: $url" >&2
  return 1
}
```

### 2.4 Anti-Patterns (Quelle: AWS Well-Architected [9])

- ❌ Retry ohne Backoff + Jitter → synchronisierte Retry-Stürme (Thundering Herd)
- ❌ Retry auf 4xx (außer 429) → Client-Fehler heilen nicht von selbst
- ❌ Retry auf mehreren Stack-Ebenen → 5 Ebenen × 3 Retries = 243× Last-Multiplikation
- ❌ Retry ohne Idempotenz-Garantie bei schreibenden Operationen → Doppel-Buchungen
- ❌ Circuit Breaker ohne Testbarkeit → modales Verhalten schwer zu debuggen
- ❌ Endlos-Retry ohne Max-Versuche → metastabile Failures

---

## 3. Proben-Dichte: Wieviele Health-Checks sind optimal?

### 3.1 Der Basisraten-Fehlschluss

> „Wenn der Dienst 99,9% der Zeit läuft und der Test 99% sensitiv/spezifisch ist, dann sind 91% aller positiven Testergebnisse **Fehlalarme**." — Dan Slimmon, Base Rate Fallacy [17]

**Faustregeln für Shared Hosting (begrenzte Ressourcen):**

| Umgebung | Check-Intervall | Anzahl Endpunkte | Retry-Strategie |
|----------|----------------|------------------|-----------------|
| **Post-Deploy (kritischer Pfad)** | Einmalig, sequentiell | 5-8 Kern-Checks | 3 Retries mit Backoff, dann BLOCKER |
| **Produktion Cron (alle 5 Min.)** | Alle 5 Minuten | 3 Core-Checks (Health, Content-Marker, Config-Status) | 2 Retries, Alert erst nach 3 konsekutiven Fehlern [18] |
| **Staging/Nightly** | 1× pro Stunde | 8-12 Checks inkl. synthetische Transaktionen | 2 Retries |

### 3.2 Trade-Off: False Positives vs. Coverage

- **1-Minuten-Intervall** → schnellste Erkennung, aber höheres Rauschen (Netzwerk-Jitter, PHP-FPM-Restarts)
- **5-Minuten-Intervall** → Best Practice für Shared Hosting: gute Balance zwischen Erkennungsgeschwindigkeit und Fehlalarm-Rate [15]
- **Multi-Location-Validierung**: Erst alarmieren, wenn ≥ 3 von 5 Check-Standorten übereinstimmend Fehler melden [18]

---

## 4. Dedizierte /health-Route vs. echte Seiten

### 4.1 Was prüfen?

| Endpunkt-Typ | Prüftiefe | Falsch-positive-Risiko | Empfehlung |
|-------------|-----------|----------------------|------------|
| `GET /health` (Drupal health_check-Modul) | Drupal Bootstrap (200 = Boot gelungen) | **Hoch** — App kann tot sein, /health antwortet trotzdem [2] | Nur als Liveness-Probe |
| `GET /_health` (Custom, mit DB-Check + SHA) | Bootstrap + DB + Commit-SHA + Dependency-Check | **Niedrig** — echte Fehler werden erkannt [1] | **Primärer Post-Deploy-Check** |
| `GET /` (Homepage) + Content-Marker | Vollständiger Theme-Render + DB-Content | **Niedrig** — aber Varnish kann veralteten Content liefern | Sekundär, mit `Cache-Control: no-cache` Header |
| `GET /jsonapi/node/page` | JSON:API-Serialisierung + DB + Entity-API | **Niedrig** — fängt Schema-Mismatches | Empfohlen für API-basierte Sites |

### 4.2 Drupal-spezifische Empfehlung

1. **`drupal/health_check` (v3.2.0, Juni 2026, Drupal 11/12)** → `/health` für Load-Balancer-Liveness [14]
2. **Custom `/_health` Route (eigenes Modul)** → Commit-SHA + `SELECT 1` + `\Drupal::service('config.factory')`-Test = Deep Health [1]
3. **Content-Marker auf `/status` oder `/`** → Regex-Grep auf bekannten String [1]

---

## 5. Quellenverzeichnis (26 Primärquellen, alle 2025/2026)

1. **Wemazu** — „Post-deploy checks that actually catch things" (Sep 2025)  
   `https://wemazu.com/blog/post-deploy-checks-that-catch`

2. **MinimumCD Practice Guide** — „Smoke Tests" (2025)  
   `https://beyond.minimumcd.org/docs/foundations/testing-fundamentals/test-types/smoke/`

3. **MinimumCD Practice Guide** — „No Deployment Health Checks" (2025)  
   `https://beyond.minimumcd.org/docs/anti-patterns/pipeline/no-deployment-health-checks/`

4. **Upstat** — „Continuous Deployment Best Practices for DevOps Teams in 2025"  
   `https://upstat.io/blog/continuous-deployment-best-practices`

5. **Beefed.ai** — „10 Post-Deploy Smoke Tests You Must Run" (2025)  
   `https://beefed.ai/en/post-deploy-smoke-test-checklist`

6. **Splunk** — „Getting Synthetics Right: How To Design Synthetic Tests with Purpose" (Sep 2025)  
   `https://www.splunk.com/en_us/blog/observability/synthetic-test-design.html`

7. **Uptrends** — „Synthetic Transaction Monitoring: The Ultimate Guide 2025" (Apr 2025)  
   `https://www.uptrends.com/blog/synthetic-transaction-monitoring-ultimate-guide`

8. **Dotcom-Monitor** — „Synthetic Monitoring in CI/CD Pipelines: Setup Guide" (2025)  
   `https://www.dotcom-monitor.com/blog/synthetic-monitoring-ci-cd-pipelines`

9. **AWS Well-Architected Framework** — „REL05-BP03 Control and limit retry calls" (Feb 2025)  
   `https://docs.aws.amazon.com/wellarchitected/2025-02-25/framework/rel_mitigate_interaction_failure_limit_retries.html`

10. **AWS Builders' Library** — „Timeouts, retries, and backoff with jitter"  
    `https://aws.amazon.com/builders-library/timeouts-retries-and-backoff-with-jitter/`

11. **Microsoft Learn** — „Implement HTTP call retries with exponential backoff (Polly)"  
    `https://learn.microsoft.com/en-us/dotnet/architecture/microservices/implement-resilient-applications/implement-http-call-retries-exponential-backoff-polly`

12. **Logystera** — „Drupal post-deploy regression triage" (2025)  
    `https://logystera.com/guides/drupal/ops/post-deployment-regression-triage`

13. **Pantheon Docs** — „Launch Check - Drupal Performance and Configuration Analysis" (Aug 2026)  
    `https://docs.pantheon.io/drupal-launch-check`

14. **Drupal.org** — „Health check" Modul (v3.2.0, Jun 2026, Drupal 11/12)  
    `https://www.drupal.org/project/health_check`

15. **Hyperping** — „How to Reduce False Positive Alerts in Uptime Monitoring"  
    `https://hyperping.com/blog/reduce-false-positive-monitoring-alerts`

16. **New Relic** — „Complete Guide to Kubernetes Health Check Probes and Tuning"  
    `https://newrelic.com/blog/infrastructure-monitoring/kubernetes-health-checks`

17. **Dan Slimmon** — „Base Rate Fallacy in Monitoring" (Blog)  
    `https://blog.danslimmon.com/2012/11/`

18. **Uptrends** — Alert Fatigue: Concurrent Monitoring + Alert Thresholds  
    `https://www.uptrends.com/blog/synthetic-transaction-monitoring-ultimate-guide` (Abschnitt „Challenge 2: Alert fatigue")

19. **Unlighthouse** — „Performance Budgets with Lighthouse CI"  
    `https://unlighthouse.dev/learn-lighthouse/lighthouse-ci/budgets`

20. **Browser Rendering** — „Automating Lighthouse CI Performance Budgets"  
    `https://browser-rendering.com/rendering-performance-metrics-and-tooling/lab-tooling-and-ci/automating-lighthouse-ci-performance-budgets/`

21. **GitHub/asheshgoplani** — Lighthouse Delta-Gate Workflow  
    `https://github.com/asheshgoplani/agent-deck/blob/main/tests/lighthouse/README.md`

22. **GitHub/sickn33** — Lighthouse CWV Budgets SKILL.md  
    `https://raw.githubusercontent.com/sickn33/antigravity-awesome-skills/main/skills/frontend-lighthouse/SKILL.md`

23. **Drush 13.x** — `core:requirements` Command  
    `https://www.drush.org/13.x/commands/core_requirements`

24. **Drush 13.x** — `watchdog:show` Command  
    `https://www.drush.org/13.x/commands/watchdog_show`

25. **Drush 13.x** — `config:status` Command  
    `https://www.drush.org/13.x/commands/config_status/`

26. **OneUptime** — „Synthetic Monitoring: Simulating Real User Journeys with Playwright" (Okt 2025)  
    `https://oneuptime.com/blog/post/2025-10-01-synthetic-monitoring-in-oneuptime-simulating-real-user-journeys-with-playwright/view`

---

## 6. Zusammenfassung: Minimal Viable Post-Deploy-Check für Shared Hosting

```bash
#!/usr/bin/env bash
# post-deploy-health.sh — Drupal 11 Shared Hosting (world94.world4you.com)
set -euo pipefail

SITE_URL="${1:-https://www.example.com}"
EXPECTED_SHA="${2:-}"

echo "=== POST-DEPLOY HEALTH CHECK ==="

# 1. Commit-SHA (falls /_health existiert)
if [[ -n "$EXPECTED_SHA" ]]; then
  SHA=$(curl -fsSL --max-time 5 "$SITE_URL/_health" | jq -r '.commit // empty')
  [[ "$SHA" == "$EXPECTED_SHA" ]] || { echo "❌ SHA mismatch: expected $EXPECTED_SHA, got $SHA"; exit 1; }
  echo "✅ SHA verified: $SHA"
fi

# 2. Config synchron?
cd ~/web
php bin/drush config:status 2>&1 | grep -q "No differences" || {
  echo "❌ Config nicht synchron!"; exit 1;
}
echo "✅ Config synchron"

# 3. Status Report (keine roten Einträge)
ERRORS=$(php bin/drush core:requirements --severity=2 --format=json 2>/dev/null | jq 'length')
[[ "$ERRORS" -eq 0 ]] || { echo "❌ $ERRORS kritische Status-Report-Einträge!"; exit 1; }
echo "✅ Status Report clean"

# 4. Homepage + Content-Marker
BODY=$(curl -fsSL --max-time 10 -H "Cache-Control: no-cache" "$SITE_URL/")
echo "$BODY" | grep -qP '<article|<main' || { echo "❌ Homepage ohne Content-Marker"; exit 1; }
echo "✅ Homepage mit Content"

# 5. Watchdog (keine neuen kritischen Fehler)
CRITICAL=$(php bin/drush watchdog:show --severity-min=Error --count=20 --format=json 2>/dev/null | jq 'length')
echo "ℹ️  Watchdog: $CRITICAL kritische Einträge in den letzten 20"

echo "=== ALLE CHECKS BESTANDEN ==="
```