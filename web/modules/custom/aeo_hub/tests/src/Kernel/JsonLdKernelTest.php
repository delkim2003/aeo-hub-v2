<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_hub\Kernel;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;

/**
 * Kernel-Tests JsonLdGenerator mit echtem Container + Entities.
 *
 * Ersetzt den Unit-Test-Anteil des @todo in JsonLdGeneratorTest:
 * generateForNode (blog/product), generateBreadcrumbList, generateSiteJsonLd
 * brauchen toUrl(), Entity-Storage und FileUrlGenerator.
 *
 * Zweck auch als PROD-Deploy-Schutz: body-Verlust muss hier auffallen
 * (siehe deploy/post-deploy-seo-check.sh, Baseline 22.12.2026).
 *
 * @group aeo_hub
 */
final class JsonLdKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'node', 'field', 'text', 'file', 'image', 'link',
    'block_content', 'dblog', 'media', 'ai', 'options', 'datetime', 'filter',
    'entity_reference_revisions',
    'paragraphs', 'aeo_multihub', 'aeo_sov', 'aeo_hub',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('aeo_hub');
    $this->installEntitySchema('paragraph');
    $this->installSchema('dblog', ['watchdog']);
    $this->installConfig(['system', 'user']);

    // Bundles anlegen (aeo_multihub_install ist im Test nicht garantiert).
    foreach (['blog', 'product'] as $bundle) {
      if (NodeType::load($bundle) === NULL) {
        NodeType::create(['type' => $bundle, 'name' => ucfirst($bundle)])->save();
      }
    }
    // Body ist ein Config-Feld und wird nicht automatisch angelegt.
    FieldStorageConfig::create([
      'field_name' => 'body',
      'entity_type' => 'node',
      'type' => 'string_long',
    ])->save();
    foreach (['blog', 'product'] as $bundle) {
      FieldConfig::create([
        'field_name' => 'body',
        'entity_type' => 'node',
        'bundle' => $bundle,
        'label' => 'Body',
      ])->save();
    }
    // Shopify-Felder fehlen im Test (auf PROD vom Import angelegt).
    $shopify_fields = [
      'field_shopify_image_url',
      'field_shopify_id',
      'field_shopify_vendor',
      'field_shopify_price',
      'field_shopify_status',
      'field_shopify_handle',
    ];
    foreach ($shopify_fields as $f) {
      FieldStorageConfig::create([
        'field_name' => $f,
        'entity_type' => 'node',
        'type' => 'string',
      ])->save();
      FieldConfig::create([
        'field_name' => $f,
        'entity_type' => 'node',
        'bundle' => 'product',
        'label' => $f,
      ])->save();
    }
    // Produktbeschreibung (Shopify-Importtext) = string_long.
    FieldStorageConfig::create([
      'field_name' => 'field_shopify_body_html',
      'entity_type' => 'node',
      'type' => 'string_long',
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_shopify_body_html',
      'entity_type' => 'node',
      'bundle' => 'product',
      'label' => 'Shopify Body',
    ])->save();
    FieldStorageConfig::create([
      'field_name' => 'field_hub_reference',
      'entity_type' => 'node',
      'type' => 'entity_reference',
      'settings' => ['target_type' => 'aeo_hub'],
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_hub_reference',
      'entity_type' => 'node',
      'bundle' => 'product',
      'label' => 'Hub',
    ])->save();
  }

  /**
   * Blog-Node mit body erzeugt JSON-LD mit description.
   */
  public function testBlogJsonLdHasDescription(): void {
    $node = Node::create([
      'type' => 'blog',
      'title' => 'Testblog JSON-LD',
      'body' => ['value' => 'Ein langer Blogtext fuer die Description.', 'format' => 'basic_html'],
    ]);
    $node->save();

    $json = (string) \Drupal::service('aeo_hub.jsonld_generator')->generateForNode($node);
    $this->assertStringContainsString('"description":"', $json);
    $this->assertStringNotContainsString('"description":""', $json);
    $this->assertStringContainsString('Testblog JSON-LD', $json);
  }

  /**
   * Leerer body zeigt die bekannte Gefahr: keine description.
   */
  public function testBlogJsonLdEmptyBodyHasNoDescription(): void {
    $node = Node::create([
      'type' => 'blog',
      'title' => 'Blog ohne body',
      'body' => ['value' => '', 'format' => 'basic_html'],
    ]);
    $node->save();

    $json = (string) \Drupal::service('aeo_hub.jsonld_generator')->generateForNode($node);
    // Description darf keinen Inhalt haben: Key fehlt ganz oder Wert ist leer.
    $this->assertTrue(
      strpos($json, '"description"') === FALSE || strpos($json, '"description":""') !== FALSE,
      'Leerer body darf keine description mit Inhalt erzeugen. JSON: ' . $json
    );
  }

  /**
   * Product-Node: JSON-LD mit description aus field_shopify_body_html.
   */
  public function testProductJsonLdGenerated(): void {
    $node = Node::create([
      'type' => 'product',
      'title' => 'Testprodukt JSON-LD',
      'field_shopify_body_html' => ['value' => '<p>Produktbeschreibung HTML</p>'],
    ]);
    $node->save();

    $json = (string) \Drupal::service('aeo_hub.jsonld_generator')->generateForNode($node);
    $this->assertNotEmpty($json);
    // Description MUSS aus field_shopify_body_html kommen (154 Produkte auf PROD).
    $this->assertStringContainsString('"description"', $json, 'Produkt-JSON-LD braucht eine description.');
    $this->assertStringContainsString('Produktbeschreibung', $json, 'description muss den Shopify-Text enthalten.');
    // Kein HTML: bei JSON_HEX_TAG waere '<' als \u003C escaped — literales '<' = Bug.
    $this->assertStringNotContainsString('<', $json, 'description darf kein HTML enthalten.');
    $this->assertStringContainsString('Testprodukt JSON-LD', $json);
    $this->assertStringContainsString('schema.org', $json);
  }

  /**
   * Kuerzung auf 500 Zeichen: wird an Wortgrenze geschnitten, nicht mitten im Wort.
   */
  public function testProductJsonLdDescriptionTruncatedAtWordBoundary(): void {
    $long_text = str_repeat('Wort ', 200) . 'ENDE';
    $node = Node::create([
      'type' => 'product',
      'title' => 'Langes Produkt',
      'field_shopify_body_html' => ['value' => $long_text],
    ]);
    $node->save();

    $json = (string) \Drupal::service('aeo_hub.jsonld_generator')->generateForNode($node);
    // Kuerzung auf 500 Zeichen + '...' — und NIE mitten im Wort (kein 'Wor...').
    $this->assertStringContainsString('...', $json, 'Kuerzung muss mit ... enden.');
    $this->assertStringNotContainsString('Wor...', $json, 'Kuerzung darf nicht mitten im Wort enden.');
  }

  /**
   * BreadcrumbList wird erzeugt.
   */
  public function testBreadcrumbList(): void {
    $crumbs = \Drupal::service('aeo_hub.jsonld_generator')->generateBreadcrumbList();
    $this->assertIsArray($crumbs);
    $json = json_encode($crumbs);
    $this->assertStringContainsString('BreadcrumbList', (string) $json);
  }

  /**
   * Site-JSON-LD enthaelt den @graph mit Organization/WebSite.
   */
  public function testSiteJsonLdGraph(): void {
    // Hub anlegen: getOrganizationData() laedt das Hub-Entity.
    $hub_storage = \Drupal::entityTypeManager()->getStorage('aeo_hub');
    $hub = $hub_storage->create(['hub_id' => 'default', 'hub_name' => 'Testhub']);
    $hub->save();

    $site = \Drupal::service('aeo_hub.jsonld_generator')->generateSiteJsonLd();
    $this->assertArrayHasKey('@graph', $site);
    $json = json_encode($site);
    $this->assertStringContainsString('Organization', (string) $json);
    $this->assertStringContainsString('WebSite', (string) $json);
    $this->assertStringContainsString('Testhub', (string) $json);
  }

}
