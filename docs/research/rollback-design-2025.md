# Rollback-Design für Drupal-11 mit Capistrano-Style-Deployment (releases/<ts> + current-Symlink)

**Stand: November 2026 | Recherche: DevOps-Subagent**
**Zielprojekt: AEO Hub V2 (Drupal 11.4.7)**

---

## 1. Automatisches vs. manuelles Rollback

### 1.1 Auto-Rollback: Wann gerechtfertigt?

| Kriterium | Auto-Rollback | Manuelles Rollback |
|-----------|---------------|-------------------|
| Fehlererkennung | Deterministisch, metrikbasiert (Fehlerrate, Latenz) | Mensch beurteilt Kontext |
| Reaktionszeit | Sekunden (Canary-Analyse) | Minuten bis Stunden |
| Risiko | Flapping bei falschen Schwellwerten | Verzögerung vergrößert Blast Radius |
| Irreversible Migration | NIEMALS auto | Mensch prüft Schema-Kompatibilität |
| Einsatzreife | Nur wenn Schwellwerte in Staging validiert | Immer |

**Kernregeln für Auto-Rollback (Quelle: devopsaitoolkit.com, AWS OPS06-BP04):**
- Trigger nur auf **objektive, vorab vereinbarte Signale**: Fehlerrate > Schwellwert, P99-Latenz-Anstieg, Crash-Loop
- **Sustained Breach**: N konsekutive fehlgeschlagene Prüffenster, nicht Einzelspike
- **Ein Rollback, dann Eskalation**: Maximal 1 automatischer Rollback pro Deployment – danach Mensch
- **Cooldown** nach Rollback, um Re-Deploy-Schleife zu verhindern
- **NIEMALS über irreversible Migrationen hinweg** – Flag `irreversible: true` im Deploy-Manifest

**GitLab Auto Rollback (Quelle: docs.gitlab.com):**
- Löst bei kritischem Alert mit `gitlab_environment_name` aus
- Redeployed das letzte erfolgreiche Deployment
- Limit: max. 1 Rollback pro 3 Minuten; überspringt bei laufendem Deployment

**CircleCI Automatic Rollback (Quelle: circleci.com):**
- Release Validation: Monitoring-Tool-Alert → markiert Release als fehlgeschlagen → triggert Rollback-Pipeline
- Kein Rollback, wenn kein vorheriges erfolgreiches Release existiert
- Fehlgeschlagener Rollback triggert KEINEN weiteren Auto-Rollback

### 1.2 Manuelles Rollback: Wann bevorzugt?

- **Unbekannte Fehlerursache** – Mensch muss diagnostizieren, ob wirklich das Deployment schuld ist
- **Database-Migration involviert** – Schema-Änderungen erfordern Bewertung der Reversibilität
- **Partial Deployment** (Web + Worker + CDN) – Koordination mehrerer Komponenten
- **Falsch-positiv-Risiko** hoch (z.B. externer API-Ausfall sieht aus wie Deploy-Fehler)

**Empfehlung Octopus Deploy (Quelle: octopus.com):**
> „Erst alle manuellen Rollback-Schritte automatisieren, dann in Nicht-Prod-Umgebungen automatisch triggern. Nach mehreren erfolgreichen Auto-Rollback-Entscheidungen in Produktion aktivieren."

---

## 2. Rollback-Ziel-Ermittlung

### 2.1 Drei Verfahren im Vergleich

| Verfahren | Mechanismus | Vorteile | Nachteile |
|-----------|-------------|----------|-----------|
| **PREVIOUS_RELEASE (Anker-Datei)** | Datei `.releases/PREVIOUS` wird NUR nach erfolgreichem Deploy geschrieben | Garantiert gültiges Ziel; überspringt fehlgeschlagene Releases automatisch | Benötigt Disziplin: nur nach Health-Check schreiben |
| **releases_list[N] (ls -t)** | `ls -t releases/ \| sed -n '2p'` – zweitneuestes Verzeichnis | Kein zusätzlicher State; einfach | Fehlgeschlagene Releases werden nicht erkannt; cleanup kann gutes Release löschen |
| **Git-Tag** | `git checkout v1.2.3` + Build | Reproduzierbar; versioniert | Pipeline-Abhängigkeit (CI muss laufen); langsam (Rebuild) |

### 2.2 Empfohlenes Verfahren: CURRENT/PREVIOUS-Anker-Dateien

**Pattern (Quelle: s4occ deploy.sh – CERC Git):**

```bash
# NUR nach erfolgreichem Deploy + Health-Check:
if [[ $health_ok -eq 1 ]]; then
  cur=$(cat "$REL/CURRENT" 2>/dev/null || true)
  if [[ -n "$cur" && "$cur" != "$base" ]]; then
    echo "$cur" > "$REL/PREVIOUS"
  fi
  echo "$base" > "$REL/CURRENT"
fi
```

