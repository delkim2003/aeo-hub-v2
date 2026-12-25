<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_hub\Kernel;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\user\Entity\Role;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * Llms.txt, Sitemap, Themenseiten, Descriptions, Text-Updates (SEO-Audit).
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
      'field_tags' => [
        'type' => 'entity_reference',
        'settings' => ['target_type' => 'taxonomy_term'],
        'cardinality' => -1,
      ],
    ] as $name => $storage) {
      FieldStorageConfig::create(['field_name' => $name, 'entity_type' => 'node'] + $storage)->save();
    }
    foreach (['blog', 'page', 'promotion'] as $bundle) {
      if (NodeType::load($bundle) === NULL) {
        NodeType::create(['type' => $bundle, 'name' => $bundle])->save();
      }
      foreach (['body', 'field_promo_text', 'field_hub_reference', 'field_tags'] as $name) {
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
   * Themenseite nennt je Hub nur eigene Blogs, auch im JSON-LD.
   *
   * @dataProvider themaHubProvider
   */
  public function testThemaPageListsOwnHubBlogsOnly(string $host, array $expected): void {
    Vocabulary::create(['vid' => 'tags', 'name' => 'Tags'])->save();
    $term = Term::create(['vid' => 'tags', 'name' => 'Boilies']);
    $term->save();
    $other = Term::create(['vid' => 'tags', 'name' => 'Tackle']);
    $other->save();
    foreach ([
      ['WWW-Blog', 'default', 100, $term, 1],
      ['Ohne Hub', NULL, 200, $term, 1],
      ['Boilie-Blog alt', 'boilies', 300, $term, 1],
      ['Boilie-Blog neu', 'boilies', 400, $term, 1],
      ['Boilie-Entwurf', 'boilies', 500, $term, 0],
      ['Anderes Thema', 'boilies', 600, $other, 1],
    ] as [$title, $hub, $created, $tag, $status]) {
      $this->createNode('blog', $title, $hub, $created)
        ->set('field_tags', $tag)
        ->set('status', $status)
        ->save();
    }

    $this->pushHost($host);
    $provider = \Drupal::service('aeo_hub.term_blog_provider');
    $this->assertCount(count($expected), $provider->getIds((int) $term->id()));

    $items = $provider->getItems((int) $term->id());
    $this->assertSame($expected, array_column($items, 'title'));

    $jsonLd = \Drupal::service('aeo_hub.jsonld_generator')->generateTermJsonLd($term, $items);
    $this->assertSame('CollectionPage', $jsonLd['@graph'][0]['@type']);
    $this->assertSame($expected, array_column($jsonLd['@graph'][0]['hasPart'], 'headline'));
  }

  /**
   * Host und dort erwartete Blogs, neueste zuerst.
   *
   * @return array<string, array{string, string[]}>
   *   Die Testfaelle.
   */
  public static function themaHubProvider(): array {
    return [
      'www' => ['www.watercraft-fishing.com', ['Ohne Hub', 'WWW-Blog']],
      'boilies' => ['boilies.watercraft-fishing.com', ['Boilie-Blog neu', 'Boilie-Blog alt']],
    ];
  }

  /**
   * Update 8006: Kontaktseite aus, 'AEO Hub' ersetzt, Rest byte-gleich.
   */
  public function testUpdate8006ReplacesBrandAndUnpublishesContact(): void {
    \Drupal::moduleHandler()->loadInclude('aeo_hub', 'install');
    $this->createNode('page', 'Kontakt', NULL, 100, 34);
    $other = $this->createNode('page', 'Andere Seite', NULL, 100, 35);
    $other->set('body', 'Der AEO Hub ist hier nicht gemeint.')->save();
    $this->createNode('page', 'Impressum', NULL, 100, 48)
      ->set('body', '<p>Betrieb des Portals watercraft-fishing.com (AEO Hub).</p><p>Der AEO Hub ist ein Portal.</p>')
      ->save();
    $this->createNode('page', 'AGB', NULL, 100, 55)
      ->set('body', '<p>gelten f&uuml;r den AEO Hub unter watercraft-fishing.com.</p><p>Der Hub ist &ouml;ffentlich lesbar.</p>')
      ->save();

    $sandbox = [];
    $this->assertSame("Depubliziert: 34. 'AEO Hub' in Node 48/55: vorher 3, nachher 0.", aeo_hub_update_8006($sandbox));
    $this->assertSame(1, $sandbox['#finished']);
    $this->assertFalse(Node::load(34)->isPublished());
    $this->assertTrue(Node::load(35)->isPublished());
    $this->assertSame('Der AEO Hub ist hier nicht gemeint.', Node::load(35)->get('body')->value);
    $this->assertSame('<p>Betrieb des Portals watercraft-fishing.com (Watercraft).</p><p>Watercraft ist ein Portal.</p>', Node::load(48)->get('body')->value);
    $this->assertSame('<p>gelten f&uuml;r Watercraft unter watercraft-fishing.com.</p><p>Der Hub ist &ouml;ffentlich lesbar.</p>', Node::load(55)->get('body')->value);

    // Zweiter Lauf ist ein No-op und legt keine weitere Revision an.
    $revision = Node::load(48)->getRevisionId();
    $sandbox = [];
    $this->assertSame("Depubliziert: keine. 'AEO Hub' in Node 48/55: vorher 0, nachher 0.", aeo_hub_update_8006($sandbox));
    $this->assertSame(1, $sandbox['#finished']);
    $this->assertSame($revision, Node::load(48)->getRevisionId());
  }

  /**
   * Update 8006 bricht bei einer unbekannten Formulierung ab.
   */
  public function testUpdate8006AbortsOnUnknownWording(): void {
    \Drupal::moduleHandler()->loadInclude('aeo_hub', 'install');
    $this->createNode('page', 'AGB', NULL, 100, 55)->set('body', 'Das Team vom AEO Hub.')->save();
    $sandbox = [];
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage("update_8006: 'AEO Hub' steht noch 1-mal in Node 48/55 (vorher 1).");
    aeo_hub_update_8006($sandbox);
  }

  /**
   * Update 8007 depubliziert nur die abgelaufenen Aktionen.
   */
  public function testUpdate8007UnpublishesExpiredPromotions(): void {
    \Drupal::moduleHandler()->loadInclude('aeo_hub', 'install');
    foreach ([83, 84, 85] as $nid) {
      $this->createNode('promotion', 'Aktion ' . $nid, NULL, 100, $nid);
    }

    $sandbox = [];
    $this->assertSame('Depubliziert: 83, 84.', aeo_hub_update_8007($sandbox));
    $this->assertSame(1, $sandbox['#finished']);
    $this->assertFalse(Node::load(83)->isPublished());
    $this->assertFalse(Node::load(84)->isPublished());
    $this->assertTrue(Node::load(85)->isPublished());

    $sandbox = [];
    $this->assertSame('Depubliziert: keine.', aeo_hub_update_8007($sandbox));
    $this->assertSame(1, $sandbox['#finished']);
  }

  /**
   * Update 8007 fasst Nodes eines anderen Typs nicht an.
   */
  public function testUpdate8007AbortsOnWrongBundle(): void {
    \Drupal::moduleHandler()->loadInclude('aeo_hub', 'install');
    $this->createNode('page', 'Keine Aktion', NULL, 100, 83);
    $sandbox = [];
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage("update_8007: Node 83 ist 'page' statt 'promotion'.");
    aeo_hub_update_8007($sandbox);
  }

  /**
   * Legt einen publizierten Node an.
   */
  private function createNode(string $type, string $title, ?string $hub, int $created, ?int $nid = NULL): Node {
    $node = Node::create([
      'nid' => $nid,
      'type' => $type,
      'title' => $title,
      'status' => 1,
      'created' => $created,
      'field_hub_reference' => $hub,
    ]);
    $node->enforceIsNew()->save();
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
