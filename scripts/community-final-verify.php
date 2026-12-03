<?php
// Final verify: Community page complete render + menu check.
use Symfony\Component\HttpFoundation\Request;

$account = \Drupal\user\Entity\User::load(1);
\Drupal::service('account_switcher')->switchTo($account);

echo "=== COMMUNITY PAGE RENDER ===\n";
$request = Request::create('http://localhost/community');
$response = \Drupal::service('http_kernel')->handle($request);
$html = (string) $response->getContent();
echo "STATUS: " . $response->getStatusCode() . "\n";
echo "HTML_LEN: " . strlen($html) . "\n";

// Section markers
$checks = [
  'community-hero' => 0, 'WILLKOMMEN BEI' => 0, 'LA FAMIGLIA' => 0,
  'community-about' => 0, 'WAS IST LA FAMIGLIA' => 0,
  'community-package' => 0, 'STARTER BOX' => 0, '69 €' => 0,
  'community-steps' => 0, 'SO WIRST DU MEMBER' => 0,
  'community-cta-band' => 0, 'BEREIT FÜR DIE FAMILIE' => 0,
  'Jetzt Member werden' => 0, 'Mehr erfahren' => 0,
];
foreach ($checks as $k => &$v) { $v = substr_count($html, $k); echo "$k: $v\n"; }
echo ">Array<: " . substr_count($html, '>Array<') . "\n";
echo "&lt;p&gt;: " . substr_count($html, '&lt;p&gt;') . "\n";

preg_match_all('/href="([^"]*55329600405842[^"]*)"/', $html, $m);
echo "CTA_CART_COUNT: " . count($m[1]) . "\n";
foreach ($m[1] as $i => $href) { echo "CTA[$i]: $href\n"; }

echo "NAVBAR: " . (str_contains($html, 'navbar__container') ? 'YES' : 'NO') . "\n";
echo "FOOTER: " . (str_contains($html, 'footer') ? 'YES' : 'NO') . "\n";

// Check Community is in menu items rendered
echo "MENU_COMMUNITY: " . substr_count($html, 'Community') . "\n";

// Check 'KARPENANGLER' vs 'KARPFENANGLER' (should be latter, not former)
echo "KARPENANGLER_OLD: " . substr_count($html, 'KARPENANGLER') . "\n";
echo "KARPFENANGLER_NEW: " . substr_count($html, 'Karpfenangler') . "\n";

echo "\n=== REGRESSION ===\n";
foreach (['/' => 'home', '/de/contact' => 'contact'] as $p => $l) {
  $r = Request::create("http://localhost$p");
  $resp = \Drupal::service('http_kernel')->handle($r);
  echo "$l: STATUS=" . $resp->getStatusCode() . " LEN=" . strlen((string)$resp->getContent()) . "\n";
}

\Drupal::service('account_switcher')->switchBack();