**Rollback-Logik:**
```bash
# Normalfall: Rollback zu PREVIOUS
# Nach fehlgeschlagenem Deploy: PREVIOUS zeigt eine Version zu alt
# → Fallback auf CURRENT (letztes gesundes Release)
if [[ -f "$REL/UNPACKED" && "$(cat "$REL/UNPACKED")" != "$(cat "$REL/CURRENT")" ]]; then
  back="CURRENT"  # failed deploy in progress → back to last healthy
else
  back="PREVIOUS"
fi
```

**Warum nicht releases_list[N]?**
- Capistrano-Issue #1907: `deploy:cleanup` löscht blind die ältesten Releases – wenn viele fehlgeschlagene Deploys dazwischen sind, wird ein gutes Release gelöscht
- Capistrano-Issue #1885: Fehlgeschlagener Deploy ohne neue Release-Directory → Rollback zielt auf falsches Release

### 2.3 Deployer: BAD_RELEASE-Marker

**Quelle: deployer.org/docs/8.x/recipe/deploy/rollback**

```php
// rollback_candidate wird aus ls + .dep/releases_log automatisch gewählt
// BAD_RELEASE-Marker überspringen fehlgeschlagene Releases
// Bei Rollback wird aktuelles Release durch Datei BAD_RELEASE markiert
```

**Pattern für Drupal:**
```bash
# Bei fehlgeschlagenem Deploy:
touch "$RELEASE_DIR/BAD_RELEASE"
echo "$(date -Iseconds) $(whoami)" > "$RELEASE_DIR/BAD_RELEASE"

# Bei Rollback-Zielsuche: Releases mit BAD_RELEASE überspringen
for release in $(ls -t releases/); do
  if [[ ! -f "releases/$release/BAD_RELEASE" ]]; then
    ROLLBACK_TARGET="$release"
    break
  fi
done
```

---

## 3. Daten-Backup-Granularität

### 3.1 Was MUSS vor Rollback gesichert sein?

| Artefakt | MUSS? | Begründung | Quelle |
|----------|-------|------------|--------|
| **Datenbank (SQL-Dump)** | **JA, immer** | Config + Content + State; ohne DB-Restore → Inkonsistenz | Drupal Sun, Acquia, Bounteous |
| **Code (Release-Dir)** | Nein (liegt bereits in releases/) | Symlink-Rollback reicht | Capistrano |
| **Media/Uploads (shared/)** | Nein (shared, unverändert) | Liegt außerhalb von releases/ | Capistrano Structure |
| **Caches** | Nein | Werden nach Rollback neu aufgebaut | Drupal Sun |

### 3.2 Drupal-Spezifische Backup-Strategie

**Quelle: Bounteous.com „Automate Drupal Deployments with Rollback"**

```bash
# VOR Deployment (Restore Point):
drush sset system.maintenance_mode TRUE
drush sql:dump --gzip > /backups/pre-deploy-$(date +%Y%m%d%H%M%S).sql.gz
# + ggf. Media sichern (files/, private/)
drush sset system.maintenance_mode FALSE
```

**Drupal Sun (2024): „Always Restore the Database"**
> „Always, always restore the database during a rollback. Skipping this step will cause you more harm than good. The only exception: rolling back a very minor code or config change that you know is idempotent. Rule of thumb: you can rollback without DB restore if the changeset is ≤ the number of years you've been managing Drupal deployments."

### 3.3 Acquia Cloud: Offizielle Rollback-Prozedur

**Quelle: docs.acquia.com — Rolling back production deploys**

1. **Nur Code-Rollback** (keine DB-Änderungen): Vorherigen Tag deployen, Caches clearen
2. **Code + DB-Rollback** (wenn DB-Updates Teil des Deployments): DB-Backup einspielen → Code zurücksetzen → Caches clearen
3. **Datenverlust-Risiko**: Alle nach dem DB-Backup erstellten Inhalte gehen verloren → Content-Freeze/Maintenance-Mode vor Deployment empfohlen

---

## 4. Rollback-Metriken (DORA)

### 4.1 Die vier DORA-Metriken

**Quelle: dora.dev/guides/dora-metrics, dora.dev/insights/dora-metrics-history**

| Metrik | Definition | Elite | High | Medium | Low |
|--------|-----------|-------|------|--------|-----|
| **Deployment Frequency** | Deployments pro Zeiteinheit | On-demand | Daily | Weekly | Monthly |
| **Lead Time for Changes** | Commit → Production | < 1h | 1h–1d | 1d–1w | > 1w |
| **Change Failure Rate (CFR)** | % Deployments mit Incident/Rollback | 0–5% | 5–10% | 10–15% | > 15% |
| **Failed Deployment Recovery Time** | Zeit bis Recovery nach fehlgeschlagenem Deploy | < 1h | < 1d | 1d–1w | > 1w |

