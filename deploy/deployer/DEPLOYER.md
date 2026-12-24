# Deployer — AEO Hub V2

Kurzanleitung für das Deployer-Rezept (`deploy/deployer/deploy.php`).

## Architektur

Capistrano-Muster mit Deployer v8: jedes Deploy landet als unveränderliches
Release in `~/web/_deploy/releases/<ts>/`. Der atomare Symlink-Switch (`mv -T`)
tauscht `current` auf das neue Release. Uploads (pub/) und Konfiguration liegen
in `shared/` und sind per Symlink in jedem Release sichtbar.

**Wichtig:** Der Build (composer install) läuft auf dem GitHub Runner.
`~/bin/php` (PHP 8.5) wird für alle drush-Aufrufe verwendet — das System-PHP
(7.2) darf nie benutzt werden.

## Wie ein Deploy läuft

1. **lock** — `deploy:lock` sperrt den Deploy-Pfad gegen parallele Läufe.
2. **release** — Neues `releases/<ts>`-Verzeichnis wird angelegt.
3. **update_code** — `rsync -rlptD --no-links` vom Runner-Build ins Release.
4. **vendors** — NO-OP (vendor/ ist im Runner-Build enthalten).
5. **shared** — Symlinks aus `shared/` in das Release (pub/, settings.php, .env).
6. **writable** — NO-OP (alles Schreibbare liegt in shared/).
7. **vendor:postcheck** — Prüft `vendor/` IM Release VOR dem Wartungsmodus.
   Schlägt der Check fehl, bricht das Deploy ab, ohne den Live-Betrieb zu stören.
8. **maintenance:on** — `drush state:set system.maintenance_mode 1`.
9. **symlink** — Atomarer Switch: `ln -s releases/<ts> current.new && mv -T current.new current`.
10. **drush:deploy** — `drush deploy` (updb + cim + cr) auf dem neuen Release.
11. **probe:post** — curl-Proben vom Runner gegen `deploy/probe-expectations.txt`.
    Fehlgeschlagene Proben lösen Rollback aus.
12. **maintenance:off** — `drush state:set system.maintenance_mode 0`.
13. **cleanup** — Löscht alte Releases (nur solche mit `vendor/`).
14. **unlock** — `deploy:unlock` gibt den Deploy-Pfad frei.

## Aufruf (aus GitHub Actions)

```bash
dep deploy production -o build_path=../build
```

- `build_path` = Pfad zum lokal (auf dem Runner) gebauten Tree inkl. `vendor/`.
- Der Runner braucht SSH-Zugang zum Server (Key muss hinterlegt sein).
- `deployer.phar` oder Composer-Installation von `deployer/deployer` erforderlich.

## Rollback

```bash
dep rollback production
```

Der Rollback-Task:
1. Markiert das aktuelle Release mit `BAD_RELEASE`.
2. Schaltet Wartungsmodus AN.
3. Schaltet `current` atomar auf das vorige Release (`mv -T`).
4. Führt `drush cr` auf dem zurückgerollten Release aus.
5. Schaltet Wartungsmodus AUS.
6. Entfernt den Lock.

**Achtung:** Ein Rollback setzt NUR den Code zurück. Die Datenbank wird NICHT
automatisch zurückgerollt — DB-Restore nur manuell nach Runbook (§5).

## Fehlschlag

Schlägt ein Deploy fehl (ausserhalb des Rollback-Tasks):
- Das partielle Release wird gelöscht.
- Der Lock wird entfernt.
- Der Wartungsmodus wird NICHT aktiviert (vendor:postcheck läuft VOR maintenance:on).

## Konfiguration

- `keep_releases = 5` — Cleanup zählt nur Releases mit `vendor/`.
- `writable_mode = chmod`, `writable_dirs = []` — kein setfacl, shared/ manuell.
- `use_atomic_symlink = true` — Deployer erkennt `mv -T` automatisch.
- Shared: `watercrafthub/pub/`, `watercrafthub/sites/default/{settings.php,services.yml,.env}`.