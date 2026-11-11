<?php
/**
 * @file
 * Probe 3 WAITING 254: Herkunft der 1391 key_value-Reads auf /de/admin/config.
 */

use Drupal\Core\Database\Database;
use Drupal\Core\Session\UserSession;
use Symfony\Component\HttpFoundation\Request;

$account_switcher = \Drupal::service('account_switcher');
$account_switcher->switchTo(new UserSession(['uid' => 1]));

$route = '/de/admin/config';
for ($run = 1; $run <= 2; $run++) {
  Database::startLog('p254c');
  $request = Request::create($route);
  $response = \Drupal::service('http_kernel')->handle($request);
  $log = Database::getLog('p254c');
}
printf("status=%s\n", $response->getStatusCode());

// key_value-Reads nach Collection + Caller gruppieren.
$groups = [];
$sample = NULL;
foreach ($log as $entry) {
  if (strpos($entry['query'], 'FROM "key_value"') === FALSE && strpos($entry['query'], "FROM `key_value`") === FALSE) {
    continue;
  }
  $collection = isset($entry['args'][':collection']) ? (string) $entry['args'][':collection'] : '?';
  $caller = $entry['caller'];
  if (is_array($caller)) {
    $c = [];
    foreach (['class', 'function', 'type', 'file'] as $k) {
      if (isset($caller[$k])) {
        $c[] = $caller[$k];
      }
    }
    $caller = $c ? implode('', $c) : json_encode($caller);
  }
  $key = $collection . ' | ' . $caller;
  $groups[$key] = ($groups[$key] ?? 0) + 1;
  if ($sample === NULL) {
    $sample = json_encode($entry['caller']);
  }
}
arsort($groups);
printf("key_value-Gruppen (Gesamt %d):\n", array_sum($groups));
foreach (array_slice($groups, 0, 15, TRUE) as $k => $c) {
  printf("  %4dx %s\n", $c, substr($k, 0, 160));
}
printf("caller-Struktur (roh, 1. Eintrag): %s\n", substr((string) $sample, 0, 300));
print "PROBE3_DONE\n";