**Wichtig (2024 DORA Report):** „Failed Deployment Recovery Time" ersetzt das alte „MTTR" — gemessen wird nur Recovery nach **Deployment-Fehlern**, nicht allgemeine Incidents. Median + P90 messen, nicht Mittelwert (rechtsschiefe Verteilung).

### 4.2 Change Failure Rate im Kontext

**Quelle: sourcegraph.com/blog/change-failure-rate**

- CFR = % Deployments, die Hotfix oder Rollback erfordern
- CFR + MTTR gemeinsam lesen:
  - **Hohe CFR + niedrige MTTR** = resilient (schnelle Recovery)
  - **Hohe CFR + hohe MTTR** = Zuverlässigkeitskrise
  - **Niedrige CFR + niedrige MTTR** = stabil
- 2024 DORA Report: Medium-Cluster hatte teilweise niedrigere CFR als High-Cluster (Bruch des historischen Musters)

### 4.3 Rollback-Rate als operationale Metrik

Neben DORA CFR: **Rollback-Rate** separat tracken:
- `rollbacks / deployments` pro Woche/Monat
- Nach Rollback-Grund kategorisieren: Code-Bug, Config-Fehler, Infra, Datenbank, Extern
- Trend über Zeit → zeigt Reifegrad der Test- und Review-Prozesse

---

## 5. Partial Rollback: Code vs. DB

### 5.1 Rollback-Entscheidungsmatrix nach Layer

**Quelle: onenoughtone.com — Deployment Strategies, Harness.io — Database Rollback Strategies**

| Layer | Rollback-Methode | Zeit | Risiko | Partial möglich? |
|-------|-----------------|------|--------|-----------------|
| Application Code | Symlink auf vorheriges Release | Sekunden | Niedrig | ✅ |
| Feature Flags | Flag toggle | Sekunden | Sehr niedrig | ✅ |
| Config (Drupal CMI) | `drush cim` mit vorherigem Sync-Dir | Minuten | Mittel | ✅ (Config Trail) |
| DB Schema (ADD COLUMN) | DROP COLUMN | Minuten | Mittel | ✅ (wenn nullable) |
| DB Schema (DROP COLUMN) | Backup Restore | Stunden | Hoch | ❌ (Daten weg) |
| DB Data | Point-in-Time Recovery | Stunden | Sehr hoch | ⚠️ (Datenverlust) |

### 5.2 DB-Rollback-Strategien

**Quelle: harness.io — Database Rollback Strategies**

| Strategie | Geeignet für | Nachteil |
|-----------|-------------|----------|
| **Point-in-Time Recovery** | Große, kritische DBs | Zeitaufwändig; alle Änderungen nach Recovery-Punkt verloren |
| **Transactional Rollback** | Kleinere Schema-Updates | Nicht bei bereits committed Änderungen |
| **Roll-Forward Script** | Gezielte Schema-Reverts | Komplex; Fehler im Rollback-Script potenzieren Schaden |
| **Blue-Green Database** | Zero-Downtime-Anforderungen | Doppelte Infrastruktur-Kosten |
| **Expand-Contract** | Sichere Schema-Migrationen | Langsamer (zwei Deployments) |

### 5.3 Drupal-Spezifisch: Config Trail (Partial Config Rollback)

**Quelle: drupal.org/project/config_trail (Drupal 11)**

- **Per-Key Partial Restore**: Nur geänderte Keys eines Config-Entries zurücksetzen
- **Full Restore**: Komplette Config auf Point-in-Time-Snapshot
- **Bulk Rollback**: Alle Configs auf bestimmten Zeitpunkt
- **5 Strategien**: DB-only → DB+Export → +Git Commit → +Push → +MR/PR
- **Deployment-safe**: Schreibt YML-Dateien zurück → überlebt `drush cim`

### 5.4 Empfehlung für Partial Rollback

1. **Nur Code (ohne DB)** → Nur wenn KEINE DB-Änderungen im Deployment waren (z.B. reiner Bugfix)
2. **Code + Config (ohne Content-DB)** → Config Trail Partial Restore + Symlink-Rollback
3. **Code + DB (Full Rollback)** → Standardfall: Pre-Deploy-DB-Dump einspielen + Symlink-Rollback
4. **Nur Feature Flag** → Schnellster Weg: Flag deaktivieren, kein Deployment nötig

---

## 6. Rollback-Prozedur (Schritt-für-Schritt)

### 6.1 Standard-Rollback für Drupal-11 + Capistrano-Style

