# Zero-/Near-Zero-Downtime-Deployment auf Shared Hosting (World4You)
## Recherche-Ergebnisse | Stand: November 2026

---

## Zero-Downtime-Machbarkeitsskala für Shared Hosting

| Faktor | Machbarkeit | Begründung |
|--------|------------|------------|
| Atomarer Symlink-Switch (`current → releases/TS`) | ✅ **8/10** | `mv -T` ist auf Linux atomar; W4Y erlaubt Symlinks innerhalb des Docroots. Bereits im Projekt via Deployer/Capistrano-Muster etabliert (siehe Skill cicd-pipelines). |
| PHP-FPM Graceful Reload (OPcache-Reset) | ⚠️ **5/10** | `systemctl reload` auf Shared Hosting nicht verfügbar. Ersatz: `opcache_reset()` via HTTP-Endpunkt oder CacheTool. Kein Root-Zugriff für Signal-basierte Reloads. |
| Cache-Warmup (URL-Liste crawlen) | ✅ **10/10** | Einfaches Shell-Script, das Sitemap-URLs per curl abklappert. Keine Server-Rechte nötig. |
| Sessions während Symlink-Switch | ⚠️ **4/10** | PHP-Datei-Sessions (`/tmp`) sind process-lokal und überleben keinen Deploy im Release-Verzeichnis. Redis nicht verfügbar auf W4Y-Shared. Lösung: `shared/` Verzeichnis für Session-Speicher. |
| Datei-Uploads während Symlink-Switch | ✅ **9/10** | Bereits gelöst: `shared/pub/` als persistentes Verzeichnis außerhalb von `releases/`. |
| CDN/Edge-Caching als Downtime-Puffer | ✅ **9/10** | Cloudflare Free/Pro mit `stale-while-revalidate` und langen Edge-TTLs. Keine Server-Rechte nötig, nur DNS-Kontrolle. |
| Drupal Config-Import während Live-Traffic | ⚠️ **6/10** | `drush deploy` kann vor dem Symlink-Switch laufen (DB-Änderungen sind sofort aktiv, aber Code ist noch alt). Vorwärtskompatible Update-Hooks nötig. |
| Blackbox-Downtime-Messung | ✅ **10/10** | UptimeRobot (kostenlos), Prometheus Blackbox Exporter (self-hosted auf günstigem externem VPS) oder HetrixTools. Extern, unabhängig vom W4Y-Server. |
| **GESAMT** | **~7/10** | Near-Zero-Downtime ist auf Shared Hosting erreichbar, aber nicht perfekt. Die kritische Lücke ist PHP-FPM-OPcache-Reset ohne Root. |

---

## Konkrete OPcache/Cache-Warmup-Strategie für W4Y

### 1. OPcache-Konfiguration (via `.user.ini` oder PHP-Selector)
```ini
opcache.enable=1
opcache.memory_consumption=256
opcache.interned_strings_buffer=16
opcache.max_accelerated_files=20000
opcache.validate_timestamps=0       ; KEINE Auto-Revalidierung in Produktion
opcache.revalidate_freq=0
opcache.revalidate_path=1           ; WICHTIG: Erkennt Symlink-Änderungen am Pfad
```

**Warum `revalidate_path=1`?** Bei Symlink-Deployments (`current → releases/20261101-120000`) ändert sich der aufgelöste Pfad. Ohne `revalidate_path` cached OPcache den alten Realpath und ignoriert den neuen Symlink — selbst wenn `validate_timestamps=1` ist. Mit `revalidate_path=1` wird bei jedem Request der Pfad aufgelöst.

