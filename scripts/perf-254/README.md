# perf-254 — Mess-Suite „Backend-Redirect-Zeiten" (WAITING 254)

**Diagnose 11.11.2026:** Kein Bug im Code. Root Causes: (1) kein OPcache
(sapi=cgi-fcgi, `opcache.enable=0` auf Pool-Ebene, `.user.ini` wirkungslos) +
Shared-Hosting-CPU → Floor 0,5 s/Request + Cold-Render-Spikes 4–6 s; (2) Core-
Requirements auf `/de/admin/config` + `/de/admin/reports/status`
(`SystemController.php:132` → `checkRequirements`) = 1.391× `entity.storage_schema.sql`-
Einzelreads. Custom-Code sauber (Teamer-Seiten 12–24 Queries). Redirects unschuldig (0,5 s),
kein Session-Lock (Parallel-Test), DB-RTT 0,14 ms.

**Zweck:** Vorher/Nachher-Messung nach jeder World4You-Änderung (OPcache-Aktivierung,
FPM-Paketwechsel Grow, Performance-Upgrade).

## Ablauf (via SSH, serverseitig — isoliert Client-Netz)

```bash
ssh -i ~/.ssh/hermes_deploy_rsa -o IdentitiesOnly=yes ftp9715480@www94.world4you.com 'bash -s' < perf_254_backend.sh
ssh … 'bash -s' < perf_254_runde2.sh        # Session-Lock / Parallel / Varianz
scp probe_254*.php …:~/ && ssh … 'cd ~/web && ~/bin/php -d memory_limit=512M vendor/drush/drush/drush.php scr ~/probe_254.php'
ssh … 'bash -s' < opcache_webprobe.sh        # Web-SAPI OPcache-Check (selbstlöschend)
```

- `perf_254_backend.sh` — HTTP-Timings aller Admin-Routen (cold/warm, 302-Roh, ULI-Login)
- `perf_254_runde2.sh` — Baseline, Varianz, Session-Lock-Test (3× parallel), Redirect-Kette
- `probe_254.php` — Query-Counts + DB-RTT (Ziel: < 50 Queries/Seite steady state)
- `probe_254b.php` — Query-Herkunft pro Seite (Top-10 mit Caller)
- `probe_254c.php` — key_value-Reads nach Collection gruppiert (entity.storage_schema.sql-N+1)
- `opcache_webprobe.sh` — legt kurzzeitig `opcache_probe_254.php` ins Docroot, curlt es, löscht es

## Basiswerte 11.11.2026 (Vorher)

| Messung | Wert |
|---|---|
| Floor auth-Seite (warm) | 0,5 s |
| `/de/admin/content` | warm 1,1 s / kalt 4,2 s |
| `/de/node/266/edit` | warm 1,1 s / kalt 6,2 s |
| `/de/admin/config` | 2,5–6,2 s (1.802 Queries, 1.361× entity.storage_schema.sql) |
| `/de/admin/reports/status` | 3,1–4,2 s |
| `/de/admin/modules` | 2,6–4,2 s |
| Teamer-Seiten (/de/teamer/*, /de/admin/teamer) | 0,8–1,2 s |
| 3× parallel dieselbe Session | je 2,2 s (CPU-Drossel, KEIN Session-Lock) |
| OPcache-Webcheck | `opcache.enable=0`, get_status=FALSE |
| DB-RTT | 0,14 ms/Query (mysqlsvr88 = remote) |