```bash
#!/usr/bin/env bash
# rollback.sh — Drupal 11 Rollback (Capistrano-Style)
set -euo pipefail

APP_ROOT="/var/www/aeo-hub-v2"
RELEASES_DIR="$APP_ROOT/releases"
CURRENT_LINK="$APP_ROOT/current"
SHARED_DIR="$APP_ROOT/shared"
BACKUP_DIR="$APP_ROOT/backups"
RELEASES_STATE="$APP_ROOT/.releases"
HEALTH_URL="https://example.com/health"

log() { echo "[$(date -Iseconds)] $*"; }
die()  { log "FATAL: $*"; exit 1; }

# ── Schritt 1: Maintenance Mode ──────────────────────────────
log "Enabling maintenance mode"
cd "$CURRENT_LINK" && drush sset system.maintenance_mode TRUE || true
# true → auch wenn Site schon kaputt, nicht abbrechen

# ── Schritt 2: Backup des IST-Zustands für Forensik ──────────
log "Creating forensic backup of failed state"
mkdir -p "$BACKUP_DIR"
FAILED_RELEASE=$(readlink "$CURRENT_LINK" | xargs basename 2>/dev/null || echo "unknown")
drush sql:dump --gzip > "$BACKUP_DIR/failed-state-${FAILED_RELEASE}-$(date +%Y%m%d%H%M%S).sql.gz" || true

# ── Schritt 3: Rollback-Ziel ermitteln ───────────────────────
if [[ -f "$RELEASES_STATE/PREVIOUS" ]]; then
  ROLLBACK_TARGET=$(cat "$RELEASES_STATE/PREVIOUS")
  log "Rollback target from PREVIOUS: $ROLLBACK_TARGET"
elif [[ -f "$RELEASES_STATE/CURRENT" ]]; then
  ROLLBACK_TARGET=$(cat "$RELEASES_STATE/CURRENT")
  log "PREVIOUS missing, using CURRENT: $ROLLBACK_TARGET"
else
  # Fallback: zweitneuestes Release ohne BAD_RELEASE
  for rel in $(ls -1t "$RELEASES_DIR"); do
    if [[ ! -f "$RELEASES_DIR/$rel/BAD_RELEASE" && "$rel" != "$(readlink "$CURRENT_LINK" | xargs basename)" ]]; then
      ROLLBACK_TARGET="$rel"
      break
    fi
  done
fi
[[ -n "${ROLLBACK_TARGET:-}" ]] || die "No rollback target found"
[[ -d "$RELEASES_DIR/$ROLLBACK_TARGET" ]] || die "Rollback target directory missing: $RELEASES_DIR/$ROLLBACK_TARGET"

# ── Schritt 4: DB-Restore (wenn nötig) ───────────────────────
# Prüfe, ob dieses Deployment DB-Änderungen hatte
NEEDS_DB_RESTORE="${ROLLBACK_NEEDS_DB:-true}"
if [[ "$NEEDS_DB_RESTORE" == "true" ]]; then
  # Finde Pre-Deploy-Backup für dieses Release
  BACKUP_FILE=$(ls -1t "$BACKUP_DIR"/pre-deploy-*.sql.gz 2>/dev/null | head -1)
  if [[ -n "$BACKUP_FILE" ]]; then
    log "Restoring database from: $BACKUP_FILE"
    drush sql:drop -y
    zcat "$BACKUP_FILE" | drush sql:cli || die "DB restore failed"
  else
    log "WARNING: No pre-deploy backup found. Proceeding with DB as-is."
  fi
fi

# ── Schritt 5: Symlink zurücksetzen (atomar) ─────────────────
log "Switching symlink to: releases/$ROLLBACK_TARGET"
ln -sfn "$RELEASES_DIR/$ROLLBACK_TARGET" "$APP_ROOT/current.new"
mv -T "$APP_ROOT/current.new" "$CURRENT_LINK" || die "Symlink swap failed"

# ── Schritt 6: Fehlgeschlagenes Release markieren ────────────
if [[ -n "${FAILED_RELEASE:-}" ]] && [[ "$FAILED_RELEASE" != "$ROLLBACK_TARGET" ]]; then
  echo "$(date -Iseconds) rollback by $(whoami)" > "$RELEASES_DIR/$FAILED_RELEASE/BAD_RELEASE"
  log "Marked $FAILED_RELEASE as BAD_RELEASE"
fi

# ── Schritt 7: Cache-Rebuild ─────────────────────────────────
log "Rebuilding caches"
cd "$CURRENT_LINK"
drush cr || die "Cache rebuild failed"

# ── Schritt 8: Maintenance Mode deaktivieren ──────────────────
drush sset system.maintenance_mode FALSE

# ── Schritt 9: Health-Check ───────────────────────────────────
log "Running health check..."
if curl -sf -o /dev/null "$HEALTH_URL"; then
  log "Rollback SUCCESS. Site is healthy at $ROLLBACK_TARGET"
else
  die "Health check FAILED after rollback!"
fi
```

### 6.2 Zusammenfassung der Schritte