**OPcache-Reset ohne Root:**
1. **CacheTool** (https://github.com/gordalina/cachetool) — Läuft über FastCGI-Socket, kein Root nötig:
   ```bash
   php cachetool.phar opcache:reset --fcgi=/path/to/php-fpm.sock
   ```
2. **Fallback: HTTP-Endpoint** — `opcache_reset()` in geschütztem Script:
   ```php
   <?php
   if ($_GET['token'] === getenv('OPCACHE_RESET_TOKEN')) {
       opcache_reset();
       clearstatcache(true);
       echo "OK";
   }
   ```

### 2. Realpath-Cache-Tuning
```ini
realpath_cache_size = 4096K        ; Standard ab PHP 7.2, ausreichend für Drupal
realpath_cache_ttl = 120           ; Default. Bei Symlink-Deployments OK — Worker werden ohnehin recycled
```

### 3. Cache-Warmup-Skript (Post-Deploy)
```bash
#!/bin/bash
# Läuft NACH Symlink-Switch und OPcache-Reset
SITEMAP="https://www.example.com/sitemap.xml"
# URLs aus Sitemap extrahieren und crawlen
curl -s "$SITEMAP" | grep -oP '<loc>\K[^<]+' | while read url; do
    curl -s -o /dev/null -w "%{http_code} %{url_effective}\n" "$url"
    sleep 0.1  # Sanftes Anwärmen, nicht überlasten
done
# Oder via Drush
./vendor/bin/drush lscache:warmup example.com  # Wenn LiteSpeed
```

### 4. Deploy-Ablauf
```
1. rsync/scp Code in releases/<timestamp>/
2. Symlinks in shared/ setzen (pub/, settings.local.php, .env)
3. composer install --no-dev --optimize-autoloader (im neuen Release)
4. drush updb -y && drush cim -y (DB + Config, Code ist noch alt = Vorwärtskompatibel!)
5. mv -T releases/<timestamp> current  (ATOMARER Symlink-Switch)
6. php cachetool.phar opcache:reset (OPcache leeren)
7. Cache-Warmup-Skript ausführen
8. Smoke-Tests (curl auf kritische URLs)
```

### 5. CDN/Downtime-Puffer (Cloudflare)
```yaml
# Drupal settings.php
$settings['reverse_proxy'] = TRUE;
$settings['reverse_proxy_addresses'] = ['_CLOUDFLARE_IPS_'];

# Cloudflare Cache Rule
Edge Cache TTL: 1 Monat
Browser Cache TTL: "Respect existing headers"
Cache Level: "Cache Everything"
Bypass Cache on Cookie: "SSESS.*|SESS.*|NO_CACHE"

# Drupal
$config['system.performance']['cache']['page']['max_age'] = 3600;  # Browser: 1h
```

**`stale-while-revalidate`** über Origin-Header oder Cloudflare-Worker setzen. Damit liefert Cloudflare bei Origin-Ausfall (z.B. während Deploy) weiterhin gecachte Seiten aus.

---

## Quellenverzeichnis (nummeriert)

1. **Drupal Maintenance Mode vs. Forward-Fix** — Jacob Rockowitz (2025)
   https://www.jrockowitz.com/blog/deployment-with-minimal-downtime
   > Analysiert, wann Wartungsmodus wirklich nötig ist und wann Forward-Fix (DB-Änderungen vor Code-Switch) ausreicht. Read-only-Modus als Alternative zum vollen Maintenance-Mode.

2. **Drupal Zero-Downtime Deployment mit Atomarem Symlink** — DeployManage (Oktober 2026)
   https://deploymanage.com/drupal-deployment
   > Vollständige Referenzarchitektur: `releases/<ts>/`, `current`-Symlink, `shared/`-Verzeichnis, `drush deploy` im neuen Release VOR dem Symlink-Switch. Behandelt `sites/default/files`, Composer, OPcache.

3. **PHP OPcache Production-Konfiguration (Deploy-Aware)** — Stack Harbor Knowledge Base
   https://stackharbor.com/en/knowledge-base/php-opcache-config/
   > Deployment-Dimension von OPcache: `validate_timestamps=0` vs. `revalidate_freq`. Symlink-Switch + `opcache.revalidate_path=1`. Reset über `opcache_reset()` oder FPM-Reload. Cache-Warmup nach Reset.

4. **PHP-FPM Graceful Reload und Zero-Downtime Restarts** — Stack Harbor Knowledge Base
   https://stackharbor.com/en/knowledge-base/php-fpm-graceful-reload/
   > SIGUSR2 vs. SIGTERM vs. SIGQUIT. Graceful Reload ersetzt Worker ohne Socket zu schließen. Kein Request-Verlust wenn korrekt konfiguriert. OPcache persistiert über Reload (kann Stale-Code verursachen).

5. **PHP OpCache Configuration for Production: 2026 Guide** — Kokil Thapa (September 2026)
   https://kokil.com.np/blog/php-opcache-configuration-for-production
   > Praktischer Guide mit Produktions-Settings, Memory-Sizing, Deploy-Pipeline-Integration. `validate_timestamps=0` + reload nach Deploy. CacheTool als Root-lose Alternative zum FPM-Reload.

6. **PHP-FPM OPcache Cold Start: CPU Stampede After Deploy** — Netdata (2025/2026)
   https://www.netdata.cloud/guides/php-fpm/php-fpm-opcache-cold-start
   > Cold-Start-Problem nach OPcache-Reset: CPU-Spitze, Latenz-Anstieg. Rolling Deploys, Pre-Warm-Script, OPcache-Sizing gegen OOM-Restarts. Unterdrückung von CPU-Alerts während Warmup-Fenster.

7. **PHP Realpath Cache und Symlink-Deployments** — Tideways / Benjamin Eberlei
   https://tideways.io/profiler/blog/how-does-the-php-realpath-cache-work-and-how-to-configure-it
   > Der oft übersehene Realpath-Cache. Funktionsweise auf Process-Ebene (nicht Shared Memory). Bei Symlink-Deployments doppelte Einträge = halbe Kapazität. Tuning: `realpath_cache_size` und `realpath_cache_ttl`.

8. **Drupal + Cloudflare Caching: Long Edge TTLs, Safe Purging** — Alaa Haddad (Oktober 2026)
   https://alaahaddad.com/blog/cloudflare-purge/drupal-cloudflare-purge-and-long-cache-ttls-how-they-work-together
   > Trennung von Browser- und Edge-Cache: `max-age` (Browser) kurz, Edge-TTL lang + Purge bei Content-Änderung. `s-maxage` für CDN-only TTLs. `cloudflare_purge` Modul (Drupal 10/11/12). Cache-Tag-basierte Invalidierung.

9. **Cloudflare Cache: Invalidate, Stale-While-Revalidate, Stale-If-Error** — Cloudflare Docs (2026)
   https://developers.cloudflare.com/cache/guides/invalidate-cache/
   https://developers.cloudflare.com/cache/concepts/revalidation/
   > `stale-while-revalidate`: Stale Content ausliefern während Hintergrund-Refresh. `stale-if-error`: Stale Content bei Origin-Fehlern (Deploy-Fenster!). Asynchrone Revalidierung. `s-maxage` deaktiviert beides — Vorsicht bei Kombination.

10. **Atomic Symlink Deployments auf Single VPS** — DeployHQ
    https://www.deployhq.com/blog/what-s-the-easiest-way-to-set-up-zero-downtime-deployments
    > Kanonisches Muster: `releases/`, `shared/`, `current`-Symlink, `mv -T` für atomaren Switch. Checkliste: Sessions in Redis, Uploads in `shared/`, Logs nach stdout. Zustandslosigkeit als Voraussetzung.

11. **Blackbox Monitoring vs. Whitebox: Was Downtime wirklich misst** — Hostiserver (2026)
    https://hostiserver.com/community/articles/blackbox-monitoring-vs-whitebox
    > Externes Monitoring (Blackbox) erfasst DNS/CDN/Netzwerk-Ausfälle, die interne Metriken nicht sehen. Prometheus Blackbox Exporter, UptimeRobot, Gatus. Hybrid-Ansatz: Self-hosted + SaaS-Fallback. "Three in a row"-Regel gegen False Positives.

12. **Synthetic Checks: Blackbox Monitoring That Catches What Metrics Miss** — FuryBee Infra
    https://infra.furybee.org/articles/blackbox-monitoring-synthetic-checks
    > Blackbox-Probes von außerhalb des Failure-Domains. Assert auf Content (nicht nur Status-Code). TLS-Expiry-Monitoring. Kombination mit Whitebox-Metriken für Root-Cause-Analyse.

13. **Drush Deploy Command: Canonical Drupal Deployment Sequence** — Drush Docs
    https://www.drush.org/latest/deploycommand/
    > `drush deploy` = `updb` + `cim` + `cr` + Deploy-Hooks in korrekter Reihenfolge. Standardisierte Deploy-Sequenz. Fallback auf Einzel-Commands wenn mehr Kontrolle nötig.

---

## Zusammenfassung für W4Y-Shared-Hosting

**Was auf W4Y funktioniert:**
- Atomarer Symlink-Switch (`mv -T`): ✅ (innerhalb `~/web/`)
- Datei-Uploads via `shared/pub/`: ✅ (bereits etabliert)
- Cache-Warmup per URL-Crawl: ✅ (kein Root nötig)
- CDN-Puffer (Cloudflare): ✅ (DNS-Kontrolle ausreichend)
- Blackbox-Monitoring: ✅ (externer Service)
- `opcache.revalidate_path=1`: ✅ (via `.user.ini` oder PHP-Selector)

**Was auf W4Y eingeschränkt/nicht funktioniert:**
- `systemctl reload php-fpm`: ❌ (kein Root). Ersatz: CacheTool oder HTTP-Endpoint
- Redis für Sessions: ❌. Ersatz: PHP-Datei-Sessions in `shared/`
- PHP-FPM-Pool-Kontrolle: ❌ (Shared Pool). Keine `ondemand`/`dynamic`-Wahl

**Empfohlene Strategie:** Near-Zero-Downtime (~1-2s Wahrnehmbar, keine 503). Der Symlink-Switch selbst ist atomar, die verbleibende Lücke ist das OPcache-Warmup-Fenster (erste Requests nach Reset sind langsamer, aber nie Fehler). CDN puffert die Warmup-Phase.