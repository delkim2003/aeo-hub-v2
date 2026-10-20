<?php

/**
 * score_e2e_005.php — E2E-Score-Test für den PRODUCTS-Faktor.
 *
 * Patch PATCH-2026-10-19-011: Produkte einbetten (Paragraph product_embed)
 * + Score-Kriterium 'products' (max 3, weight 3); factorContent 15 -> 12.
 *
 * Aufruf:
 *   ./vendor/bin/drush php:script scripts/score_e2e_005.php
 *
 * Prüft:
 *  - Node MIT eingebettetem Produkt (field_product_embeds -> field_products
 *    nicht-leer) => products-Faktor 3/3.
 *  - Node OHNE eingebettetes Produkt => products-Faktor 0/3.
 *  - Summe aller Faktor-max-Werte == 100 (Invariante nach 15 -> 12 + products 3).
 */

use Drupal\node\Entity\Node;
use Drupal\paragraphs\Entity\Paragraph;

$calc = \Drupal::service('aeo_analytics.score_calculator');
$cleanup = [];
$ok = TRUE;

try {
  // ── 1. Test-Produkt anlegen (field_hub_reference ist Pflichtfeld). ──
  $product = Node::create([
    'type' => 'product',
    'title' => 'E2E Score 005 Testprodukt ' . uniqid(),
    'field_hub_reference' => 'default',
    'field_shopify_price' => '12,90',
    'field_shopify_image_url' => 'https://example.test/test.jpg',
    'field_shopify_product_type' => 'Boilie',
    'status' => 1,
    'uid' => 1,
  ]);
  $product->save();
  $cleanup[] = $product;

  // ── 2. Blog MIT eingebettetem Produkt (ungespeichert, wie LiveScoreController). ──
  $embed = Paragraph::create([
    'type' => 'product_embed',
    'field_embed_title' => 'Meine Empfehlung',
    'field_products' => [['target_id' => $product->id()]],
  ]);

  $blogWith = Node::create([
    'type' => 'blog',
    'title' => 'E2E Score 005 MIT Produkt ' . uniqid(),
    'field_hub_reference' => 'default',
    'status' => 1,
    'uid' => 1,
  ]);
  $blogWith->get('field_product_embeds')->appendItem($embed);

  $resultWith = $calc->calculateNodeScore($blogWith);
  $factorsWith = $resultWith['factors'];
  $productsFactor = NULL;
  foreach ($factorsWith as $f) {
    if ($f['name'] === 'products') {
      $productsFactor = $f;
      break;
    }
  }
  $sumMaxWith = array_sum(array_column($factorsWith, 'max'));

  // ── 3. Blog OHNE eingebettetes Produkt. ──
  $blogWithout = Node::create([
    'type' => 'blog',
    'title' => 'E2E Score 005 OHNE Produkt ' . uniqid(),
    'field_hub_reference' => 'default',
    'status' => 1,
    'uid' => 1,
  ]);

  $resultWithout = $calc->calculateNodeScore($blogWithout);
  $factorsWithout = $resultWithout['factors'];
  $productsFactorWithout = NULL;
  foreach ($factorsWithout as $f) {
    if ($f['name'] === 'products') {
      $productsFactorWithout = $f;
      break;
    }
  }
  $sumMaxWithout = array_sum(array_column($factorsWithout, 'max'));

  // ── Ausgabe ──
  echo "=== score_e2e_005 (PRODUCTS) ===\n";
  echo "Faktoren-Anzahl: " . count($factorsWith) . "\n";
  if ($productsFactor !== NULL) {
    echo "MIT Produkt  -> products: {$productsFactor['score']}/{$productsFactor['max']} (count={$productsFactor['detail']['count']})\n";
  }
  if ($productsFactorWithout !== NULL) {
    echo "OHNE Produkt  -> products: {$productsFactorWithout['score']}/{$productsFactorWithout['max']} (count={$productsFactorWithout['detail']['count']})\n";
  }
  echo "Summe max (MIT):  {$sumMaxWith}\n";
  echo "Summe max (OHNE): {$sumMaxWithout}\n";
  echo "Score total (MIT): {$resultWith['score']} ({$resultWith['level']})\n";
  echo "Score total (OHNE): {$resultWithout['score']} ({$resultWithout['level']})\n";

  // ── Assertions ──
  $errors = [];
  if ($productsFactor === NULL) {
    $errors[] = 'products-Faktor fehlt (MIT).';
  }
  elseif ($productsFactor['score'] !== 3 || $productsFactor['max'] !== 3) {
    $errors[] = "products (MIT) erwartet 3/3, got {$productsFactor['score']}/{$productsFactor['max']}.";
  }
  if ($productsFactorWithout === NULL) {
    $errors[] = 'products-Faktor fehlt (OHNE).';
  }
  elseif ($productsFactorWithout['score'] !== 0 || $productsFactorWithout['max'] !== 3) {
    $errors[] = "products (OHNE) erwartet 0/3, got {$productsFactorWithout['score']}/{$productsFactorWithout['max']}.";
  }
  if ($sumMaxWith !== 100) {
    $errors[] = "Summe max (MIT) erwartet 100, got {$sumMaxWith}.";
  }
  if ($sumMaxWithout !== 100) {
    $errors[] = "Summe max (OHNE) erwartet 100, got {$sumMaxWithout}.";
  }

  if ($errors) {
    $ok = FALSE;
    echo "\nFEHLER:\n";
    foreach ($errors as $e) {
      echo "  - $e\n";
    }
  }
  else {
    echo "\nOK: PRODUCTS-Faktor 3/3 (MIT), 0/3 (OHNE), Summe max = 100.\n";
  }
}
catch (\Throwable $e) {
  $ok = FALSE;
  echo "EXCEPTION: " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n";
}
finally {
  foreach ($cleanup as $entity) {
    try {
      $entity->delete();
    }
    catch (\Throwable $ignored) {
    }
  }
  echo "Cleanup: " . count($cleanup) . " Entities geloescht.\n";
}

exit($ok ? 0 : 1);