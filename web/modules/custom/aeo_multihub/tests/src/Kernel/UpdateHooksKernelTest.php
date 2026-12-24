<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_multihub\Kernel;

use Drupal\aeo_multihub\Entity\Hub;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\paragraphs\Entity\Paragraph;

/**
 * Update-Hooks nach abgebrochenem Lauf und vor drohendem Datenverlust.
 *
 * Schuetzt die Guards und Post-Conditions aus dem Deploy-Audit (O2, O5, R4).
 *
 * @group aeo_multihub
 */
final class UpdateHooksKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'node', 'field', 'text', 'file', 'image', 'link',
    'block_content', 'dblog', 'media', 'ai', 'options', 'datetime', 'filter',
    'entity_reference_revisions',
    'paragraphs', 'views', 'media_library', 'aeo_multihub',
  ];

  /**
   * Hook 8032 schreibt allowed_values bewusst am Config-Schema vorbei.
   *
   * @var string[]
   */
  protected static $configSchemaCheckerExclusions = [
    'field.field.paragraph.frontpage_section.field_section_type',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('node');
    $this->installEntitySchema('paragraph');
    $this->installEntitySchema('aeo_hub');
    $this->installSchema('node', ['node_access']);
    $this->container->get('module_handler')->loadInclude('aeo_multihub', 'install');
    foreach (['blog', 'faq', 'product'] as $type) {
      NodeType::create(['type' => $type, 'name' => $type])->save();
    }
  }

  /**
   * Legt ein Node-Feld samt Bundle-Feld an.
   */
  private function createNodeField(string $name, string $type, string $bundle, array $settings = [], int $cardinality = 1): void {
    if (FieldStorageConfig::load('node.' . $name) === NULL) {
      FieldStorageConfig::create([
        'field_name' => $name,
        'entity_type' => 'node',
        'type' => $type,
        'settings' => $settings,
        'cardinality' => $cardinality,
      ])->save();
    }
    FieldConfig::create(['field_name' => $name, 'entity_type' => 'node', 'bundle' => $bundle])->save();
  }

  /**
   * Fuehrt einen Hook aus, der abbrechen muss, und liefert die Meldung.
   */
  private function runExpectingAbort(string $function): string {
    $sandbox = [];
    try {
      $function($sandbox);
    }
    catch (\RuntimeException $e) {
      return $e->getMessage();
    }
    $this->fail($function . ' haette abbrechen muessen.');
  }

  /**
   * Hook 8018: Abbruch nach dem Storage — der naechste Lauf holt das Feld nach.
   */
  public function testUpdate8018CompletesHalfRun(): void {
    FieldStorageConfig::create([
      'field_name' => 'field_featured',
      'entity_type' => 'node',
      'type' => 'boolean',
    ])->save();
    $sandbox = [];
    aeo_multihub_update_8018($sandbox);
    $this->assertNotNull(FieldConfig::load('node.product.field_featured'));
  }

  /**
   * Hook 8019: Abbruch nach dem Node-Typ — der naechste Lauf holt die Felder nach.
   */
  public function testUpdate8019CompletesHalfRun(): void {
    NodeType::create(['type' => 'promotion', 'name' => 'Aktion'])->save();
    $sandbox = [];
    aeo_multihub_update_8019($sandbox);
    $fields = [
      'field_promo_image',
      'field_promo_text',
      'field_promo_date_from',
      'field_promo_date_to',
      'field_hub_reference',
    ];
    foreach ($fields as $field) {
      $this->assertNotNull(FieldConfig::load('node.promotion.' . $field), $field);
    }
  }

  /**
   * Hook 8021: Abbruch nach der ersten Spalte — der naechste Lauf ergaenzt den Rest.
   */
  public function testUpdate8021CompletesHalfRun(): void {
    $schema = $this->container->get('database')->schema();
    if (!$schema->fieldExists('aeo_hub', 'field_featured_count')) {
      $schema->addField('aeo_hub', 'field_featured_count', ['type' => 'int', 'not null' => TRUE, 'default' => 4]);
    }
    $sandbox = [];
    aeo_multihub_update_8021($sandbox);
    foreach (['field_featured_count', 'field_promotions_enabled', 'field_frontpage_hero_style'] as $column) {
      $this->assertTrue($schema->fieldExists('aeo_hub', $column), $column);
    }
    $this->assertSame(1, $sandbox['#finished']);
  }

  /**
   * Hook 8008: alle Referenzen von nid 18 werden migriert, danach faellt das Feld.
   */
  public function testUpdate8008MigratesAllReferences(): void {
    $this->createNodeField('field_faq_reference', 'entity_reference', 'blog', ['target_type' => 'node'], -1);
    $faqs = [];
    foreach (['Frage A', 'Frage B'] as $title) {
      $faq = Node::create(['type' => 'faq', 'title' => $title]);
      $faq->save();
      $faqs[] = $faq;
    }
    Node::create(['type' => 'blog', 'title' => 'Blog', 'nid' => 18, 'field_faq_reference' => $faqs])->enforceIsNew()->save();

    $sandbox = [];
    aeo_multihub_update_8008($sandbox);
    $questions = array_map(
      static fn ($paragraph): string => $paragraph->get('field_question')->value,
      Node::load(18)->get('field_faq_items')->referencedEntities()
    );
    $this->assertSame(['Frage A', 'Frage B'], $questions);
    $this->assertNull(FieldConfig::load('node.blog.field_faq_reference'));

    // Zweiter Lauf (neuer Prozess = leerer Cache): keine Duplikate.
    $this->container->get('entity_type.manager')->getStorage('node')->resetCache();
    $sandbox = [];
    aeo_multihub_update_8008($sandbox);
    $this->container->get('entity_type.manager')->getStorage('node')->resetCache();
    $this->assertCount(2, Node::load(18)->get('field_faq_items'));
  }

  /**
   * Hook 8008: ein anderer Blog mit Referenzen stoppt das Loeschen.
   */
  public function testUpdate8008KeepsUnmigratedReferences(): void {
    $this->createNodeField('field_faq_reference', 'entity_reference', 'blog', ['target_type' => 'node'], -1);
    $faq = Node::create(['type' => 'faq', 'title' => 'Frage']);
    $faq->save();
    $blog = Node::create(['type' => 'blog', 'title' => 'Anderer Blog', 'field_faq_reference' => [$faq]]);
    $blog->save();

    $this->assertStringContainsString('1 Blog(s)', $this->runExpectingAbort('aeo_multihub_update_8008'));
    $this->assertNotNull(FieldConfig::load('node.blog.field_faq_reference'));
    $this->assertCount(1, Node::load($blog->id())->get('field_faq_reference'));
  }

  /**
   * Hook 8030: ohne Zielfeld am Produkt bleibt field_featured erhalten.
   */
  public function testUpdate8030KeepsSourceWithoutTarget(): void {
    $this->createNodeField('field_featured', 'boolean', 'product');
    FieldStorageConfig::create([
      'field_name' => 'field_featured_hubs',
      'entity_type' => 'node',
      'type' => 'entity_reference',
      'settings' => ['target_type' => 'aeo_hub'],
      'cardinality' => -1,
    ])->save();
    $product = Node::create(['type' => 'product', 'title' => 'P', 'field_featured' => 1]);
    $product->save();

    $this->runExpectingAbort('aeo_multihub_update_8030');
    $this->assertNotNull(FieldConfig::load('node.product.field_featured'));
    $this->assertSame('1', (string) Node::load($product->id())->get('field_featured')->value);
  }

  /**
   * Hook 8030: migriert, laesst gepflegte Hubs stehen und schont andere Bundles.
   */
  public function testUpdate8030MigratesAndKeepsOtherBundles(): void {
    foreach (['default', 'boilies'] as $id) {
      Hub::create(['hub_id' => $id, 'hub_name' => $id])->save();
    }
    $this->createNodeField('field_featured', 'boolean', 'product');
    $this->createNodeField('field_featured', 'boolean', 'blog');
    $this->createNodeField('field_shopify_product_type', 'string', 'product');
    $this->createNodeField('field_shopify_tags', 'string', 'product');
    $this->createNodeField('field_featured_hubs', 'entity_reference', 'product', ['target_type' => 'aeo_hub'], -1);
    $new = Node::create(['type' => 'product', 'title' => 'Neu', 'field_featured' => 1]);
    $new->save();
    $edited = Node::create([
      'type' => 'product',
      'title' => 'Gepflegt',
      'field_featured' => 1,
      'field_featured_hubs' => ['boilies'],
    ]);
    $edited->save();

    $sandbox = [];
    aeo_multihub_update_8030($sandbox);
    $this->container->get('entity_type.manager')->getStorage('node')->resetCache();
    $this->assertSame(['default', 'boilies'], array_column(Node::load($new->id())->get('field_featured_hubs')->getValue(), 'target_id'));
    $this->assertSame(['boilies'], array_column(Node::load($edited->id())->get('field_featured_hubs')->getValue(), 'target_id'));
    $this->assertNull(FieldConfig::load('node.product.field_featured'));
    $this->assertNotNull(FieldConfig::load('node.blog.field_featured'));
  }

  /**
   * Hook 8033: Abschnitte werden vollstaendig und mit korrekten Umlauten angelegt.
   */
  public function testUpdate8033WritesUmlauts(): void {
    $this->runExpectingAbort('aeo_multihub_update_8033');
    foreach (['boilies', 'tackle'] as $id) {
      Hub::create(['hub_id' => $id, 'hub_name' => $id])->save();
    }
    $sandbox = [];
    aeo_multihub_update_8032($sandbox);
    aeo_multihub_update_8033($sandbox);

    $texts = '';
    foreach (Hub::loadMultiple() as $hub) {
      foreach ($hub->get('field_frontpage_sections')->referencedEntities() as $section) {
        $texts .= $section->get('field_section_eyebrow')->value . '|' . $section->get('field_section_subtitle')->value . '|';
      }
    }
    $this->assertStringContainsString('MANUFAKTUR-QUALITÄT', $texts);
    $this->assertStringContainsString('wasserlöslichen Attraktoren', $texts);
    $this->assertStringContainsString('empfohlen & geprüft', $texts);
    $this->assertStringNotContainsString('Ã', $texts);
  }

  /**
   * Hook 8036: angepasste Alt-Werte ohne Abschnitte stoppen das Loeschen.
   */
  public function testUpdate8036KeepsCustomisedValues(): void {
    $manager = $this->container->get('entity.definition_update_manager');
    $definition = BaseFieldDefinition::create('string')->setName('blog_title')->setTargetEntityTypeId('aeo_hub');
    $manager->installFieldStorageDefinition('blog_title', 'aeo_hub', 'aeo_multihub', $definition);
    Hub::create(['hub_id' => 'default', 'hub_name' => 'W'])->save();
    $database = $this->container->get('database');
    $database->update('aeo_hub')->fields(['blog_title' => 'Eigener Titel'])->execute();

    $this->assertStringContainsString('Eigener Titel', $this->runExpectingAbort('aeo_multihub_update_8036'));
    $this->assertTrue($database->schema()->fieldExists('aeo_hub', 'blog_title'));

    // Mit Standardwert geht nichts verloren: die Spalte faellt.
    $database->update('aeo_hub')->fields(['blog_title' => 'Neueste Beiträge'])->execute();
    $sandbox = [];
    aeo_multihub_update_8036($sandbox);
    $this->assertFalse($database->schema()->fieldExists('aeo_hub', 'blog_title'));
  }

  /**
   * Hook 8037/8038/8039: Hub-Werte sind nach dem Lauf in der DB lesbar.
   */
  public function testHubValueUpdatesReadBack(): void {
    Hub::create(['hub_id' => 'default', 'hub_name' => 'W'])->save();
    $sandbox = [];
    aeo_multihub_update_8034($sandbox);
    aeo_multihub_update_8037($sandbox);
    aeo_multihub_update_8038($sandbox);
    aeo_multihub_update_8039($sandbox);
    $this->assertSame('shop.watercraft-fishing.com', Hub::load('default')->get('shopify_domain')->value);

    // Die Post-Condition erkennt einen abweichenden DB-Wert.
    $this->expectException(\RuntimeException::class);
    _aeo_multihub_assert_hub_values('test', ['default' => ['shopify_domain' => 'falsch.example']]);
  }

  /**
   * Hook 8040: repariert doppelt kodierte Umlaute ueber mehrere Batches.
   */
  public function testUpdate8040RepairsUmlauts(): void {
    $sandbox = [];
    aeo_multihub_update_8032($sandbox);
    // 50 saubere Abschnitte fuellen den ersten Batch.
    for ($i = 0; $i < 50; $i++) {
      Paragraph::create(['type' => 'frontpage_section', 'field_section_title' => 'März am Ufer'])->save();
    }
    $broken = Paragraph::create([
      'type' => 'frontpage_section',
      'field_section_eyebrow' => 'MANUFAKTUR-QUALITÃ„T Ã–L ÃœBER',
      'field_section_title' => 'MÃ¤rz',
      'field_section_subtitle' => "geprÃ¼ft, wasserlÃ¶slich, groÃŸ, Ã\u{84}Ã\u{96}Ã\u{9C}Ã\u{9F}",
    ]);
    $broken->save();
    $revision_id = $broken->getRevisionId();

    $sandbox = [];
    aeo_multihub_update_8040($sandbox);
    $this->assertLessThan(1, $sandbox['#finished']);
    $message = aeo_multihub_update_8040($sandbox);
    $this->assertSame(1, $sandbox['#finished']);
    $this->assertStringContainsString('vorher 3, nachher 0 (51 ', $message);

    $fixed = $this->container->get('entity_type.manager')->getStorage('paragraph')->loadUnchanged($broken->id());
    $this->assertSame('März', $fixed->get('field_section_title')->value);
    $this->assertSame('MANUFAKTUR-QUALITÄT ÖL ÜBER', $fixed->get('field_section_eyebrow')->value);
    $this->assertSame('geprüft, wasserlöslich, groß, ÄÖÜß', $fixed->get('field_section_subtitle')->value);
    $this->assertSame($revision_id, $fixed->getRevisionId());
    $this->assertSame('März am Ufer', Paragraph::load(1)->get('field_section_title')->value);
  }

  /**
   * Hook 8040: ein nicht zuordenbarer Rest bricht das Update ab.
   */
  public function testUpdate8040StopsOnUnknownLeftovers(): void {
    $sandbox = [];
    aeo_multihub_update_8032($sandbox);
    Paragraph::create(['type' => 'frontpage_section', 'field_section_title' => 'CafÃ©'])->save();
    $this->assertStringContainsString('{"field_section_title":1}', $this->runExpectingAbort('aeo_multihub_update_8040'));
  }

}