| Schritt | Aktion | Fehlerbehandlung |
|---------|--------|-----------------|
| 1 | Maintenance Mode an | `|| true` (Site könnte schon kaputt sein) |
| 2 | Forensik-Backup des IST-Zustands | `|| true` |
| 3 | Rollback-Ziel aus PREVIOUS/CURRENT ermitteln | Fallback: ls -t + BAD_RELEASE-Skip |
| 4 | DB-Restore aus Pre-Deploy-Backup | Warnung wenn Backup fehlt, nicht abbrechen |
| 5 | Atomarer Symlink-Swap (`ln -sfn` + `mv -T`) | Abbruch |
| 6 | Fehlgeschlagenes Release als BAD_RELEASE markieren | `|| true` |
| 7 | `drush cr` | Abbruch |
| 8 | Maintenance Mode aus | Abbruch |
| 9 | Health-Check (`curl /health`) | Abbruch mit Meldung |

---

## 7. BAD_RELEASE-Marker vs. Rollback-Log

### 7.1 BAD_RELEASE-Marker (Deployer-Pattern)

**Quelle: deployer.org — Rollback Recipe**

- Datei `BAD_RELEASE` im Release-Verzeichnis mit Timestamp + User
- `rollback_candidate`-Ermittlung überspringt markierte Releases
- Manuelles Überschreiben möglich: `dep rollback -o rollback_candidate=123`

### 7.2 CURRENT/PREVIOUS-Anker-Dateien (s4occ-Pattern)

**Quelle: CERC/s4occ deploy.sh**

- `.releases/CURRENT` — das aktuell laufende, gesunde Release
- `.releases/PREVIOUS` — das vorherige gesunde Release
- `.releases/UNPACKED` — das zuletzt entpackte Release (kann fehlgeschlagen sein)
- **Kernidee**: CURRENT/PREVIOUS werden NUR nach erfolgreichem Health-Check geschrieben → zeigen nie auf fehlgeschlagene Releases
- **Rollback nach fehlgeschlagenem Deploy**: UNPACKED ≠ CURRENT → Rollback zu CURRENT (dem letzten gesunden)

### 7.3 Capistrano revisions.log

**Quelle: capistranorb.com — Structure**

- `revisions.log` im Deploy-Root: Jeder Deploy/Rollback wird mit Timestamp + User + Branch/Revision geloggt
- Dient der Nachvollziehbarkeit, nicht der Rollback-Ziel-Ermittlung

### 7.4 Empfehlung für Drupal-Projekt

```
/var/www/aeo-hub-v2/
├── .releases/
│   ├── CURRENT          # "20251101120000" (nur nach Health-Check)
│   ├── PREVIOUS         # "20251030140000" (nur nach Health-Check)
│   └── UNPACKED         # "20251101150000" (vor Health-Check)
├── releases/
│   ├── 20251030140000/
│   ├── 20251101120000/
│   └── 20251101150000/
│       └── BAD_RELEASE  # "2025-11-01T15:05:00+00:00 philipp"
├── current -> releases/20251101120000/
└── revisions.log
```

---

## 8. Rollback-Tests (Chaos Engineering)

### 8.1 Warum Rollback testen?

**Quelle: Gremlin.com — Introduction to GameDays, Chaos Engineering SKILL.md**

> „The most valuable game days are the ones where the hypothesis is wrong. If the circuit breaker you thought would trip in 30 seconds actually takes 4 minutes, you have just discovered a real production risk."

**Typische Funde aus Game Days:**
- Rollback-Script hat Syntaxfehler (wurde nie ausgeführt)
- DB-Backup ist korrupt oder zu alt
- PHP-FPM picked neuen Symlink nicht auf (muss reloaded werden)
- Worker-Prozesse laufen noch auf altem Code
- Maintenance Mode lässt sich nicht aktivieren (Site zu kaputt)

### 8.2 Chaos Maturity Model für Rollback

**Quelle: Chaos Engineering SKILL.md, synfracore.com**

| Level | Beschreibung | Rollback-Test |
|-------|-------------|---------------|
| 0 – Ad Hoc | Kein Test; Rollback nur im Notfall | Keiner |
| 1 – Manual Game Days | Quartalsweise in Staging, manuell | `rollback.sh` in Staging ausführen, Health prüfen |
| 2 – Automated Staging Chaos | Wöchentlich automatisiert in Staging | CI-Stage: Deploy → Inject Failure → Verify Auto-Rollback |
| 3 – Production Chaos | Kontrolliert in Prod mit Traffic-% | Canary-Deploy → Fehlerinjektion → Auto-Rollback |
| 4 – Continuous Verification | Jeder Deploy inkl. Resilienz-Check | Pre-Deploy Chaos-Gate: Rollback funktioniert? |

### 8.3 Game Day: Rollback Drill (Template)

