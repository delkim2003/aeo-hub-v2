<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_hub\Kernel;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;

/**
 * Update 8009: Shopify-Absatz in der Datenschutzerklaerung.
 *
 * @group aeo_hub
 */
final class PrivacyPolicyKernelTest extends KernelTestBase {

  private const string BEFORE = '<h3>11. Social Media</h3><p>Links.</p>'
    . "\n\n<h3>12. Eingebettete Inhalte und Schriften</h3>\n<p>Die Schriften werden lokal ausgeliefert.</p>";

  private const string AFTER = "\n\n<h3>13. Speicherdauer</h3><p>14 Tage</p>";

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'node', 'field', 'text', 'file', 'image', 'link',
    'block_content', 'dblog', 'media', 'ai', 'options', 'datetime', 'filter',
    'taxonomy', 'entity_reference_revisions', 'paragraphs', 'path_alias',
    'views', 'contact', 'redirect', 'aeo_multihub', 'aeo_sov', 'aeo_hub',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    foreach (['user', 'node', 'path_alias', 'redirect'] as $type) {
      $this->installEntitySchema($type);
    }
    $this->installSchema('node', ['node_access']);
    NodeType::create(['type' => 'page', 'name' => 'Seite'])->save();
    FieldStorageConfig::create(['field_name' => 'body', 'entity_type' => 'node', 'type' => 'text_long'])->save();
    FieldConfig::create(['field_name' => 'body', 'entity_type' => 'node', 'bundle' => 'page'])->save();
    $this->container->get('module_handler')->loadInclude('aeo_hub', 'install');
  }

  /**
   * Legt Node 49 mit diesem Text an.
   */
  private function createPolicy(string $body): void {
    Node::create([
      'nid' => 49,
      'type' => 'page',
      'title' => 'Datenschutzerklaerung',
      'body' => ['value' => $body, 'format' => 'full_html'],
    ])->save();
  }

  /**
   * Liest Node 49 am Cache vorbei.
   */
  private function loadPolicy(): Node {
    $node = $this->container->get('entity_type.manager')->getStorage('node')->loadUnchanged(49);
    $this->assertInstanceOf(Node::class, $node);
    return $node;
  }

  /**
   * Der Absatz steht am Ende von Ziffer 12, der Rest bleibt gleich.
   */
  public function testInsertsPassageOnce(): void {
    $this->createPolicy(self::BEFORE . self::AFTER);
    $oldRevision = $this->loadPolicy()->getRevisionId();

    $sandbox = [];
    $this->assertStringContainsString('ergaenzt', aeo_hub_update_8009($sandbox));
    $this->assertSame(1, $sandbox['#finished']);
    $node = $this->loadPolicy();
    $body = (string) $node->get('body')->value;
    $this->assertStringStartsWith(self::BEFORE . "\n<p>Auf Seiten des Portals", $body);
    $this->assertStringEndsWith('im Footer).</p>' . self::AFTER, $body);
    $this->assertSame('full_html', $node->get('body')->format);
    $this->assertNotSame($oldRevision, $node->getRevisionId());

    $sandbox = [];
    $this->assertStringContainsString('schon vorhanden', aeo_hub_update_8009($sandbox));
    $this->assertSame($node->getRevisionId(), $this->loadPolicy()->getRevisionId());
    $this->assertSame($body, (string) $this->loadPolicy()->get('body')->value);
  }

  /**
   * Ohne Ziffer 12 bricht das Update ab und aendert nichts.
   */
  public function testFailsWithoutSection(): void {
    $this->createPolicy('<p>Anderer Aufbau</p>');
    $sandbox = [];
    try {
      aeo_hub_update_8009($sandbox);
      $this->fail('Erwartet: RuntimeException.');
    }
    catch (\RuntimeException $e) {
      $this->assertStringContainsString('Ziffer 12', $e->getMessage());
    }
    $this->assertSame('<p>Anderer Aufbau</p>', (string) $this->loadPolicy()->get('body')->value);
    $this->assertArrayNotHasKey('#finished', $sandbox);
  }

  /**
   * Ein Verweis auf Google Fonts verletzt die Post-Condition.
   */
  public function testFailsOnGoogleFonts(): void {
    $this->createPolicy('<p>Wir nutzen Google Fonts.</p>' . self::BEFORE . self::AFTER);
    $sandbox = [];
    $this->expectExceptionMessage('nennt noch Google Fonts');
    aeo_hub_update_8009($sandbox);
  }

}
