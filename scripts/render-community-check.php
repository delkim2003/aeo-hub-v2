<?php
// Render probe for /community page.
use Symfony\Component\HttpFoundation\Request;

$account = \Drupal\user\Entity\User::load(1);
\Drupal::service('account_switcher')->switchTo($account);

$request = Request::create('http://localhost/community');
$request->headers->set('Host', 'localhost');
$response = \Drupal::service('http_kernel')->handle($request);
$html = (string) $response->getContent();

echo "STATUS:" . $response->getStatusCode() . "\n";
echo "HTMLLEN:" . strlen($html) . "\n";
echo "HERO:" . substr_count($html, 'community-hero') . "\n";
echo "WILLKOMMEN:" . substr_count($html, 'WILLKOMMEN') . "\n";
echo "FAMIGLIA:" . substr_count($html, 'LA FAMIGLIA') . "\n";
echo "ABOUT:" . substr_count($html, 'community-about') . "\n";
echo "WASIST:" . substr_count($html, 'WAS IST LA FAMIGLIA') . "\n";
echo "PACKAGE:" . substr_count($html, 'community-package') . "\n";
echo "STARTER:" . substr_count($html, 'STARTER BOX') . "\n";
echo "STEPS:" . substr_count($html, 'community-steps') . "\n";
echo "MEMBER:" . substr_count($html, 'SO WIRST DU MEMBER') . "\n";
echo "CTABAND:" . substr_count($html, 'community-cta-band') . "\n";
echo "BEREIT:" . substr_count($html, 'BEREIT FÜR DIE FAMILIE') . "\n";
echo "JETZT:" . substr_count($html, 'Jetzt Member werden') . "\n";
echo "MEHR:" . substr_count($html, 'Mehr erfahren') . "\n";
echo "NAVBAR:" . substr_count($html, 'navbar__container') . "\n";
echo "FOOTER:" . substr_count($html, 'footer') . "\n";
echo "ARRAY:" . substr_count($html, '>Array<') . "\n";
echo "ESCAPED:" . substr_count($html, '&lt;p&gt;') . "\n";

// CTA check
preg_match_all('/href="([^"]*55329600405842[^"]*)"/', $html, $m);
echo "CTA_CART:" . count($m[1]) . "->" . implode('|', $m[1]) . "\n";

// Snip first content
echo "SNIP:" . substr(strip_tags($html), 0, 300) . "\n";

\Drupal::service('account_switcher')->switchBack();