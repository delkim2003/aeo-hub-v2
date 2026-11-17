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
- **Known limits:** `crontab` ist auf diesem Hoster für ftp9715480 **gesperrt** → Scheduling läuft NICHT automatisch. Erfordert W4Y-Panel-Cron (`~/bin/maintenance-watchdog.sh`, alle 5 Min) ODER hook_cron-Build. **Stand: NICHT GEPLANT — manuell nachzuhalten.**
- **Rollback:** `rm ~/bin/maintenance-watchdog.sh` (+ Panel-Cron entfernen, falls gesetzt)
- **Findings während Apply:** (1) Drupal speichert `system.maintenance_mode` als `i:1;` (int), nicht `b:1;` (bool) — Pattern-Fix; (2) erste Funktionsprobe ließ Wartungsmodus an (Notfall-Clearing 12:28Z, `i:0;` verifiziert).