```yaml
game_day:
  name: "Drupal Rollback Drill"
  environment: "staging"
  duration: "60 minutes"
  hypothesis: >
    "Wenn ein Deployment einen 500er-Fehler auf /health verursacht,
    wird das automatische Rollback innerhalb von 120 Sekunden
    das vorherige Release wiederherstellen und die Site ist
    wieder gesund."

  scenarios:
    - name: "Broken code deploy"
      steps:
        - action: "Deploy version mit absichtlichem PHP-Fatal-Error"
        - expected: "Health-Check schlägt fehl"
        - verify: "Auto-Rollback triggert, Site innerhalb 120s gesund"

    - name: "DB migration failure"
      steps:
        - action: "Deploy mit fehlschlagendem hook_update_N"
        - expected: "Deployment bricht ab, current unverändert"
        - verify: "Site weiterhin erreichbar, kein Rollback nötig"

    - name: "Config import conflict"
      steps:
        - action: "Deploy mit inkompatibler Config"
        - expected: "drush cim scheitert, Deployment stoppt"
        - verify: "Manueller Rollback-Befehl stellt Site wieder her"

  rollback_plan:
    automatic_triggers:
      - "error_rate > 5% für 2 Minuten"
      - "health_check fails 3x consecutively"
    manual_command: "bash /var/www/aeo-hub-v2/scripts/rollback.sh"

  abort_criteria:
    - "Datenverlust festgestellt"
    - "Rollback-Script selbst fehlerhaft"
    - "Echter Incident parallel"
```

### 8.4 CI-integrierter Rollback-Test

```yaml
# .github/workflows/rollback-test.yml
rollback-smoke-test:
  runs-on: staging
  steps:
    - name: Record pre-deploy state
      run: |
        echo "CURRENT=$(readlink /var/www/aeo-hub-v2/current)" >> $GITHUB_ENV
    - name: Deploy test version
      run: bash scripts/deploy.sh
    - name: Verify new version deployed
      run: |
        NEW=$(readlink /var/www/aeo-hub-v2/current)
        [[ "$NEW" != "$CURRENT" ]] || exit 1
    - name: Execute rollback
      run: bash scripts/rollback.sh
    - name: Verify rolled back to original
      run: |
        ROLLED=$(readlink /var/www/aeo-hub-v2/current)
        [[ "$ROLLED" == "$CURRENT" ]] || exit 1
    - name: Health check
      run: curl -sf -o /dev/null https://staging.example.com/health
```

---

## 9. Rollback-Entscheidungsmatrix

```
                    ┌─────────────────────────────────┐
                    │ Fehler nach Deployment erkannt   │
                    └───────────────┬─────────────────┘
                                    │
                    ┌───────────────▼─────────────────┐
                    │ Ist die Ursache klar das        │
                    │ Deployment? (nicht extern/Infra) │
                    └───────────────┬─────────────────┘
                                    │
              ┌─────────────────────┼─────────────────────┐
              │ NEIN                │                     │ JA
              ▼                     │                     ▼
    ┌──────────────────┐            │       ┌──────────────────────────┐
    │ Diagnostizieren,  │            │       │ Schweregrad bestimmen    │
    │ nicht rollbacken  │            │       └────────────┬─────────────┘
    └──────────────────┘            │                      │
                                    │       ┌──────────────┼──────────────┐
                                    │       │ KRITISCH      │              │ MODERAT
                                    │       ▼               │              ▼
                                    │  ┌──────────────┐     │    ┌────────────────────┐
                                    │  │ Auto-Rollback │     │    │ Manuelles Rollback  │
                                    │  │ (wenn Kriterien│    │    │ prüfen:             │
                                    │  │ erfüllt sind)  │     │    │ - DB-Änderungen?    │
                                    │  └──────┬───────┘     │    │ - Partial möglich?   │
                                    │         │             │    │ - Feature Flag?      │
                                    │         ▼             │    └────────┬───────────┘
                                    │  ┌──────────────┐     │             │
                                    │  │ SOFORT:       │     │             ▼
                                    │  │ Symlink Swap  │     │    ┌────────────────────┐
                                    │  │ + DB-Restore  │     │    │ Entscheiden:        │
                                    │  │ + Cache Clear │     │    │ Code-only / Config / │
                                    │  │ + Health Check│     │    │ Full DB-Restore      │
                                    │  └──────────────┘     │    └────────┬───────────┘
                                    │                       │             │
                                    └───────────────────────┴─────────────┘
                                                      │
                                          ┌───────────▼───────────┐
                                          │ Rollback ausführen     │
                                          │ (siehe 6-Schritt-      │
                                          │  Prozedur)             │
                                          └───────────┬───────────┘
                                                      │
                                          ┌───────────▼───────────┐
                                          │ Health-Check nach     │
                                          │ Rollback              │
                                          └───────────┬───────────┘
                                                      │
                                    ┌─────────────────┼─────────────────┐
                                    ▼                 ▼                  ▼
                              ┌──────────┐    ┌──────────────┐   ┌──────────┐
                              │ SUCCESS  │    │ FEHLGESCHL.  │   │ TIMEOUT  │
                              │ → Log    │    │ → Eskalieren │   │ → Manuell│
                              │ → Audit  │    │ → Manuell    │   │ → On-Call│
                              └──────────┘    └──────────────┘   └──────────┘
```

