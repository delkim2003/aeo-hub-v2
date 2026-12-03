# Release-Strategien für PHP-Monolithen — Recherche 2025/2026

## Kontext
Drupal-11-Projekt auf World4You-Shared-Hosting (Apache/PHP-FPM, kein Root, kein Loadbalancer, kein Docker).

---

## 1. Vergleichstabelle: Deployment-Tools

| Tool | Sprache | Prinzip | Docker | Shared-Hosting-geeignet | Stärken | Schwächen |
|------|---------|---------|--------|------------------------|---------|-----------|
| **Deployer** | PHP | SSH + Rezepte (PHP-DSL) | Nein | ✅ **Sehr gut** | PHP-nativ, Drupal-Rezepte, atomarer Symlink-Switch, parallele Deploys, Rollback, kein Ruby, `dep deploy` | Nur SSH, kein GUI, braucht PHP-CLI auf Zielserver |
| **Capistrano** | Ruby | SSH + Rake-Tasks | Nein | ⚠️ Eingeschränkt | Battle-tested (seit 2010), riesiges Ökosystem, Multi-Server | Ruby-Installation nötig, Rails-lastig, für PHP-Teams Lernkurve |
| **Mina** | Ruby | SSH + Bash-Generator | Nein | ⚠️ Eingeschränkt | Sehr schnell (1 SSH-Session pro Deploy), generiert Bash-Skript | Ruby nötig, kleineres Ökosystem als Capistrano, weniger PHP-Rezepte |
| **Kamal** | Ruby | Docker + Traefik + SSH | ✅ Ja | ❌ **Nicht geeignet** | Container-basiert, Zero-Downtime via Proxy, 37signals-Backing | Benötigt Docker + Registry, Ruby-CLI, kein Shared-Hosting-tauglich |
| **Laravel Vapor** | PHP | Serverless (AWS Lambda) | N/A | ❌ **Nicht geeignet** | Auto-Scaling, kein Server-Management, Laravel-optimiert | Nur AWS, serverless-spezifisch, kein Shared Hosting |
| **Shipyard** | Go | SSH + rsync, 1 Binary | Nein | ✅ Gut | Sprache-agnostisch, Health-Gating, Auto-Rollback, keine Abhängigkeiten | Junges Projekt, kleineres Ökosystem |
| **Shippy** | Go | SSH + rsync | Nein | ✅ Gut | Single Binary, TYPO3-optimiert, deny-by-default | Jung, PHP-fokussiert |
| **DeployHQ** | SaaS | Web-GUI + SSH/FTP | Nein | ✅ Gut (FTP/SSH) | GUI, One-Click-Rollback, Build-Cache, kein CLI nötig | Kostenpflichtig, externer Dienst |
| **Ansible/Ansistrano** | Python | SSH + Playbooks | Nein | ⚠️ Möglich | Multi-Purpose (Provisioning + Deploy), idempotent | Python nötig, Overhead für reines Deployment |

### Einsatzempfehlung für World4You-Shared-Hosting

**Primärempfehlung: Deployer (v8.x)**

- PHP-nativ — läuft auf dem Shared-Hosting-PHP (PHP-CLI ≥ 7.4)
- Drupal-8/9/10-Rezept (`recipe/drupal8.php`) mit vorkonfigurierten `shared_dirs`, `shared_files`, `writable_dirs`
- Atomarer Symlink-Switch via `deploy:symlink`
- Rollback mit einem Befehl: `dep rollback`
- SSH-basiert, kein Docker, kein Root
- Installation via Composer: `composer require deployer/deployer --dev`

**Alternative: Eigenbau-Bash-Skript nach Capistrano-Muster**

Wenn Deployer nicht nutzbar ist (z. B. PHP-CLI zu alt), funktioniert ein 50-Zeilen-Bash-Skript mit `rsync`, `ln -sfn` + `mv -T` nach dem gleichen Muster. Siehe Wemazu-Artikel unten.

---

## 2. Unveränderliche Releases + Atomarer Symlink-Switch

### State of the Art: Ja.

