#!/bin/bash
# Perf-Messung AEO Hub V2 PROD — WAITING 254 Backend-Redirect-Zeiten
# Serverseitige Messung (isoliert Client-Netz). Datum: 2026-11-11
set -u
cd ~/web || exit 1
PHP="$HOME/bin/php"
DRUSH="$PHP vendor/drush/drush/drush.php"
BASE=https://www.watercraft-fishing.com
JAR=/tmp/perf_jar_$$.txt
W="%{http_code} ttfb=%{time_starttransfer} total=%{time_total} redirs=%{num_redirects} size=%{size_download}"

echo "=== 0 HOST ==="
date
$PHP -v 2>/dev/null | head -1
echo "=== 1 CRON/QUEUE ==="
$DRUSH state:get system.cron_last 2>/dev/null
$DRUSH queue:status 2>/dev/null | head -15

echo "=== 2 SESSION (ULI) ==="
ULI=$($DRUSH user:login --uri=$BASE 2>/dev/null | grep -o 'https://[^ ]*' | tail -1)
if [ -z "$ULI" ]; then
  echo "ULI_FAIL"
else
  echo "ULI_OK"
  curl -s -c "$JAR" -L --max-time 30 -o /dev/null -w "login: $W\n" "$ULI"
fi

echo "=== 3 ANON PAGE-CACHE (front) 3x ==="
for i in 1 2 3; do
  curl -s --max-time 30 -o /dev/null -w "/de/ #$i: $W\n" "$BASE/de/"
done

echo "=== 4 ANON DYNAMISCH (user/login) 3x ==="
for i in 1 2 3; do
  curl -s --max-time 30 -o /dev/null -w "/de/user/login #$i: $W\n" "$BASE/de/user/login"
done

echo "=== 5 AUTH ADMIN 3x je Route ==="
for U in /de/admin /de/admin/content /de/admin/structure /de/admin/config /de/admin/reports/dblog /de/admin/modules; do
  for i in 1 2 3; do
    curl -s -b "$JAR" --max-time 60 -o /dev/null -w "$U #$i: $W\n" "$BASE$U"
  done
done

echo "=== 6 302 ROH (ohne -L) ==="
curl -s -b "$JAR" --max-time 30 -o /dev/null -w "GET /de/admin: %{http_code} -> %{redirect_url} ttfb=%{time_starttransfer}\n" "$BASE/de/admin"
curl -s -b "$JAR" --max-time 30 -o /dev/null -w "GET /admin: %{http_code} -> %{redirect_url} ttfb=%{time_starttransfer}\n" "$BASE/admin"

echo "=== 7 NODE-EDIT-FORM 3x ==="
for i in 1 2 3; do
  curl -s -b "$JAR" --max-time 60 -o /dev/null -w "/de/node/266/edit #$i: $W\n" "$BASE/de/node/266/edit"
done

echo "=== 8 COLD/WARM /de/admin/content 6x ==="
for i in 1 2 3 4 5 6; do
  curl -s -b "$JAR" --max-time 60 -o /dev/null -w "warm$i: ttfb=%{time_starttransfer} total=%{time_total}\n" "$BASE/de/admin/content"
done

echo "=== 9 PHP-BOOTSTRAP-KOSTEN (CLI, als Referenz) ==="
time $PHP -r 'echo "cli_boot_ok\n";' 2>/dev/null
time $DRUSH status --fields=bootstrap 2>/dev/null | tail -2

echo "=== 10 WATCHDOG (letzte 8) ==="
$DRUSH watchdog:show --count=8 2>/dev/null | head -25

echo "=== 11 CLEANUP ==="
rm -f "$JAR"
echo "DONE"
