<?php
/**
 * @file
 * Query-Profiling-Probe WAITING 254 (Backend-Redirect-Zeiten).
 * Lauf: drush scr probe (2 Requests pro Route, 2. gewertet).
 */

use Drupal\Core\Database\Database;
use Drupal\Core\Session\UserSession;
use Symfony\Component\HttpFoundation\Request;

// --- Teil 1: DB-RTT + Host-Identitaet (Remote-DB-Hypothese) ---
$conn = Database::getConnection();
$t0 = microtime(true);
for ($i = 0; $i < 50; $i++) {
  $conn->query('SELECT 1')->fetchField();
}
$rtt = (microtime(true) - $t0) * 1000;
printf("DB-RTT: 50x SELECT 1 = %.1f ms total, %.2f ms/query\n", $rtt, $rtt / 50);
$host = $conn->query('SELECT @@hostname h, @@version v')->fetchObject();
printf("DB-Host: %s (%s) | Web-Host: %s | REMOTE=%s\n",
  $host->h, $host->v, gethostname(),
  (strpos($host->h, gethostname()) === false ? 'JA' : 'nein'));

// --- Teil 2: Query-Profiling der Admin-Routen ---
$account_switcher = \Drupal::service('account_switcher');
$account_switcher->switchTo(new UserSession(['uid' => 1]));

$routes = ['/de/user/1', '/de/admin/content', '/de/admin/config', '/de/node/266/edit'];
foreach ($routes as $route) {
  for ($run = 1; $run <= 2; $run++) {
    Database::startLog('perf254');
    $t0 = microtime(true);
    try {
      $request = Request::create($route);
      $response = \Drupal::service('http_kernel')->handle($request);
      $status = $response->getStatusCode();
    }
    catch (\Throwable $e) {
      $status = 'ERR: ' . substr($e->getMessage(), 0, 80);
    }
    $dt = microtime(true) - $t0;
    $log = Database::getLog('perf254');
    $n = 0;
    $dbms = 0.0;
    $wd = 0;
    $groups = [];
    foreach ($log as $entry) {
      $n++;
      $dbms += $entry['time'];
      if (preg_match('/^INSERT INTO `?watchdog/i', $entry['query'])) {
        $wd++;
        continue;
      }
      if (preg_match('/^(?:INSERT INTO|UPDATE|SELECT.*?FROM|DELETE FROM)\s+`?([a-z0-9_]+)/is', $entry['query'], $m)) {
        $g = $m[1];
      }
      else {
        $g = 'other';
      }
      $groups[$g] = ($groups[$g] ?? 0) + 1;
    }
    if ($run === 2) {
      arsort($groups);
      printf("%s: status=%s render=%.3fs queries=%d (davon watchdog-Folge=%d) db_ms=%.1f\n",
        $route, $status, $dt, $n, $wd, $dbms * 1000);
      foreach (array_slice($groups, 0, 12, TRUE) as $g => $c) {
        printf("   %s: %d\n", $g, $c);
      }
    }
  }
}
print "PROBE_DONE\n";
