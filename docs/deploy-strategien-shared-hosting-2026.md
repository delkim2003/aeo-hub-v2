# Deploy-Strategien für PHP-Monolithen auf Shared Hosting (World4You)
## Recherche-Bericht — Stand November 2026

> **Rahmenbedingungen:** Drupal 11 auf World4You-Shared-Hosting: Apache/PHP-FPM, KEIN Root, KEIN systemd, KEIN Docker/K8s, KEIN Loadbalancer, Shared Filesystem, SSH-Zugang eingeschränkt, keine eigenen PHP-FPM-Pools konfigurierbar.

---

## 1. Bewertungsmatrix: Umsetzbarkeit auf Shared Hosting (0–5)

| Strategie | Umsetzbarkeit | Begründung |
|---|---|---|
| **Symlink-Atomic-Deploy** (`releases/`, `current`, `shared`) | **5/5** | Goldstandard. Benötigt nur SSH + `ln`/`mv`. Kein Root, kein systemd. Webroot zeigt dauerhaft auf `current`-Symlink. Rollback = Symlink zurück + OPcache-Reset. |
| **Feature Flags (Canary-Ersatz)** | **5/5** | Rein im App-Code. Drupal-Modul `feature_toggle` existiert. Keine Infrastruktur-Änderung nötig. Ersetzt infrastrukturbasiertes Canary vollständig. |
| **.htaccess-Wartungsmodus** | **4/5** | RewriteRule auf Maintenance-Page, per Datei-Flag (`maintenance.enable`) schaltbar. Funktioniert, aber nicht als Traffic-Umschalter zwischen zwei Versionen geeignet. |
| **Rolling Deploy (Symlink-basiert)** | **3/5** | Ohne Loadbalancer kein echtes Rolling. Aber: Symlink-Swap + OPcache-Revalidate simuliert atomaren Wechsel. Alte Requests laufen auf altem Inode weiter. |
| **Blue-Green (voll)** | **1/5** | Braucht zwei separate PHP-FPM-Pools auf eigenen Ports + nginx-Upstream-Switch. Auf Shared Hosting nicht möglich: keine eigenen Pools, kein nginx-Reload. |
| **Canary (infrastrukturbasiert)** | **0/5** | Prozentuale Traffic-Aufteilung zwischen zwei Versionen braucht Loadbalancer/Service-Mesh. Auf Shared Hosting nicht umsetzbar. |
| **Shadow/Parallel-Run** | **0/5** | Traffic-Mirroring auf zweite App-Instanz braucht Proxy/Loadbalancer-Ebene. Auf Shared Hosting nicht möglich. |

---

## 2. Empfohlene Strategie für World4You/Drupal 11

### Primär: Symlink-Atomic-Deploy + Feature Flags

**Verzeichnislayout (einmalig anlegen):**
```
~/web/
├── releases/
│   ├── 20261101-143022/
│   └── 20261101-150510/
├── shared/
│   ├── sites/default/files/      (Uploads, persistent)
│   └── sites/default/settings.local.php
└── current -> releases/20261101-150510/
```

**Deploy-Ablauf (Bash-Skript über SSH):**
```bash
#!/usr/bin/env bash
set -euo pipefail

APP=~/web
REL="$APP/releases/$(date +%Y%m%d-%H%M%S)"
PREV=$(readlink -f "$APP/current" || true)

# 1. Build lokal (composer install --no-dev --optimize-autoloader) und als tar.gz hochladen
mkdir -p "$REL"
tar -xzf /tmp/deploy.tar.gz -C "$REL"

# 2. Shared-Daten verlinken
ln -sfn "$APP/shared/sites/default/files" "$REL/web/sites/default/files"
ln -sfn "$APP/shared/sites/default/settings.local.php" "$REL/web/sites/default/settings.local.php"

# 3. Drush-Operationen im neuen Release
cd "$REL"
../bin/php vendor/bin/drush updb -y
../bin/php vendor/bin/drush cim -y
../bin/php vendor/bin/drush cr

# 4. Atomarer Symlink-Swap (mv -Tf = ein rename()-Syscall, kein Fenster ohne Symlink)
ln -sfn "$REL" "$APP/current.tmp"
mv -Tf "$APP/current.tmp" "$APP/current"

# 5. OPcache-Reset (da kein PHP-FPM-Reload möglich)
# Option A: opcache_reset() per HTTP-Call
curl -fsS "https://www.example.com/opcache-reset.php" || true
# Option B: .user.ini mit validate_timestamps=1 + revalidate_freq=0
#           (PHP pickt das nach max. user_ini.cache_ttl=300s auf)

# 6. Health Check
if ! curl -fsS --max-time 10 "https://www.example.com/" > /dev/null; then
  echo "FAILED — rolling back"
  ln -sfn "$PREV" "$APP/current.tmp" && mv -Tf "$APP/current.tmp" "$APP/current"
  exit 1
fi

# 7. Alte Releases aufräumen (letzte 5 behalten)
ls -1dt "$APP/releases"/*/ | tail -n +6 | xargs -r rm -rf
echo "OK: $REL"
```

