<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_hub\Kernel;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\user\Entity\Role;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * Llms.txt, Sitemap, Meta-Descriptions und Textkorrektur (SEO-Audit).
 *
 * @group aeo_hub
 */
final class CrawlerFilesKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'node', 'field', 'text', 'file', 'image', 'link',
    'block_content', 'dblog', 'media', 'ai', 'options', 'datetime', 'filter',
    'taxonomy', 'entity_reference_revisions', 'paragraphs', 'aeo_multihub',
    'aeo_sov', 'aeo_hub',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    foreach (['user', 'node', 'taxonomy_term', 'aeo_hub', 'paragraph'] as $type) {
      $this->installEntitySchema($type);
    }
    $this->installSchema('dblog', ['watchdog']);
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['system', 'user']);

    foreach ([
      'body' => ['type' => 'string_long'],
      'field_promo_text' => ['type' => 'string_long'],
      'field_hub_reference' => ['type' => 'entity_reference', 'settings' => ['target_type' => 'aeo_hub']],
    ] as $name => $storage) {
      FieldStorageConfig::create(['field_name' => $name, 'entity_type' => 'node'] + $storage)->save();
    }
    foreach (['blog', 'page', 'promotion'] as $bundle) {
      if (NodeType::load($bundle) === NULL) {
        NodeType::create(['type' => $bundle, 'name' => $bundle])->save();
      }
      foreach (['body', 'field_promo_text', 'field_hub_reference'] as $name) {
        FieldConfig::create(['field_name' => $name, 'entity_type' => 'node', 'bundle' => $bundle])->save();
      }
    }
    foreach ([
      ['hub_id' => 'default', 'hub_name' => 'Watercraft', 'footer_company_name' => 'Watercraft'],
      ['hub_id' => 'boilies', 'hub_name' => 'Boilies', 'subdomain' => 'boilies', 'footer_company_name' => 'Watercraft'],
    ] as $hub) {
      \Drupal::entityTypeManager()->getStorage('aeo_hub')->create($hub)->save();
    }
    // Offenes Beta-Gate: der Test laeuft als Gast.
    Role::load('anonymous')->grantPermission('access content')->save();
  }

  /**
   * Alte Hub-Beitraege bleiben trotz 10 neuerer Beitraege anderer Hubs drin.
   */
  public function testLlmsTxtFiltersByHubBeforeLimit(): void {
    $this->createNode('blog', 'Boilie-Beitrag', 'boilies', 100);
    for ($i = 1; $i <= 11; $i++) {
      $this->createNode('blog', 'WWW-Beitrag ' . $i, 'default', 1000 + $i);
    }

    $this->pushHost('boilies.watercraft-fishing.com');
    $text = \Drupal::service('aeo_hub.llms_txt_generator')->generate();
    $this->assertStringStartsWith("# Watercraft Boilies — llms.txt\n", $text);
    $this->assertStringContainsString('Boilie-Beitrag', $text);
    $this->assertStringNotContainsString('WWW-Beitrag', $text);
  }

  /**
   * Auf www bleibt die Ueberschrift, Inhalte ohne Hub zaehlen zu www.
   */
  public function testLlmsTxtOnMainHub(): void {
    $this->createNode('blog', 'Boilie-Beitrag', 'boilies', 100);
    $this->createNode('blog', 'Ohne Hub', NULL, 100);

    $this->pushHost('www.watercraft-fishing.com');
    $text = \Drupal::service('aeo_hub.llms_txt_generator')->generate();
    $this->assertStringStartsWith("# Watercraft — llms.txt\n", $text);
    $this->assertStringContainsString('Ohne Hub', $text);
    $this->assertStringNotContainsString('Boilie-Beitrag', $text);
  }

  /**
   * Sitemap listet den Startseiten-Node nicht zusaetzlich zu <front>.
   */
  public function testSitemapSkipsFrontNode(): void {
    $front = $this->createNode('page', 'Startseite', 'default', 100);
    $other = $this->createNode('page', 'Über uns', 'default', 100);
    $this->config('system.site')->set('page.front', '/node/' . $front->id())->save();

    $this->pushHost('www.watercraft-fishing.com');
    $xml = \Drupal::service('aeo_hub.sitemap_generator')->generate();
    $this->assertStringNotContainsString('/node/' . $front->id() . '<', $xml);
    $this->assertStringContainsString('/node/' . $other->id() . '<', $xml);
  }

  /**
   * Description: Klartext, hoechstens 160 Zeichen, Aktionen aus dem Promotext.
   */
  public function testMetaDescription(): void {
    $page = $this->createNode('page', 'Impressum', 'default', 100);
    $page->set('body', '<h2>§ 25 MedienG</h2><p>RRS&nbsp;Fishing GmbH &amp; <strong>Co</strong>.</p>' . str_repeat('<p>Karpfenangeln</p>', 30));
    $description = _aeo_hub_meta_description($page);
    $this->assertStringStartsWith('§ 25 MedienG RRS Fishing GmbH & Co. Karpfenangeln', $description);
    $this->assertLessThanOrEqual(160, mb_strlen($description));

    $promotion = $this->createNode('promotion', 'Sommer-Aktion', 'default', 100);
    $promotion->set('field_promo_text', '20% auf alle Köder');
    $this->assertSame('20% auf alle Köder', _aeo_hub_meta_description($promotion));
  }

  /**
   * Update 8004 korrigiert den Tippfehler in Roh- und Entity-Schreibweise.
   */
  public function testUpdate8004FixesTypo(): void {
    \Drupal::moduleHandler()->loadInclude('aeo_hub', 'install');
    $values = [
      'Offenlegung gemß § 5 ECG' => 'Offenlegung gemäß § 5 ECG',
      'Offenlegung gem&szlig; &sect; 5 ECG' => 'Offenlegung gem&auml;&szlig; &sect; 5 ECG',
      'schon gem&auml;&szlig; korrekt' => 'schon gem&auml;&szlig; korrekt',
    ];
    $ids = [];
    foreach (array_keys($values) as $body) {
      $node = $this->createNode('page', 'Rechtstext', 'default', 100);
      $node->set('body', $body)->save();
      $ids[] = $node->id();
    }

    $sandbox = [];
    $this->assertSame("Tippfehler korrigiert in Nodes: {$ids[0]}, {$ids[1]}.", aeo_hub_update_8004($sandbox));
    $this->assertSame(1, $sandbox['#finished']);
    foreach (array_values($values) as $i => $expected) {
      $this->assertSame($expected, Node::load($ids[$i])->get('body')->value);
    }
    // Zweiter Lauf ist ein No-op.
    $this->assertSame('Tippfehler korrigiert in Nodes: keine.', aeo_hub_update_8004($sandbox));
  }

  /**
   * Legt einen publizierten Node an.
   */
  private function createNode(string $type, string $title, ?string $hub, int $created): Node {
    $node = Node::create([
      'type' => $type,
      'title' => $title,
      'status' => 1,
      'created' => $created,
      'field_hub_reference' => $hub,
    ]);
    $node->save();
    return $node;
  }

  /**
   * Simuliert einen Request am Host.
   */
  private function pushHost(string $host): void {
    $request = Request::create('https://' . $host . '/');
    $request->setSession(new Session(new MockArraySessionStorage()));
    \Drupal::requestStack()->push($request);
  }

}
