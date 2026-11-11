#!/bin/bash
# WAITING 254: Web-SAPI OPcache-Status-Check (Probe selbstloeschend)
set -u
echo "=== DOCROOT-FINDUNG ==="
readlink -f ~/web
ls -la ~/web | head -12
DOC=""
for D in "$HOME/web/watercrafthub" "$(readlink -f ~/web)" "$HOME/web"; do
  if [ -f "$D/index.php" ] || [ -f "$D/core/lib/Drupal.php" ]; then DOC="$D"; break; fi
done
echo "DOCROOT=$DOC"
[ -z "$DOC" ] && { echo "KEIN_DOCROOT"; exit 1; }

cat > "$DOC/opcache_probe_254.php" <<'EOF'
<?php
header('Content-Type: text/plain');
echo 'sapi=' . php_sapi_name() . PHP_EOL;
echo 'php=' . PHP_VERSION . PHP_EOL;
echo 'opcache.enable=' . ini_get('opcache.enable') . PHP_EOL;
echo 'opcache.enable_cli=' . ini_get('opcache.enable_cli') . PHP_EOL;
echo 'opcache.memory_consumption=' . ini_get('opcache.memory_consumption') . PHP_EOL;
echo 'zend_extension_loaded=' . (extension_loaded('Zend OPcache') ? 'JA' : 'NEIN') . PHP_EOL;
if (function_exists('opcache_get_status')) {
  $s = @opcache_get_status(FALSE);
  if ($s === FALSE) {
    echo "opcache_get_status=FALSE (nicht aktiv)" . PHP_EOL;
  }
  elseif (is_array($s)) {
    echo 'opcache_enabled=' . var_export($s['opcache_enabled'] ?? NULL, TRUE) . PHP_EOL;
    echo 'cached_scripts=' . ($s['num_cached_scripts'] ?? '?') . PHP_EOL;
    $st = $s['opcache_statistics'] ?? [];
    echo 'hits=' . ($st['hits'] ?? '?') . ' misses=' . ($st['misses'] ?? '?') . PHP_EOL;
  }
}
else {
  echo 'opcache_get_status=nicht vorhanden' . PHP_EOL;
}
EOF
chmod 644 "$DOC/opcache_probe_254.php"
echo "=== WEB-ABFRAGE ==="
curl -s --max-time 20 "https://www.watercraft-fishing.com/opcache_probe_254.php"
echo
echo "=== CLEANUP ==="
rm -f "$DOC/opcache_probe_254.php"
if [ -f "$DOC/opcache_probe_254.php" ]; then echo "WARN: Probe noch vorhanden!"; else echo "Probe geloescht"; fi
echo DONE
