# RUNBOOK — Ernstfall AEO Hub V2

Stand: 30.12.2026. Anhang mit Handbefehlen; fuehrend ist `deploy/RUNBOOK.md` (bei Widerspruch gilt dieses).
Kurzanleitung mit konkreten Befehlen (inkl. CWD). Jeder Befehl ist copy-paste-fähig.
Vor jedem Eingriff: aktiven Stand feststellen (§1).

Alle Pfade unter `~/web/_deploy/` (CGI-Jail-Grenze = `~/web`).
`D=~/web/_deploy`, `W=$D/current` (Composer-Root des aktiven Releases).
Drush IMMER als `~/bin/php vendor/drush/drush/drush.php` aus dem Release-Root.

---

## 1. Welches Release ist aktiv?

```bash
readlink -f ~/web/_deploy/current
```
IMMER erster Schritt. Merken/notieren für möglichen Rollback.

---

## 2. Vorheriges Release bestimmen

```bash
ls -t ~/web/_deploy/releases | sed -n 2p
```

**BAD_RELEASE beachten:** eine `BAD_RELEASE`-Datei im Release-Root markiert es als
defekt (Auto-Rollback gesetzt) → ueberspringen (sed -n 3p usw.).

---

## 3. Deployer-Rollback (Sekunden, atomar, mit Wartungsmodus)

Führt dasselbe Verfahren wie `dep rollback production` aus — manuell bei CI-Ausfall:

```bash
# Schritt 1: Wartungsmodus AN (auf AKTUELLEM Release)
cd ~/web/_deploy/current && ~/bin/php vendor/drush/drush/drush.php state:set system.maintenance_mode 1

# Schritt 2: Atomarer Switch auf voriges Release
# VORHER: voriges Release mit §2 bestimmen!
cd ~/web/_deploy && ln -s releases/<VORIGES_TS> current.new && mv -T current.new current

# Schritt 3: Cache-Rebuild auf zurückgerolltem Release
cd ~/web/_deploy/current && ~/bin/php vendor/drush/drush/drush.php cr

# Schritt 4: Wartungsmodus AUS
cd ~/web/_deploy/current && ~/bin/php vendor/drush/drush/drush.php state:set system.maintenance_mode 0
```

### Ernstfall-Proben nach Rollback

SOLL-Codes während Beta-Phase (anonym = 403). **Verbindlich sind die Bereiche aus
`deploy/probe-expectations.txt`** (`tackle.*: 200 301 302 403`, `*: 200 403`) — die
folgenden Einzelcodes sind die TYPISCHEN Werte, kein exklusives Soll. Ein Code aus
dem erlaubten Bereich (z. B. 200 auf www nach Cache-Treffer) ist KEIN Alarm.
```
www.watercraft-fishing.com/de        → 403
boilies.watercraft-fishing.com/de    → 403
tackle.watercraft-fishing.com/de     → 301
schnuere.watercraft-fishing.com/de   → 403
www.watercraft-fishing.com/llms.txt  → 403
```

Nach Beta-Freigabe: alle 200.

```bash
curl -s -o /dev/null -w '%{http_code}' https://www.watercraft-fishing.com/de
curl -s -o /dev/null -w '%{http_code}' https://boilies.watercraft-fishing.com/de
curl -s -o /dev/null -w '%{http_code}' https://tackle.watercraft-fishing.com/de
curl -s -o /dev/null -w '%{http_code}' https://schnuere.watercraft-fishing.com/de
curl -s -o /dev/null -w '%{http_code}' https://www.watercraft-fishing.com/llms.txt
```

Abweichung = sofort Status prüfen (§1), ggf. erneut rollback oder §5 (DB-Restore).

---

## 4. mv -T schlägt fehl (Platte voll, Permission)

`mv -T` ist atomar — entweder alt oder neu. Kein Mischzustand.

```bash
# Zustand feststellen
readlink -f ~/web/_deploy/current

# Plattenplatz prüfen
df -h ~/

# Erneut versuchen, wenn Platz da
cd ~/web/_deploy && mv -T current.new current

# Wenn mv -T grundsätzlich nicht funktioniert (W4Y-Constraint): Dual-MV-Verfahren
# ACHTUNG: 1-2 s Downtime, NICHT atomar!
cd ~/web/_deploy && mv current current.old && mv current.new current
# Revert des Dual-MV:
cd ~/web/_deploy && mv current current.new && mv current.old current
```

---

## 5. DB-Restore (NUR manuell — kein Automatismus!)

Ablauf:
1. ZUERST IST-Dump sichern (vor jedem DB-Eingriff)
2. Wiederherstellungs-Dump wählen
3. Restore + Cache-Rebuild
4. Proben

### 5a. IST-Dump sichern

```bash
cd ~/web/_deploy/current && ~/bin/php vendor/drush/drush/drush.php sql:dump --result-file=~/backup_web_ist_$(date +%Y%m%d_%H%M%S).sql
```

