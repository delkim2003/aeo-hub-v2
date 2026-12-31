<?php

/**
 * @file
 * P42: Seite hinter dem Beta-Gate per Sub-Request rendern (probe:post).
 *
 * Aufruf: drush --uri=https://HOST php:script probe-render
 * --script-path=../drush -- /pfad. Ausgabe: Body, dann "---HTTP:<code>".
 * SUB_REQUEST ist Pflicht: der Page-Cache speichert nur Main-Requests, so
 * landet nie Beta-Inhalt im anonymen Cache.
 */

declare(strict_types=1);

use Drupal\Core\Session\UserSession;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\HttpKernelInterface;

$path = $extra[0] ?? '/';
$main = \Drupal::requestStack()->getCurrentRequest();
$base = $main->getSchemeAndHttpHost();

// Nur Rolle "authenticated", nichts gespeichert. Die uid gehoert keinem Konto
// und kollidiert nicht mit dem Render-Cache von anonym (uid 0).
\Drupal::service('account_switcher')->switchTo(new UserSession([
  'uid' => 2147483647,
  'roles' => ['authenticated'],
]));
// Den Benutzer bekommt der Negotiator sonst nur im Main-Request.
\Drupal::service('language_negotiator')->setCurrentUser(\Drupal::currentUser());

$code = 500;
$body = '';
for ($hop = 0; $hop <= 5; $hop++) {
  $request = Request::create($base . $path);
  if ($main->hasSession()) {
    $request->setSession($main->getSession());
  }
  $response = \Drupal::service('http_kernel')->handle($request, HttpKernelInterface::SUB_REQUEST);
  $code = $response->getStatusCode();
  $body = (string) $response->getContent();
  $location = (string) $response->headers->get('Location');
  if (!$response->isRedirection() || $location === '') {
    break;
  }
  $path = str_starts_with($location, $base) ? substr($location, strlen($base)) : $location;
}

print $body . "\n---HTTP:" . $code;