Unveränderliche (immutable) Release-Directories + atomarer Symlink-Switch sind der **Goldstandard** für PHP-Monolithen-Deployment. Dieses Muster wurde 2010 von Capistrano etabliert und ist heute in Deployer, Laravel Forge, Envoyer, DeployHQ und praktisch jedem ernstzunehmenden Deployment-Tool implementiert.

**Kernprinzip:**
1. Code NIE in-place verändern
2. Neues Release in eigenem Verzeichnis vollständig vorbereiten
3. `current`-Symlink atomar umschalten
4. Vorheriges Release bleibt als Rollback-Ziel auf Disk

**Der atomare Switch (kritisch):**
```bash
# FALSCH — nicht atomar:
ln -sfn /path/to/releases/NEW /path/to/current

# RICHTIG — rename(2)-basiert, atomar:
ln -sfn /path/to/releases/NEW /path/to/current.new
mv -T /path/to/current.new /path/to/current
```
`ln -sfn` allein ersetzt den Symlink in zwei Schritten (unlink + create) — dazwischen existiert gar kein Symlink. `mv -T` ist ein einziger `rename(2)`-Syscall und damit atomar.

### Alternativen zum Symlink-Switch

| Alternative | Beschreibung | Bewertung |
|-------------|-------------|-----------|
| **Blue-Green (A/B-Verzeichnisse)** | Zwei feste Verzeichnisse (`releases/A`, `releases/B`), Symlink wechselt hin und her | Salesforce-Modell, einfacher, aber kein volles Release-Archiv |
| **Docker-Container-Swap** | Neuer Container ersetzt alten (Kamal, Docker Swarm) | Nicht Shared-Hosting-tauglich |
| **OPcache + `$realpath_root`** | Nginx `$realpath_root` löst Symlink pro Request auf → kein PHP-FPM-Reload nötig | Erfordert Nginx-Konfiguration auf Server-Ebene |
| **In-Place-Update** | `git pull` im Live-Webroot | ❌ Kein Rollback, halb-aktualisierte Requests möglich |

### Fazit
Der atomare Symlink-Switch ist State of the Art und für Shared Hosting die einzig praktikable Zero-Downtime-Strategie. Alternativen (Docker, Blue-Green mit Loadbalancer) scheitern an Shared-Hosting-Restriktionen.

---

## 3. Release-Verzeichnis-Layout: ASCII-Diagramm (Best Practice)

```
/var/www/meinprojekt/          ← deploy_path (DocumentRoot: NICHT hierhin zeigen!)
│
├── current -> releases/20251018-093301   ← Symlink, zeigt auf aktives Release
│                                            Nginx/Apache root: .../current/web
│
├── releases/                              ← Unveränderliche Releases
│   ├── 20251015-142000/                   ← Vorheriges Release (Rollback-Ziel)
│   │   ├── web/                           ← Drupal-DocumentRoot
│   │   │   ├── .htaccess
│   │   │   ├── index.php
│   │   │   └── …
│   │   ├── vendor/
│   │   ├── sites/
│   │   │   └── default/
│   │   │       ├── files -> ../../../../shared/sites/default/files   ← Symlink zu Shared
│   │   │       ├── settings.php -> ../../../../shared/sites/default/settings.php
│   │   │       └── services.yml -> ../../../../shared/sites/default/services.yml
│   │   └── …
│   │
│   ├── 20251017-084512/
│   │   └── … (wie oben)
│   │
│   └── 20251018-093301/                   ← Aktives Release
│       └── …
│
├── shared/                                ← Persistente, release-übergreifende Daten
│   ├── .env                               ← Umgebungsvariablen (nie im Repo!)
│   ├── sites/
│   │   └── default/
│   │       ├── files/                     ← Drupal-Uploads (MUSS shared sein)
│   │       │   ├── styles/
│   │       │   ├── images/
│   │       │   └── …
│   │       ├── settings.php               ← DB-Zugangsdaten (MUSS shared sein)
│   │       └── services.yml               ← Service-Definitionen
│   └── private_files/                     ← Drupal private files (falls genutzt)
│
├── .dep/                                  ← Deployer-Metadaten (Releases-Log)
└── deploy.php                             ← Deployer-Rezept (im Repo, nicht deployed)
```

