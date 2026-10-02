# ONBOARDING → WORLD4YOU — Migrationsplan AEO Hub 2
> Stand 02.10.2026 (Nachmittag, nach Server-Check) | Auftrag Philipp: „AEO Hub 2 auf den World4You-Server migrieren/installieren"

## 1. ENTSCHEIDUNG (02.10., Philipp)
**Ziel = bestehendes World4you-Webhosting (Konto 50172250) — KEIN vServer nötig.** Begründung: SSH ist am Webhosting vorhanden (world4you-FAQ + Praxis bewiesen) → drush/composer/cron laufen. Der frühere Shared-Hosting-Vorbehalt galt nur Paketen ohne SSH.

## 2. QUELLE (alt → neu)
- **Quelle:** Test-Instanz Optiplex (100.93.250.103) + Prod Hetzner CX32 — Drupal 11.4.7, PHP 8.5.4
- **Daten:** DB 42,8 MB, Files = web/modules/custom (12 Module) + themes + config/sync; Backup gezogen: `/mnt/projekte/vault/02_SYSTEM/BACKUPS/aeo-hub-v2/aeo-hub-v2-{db,files}-20261002_0825.*`
- **Ziel:** World4you Webhosting, Server `www94.world4you.com` (81.19.145.164), SSH-User `ftp9715480`, HOME `/home/.sites/660/site9715480`

## 3. SERVER-FAKTEN (gemessen 02.10. via SSH)
- **Docroot:** `web/` (enthält `stats/` + Zielordner `watercrafthub/` — am 30.08. angelegt, LEER = unser Deploy-Ziel)
- **PHP:** CLI-Default 7.2/7.3 (`php`/`php7` = nativ) — ABER **php83 / php84 (8.4.25, Aug 2026) / php85 vorhanden** → Drupal 11 (≥8.3) ✅
- **Web-PHP-Version** wird im world4you-Panel gesetzt (CloudLinux PHP-Selector; `~/.cl.selector/defaults.cfg`: aktuell `php=native` = 7.3!). ⚠️ **MUSS auf 8.4** (Panel-Aktion). `selectorctl` nicht verfügbar (kein root).
- **php.ini** im Home = root-owned, NICHT editierbar → Drupal-Settings über `~/.cl.selector/alt_php.ini` (existiert noch nicht → anlegen: memory_limit=512M, upload_max_filesize=64M, max_execution_time=120)
- **Tools:** `git` ✅ `rsync` ✅ `composer` ❌ → `composer install --no-dev` LOKAL, `vendor/` per rsync mitnehmen
- **Cron:** möglich (world4you-FAQ), `crontab -l` = leer → `drush cron`-Eintrag einrichten
- **CageFS/CloudLinux:** kein root, kein Docker — Deployment = rsync (passt zum Projekt, kein Docker nötig)
- **Speicher:** 5 TB Volumen, 1,8 TB frei ✅
- **SSH-Login:** Passwort-Login ✅ (Einmal-Passwort 02.10. gesetzt, liegt im Vaultwarden-Eintrag „World4you — SSH Webspace www94"). Public-Key `hermes-deploy` (id_ed25519) in `~/.ssh/authorized_keys` eingetragen — **Key-Login greift noch NICHT** (evtl. Key-Eintrag im Panel nötig; Passwort-Login reicht als Fallback, wird per sshpass/SSHPASS ohne Klartext genutzt)

## 4. DNS-STATUS (gemessen 02.10.)
- **ZIEL-DOMAIN (Philipp 02.10.): „Der Haupt hub bekommt www.watercraft-fishing.com"** = Haupt-URL der Produktion (world4you-Domain, DB `sql8658104` + Mail `bestellung@` bereits vorhanden)
- `watercraft-fishing.com` / `www.` = 81.19.159.94 (**alter/anderer Server!**); www94 = 81.19.145.164 → **DNS-A-Record muss auf 81.19.145.164 umgezogen werden** (im world4you-DNS)
- Vhost www94 erkennt die Domain schon (Host-Header-Probe: www = 403, apex = 302 — kein Default-Parking!) → Domain-Zuweisung liegt am Paket, Docroot = vermutlich `web/` (Klärung per `/watercrafthub/`-Probe)

## 5. NÄCHSTE SCHRITTE
**Philipp (world4you-Panel, ~3 Min):**
1. **DNS:** A-Record von `www.watercraft-fishing.com` (+ apex) → **81.19.145.164** (www94) umziehen (aktuell 81.19.159.94 = alter Server)
2. **PHP-Version 8.4** für www.watercraft-fishing.com setzen (PHP-Selector)
3. ~~MariaDB anlegen~~ ✅ **vorhanden** (Vault-Eintrag „World4you SQL Datenbank watercraft-fishing.com", User `sql8658104`)
4. Optional: SSH-Key `ssh-ed25519 AAAA...LpNnOd hermes-deploy` im Panel hinterlegen (für Key-Login)

**Danach Hermes (Migrations-Checkliste):**
1. ✅ Backup der Quelle (gezogen 02.10. 08:25)
2. `~/.cl.selector/alt_php.ini` anlegen (Drupal-Settings)
3. Code deployen: `rsync -avz --delete` web/modules/custom web/themes/custom config composer.lock vendor/ → `~/web/watercrafthub/` (+ docroot-Struktur anpassen: `web/` des Projekts = `~/web/watercrafthub/`-Docroot); `settings.php` anpassen (DB-Zugang, hash_salt, trusted_host_patterns!)
4. DB importieren (`drush sql:cli < dump.sql` via SSH-Tunnel) + `drush updb -y` + `drush cim -y` + `drush cr`
5. Absichern & prüfen: HTTPS (Let's Encrypt), Cron (`drush cron` alle 15 Min), robots/sitemap = ⚠️ WAITING 179 (Beta GESCHLOSSEN lassen!), QA-Gate + Smoke-Routen + Login-E2E (`/de/de/`-Doppelung beachten!)

## 6. RISIKEN / FALLEN (gekürzt, angepasst)
- **Web-PHP = 7.3 nativ:** Drupal 11 startet NICHT → Punkt 5.2 ist VORAUSSETZUNG für alles Weitere
- **PHP-CLI ≠ Web-PHP:** `php84 -v` in der Shell beweist nur die CLI — Web-Version per phpinfo/curl verifizieren sobald die Subdomain zeigt
- **memory_limit:** php.ini root-owned → unbedingt `alt_php.ini` anlegen (sonst scheitert Composer/DB-Import an 64/128M)
- **hash_salt + trusted_host_patterns:** NIE 1:1 kopieren ohne Domain-Anpassung
- **Secrets:** DB-Passwörter/API-Keys nur in settings.php/Vaultwarden, NIE im Chat/Logs
- **Matomo:** bleibt auf IONOS (`https://matomo.einfach-online.dev/`) — KEIN World4You-Setup
- **Einmal-Passwort-Regel:** world4you zeigt SSH-Passwörter nur EINMAL → sofort nach Vaultwarden (erledigt 02.10.), Bilder/Temps shredden (erledigt)

## 7. WANN FERTIG?
Migration abgeschlossen = QA-Gate grün auf watercrafthub.watercraft.at + Login-E2E + Smoke-Routen + Philipp-Freigabe. Geschätzter Aufwand: **~2–3 h** ab Panel-Aktionen (Shared-Weg mit SSH = vServer-Niveau erreichbar).