Der IST-Dump heißt bewusst `backup_web_ist_*`, nicht `backup_web_pre_*`: So zählt er
nicht zur 5er-Rotation und wird nie als Restore-Quelle vorgeschlagen. Er wird deshalb
auch nicht automatisch gelöscht — nach erfolgreichem Restore von Hand entfernen (Quota).

### 5b. Wiederherstellungs-Dump wählen

Die Pipeline (`dump:pre`) erzeugt `~/backup_web_pre_<JJJJMMTT_HHMMSS>.sql`.

```bash
ls -lt ~/backup_web_pre_[0-9]*.sql
```

Kriterium: jüngster Dump VOR dem fehlgeschlagenen Lauf. Der Zeitstempel im Namen ist
der Start des Dumps, unmittelbar vor dem Switch.

### 5c. Restore

```bash
cd ~/web/_deploy/current && ~/bin/php vendor/drush/drush/drush.php sql:query --file=<DUMP_PFAD>
cd ~/web/_deploy/current && ~/bin/php vendor/drush/drush/drush.php cr
```

### 5d. Proben nach Restore

```bash
curl -s -o /dev/null -w '%{http_code}' https://www.watercraft-fishing.com/de
curl -s -o /dev/null -w '%{http_code}' https://boilies.watercraft-fishing.com/de
curl -s -o /dev/null -w '%{http_code}' https://tackle.watercraft-fishing.com/de
curl -s -o /dev/null -w '%{http_code}' https://schnuere.watercraft-fishing.com/de
curl -s -o /dev/null -w '%{http_code}' https://www.watercraft-fishing.com/llms.txt
```

---

## 6. Shared-Files-Seed (Phase 2, einmalig)

**WARNUNG:** settings.php, services.yml, .env aus dem LIVE-STAND kopieren.
NIE aus dem Git-Build (enthält DEV-Defaults!).

```bash
# Verzeichnis anlegen
mkdir -p ~/web/_deploy/shared/watercrafthub/sites/default

# settings.php (muss existieren)
cp -a ~/web/watercrafthub/sites/default/settings.php ~/web/_deploy/shared/watercrafthub/sites/default/

# services.yml (falls vorhanden)
cp -a ~/web/watercrafthub/sites/default/services.yml ~/web/_deploy/shared/watercrafthub/sites/default/

# .env (falls vorhanden)
cp -a ~/web/watercrafthub/sites/default/.env ~/web/_deploy/shared/watercrafthub/sites/default/
```

**Prüfung nach Seed:** jedes File existiert und hat Inhalt (> 0 Bytes).

```bash
wc -c ~/web/_deploy/shared/watercrafthub/sites/default/settings.php
wc -c ~/web/_deploy/shared/watercrafthub/sites/default/services.yml
wc -c ~/web/_deploy/shared/watercrafthub/sites/default/.env
```

---

## 7. Wartungsmodus Not-Aus (unabhängig vom Deployer-Flow)

```bash
# AN
cd ~/web/_deploy/current && ~/bin/php vendor/drush/drush/drush.php state:set system.maintenance_mode 1

# AUS
cd ~/web/_deploy/current && ~/bin/php vendor/drush/drush/drush.php state:set system.maintenance_mode 0
```

---

## 8. Eskalation

1. **Philipp** — per Telegram (Direktnachricht).
2. **W4Y-Support** — Ticket-System (Zugangsdaten im Vaultwarden).
3. Niemals „probieren" ohne dokumentierten Revert-Pfad.

Grundregel: Vor jedem Eingriff den Revert-Pfad kennen und dokumentieren.
Im Zweifel: nichts tun, Philipp kontaktieren.

---

## 9. Stale-Lock-Notfall (bewiesen Lauf 3, 26.10.2026)

**Symptom:** Neuer Deploy-Lauf scheitert sofort mit
`Execute deploy:unlock task to unlock.`

**Ursache:** Ein vorheriges Deploy ist abgestuerzt, BEVOR `deploy:failed` den Lock
loeschen konnte.

**Fix:**
```bash
rm -f ~/web/_deploy/.dep/deploy.lock
```
Danach Lauf erneut starten. Kein weiterer Eingriff noetig.

---

## 10. Automatismen (was die Pipeline SELBST tut — kein manuelles Eingreifen noetig)

- **Fehlschlag vor/nach dem Switch:** `deploy:failed` schaltet atomar zurueck
  (BAD_RELEASE-Markierung + `mv -T`), loescht NIE das aktive Release, raeumt Lock +
  Wartungsmodus auf. Nur Proben nach dem Lauf-Ende machen.
- **DB-Dump vor JEDEM Switch** (Gate G7) — automatisch.
- **Retention:** 3 Releases + 5 DB-Dumps (seit Quota-Vorfall 12.12.2026), alte werden automatisch geloescht.
- **Proben:** nach jedem Lauf, Umfang siehe `deploy/RUNBOOK.md` (Proben & Spezifikation);
  erst danach ist er gruen.