**Webserver-Konfiguration:**
- Apache/Nginx DocumentRoot: `/var/www/meinprojekt/current/web`
- `FollowSymLinks` muss aktiviert sein
- PHP-FPM: `$realpath_root` auflösen (nicht `$document_root`), damit OPcache pro Release neu kompiliert

---

## 4. Shared Directories: Was MUSS geteilt werden?

### Für Drupal 10/11 (gemäß Deployer-Drupal-Rezept)

| Pfad | Typ | Grund | Shared |
|------|-----|-------|--------|
| `sites/default/files/` | Verzeichnis | User-Uploads, Generated Files, Styles | ✅ **MUSS** |
| `sites/default/settings.php` | Datei | DB-Credentials, Config-Overrides | ✅ **MUSS** |
| `sites/default/services.yml` | Datei | Service-Definitionen | ✅ Empfohlen |
| `.env` | Datei | Umgebungsvariablen | ✅ Empfohlen |
| `private_files/` | Verzeichnis | Drupal private file system | ✅ Falls genutzt |
| `vendor/` | Verzeichnis | Composer-Abhängigkeiten | ❌ Pro Release bauen |
| `web/core/` | Verzeichnis | Drupal Core | ❌ Im Release-Artifact |
| `web/modules/` | Verzeichnis | Contrib/Custom Modules | ❌ Im Release-Artifact |
| `web/themes/` | Verzeichnis | Themes | ❌ Im Release-Artifact |
| `bootstrap/cache/` | Verzeichnis | Laravel (nicht Drupal) | ❌ Pro Release |

### Drupal-spezifischer Hinweis
Drupals `sites/default/files/` ist das **einzige** Verzeichnis, das zwingend shared sein muss. `settings.php` wird ebenfalls shared, da es Datenbank-Credentials enthält, die nie im Git-Repo landen dürfen — auf Shared Hosting liegen sie ohnehin außerhalb des Webroots oder sind per `.htaccess` geschützt.

### Symlink-Erstellungsmuster
```bash
# Shared Directories: Ziel-Verzeichnis im Release LÖSCHEN, dann symlinken
rm -rf "$RELEASE/web/sites/default/files"
ln -sfn "$SHARED/sites/default/files" "$RELEASE/web/sites/default/files"

# Shared Files: Direkt überschreiben (kein rm nötig bei Einzeldateien)
ln -sfn "$SHARED/sites/default/settings.php" "$RELEASE/web/sites/default/settings.php"
```

**Wichtig:** `rm -rf` vor Verzeichnis-Symlinks, weil `ln -sfn` keine bestehenden Verzeichnisse überschreibt.

---

## 5. Releasenummern: Vergleich

| Schema | Beispiel | Vorteile | Nachteile | Wer nutzt es? |
|--------|----------|----------|-----------|---------------|
| **Timestamp (YYYYMMDD-HHMMSS)** | `20251018-093301` | Menschlich lesbar, sortierbar, kein Zähler-State, keine Kollision | Kein Bezug zum Code-Commit | Capistrano (Default), Deployer (Default), Wemazu, Shipyard |
| **Timestamp + Git-Short-SHA** | `20251018T093000Z-a1b2c3d` | Lesbar + rückverfolgbar zum Commit, beste beider Welten | Länger, Timestamp ≠ Commit-Zeitpunkt | Grove, ZeroExp-Vorschlag |
| **Inkrementeller Zähler** | `101`, `102`, `103` | Kurz, einfach | State erforderlich (Zähler-Datei), nicht informativ | Deployer (internes `releases`-Log) |
| **Nur Git-SHA (lang)** | `a1b2c3d4e5f6...` | Eindeutig, rückverfolgbar | Nicht chronologisch sortierbar, nicht lesbar | go-deploy (mit UUID) |
| **SemVer + Build-Nummer** | `2.4.1+build.1042` | Semantic Versioning, CI-Integration | Für Monolith-Releases überdimensioniert | Artifact-basierte Pipelines |

### Empfehlung für Shared Hosting

**Timestamp (YYYYMMDD-HHMMSS)** — der De-facto-Standard.

