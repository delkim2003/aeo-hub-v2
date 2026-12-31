#!/bin/bash
# Perf-Messung Runde 2 — WAITING 254: Session-Lock vs. CPU vs. Varianz
set -u
cd ~/web || exit 1
PHP="$HOME/bin/php"
DRUSH="$PHP vendor/drush/drush/drush.php"
BASE=https://www.watercraft-fishing.com
JAR=/tmp/perf_jar2_$$.txt
ULI=$($DRUSH user:login --uri=$BASE 2>/dev/null | grep -o 'https://[^ ]*' | tail -1)
curl -s -c "$JAR" -L --max-time 40 -o /dev/null -w "uli-login: %{http_code} ttfb=%{time_starttransfer} total=%{time_total} redirs=%{num_redirects}\n" "$ULI"

echo "=== A BASELINE einfache Auth-Seiten 3x ==="
for U in /de/user/1 /de/admin/reports/status; do
  for i in 1 2 3; do
    curl -s -b "$JAR" --max-time 60 -o /dev/null -w "$U #$i: %{http_code} ttfb=%{time_starttransfer} total=%{time_total} size=%{size_download}\n" "$BASE$U"
  done
done

echo "=== B VARIANZ /de/admin/config 5x ==="
for i in 1 2 3 4 5; do
  curl -s -b "$JAR" --max-time 60 -o /dev/null -w "cfg$i: ttfb=%{time_starttransfer}\n" "$BASE/de/admin/config"
done

echo "=== C SESSION-LOCK-TEST: 3 PARALLEL dieselbe Session (/de/admin/content) ==="
for i in 1 2 3; do
  curl -s -b "$JAR" --max-time 90 -o /dev/null -w "par$i: start=%{time_starttransfer} total=%{time_total}\n" "$BASE/de/admin/content" &
done
wait

echo "=== D KONTROLLE: 3 PARALLEL ohne Session (/de/user/login) ==="
for i in 1 2 3; do
  curl -s --max-time 90 -o /dev/null -w "anon$i: start=%{time_starttransfer} total=%{time_total}\n" "$BASE/de/user/login" &
done
wait

echo "=== E REDIRECT-KETTE 2. Durchlauf (ULI erneut, warm) ==="
ULI2=$($DRUSH user:login --uri=$BASE 2>/dev/null | grep -o 'https://[^ ]*' | tail -1)
curl -s -b "$JAR" -L --max-time 60 -o /dev/null -w "uli2: %{http_code} ttfb=%{time_starttransfer} total=%{time_total} redirs=%{num_redirects}\n" "$ULI2"

echo "=== F KLEINSTE DYNAMISCHE AUTH-SEITE vs. GROSSE (Delta-Analyse) ==="
for U in /de/user/1 /de/admin/content /de/admin/modules; do
  curl -s -b "$JAR" --max-time 60 -o /dev/null -w "$U: ttfb=%{time_starttransfer} size=%{size_download}\n" "$BASE$U"
done

rm -f "$JAR"
echo DONE