### Sekundär: Feature Flags für graduelle Rollouts

Statt infrastrukturbasiertem Canary: **Feature Flags im Drupal-Code**.

**Ansätze:**
- [Drupal Feature Toggle Modul](https://www.drupal.org/project/feature_toggle) + [Twig-Extension](https://www.drupal.org/project/feature_toggle_twig)
- LaunchDarkly-Integration via [drupal/launchdarkly](https://github.com/julienverneaut/launchdarkly-drupal)
- Selbstbau: Config-Entity mit Boolean + `\Drupal::state()` für schnelle Checks

```php
// Beispiel: Prozentuale Canary-Logik ohne externe Dienste
function mymodule_is_canary_user($feature_name, $uid) {
  $rollout = \Drupal::state()->get("canary.{$feature_name}", 0);
  if ($rollout >= 100) return TRUE;
  if ($rollout <= 0) return FALSE;
  return (crc32($uid . $feature_name) % 100) < $rollout;
}
```

**Vorteil:** Feature kann in Sekunden per Admin-UI/Drush auf 0% zurückgedreht werden — ohne Deploy, ohne Symlink-Swap, ohne OPcache-Reset.

---

## 3. OPcache auf Shared Hosting: Das Kernproblem

Ohne `systemctl reload php-fpm` (kein Root) bleibt OPcache nach Symlink-Swap auf altem Code. Lösungen:

| Methode | Bewertung | Details |
|---|---|---|
| **`.user.ini`** mit `validate_timestamps=1`, `revalidate_freq=0` | ⭐⭐⭐⭐⭐ Empfohlen | PHP prüft mtime bei jedem Request. Overhead: ~100µs/Request. Datei wird nach max. 300s (`user_ini.cache_ttl`) erkannt. |
| **`opcache_reset()` per HTTP** | ⭐⭐⭐⭐ | PHP-Skript im Webroot, per curl nach Deploy aufgerufen. Sicherheitshalber mit Secret schützen und danach löschen. |
| **cachetool mit `--web` Adapter** | ⭐⭐⭐ | Funktioniert ohne FastCGI-Socket-Zugriff, aber teilweise race conditions beim Symlink-Swap. |
| **`opcache_invalidate()` per Cron** | ⭐⭐ | Funktion auf Shared Hosting oft in `disable_functions`. |

**Empfohlene `.user.ini` im Webroot (`~/web/current/web/.user.ini`):**
```ini
opcache.validate_timestamps=1
opcache.revalidate_freq=0
```

---

## 4. .htaccess-Muster für Traffic-Umschaltung

### 4.1 Maintenance-Mode (Datei-Flag-gesteuert)
```apache
<IfModule mod_rewrite.c>
  RewriteEngine On
  RewriteCond %{REMOTE_ADDR} !^123\.123\.123\.123$
  RewriteCond %{DOCUMENT_ROOT}/maintenance.enable -f
  RewriteCond %{REQUEST_URI} !^/maintenance\.html$
  RewriteCond %{REQUEST_URI} !\.(css|js|png|jpg|gif|svg|ico)$
  RewriteRule ^.*$ /maintenance.html [R=503,L]
</IfModule>
ErrorDocument 503 /maintenance.html
```
- Maintenance AN: `touch maintenance.enable`
- Maintenance AUS: `rm maintenance.enable`

### 4.2 Document-Root-Umschaltung per Symlink (Apache-seitig)
Apache folgt Symlinks, wenn `Options +FollowSymLinks` oder `+SymLinksIfOwnerMatch` gesetzt ist. Document Root des VirtualHost zeigt auf `~/web/current/web`. Umschaltung = Symlink-Update im Filesystem.

**World4You-spezifisch prüfen:** Manche Shared Hoster blocken Symlinks außerhalb des User-Bereichs (`SymLinksIfOwnerMatch` erforderlich, siehe METANET-Help-Center-Quelle unten).

### 4.3 RewriteRule auf alternative Version (nicht empfohlen)
```apache
# RewriteRule leitet ALLE Requests auf ein Unterverzeichnis
# Dies ist KEIN sauberes Blue-Green, nur ein Workaround
RewriteRule ^(.*)$ /green/$1 [L]
```
Nachteile: CSS/JS-Pfade brechen, Drupal-Routing erwartet korrekte Base-URL.

---

## 5. Shared-Hosting-Constraints im Detail

| Constraint | Auswirkung | Workaround |
|---|---|---|
| **Kein Root** | Kein `systemctl`, kein `nginx -s reload`, kein `crontab -e` | Hoster-Cron-Job-UI, `.user.ini`, `opcache_reset()` per HTTP |
| **Kein systemd** | Keine eigenen Services/Worker | Cron-basierte Queue-Verarbeitung, Drupal Cron über Hoster-Cron |
| **Kein Docker** | Keine isolierten Environments | `releases/`-Verzeichnis-Struktur als Isolation |
| **Shared Filesystem** | OPcache, realpath-Cache thread-lokal. `cachetool --fcgi` nicht nutzbar | `.user.ini` + HTTP-basierter OPcache-Reset |
| **Keine eigenen PHP-FPM-Pools** | Kein Blue-Green auf Prozess-Ebene | Symlink-Atomic-Deploy als Ersatz |
| **`disable_functions`** | `exec`, `system`, `proc_open` etc. gesperrt | Reine PHP/Drush-Logik, kein Shell-Workaround nötig |
| **opcache-Freigabe** | PHP-FPM-Reload löscht OPcache ALLER Kunden → Hoster macht das selten | `validate_timestamps=1` vermeidet manuellen Reset |
| **MySQL 5.7 (PROD)** | Kein `RENAME COLUMN` atomic, eingeschränkte JSON-Funktionen | Additive Migrationen: erst Spalte hinzufügen, backfill, dann alte Spalte droppen (3 Deploys) |

---

## 6. Quellenverzeichnis

1. **Blue-Green auf 5€-VPS (nginx upstream switch)**  
   https://wemazu.com/blog/blue-green-on-5-euro-vps  
   → Zeigt, dass Blue-Green `systemd` + eigene PHP-FPM-Pools + `nginx reload` braucht — auf Shared Hosting nicht möglich.

2. **Blue-Green Deployments for PHP Without Downtime (Medium, Okt 2025)**  
   https://medium.com/@annxsa/blue-green-deployments-for-php-without-downtime-b26e0db9d9ab  
   → PHP-spezifische Blue-Green-Patterns: Sessions, OPcache, DB-Migrationen.

3. **Canary Releases: Practical Guide with PHP, Nginx, and Feature Flags (DeployHQ)**  
   https://www.deployhq.com/blog/smoother-deployments-with-canary-releases-a-code-centric-approach  
   → PHP-Feature-Flag-Code für prozentuale Rollouts ohne Service Mesh. Vergleich Canary/Blue-Green/Rolling/Big-Bang.

4. **Don't branch, use feature toggles (Oliver Davies, Drupal)**  
   https://www.oliverdavies.uk/blog/toggles  
   → Drupal `feature_toggle`-Modul + Twig-Extension. Trennung von Deploy und Release.

5. **Zero-Downtime Deploys on a Single VPS (AhsanLab, Aug 2026)**  
   https://tech.ahsanlab.me/posts/zero-downtime-deploys-on-a-single-vps-no-kubernetes  
   → Vollständiges Deploy-Skript mit `mv -Tf`-Symlink-Swap, OPcache-Reload, additiven Migrationen, Rollback.

6. **The Atomic Symlink Swap (Deployer Blog, Mai 2026)**  
   https://deployer.org/blog/atomic-symlinks  
   → Technische Tiefe: `rename(2)`-Syscall, warum `ln -sfn` nicht atomar ist. Deployer-Interna.

7. **Zero-Downtime Deployment for PHP (Jelastic, Rasmus Lerdorf/etsy)**  
   https://docs.jelastic.com/php-zero-downtime-deploy  
   → `mod_realdoc`-Modul für Apache, `RealpathEvery`-Parameter. Die Etsy-Methode.

8. **Zero Downtime Deployments using PHP-FPM and nginx (Rocketeers)**  
   https://rocketeersapp.com/zero-downtime-php-deployments  
   → `mv -Tf deployment current` als atomarer Symlink-Swap ohne Reload.

9. **Drupal Deployment auf Shared Hosting (DrupalOdyssey)**  
   https://drupalodyssey.com/blog/devops/automate-and-simplify-your-drupal-workflow-bash-scripts-shared-hosting  
   → Praxis-Skript: Maintenance-Mode → Git Pull → Composer → Drush updb/cim/cr. SSH-basiert.

10. **Drupal Hosting: What Actually Runs Drupal Well (mecanik.dev)**  
    https://mecanik.dev/en/posts/drupal-hosting  
    → Constraints-Analyse: OPcache-Sharing, kein Shell, kein Redis, Memory-Limits. Shared Hosting = falsche Form für Drupal.

11. **Drupal Hosting Guide: Composer, Settings, OPcache (RE:NODE, 2025)**  
    https://renode.space/blog/drupal-hosting-guide  
    → Build lokal, Upload als ZIP. Webroot-Konfiguration. OPcache-Tuning.

12. **OPcache auf Shared Hosting: Warum Änderungen unsichtbar bleiben (Dzmitry Siarbun)**  
    https://dimaserbun.ru/en/blog/opcache-na-shared-praviki-ne-vidny/  
    → `.user.ini`-Fix für `validate_timestamps`/`revalidate_freq`. `user_ini.cache_ttl`-Einschränkung.

13. **Blue-Green Deployment Guide (StackPractices, 2025)**  
    https://stackpractices.com/guides/blue-green-deployment-guide  
    → Architektur-Übersicht: Traffic-Switch-Strategien, DB-Kompatibilität, Warm-up.

14. **Flush PHP Opcache: Methodenvergleich (ZenoCloud)**  
    https://zenocloud.io/blog/flush-php-opcache/  
    → `opcache_reset()` per HTTP vs. CLI vs. `cachetool --fcgi` vs. PHP-FPM-Reload.

15. **Blocking of Symlinks Outside User Area (METANET Help-Center)**  
    https://dgr-metanet.zendesk.com/hc/en-us/articles/43357390828433-Blocking-of-Symlinks-Outside-the-User-Area  
    → Shared-Hosting-Symlink-Restriktion: `SymLinksIfOwnerMatch` statt `FollowSymlinks`.

16. **Shared-Hosting-Deploy-Kit: Deployment ohne SSH, curl, exec (GitHub/netzhandwerker)**  
    https://github.com/netzhandwerker/shared-hosting-deploy-kit  
    → Single-File-PHP-Gateway für Deployments auf minimalsten Shared-Hostern. SHA-256-Optimistic-Locking.

17. **Deployer Common Recipe: `deploy:symlink`, `shared_dirs`, `writable_mode`**  
    https://deployer.org/docs/8.x/recipe/common  
    → Referenz-Implementierung des Release-Patterns in PHP. `use_atomic_symlink`-Option.

---

## 7. Zusammenfassung der Kern-Empfehlung

1. **`releases/`-`shared/`-`current`-Struktur** als Fundament (eine Stunde Aufbau, lebenslang Rollback in <2 Sekunden).
2. **Build lokal, deploy als tar.gz** — Composer läuft nicht auf PROD (PHP-CLI 7.2).
3. **`.user.ini`** mit `validate_timestamps=1` + `revalidate_freq=0` im Webroot für OPcache.
4. **Feature Flags** (`feature_toggle`-Modul) für risikoarme graduelle Rollouts.
5. **Additive Datenbank-Migrationen** (niemals `RENAME COLUMN` in einem Deploy).
6. **Health Check + Auto-Rollback** nach jedem Symlink-Swap.
7. **Maintenance-Mode per `.htaccess`**-Datei-Flag für planbare Downtime (DB-Schema-Upgrades).

**Begründung gegen Blue-Green/Canary auf Infrastrukturebene:** World4You erlaubt keine eigenen PHP-FPM-Pools, kein `systemctl reload`, keinen nginx-Upstream-Switch. Diese Strategien sind auf VPS/Cloud designed und auf Shared Hosting nicht abbildbar. Feature Flags im App-Code ersetzen infrastrukturbasiertes Canary vollständig und sind die einzig praktikable Alternative.