- Einfach mit `date +%Y%m%d-%H%M%S` generierbar, kein State-Management
- Chronologische Sortierung mit `ls -1t` trivial
- Rollback: zweitneuester Eintrag = vorheriges Release
- Keine Abhängigkeit von Git auf dem Server (Shared Hosting hat oft kein Git)

**Timestamp + Short-SHA** ist die beste Wahl, wenn Git auf dem Server verfügbar ist — kombiniert Lesbarkeit mit Commit-Rückverfolgbarkeit.

---

## 6. Quellenverzeichnis (nummeriert mit URLs)

1. **Deployer Official Docs — Drupal 8 Recipe**  
   https://deployer.org/docs/8.x/recipe/drupal8  
   Offizielle Drupal-Integration: `shared_dirs`, `shared_files`, `writable_dirs` vorkonfiguriert.

2. **Deployer Official Docs — Shared Recipe**  
   https://deployer.org/docs/8.x/recipe/deploy/shared  
   Shared-Directories/Files-Konfiguration, Symlink-Erstellung.

3. **DCHost — Zero-Downtime Deployments to a VPS with GitHub Actions (Dez. 2025)**  
   https://www.dchost.com/blog/en/zero-downtime-deployments-to-a-vps-with-github-actions-for-php-and-node-js/  
   Vollständiges Tutorial: Release-Layout, atomarer Symlink-Switch, systemd, PHP/Node.js.

4. **DeployHQ — Atomic Symlink Deployments: Zero Downtime Setup Guide**  
   https://www.deployhq.com/blog/what-s-the-easiest-way-to-set-up-zero-downtime-deployments  
   Atomar-Symlink-Pattern erklärt, Health-Checks, Graceful-Reload, Voraussetzungen.

5. **Wemazu — Atomic Symlink Deploys, Step by Step (Sep. 2025)**  
   https://wemazu.com/blog/atomic-symlink-deploys  
   Praxis-Artikel: `mv -T`-Trick, Setgid-Permissions-Falle, Rollback-Kommando, seit 7 Jahren im Einsatz.

6. **Deployment from Scratch — Kamal vs Capistrano**  
   https://deploymentfromscratch.com/tools/kamal-vs-capistrano/  
   Direkter Vergleich: Docker-basiert (Kamal) vs. SSH-basiert (Capistrano), Design-Philosophie.

7. **Shipyard — Atomic-Release Deploy CLI**  
   https://shipyard.philiprehberger.com/  
   Moderne Alternative: Go-Binary, kein Ruby/Docker, Health-Gating, Auto-Rollback, Vergleichstabelle "Why not Capistrano/Deployer/Kamal".

8. **StackShare — Mina vs Deployer**  
   https://stackshare.io/stackups/deployer-vs-mina  
   Direkter Feature-Vergleich: Mina (1 SSH-Session, Bash-Generator) vs. Deployer (PHP-DSL, Framework-Rezepte).

9. **Champlin Enterprises — Choosing a Deployment Tool in 2026**  
   https://champlinenterprises.com/blog/choosing-deployment-tool-2026  
   Vergleich GitHub Actions vs. GitLab CI/CD vs. Buddy vs. Deployer, Deployer als "deploy step" im CI.

10. **Haloy — Self-Hosted Deployment Tools Compared (2026)**  
    https://haloy.dev/blog/self-hosted-deployment-tools-compared  
    Coolify vs. Dokploy vs. Kamal vs. Dokku vs. Haloy — Kamal erfordert Docker-Registry + Ruby.

11. **Gaugius — Top 10 Automated Deployment Software (2026)**  
    https://gaugius.com/best/automated-deployment-software  
    Deployer 9.1/10, Kamal-Bewertung, Marktüberblick.

12. **Cipi — Kamal Alternative for Laravel (2026)**  
    https://cipi.sh/en/alternative-to-kamal  
    Cipi vs. Kamal: Provisioning, LEMP-Stack, Deployer-Integration, Laravel-nativ.

13. **ZeroExp — Deploy Laravel With Zero Downtime Using Release Directories (Okt. 2026)**  
    https://zeroexp.dev/library/laravel-zero-downtime-deployment  
    Release-Layout, `$realpath_root` vs. `$document_root`, Rollback, Migrations-Strategie.