---

## 10. Rollback-Prozedur als Flussdiagramm (ASCII)

```
START: Rollback angefordert
│
├─► [1] Maintenance Mode aktivieren
│   └─ Fehler? → weiter (ignorieren)
│
├─► [2] Forensik-Backup des IST-Zustands
│   ├─ DB-Dump erstellen
│   ├─ BAD_RELEASE im aktuellen Release anlegen
│   └─ Fehler? → warnen, weiter
│
├─► [3] Rollback-Ziel ermitteln
│   ├─ .releases/PREVIOUS existiert? ──── JA ──► Ziel = PREVIOUS
│   │                                          │
│   ├─ .releases/CURRENT existiert? ──── JA ──► Ziel = CURRENT
│   │                                          │
│   └─ Fallback: ls -t releases/              │
│       ├─ BAD_RELEASE überspringen           │
│       └─ Zweitneuestes wählen ──────────────┘
│       └─ Kein Ziel? → ABBRUCH
│
├─► [4] Entscheidung: DB-Restore nötig?
│   ├─ Deployment hatte DB-Änderungen? ── JA ──► Pre-Deploy-Dump einspielen
│   │   ├─ Backup gefunden? ── NEIN ──► WARNUNG, ohne DB weitermachen
│   │   └─ Backup gefunden? ── JA  ──► drush sql:drop && drush sql:cli
│   │
│   └─ Keine DB-Änderungen? ────────── NEIN ─► DB unverändert lassen
│
├─► [5] Symlink atomar zurücksetzen
│   ├─ ln -sfn $RELEASES_DIR/$TARGET current.new
│   └─ mv -T current.new current
│       └─ Fehler? → ABBRUCH
│
├─► [6] Fehlgeschlagenes Release markieren
│   └─ echo "timestamp user" > $FAILED/BAD_RELEASE
│
├─► [7] Cache-Rebuild
│   └─ drush cr
│       └─ Fehler? → ABBRUCH
│
├─► [8] Maintenance Mode deaktivieren
│   └─ drush sset system.maintenance_mode FALSE
│
├─► [9] Health-Check
│   ├─ curl /health → 200? ── JA ──► ERFOLG
│   │                              │
│   └─ curl /health → nicht 200 ──┤
│                                  ▼
│                          Health-Check FEHLGESCHLAGEN
│                          ├─ Manuell eingreifen
│                          └─ On-Call eskalieren
│
└─► ENDE: Site läuft auf Ziel-Release
```

---

## 11. Quellenverzeichnis

1. **Capistrano: Rollbacks (offizielle Dokumentation)**
   https://capistranorb.com/documentation/getting-started/rollbacks/
   → Symlink-basierte Rollback-Mechanik, deploy:reverting, deploy:finishing_rollback, ROLLBACK_RELEASE

2. **Capistrano: Structure (offizielle Dokumentation)**
   https://capistranorb.com/documentation/getting-started/structure/
   → Verzeichnisstruktur: releases/, current-Symlink, shared/, revisions.log

3. **DORA: Software Delivery Performance Metrics (offizielle Seite)**
   https://dora.dev/guides/dora-metrics/
   → Change Failure Rate, Failed Deployment Recovery Time, Performance Bands

4. **DORA: A History of DORA's Software Delivery Metrics**
   https://dora.dev/insights/dora-metrics-history/
   → MTTR → Failed Deployment Recovery Time, 2024: 5 Metriken, CFR als Rework-Proxy

5. **Sourcegraph: Change Failure Rate Guide 2026**
   https://sourcegraph.com/blog/change-failure-rate
   → CFR-Definition, Benchmarks, CFR+MTTR zusammen lesen, 2024 DORA Report Anomalie

6. **DevOps AI Toolkit: Automated Rollback Strategies for Safe Deploys**
   https://devopsaitoolkit.com/blog/automated-rollback-strategies-for-safe-deploys/
   → Auto-Rollback-Trigger, Sustained Breach, Flapping-Prevention, irreversible Migrations

7. **AWS Well-Architected: OPS06-BP04 Automate Testing and Rollback**
   https://docs.aws.amazon.com/wellarchitected/latest/framework/ops_mit_deploy_risks_auto_testing_and_rollback.html
   → Automatisierte Test- und Rollback-Strategien, CI/CD-Integration

8. **Wemazu: Rolling Back Is Not Rolling Forward**
   https://wemazu.com/blog/rollback-is-not-rollforward
   → Rollback ≠ Redeploy, CI-Unabhängigkeit, 5 Releases aufbewahren, 2-Deploy-Schema-Migration

9. **Wemazu: Atomic Symlink Deploys, Step by Step**
   https://wemazu.com/blog/atomic-symlink-deploys
   → `mv -T` für atomaren Symlink-Swap, Rollback in einer Zeile, Permissions Trap

