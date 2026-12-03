<?php
// Regression probe: / (home), /de/contact (Kontakt)
use Symfony\Component\HttpFoundation\Request;

$account = \Drupal\user\Entity\User::load(1);
\Drupal::service('account_switcher')->switchTo($account);

foreach (['/' => 'home', '/de/contact' => 'contact'] as $path => $label) {
  $request = Request::create("http://localhost$path");
  $response = \Drupal::service('http_kernel')->handle($request);
  $code = $response->getStatusCode();
  $html = (string) $response->getContent();
  echo "$label: STATUS=$code LEN=" . strlen($html) . "\n";
}
\Drupal::service('account_switcher')->switchBack();