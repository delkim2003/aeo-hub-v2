# AEO Hub V2 — Server-Patch-Log (www94.world4you.com)

> Patches AUSSERHALB der Release-Pipeline (Server-/Cron-/Config-Änderungen).
> Reihenfolge: PLAN → BACKUP → APPLY → VERIFY → DOCUMENT (Skill live-server-patch-management).

---

## PATCH-2026-11-17-001 [PATCH] — G2: Wartungsmodus-Watchdog

- **Target:** cron/`~/bin` (www94.world4you.com, User ftp9715480)
- **Description:** `~/bin/maintenance-watchdog.sh` beendet hängengebliebenen Wartungsmodus (R4-Fund G2); Patch-Script: `deploy/ops/PATCH-2026-11-17-001.sh`
- **Applied:** 2026-11-17T12:27Z (Skript installiert) + 12:29Z (Pattern-Fix `i:1;`)
- **Verified:** ✅ Live-Funktionstest: `i:1;` gesetzt → Watchdog meldet „automatisch beendet" → Read-Back `i:0;`. Dry-Run bei aus: stille Exit 0.
- **Backup:** `~/backups/crontab.*.bak` (leer — crontab nicht erlaubt), `~/bin/maintenance-watchdog.sh.bak.*`
- **Known limits:** `crontab` ist auf diesem Hoster für ftp9715480 **gesperrt** → Shell-Watchdog ist DORMENT (installiert, nie geplant). Aktive Lösung seit 17.11. 13:27: `hook_cron` (aeo_hub) mit Marker-Semantik via Release-Pipeline deployt (PATCH-2026-11-17-002).

- **Rollback:** `rm ~/bin/maintenance-watchdog.sh` (+ Panel-Cron entfernen, falls gesetzt)
- **Findings während Apply:** (1) Drupal speichert `system.maintenance_mode` als `i:1;` (int), nicht `b:1;` (bool) — Pattern-Fix; (2) erste Funktionsprobe ließ Wartungsmodus an (Notfall-Clearing 12:28Z, `i:0;` verifiziert).

## PATCH-2026-11-17-002 [PATCH] — G2: hook_cron-Watchdog via Release-Pipeline

- **Target:** PROD-Code (aeo_hub.module + maintenance_watchdog.inc + deploy.php-Marker)
- **Applied:** 2026-11-17T13:27Z (Release 20261117_132803, Run 44092891666)
- **Verified:** ✅ Live beide Richtungen: toter Deploy (Marker 7201 s alt) → Watchdog beendet + loggt; manuelle Wartung OHNE Marker → überlebt. PROD-Read-Back: Drupal 11.4.11 (Lock-Stand), Release aktiv, 403 = Beta-Gate normal.
- **Zwei Fehlversuche davor (offen dokumentiert):** Run 44090846218 = G0 scheiterte closed (fehlendes `actions: read` — Gate nie live gelaufen); Run 44091547771 = `\$HOME`-Maskierung ging beim Re-Tippen der run()-Zeile verloren (Subagent-Regression, „Undefined variable $HOME“). Beide PROD-los; Round 3 grün.
- **Rollback:** Deploy-Release auf voriges + Marker-Logik in deploy.php reverten.
