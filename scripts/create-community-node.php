<?php
// Create Community page node + path alias + menu link.
// Run: ./vendor/bin/drush scr scripts/create-community-node.php

use Drupal\node\Entity\Node;

// 1. Check if node already exists
$existing = \Drupal::entityTypeManager()
  ->getStorage('node')
  ->loadByProperties(['type' => 'page', 'title' => 'Community']);
if (!empty($existing)) {
  $node = reset($existing);
  echo "Node already exists: nid=" . $node->id() . ", alias=" . ($node->toUrl()->toString() ?? 'NONE') . "\n";
}
else {
  $node = Node::create([
    'type' => 'page',
    'title' => 'Community',
    'status' => 1, // published
    'field_hub_reference' => 'default',
  ]);
  $node->save();
  echo "Created node: nid=" . $node->id() . "\n";
}

// 2. Set/update path alias
$alias_storage = \Drupal::entityTypeManager()->getStorage('path_alias');
$existing_alias = $alias_storage->loadByProperties(['path' => '/node/' . $node->id()]);
if (!empty($existing_alias)) {
  $alias = reset($existing_alias);
  $alias->set('alias', '/community');
  $alias->save();
  echo "Updated alias: " . $alias->getAlias() . "\n";
}
else {
  $alias = $alias_storage->create([
    'path' => '/node/' . $node->id(),
    'alias' => '/community',
  ]);
  $alias->save();
  echo "Created alias: /community → /node/" . $node->id() . "\n";
}

// 3. Add 'Community' menu link to main menu if not present
$menu_link_storage = \Drupal::entityTypeManager()->getStorage('menu_link_content');
$existing_links = $menu_link_storage->loadByProperties(['menu_name' => 'main', 'title' => 'Community']);
if (empty($existing_links)) {
  $menu_link = $menu_link_storage->create([
    'title' => 'Community',
    'link' => ['uri' => 'internal:/community'],
    'menu_name' => 'main',
    'weight' => 3, // after Produkte
    'expanded' => FALSE,
    'enabled' => TRUE,
  ]);
  $menu_link->save();
  echo "Created menu link: Community → /community\n";
}
else {
  echo "Menu link 'Community' already exists.\n";
}

echo "\nDONE. nid=" . $node->id() . ", alias=/community\n";