10. **Deployer: Rollback Recipe (BAD_RELEASE-Pattern)**
    https://deployer.org/docs/8.x/recipe/deploy/rollback
    → BAD_RELEASE-Marker, rollback_candidate, releases_log

11. **CERC/s4occ: Deploy mit CURRENT/PREVIOUS-Anker-Dateien**
    https://ngci.encs.concordia.ca/gitea/CERC/s4occ/commit/0eaef80bde18bf8a2e0e8bf91ccd6fa688ee53db
    → CURRENT/PREVIOUS nur nach Health-Check schreiben, UNPACKED-Tracking

12. **Reintech: Rolling Back Deployments with Capistrano – Best Practices**
    https://reintech.io/blog/rolling-back-deployments-capistrano-best-practices
    → Rollback-Prozedur, Health-Check-Validierung, DB-Migration-Rollback, Post-Mortem

13. **Bounteous: How to Automate Drupal Deployments with Rollback**
    https://bounteous.com/insights/2020/03/11/automate-drupal-deployments/
    → Drupal-spezifisch: Maintenance Mode, Pre-Deploy-DB-Backup, Restore Point

14. **Drupal Sun: Recipes for Automated Drupal Deployment and Rollback (2024)**
    https://drupalsun.com/2024/06/03/recipes-automated-drupal-deployment-and-rollback
    → „Always Restore the Database", Restore-Point-Identifikation, Cache-Strategien

15. **Acquia: Rolling Back Production Deploys**
    https://docs.acquia.com/acquia-cloud-platform/help/93256-rolling-back-production-deploys
    → Code-only vs. Code+DB-Rollback, Datenverlust-Risiko

16. **OneNoughtOne: Deployment Strategies – Rollback**
    https://onenoughtone.com/learning-path/system-design-hld/learning/deployment-strategies/5
    → Layer-spezifische Rollback-Matrix, Rollback Decision Framework, DB-Rollback-Typen

17. **Harness: Database Rollback Strategies in DevOps**
    https://harness.io/harness-devops-academy/database-rollback-strategies-in-devops
    → PITR, Transactional Rollbacks, Roll-Forward, Blue-Green-DB, Best Practices

18. **Drupal.org: Config Trail (Drupal 11 Config Rollback)**
    https://drupal.org/project/config_trail
    → Partial Config Rollback, 5 Strategien, Deployment-safe, Drupal 11 Support

19. **Capistrano Issue #1885: Failed Deploy Removing Previous Releases**
    https://github.com/capistrano/capistrano/issues/1885
    → Gefahr: Auto-Rollback nach fehlgeschlagenem Deploy ohne neue Release-Dir

20. **Capistrano Issue #1907: Cleanup Deleting Good Releases**
    https://github.com/capistrano/capistrano/issues/1907
    → Gefahr: Failed-Deploy-Ordner verdrängen gute Releases bei Cleanup

21. **GitLab: Auto Rollback (offizielle Dokumentation)**
    https://docs.gitlab.com/ci/environments/#auto-rollback
    → GitLab Auto Rollback: Alert-getriggert, Limitations

22. **CircleCI: Rollback a Deployment (offizielle Dokumentation)**
    https://circleci.com/docs/guides/deploy/rollback-a-deployment
    → Custom Rollback Pipeline vs. Workflow Re-run, Automatic Rollback on Validation Failure

23. **Chaos Engineering: Game Day Templates**
    https://github.com/jeffallan/claude-skills/blob/main/skills/chaos-engineer/references/game-days.md
    → Game Day Runbook, Rollback-Plan, Abort Criteria, Post-Mortem

24. **Gremlin: Introduction to GameDays**
    https://gremlin.com/community/tutorials/introduction-to-gamedays
    → Blast Radius, Abort Criteria, Staging vor Production

---

## 12. Zusammenfassung der Kernempfehlungen

1. **Rollback-Ziel**: CURRENT/PREVIOUS-Anker-Dateien (nur nach Health-Check schreiben) + BAD_RELEASE-Marker für fehlgeschlagene Releases
2. **Auto-Rollback**: Nur bei deterministischen Metrik-Triggern (Fehlerrate, Health-Check), sustained breach, max. 1× pro Deploy, NIEMALS über irreversible Migrationen
3. **DB-Backup**: Immer Pre-Deploy-Dump + bei Rollback immer DB restaurieren (Ausnahme: Deployment ohne DB-Änderungen)
4. **Partial Rollback**: Feature-Flags > Config-Trail > Code-only > Full DB-Restore
5. **Rollback-Pfad**: CI-unabhängig machen – Symlink-Swap muss ohne Pipeline funktionieren
6. **Letzte 5 Releases** auf Disk behalten
7. **Rollback-Befehl**: Copy-pasteable, maximal 3 Zeilen, in RUNBOOK.md dokumentiert
8. **Testen**: Game Days in Staging, CI-integrierter Rollback-Smoke-Test