<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_hub\Kernel;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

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
   * Produkt: Canonical, url, mainEntityOfPage und Offer zeigen auf den Shop.
   */
  public function testProductCanonicalIsShopUrl(): void {
    $node = $this->createProductInHub('shop.watercraft-fishing.com', 'boilies-caribbean-dream');
    $expected = 'https://shop.watercraft-fishing.com/products/boilies-caribbean-dream';

    $this->assertSame($expected, _aeo_multihub_get_canonical_url($node));
    $jsonLd = \Drupal::service('aeo_hub.jsonld_generator')->generateProductJsonLd($node);
    $this->assertSame($expected, $jsonLd['url']);
    $this->assertSame($expected, $jsonLd['mainEntityOfPage']);
    $this->assertSame($expected, $jsonLd['offers']['url']);
  }

  /**
   * Produkt ohne Handle oder Shop-Domain: Canonical bleibt auf dem Heimat-Hub.
   */
  #[DataProvider('incompleteShopDataProvider')]
  public function testProductCanonicalFallsBackToHub(string $shopDomain, string $handle): void {
    $node = $this->createProductInHub($shopDomain, $handle);

    $this->assertSame(
      'https://boilies.watercraft-fishing.com/node/' . $node->id(),
      _aeo_multihub_get_canonical_url($node),
    );
    $jsonLd = \Drupal::service('aeo_hub.jsonld_generator')->generateProductJsonLd($node);
    $this->assertNotEmpty($jsonLd);
    $this->assertArrayNotHasKey('url', $jsonLd);
    $this->assertArrayNotHasKey('mainEntityOfPage', $jsonLd);
  }

  /**
   * Unvollstaendige Shop-Daten.
   *
   * @return array<string, array{string, string}>
   *   Shop-Domain und Handle.
   */
  public static function incompleteShopDataProvider(): array {
    return [
      'ohne Handle' => ['shop.watercraft-fishing.com', ''],
      'ohne Shop-Domain' => ['', 'boilies-caribbean-dream'],
    ];
  }

  /**
   * Andere Node-Typen behalten den Hub-Canonical.
   */
  public function testBlogCanonicalStaysOnHub(): void {
    $node = Node::create(['type' => 'blog', 'title' => 'Canonical-Test']);
    $node->save();

    $this->assertSame('', _aeo_multihub_get_product_shop_url($node));
    $this->assertSame(
      'https://www.watercraft-fishing.com/node/' . $node->id(),
      _aeo_multihub_get_canonical_url($node),
    );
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

  /**
   * Haupt-Hub (www): Organization mit fester @id, LocalBusiness mit Adresse.
   */
  public function testMainHubDefinesOrganization(): void {
    $this->activateHub('www.watercraft-fishing.com');

    $graph = $this->siteGraphByType();
    $this->assertSame('https://www.watercraft-fishing.com/#org', $graph['Organization']['@id']);
    $this->assertSame('Watercraft', $graph['Organization']['name']);
    $this->assertNotEmpty($graph['Organization']['url']);
    $this->assertSame(['https://www.instagram.com/watercraftbaits'], $graph['Organization']['sameAs']);

    $this->assertSame('Watercraft', $graph['WebSite']['name']);
    $this->assertSame($graph['Organization']['@id'], $graph['WebSite']['publisher']['@id']);

    $this->assertSame('+43 3136 61878', $graph['LocalBusiness']['telephone']);
    $this->assertSame([
      '@type' => 'PostalAddress',
      'streetAddress' => 'Gadystraße 5',
      'postalCode' => '8501',
      'addressLocality' => 'Lieboch',
      'addressCountry' => 'AT',
    ], $graph['LocalBusiness']['address']);
  }

  /**
   * Subdomains: nur WebSite mit publisher-Verweis, keine eigene Firma.
   */
  #[DataProvider('subdomainProvider')]
  public function testSubdomainReferencesOrganization(string $host, string $siteName): void {
    $this->activateHub($host);

    $graph = $this->siteGraphByType();
    $this->assertArrayNotHasKey('Organization', $graph);
    $this->assertArrayNotHasKey('LocalBusiness', $graph);
    $this->assertSame($siteName, $graph['WebSite']['name']);
    $this->assertSame([
      '@type' => 'Organization',
      '@id' => 'https://www.watercraft-fishing.com/#org',
    ], $graph['WebSite']['publisher']);
  }

  /**
   * Subdomain-Hosts und erwarteter WebSite-Name.
   *
   * @return array<string, array{string, string}>
   *   Testfaelle.
   */
  public static function subdomainProvider(): array {
    return [
      'boilies' => ['boilies.watercraft-fishing.com', 'Watercraft Boilies'],
      // Hub-ID 'tackle' laeuft auf der Subdomain 'schnuere'.
      'schnuere' => ['schnuere.watercraft-fishing.com', 'Watercraft Schnüre'],
    ];
  }

  /**
   * Blog auf www: Organization-Knoten plus publisher mit derselben @id.
   */
  public function testBlogPublisherOnMainHub(): void {
    $this->activateHub('www.watercraft-fishing.com');

    $graph = $this->blogGraph();
    $this->assertSame(['Organization', 'BlogPosting'], array_column($graph, '@type'));
    $this->assertSame('https://www.watercraft-fishing.com/#org', $graph[0]['@id']);
    $this->assertSame($graph[0], $graph[1]['publisher']);
  }

  /**
   * Blog auf Subdomain: publisher ist Verweis, kein Organization-Knoten.
   */
  public function testBlogPublisherOnSubdomain(): void {
    $this->activateHub('boilies.watercraft-fishing.com');

    $graph = $this->blogGraph();
    $this->assertSame(['BlogPosting'], array_column($graph, '@type'));
    $this->assertSame([
      '@type' => 'Organization',
      '@id' => 'https://www.watercraft-fishing.com/#org',
    ], $graph[0]['publisher']);
  }

  /**
   * Breadcrumb eines Blogs: Startseite > Blog > Titel, ohne Query-String.
   */
  public function testBreadcrumbUsesTitleAndParent(): void {
    $node = Node::create(['type' => 'blog', 'title' => 'Karpfenangeln im Jänner']);
    $node->save();
    $this->pushRequest('/de/blog/karpfenangeln-im-jaenner?page=2', ['node' => $node]);

    $items = \Drupal::service('aeo_hub.jsonld_generator')->generateBreadcrumbList()['itemListElement'];
    $this->assertSame(['Startseite', 'Blog', 'Karpfenangeln im Jänner'], array_column($items, 'name'));
    $this->assertSame([1, 2, 3], array_column($items, 'position'));
    $this->assertSame('https://www.watercraft-fishing.com/de/blog/karpfenangeln-im-jaenner', $items[2]['item']);
  }

  /**
   * Routen ohne Titel liefern keinen aus der URL geratenen Namen.
   */
  public function testBreadcrumbWithoutTitleHasOnlyHome(): void {
    $this->pushRequest('/de/jsonld');
    $items = \Drupal::service('aeo_hub.jsonld_generator')->generateBreadcrumbList()['itemListElement'];
    $this->assertSame(['Startseite'], array_column($items, 'name'));
  }

  /**
   * Fehlerseiten haben keinen Breadcrumb.
   */
  public function testBreadcrumbSkipsErrorPages(): void {
    $this->pushRequest('/de/gibt-es-nicht', ['exception' => new \RuntimeException('404')]);
    $this->assertSame([], \Drupal::service('aeo_hub.jsonld_generator')->generateBreadcrumbList());
  }

  /**
   * Versanddaten: ISO-Laendercodes, kein freeShippingThreshold.
   */
  #[DataProvider('shippingProvider')]
  public function testProductShippingDetails(string $price, array $expectedRates): void {
    $node = Node::create(['type' => 'product', 'title' => 'Versandtest', 'field_shopify_price' => $price]);
    $node->save();

    $zones = \Drupal::service('aeo_hub.jsonld_generator')->generateProductJsonLd($node)['offers']['shippingDetails'];
    $this->assertEquals($expectedRates, array_column(array_column($zones, 'shippingRate'), 'value'));
    $countries = [];
    foreach ($zones as $zone) {
      $this->assertArrayNotHasKey('freeShippingThreshold', $zone);
      $countries = array_merge($countries, array_column($zone['shippingDestination'], 'addressCountry'));
    }
    $this->assertCount(27, array_unique($countries));
    $this->assertCount(27, $countries);
    $this->assertNotContains('EU', $countries);
  }

  /**
   * Preis und erwartete Versandkosten fuer AT, DE und uebrige EU.
   *
   * @return array<string, array{string, array<int, float|int>}>
   *   Testfaelle.
   */
  public static function shippingProvider(): array {
    return [
      'unter allen Freigrenzen' => ['8.49', [6.90, 9.90, 14.90]],
      'AT ab 99 frei' => ['99.00', [0, 9.90, 14.90]],
      'ueberall frei' => ['199.00', [0, 0, 0]],
    ];
  }

  /**
   * ItemList: ListItem mit url, Verfuegbarkeit aus dem Shopify-Status.
   */
  public function testProductListUsesListItems(): void {
    foreach ([['Aktiv', '8.49', 'active', 200], ['Entwurf', '', 'draft', 100]] as [$title, $price, $status, $created]) {
      Node::create([
        'type' => 'product',
        'title' => $title,
        'created' => $created,
        'field_shopify_price' => $price,
        'field_shopify_status' => $status,
      ])->save();
    }
    Node::create([
      'type' => 'product',
      'title' => 'Archiviert',
      'created' => 50,
      'field_shopify_price' => '5.00',
      'field_shopify_status' => 'archived',
    ])->save();

    $items = \Drupal::service('aeo_hub.jsonld_generator')->generateProductListJsonLd()['itemListElement'];
    $this->assertSame(['ListItem', 'ListItem', 'ListItem'], array_column($items, '@type'));
    $this->assertSame([1, 2, 3], array_column($items, 'position'));
    $this->assertSame($items[0]['item']['url'], $items[0]['url']);
    $this->assertArrayNotHasKey('position', $items[0]['item']);
    $this->assertSame('https://schema.org/InStock', $items[0]['item']['offers']['availability']);
    // Ohne Preis kein Offer mit '0'.
    $this->assertArrayNotHasKey('offers', $items[1]['item']);
    $this->assertSame('https://schema.org/OutOfStock', $items[2]['item']['offers']['availability']);
  }

  /**
   * Ohne gepflegten Autor: Blog nennt die Marke, WebPage nennt niemanden.
   */
  public function testAuthorFallback(): void {
    NodeType::create(['type' => 'page', 'name' => 'Seite'])->save();
    $generator = \Drupal::service('aeo_hub.jsonld_generator');

    $blog = Node::create(['type' => 'blog', 'title' => 'Ohne Autor']);
    $blog->save();
    $author = $generator->generateArticleJsonLd($blog)['author'];
    $this->assertSame([
      '@type' => 'Organization',
      '@id' => 'https://www.watercraft-fishing.com/#org',
      'name' => 'Watercraft',
    ], $author);

    $page = Node::create(['type' => 'page', 'title' => 'Impressum']);
    $page->save();
    $this->assertArrayNotHasKey('author', $generator->generateArticleJsonLd($page));
  }

  /**
   * R20: Ein unveroeffentlichtes Autorenprofil wird nicht genannt.
   */
  public function testDraftAuthorIsNotExposed(): void {
    NodeType::create(['type' => 'autor', 'name' => 'Autor'])->save();
    FieldStorageConfig::create([
      'field_name' => 'field_autor_reference',
      'entity_type' => 'node',
      'type' => 'entity_reference',
      'settings' => ['target_type' => 'node'],
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_autor_reference',
      'entity_type' => 'node',
      'bundle' => 'blog',
    ])->save();
    $autor = Node::create(['type' => 'autor', 'title' => 'kontoname', 'status' => 0]);
    $autor->save();
    $blog = Node::create(['type' => 'blog', 'title' => 'Text', 'field_autor_reference' => $autor->id()]);
    $blog->save();

    $author = \Drupal::service('aeo_hub.jsonld_generator')->generateArticleJsonLd($blog)['author'];
    $this->assertSame('Organization', $author['@type']);
  }

  /**
   * Simuliert einen Request auf www.
   *
   * @param string $path
   *   Pfad samt Query-String.
   * @param array<string, mixed> $attributes
   *   Request-Attribute (Routen-Parameter).
   */
  private function pushRequest(string $path, array $attributes = []): void {
    $request = Request::create('https://www.watercraft-fishing.com' . $path);
    $request->attributes->add($attributes);
    $request->setSession(new Session(new MockArraySessionStorage()));
    \Drupal::requestStack()->push($request);
  }

  /**
   * Legt einen Boilies-Hub und ein Produkt darin an.
   */
  private function createProductInHub(string $shopDomain, string $handle): Node {
    \Drupal::entityTypeManager()->getStorage('aeo_hub')->create([
      'hub_id' => 'boilies',
      'hub_name' => 'Boilies',
      'subdomain' => 'boilies',
      'shopify_domain' => $shopDomain,
    ])->save();
    $node = Node::create([
      'type' => 'product',
      'title' => 'Boilies Caribbean Dream',
      'field_shopify_handle' => $handle,
      'field_hub_reference' => 'boilies',
    ]);
    $node->save();
    return $node;
  }

  /**
   * Legt die drei Hubs wie auf PROD an und simuliert einen Request am Host.
   */
  private function activateHub(string $host): void {
    $storage = \Drupal::entityTypeManager()->getStorage('aeo_hub');
    $social = 'https://www.instagram.com/watercraftbaits';
    foreach ([
      ['hub_id' => 'default', 'hub_name' => 'Watercraft'],
      ['hub_id' => 'boilies', 'hub_name' => 'Boilies', 'subdomain' => 'boilies'],
      ['hub_id' => 'tackle', 'hub_name' => 'Schnüre', 'subdomain' => 'schnuere'],
    ] as $values) {
      $storage->create($values + ['social_instagram' => $social])->save();
    }

    $request = Request::create('https://' . $host . '/');
    $request->setSession(new Session(new MockArraySessionStorage()));
    \Drupal::requestStack()->push($request);
  }

  /**
   * Site-Graph, indiziert nach @type.
   *
   * @return array<string, array<string, mixed>>
   *   Graph-Knoten je Typ.
   */
  private function siteGraphByType(): array {
    $site = \Drupal::service('aeo_hub.jsonld_generator')->generateSiteJsonLd();
    return array_column($site['@graph'], NULL, '@type');
  }

  /**
   * Graph eines frisch angelegten Blog-Nodes.
   *
   * @return array<int, array<string, mixed>>
   *   Graph-Knoten.
   */
  private function blogGraph(): array {
    $node = Node::create(['type' => 'blog', 'title' => 'Publisher-Test']);
    $node->save();
    $json = \Drupal::service('aeo_hub.jsonld_generator')->generateForNode($node);
    return json_decode($json, TRUE, 512, JSON_THROW_ON_ERROR)['@graph'];
  }

}
