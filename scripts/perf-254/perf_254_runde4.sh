#!/bin/bash
# WAITING 254 Runde 4 — HTTP-Zeit der Teamer-Seiten (Philipps Arbeitsseiten) + Probe 2
set -u
cd ~/web || exit 1
BASE=https://www.watercraft-fishing.com
JAR=/tmp/perf_jar4_$$.txt
ULI=$(~/bin/php vendor/drush/drush/drush.php user:login --uri=$BASE 2>/dev/null | grep -o 'https://[^ ]*' | tail -1)
curl -s -c "$JAR" -L --max-time 40 -o /dev/null "$ULI"

echo "=== HTTP-BOESEWICHTE: Teamer-/Challenges-Seiten (3x je, kalt+warm) ==="
for U in /de/teamer/challenges /de/admin/team-challenges/redeem /de/admin/teamer /de/teamer/credits /de/admin/aeo/hubs; do
  for i in 1 2 3; do
    curl -s -b "$JAR" --max-time 60 -o /dev/null -w "$U #$i: %{http_code} ttfb=%{time_starttransfer} total=%{time_total} size=%{size_download}\n" "$BASE$U"
  done
done

echo "=== PROBE 2 (Query-Herkunft) ==="
~/bin/php -d memory_limit=512M vendor/drush/drush/drush.php scr ~/perf_probe_254b.php
echo "EXIT=$?"
rm -f "$JAR"
echo "RUNDE4_DONE"