14. **Cbox — Zero-Downtime Symlink Releases**  
    https://cbox.dk/packages/php-baseimages/docs/dev/guides/symlink-releases  
    Layout: `releases/` + `shared/` + `current`, Permissions-Falle, Stache-Cache pro Release.

15. **Salesforce Engineering — Tarball is not a Dirty Word**  
    https://engineering.salesforce.com/tarball-is-not-a-dirty-word-3bd0af99e8fd  
    Immutable-Artifact-Modell, A/B-Release-Directories, `mv -T`-Trick von Etsy übernommen.

16. **GitHub: Secure WordPress Administration — Atomic Release Strategy**  
    https://github.com/armourinfosec/Secure-WordPress-Administration/blob/main/DevOps-and-Deployment/Automated-Deployments.md  
    WordPress-spezifisch: Symlink-Swap, OPcache-Reload, Maintenance-Mode-Gating, Rollback.

17. **Conveyor — How Deployments Work**  
    https://conveyorstack.com/docs/deployments/  
    Deployment-Flow: Tarball → SCP → Extract → Symlink → Activate → Purge, atomarer Switch.

18. **TYPO3 Documentation — Automated Deployment (v14.3)**  
    https://docs.typo3.org/m/typo3/reference-coreapi/14.3/en-us/Administration/Deployment/AutomatedDeployment/Index.html  
    Symlink-Switching-Strategie, Verzeichnisstruktur, `shared/fileadmin`, `shared/var`.

19. **The Twelve-Factor App — V. Build, Release, Run**  
    https://12factor.net/build-release-run  
    Grundlagen: Build-/Release-/Run-Trennung, Release-IDs (Timestamp oder Zähler), Capistrano als Referenz.

20. **Steve Grunwell — Atomic Deployments from Scratch**  
    https://stevegrunwell.com/blog/atomic-deployments-from-scratch  
    Capistrano-Layout erklärt, `releases/` + `shared/` + `current/`, praktisches Bash-Beispiel.

21. **DoHost — Using Deployment Tools: Capistrano, Ansible, Deployer (Dez. 2025)**  
    https://dohost.us/index.php/2025/12/13/using-deployment-tools-capistrano-ansible-deployer-to-automate-pushes  
    Vergleich Capistrano vs. Ansible vs. Deployer, Philosophie, Einsatzempfehlungen.

22. **Hashbangcode — Using Deployer to Deploy Drupal 8 Sites**  
    https://www.hashbangcode.com/article/using-deployer-deploy-drupal-8-sites  
    Praxis-Drupal-Deployer-Konfiguration: `shared_dirs`, `writable_dirs`, Composer-Setup.

23. **Reintech — Understanding Capistrano's Directory Structure**  
    https://reintech.io/blog/understanding-capistranos-directory-structure-for-efficient-deployments  
    Capistrano-Layout: Timestamp-Releases, `shared/`, `current`, Deployment-Workflow, keep_releases.

24. **Interrupt (Memfault) — Proper Release Versioning Goes a Long Way**  
    https://interrupt.memfault.com/blog/release-versioning  
    Vergleich Timestamp vs. Git-SHA vs. SemVer, Trade-offs.

---

## 7. Kernfazit für World4You-Shared-Hosting

1. **Tool: Deployer (v8.x)** — PHP-nativ, Drupal-Rezept, kein Docker, kein Root, SSH-basiert.
2. **Muster: Unveränderliche Releases + atomarer Symlink-Switch** — State of the Art, kein Grund zur Abweichung.
3. **Layout: `releases/<timestamp>/` + `shared/` + `current -> releases/...`** — Universeller Standard seit Capistrano 2010.
4. **Shared: `sites/default/files/` + `settings.php` + `services.yml` + `.env`** — Drupal-Minimum.
5. **Releasenummern: Timestamp (`YYYYMMDD-HHMMSS`)** — Sortierbar, zustandslos, lesbar, kein Git auf Server nötig.
6. **Atomarer Switch: `ln -sfn` + `mv -T`** — Nicht `ln -sfn` allein!
7. **Rollback: Symlink auf vorheriges Release zurückbiegen** — Sekundenschnell, kein Neu-Build nötig.