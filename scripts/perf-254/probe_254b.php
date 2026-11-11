<?php
/**
 * @file
 * Probe 2 WAITING 254: Query-Herkunft /de/admin/config + Profiling Teamer-Seiten.
 */

use Drupal\Core\Database\Database;
use Drupal\Core\Session\UserSession;
use Symfony\Component\HttpFoundation\Request;

$account_switcher = \Drupal::service('account_switcher');
$account_switcher->switchTo(new UserSession(['uid' => 1]));

$routes = [
  '/de/admin/config',
  '/de/teamer/challenges',
  '/de/admin/team-challenges/redeem',
  '/de/admin/teamer',
  '/de/admin/content',
];

foreach ($routes as $route) {
  for ($run = 1; $run <= 2; $run++) {
    Database::startLog('p254b');
    $t0 = microtime(TRUE);
    try {
      $request = Request::create($route);
      $response = \Drupal::service('http_kernel')->handle($request);
      $status = $response->getStatusCode();
    }
    catch (\Throwable $e) {
      $status = 'ERR: ' . substr($e->getMessage(), 0, 80);
    }
    $dt = microtime(TRUE) - $t0;
    $log = Database::getLog('p254b');
    if ($run === 1) {
      continue;
    }
    $n = 0;
    $dbms = 0.0;
    $by_query = [];
    foreach ($log as $entry) {
      $n++;
      $dbms += $entry['time'];
      if (preg_match('/^INSERT INTO `?watchdog/i', $entry['query'])) {
        continue;
      }
      $key = substr(preg_replace('/\s+/', ' ', $entry['query']), 0, 110);
      if (!isset($by_query[$key])) {
        $by_query[$key] = ['count' => 0, 'caller' => $entry['caller']];
      }
      $by_query[$key]['count']++;
    }
    printf("\n%s: status=%s render=%.3fs queries=%d db_ms=%.1f\n", $route, $status, $dt, $n, $dbms * 1000);
    uasort($by_query, function ($a, $b) {
      return $b['count'] <=> $a['count'];
    });
    foreach (array_slice($by_query, 0, 10, TRUE) as $q => $info) {
      $caller = $info['caller'];
      if (is_array($caller)) {
        $caller = implode(' > ', array_map(function ($c) {
          return is_scalar($c) ? (string) $c : (isset($c['function']) ? $c['function'] : '?');
        }, array_slice($caller, -3)));
      }
      printf("   %4dx | %s | caller: %s\n", $info['count'], $q, substr((string) $caller, 0, 90));
    }
  }
}
print "\nPROBE2_DONE\n";
