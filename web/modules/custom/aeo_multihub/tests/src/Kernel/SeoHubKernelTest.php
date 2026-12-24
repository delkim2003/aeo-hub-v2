<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_multihub\Kernel;

use Drupal\aeo_multihub\Hook\SeoMetatagHooks;
use Drupal\aeo_multihub\Service\HubResolver;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\user\Entity\Role;
use Drupal\views\Entity\View;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Hub-Titel, noindex-Regeln, hreflang und ?hub=-Schalter (SEO-Audit).
 *
 * @group aeo_multihub
 */
final class SeoHubKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'node', 'field', 'text', 'file', 'image', 'link',
    'block_content', 'dblog', 'media', 'ai', 'options', 'datetime', 'filter',
    'views', 'entity_reference_revisions', 'paragraphs', 'aeo_multihub',
    'aeo_sov', 'aeo_hub',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    foreach (['user', 'node', 'aeo_hub', 'paragraph'] as $type) {
      $this->installEntitySchema($type);
    }
    $this->installConfig(['system', 'user']);
    foreach ([
      ['hub_id' => 'default', 'hub_name' => 'Watercraft'],
      ['hub_id' => 'tackle', 'hub_name' => 'Schnüre', 'subdomain' => 'schnuere'],
    ] as $hub) {
      \Drupal::entityTypeManager()->getStorage('aeo_hub')->create($hub)->save();
    }
  }

  /**
   * Der Schalter ?hub= wirkt nur ausserhalb der PROD-Domain.
   */
  #[DataProvider('overrideProvider')]
  public function testHubQueryOverride(string $host, ?bool $setting, string $expected): void {
    if ($setting !== NULL) {
      $this->setSetting('aeo_multihub_hub_query_override', $setting);
    }
    $this->assertSame($expected, $this->resolver('https://' . $host . '/de/contact?hub=schnuere')->getHubId());
  }

  /**
   * Host, Setting (NULL = nicht gesetzt) und erwartete Hub-ID.
   *
   * @return array<string, array{string, bool|null, string}>
   *   Testfaelle.
   */
  public static function overrideProvider(): array {
    return [
      'PROD www' => ['www.watercraft-fishing.com', NULL, 'default'],
      'PROD ohne www' => ['watercraft-fishing.com', NULL, 'default'],
      'DEV' => ['100.93.250.103', NULL, 'tackle'],
      'PROD erzwungen an' => ['www.watercraft-fishing.com', TRUE, 'tackle'],
      'DEV erzwungen aus' => ['100.93.250.103', FALSE, 'default'],
    ];
  }

  /**
   * Uebersichtstitel tragen auf Subdomains den Hub-Namen, www bleibt gleich.
   */
  public function testViewTitlesCarryHubName(): void {
    $tags = [
      'title' => 'Blog | [site:name]',
      'og_title' => 'Blog | [site:name]',
      'twitter_cards_title' => 'Häufige Fragen | Watercraft',
      'description' => 'Alles | Watercraft',
    ];
    $view = View::create(['id' => 'seo_test', 'label' => 'SEO', 'base_table' => 'node_field_data']);

    $result = $this->alter('view.frontpage_blogs.page_1', $tags, 'https://schnuere.watercraft-fishing.com/', $view);
    $this->assertSame('Blog | Watercraft Schnüre', $result['title']);
    $this->assertSame('Blog | Watercraft Schnüre', $result['og_title']);
    $this->assertSame('Häufige Fragen | Watercraft Schnüre', $result['twitter_cards_title']);
    $this->assertSame($tags['description'], $result['description']);

    $this->assertSame($tags, $this->alter('view.frontpage_blogs.page_1', $tags, 'https://www.watercraft-fishing.com/', $view));
  }

  /**
   * Konto- und Suchseiten sind noindex, Inhalte nicht.
   */
  #[DataProvider('robotsProvider')]
  public function testRobotsByRoute(string $route, string $expected): void {
    Role::load('anonymous')->grantPermission('access content')->save();
    $this->assertSame($expected, $this->alter($route, ['robots' => 'index, follow'])['robots']);
  }

  /**
   * Route und erwarteter Robots-Wert bei offenem Gate.
   *
   * @return array<string, array{string, string}>
   *   Testfaelle.
   */
  public static function robotsProvider(): array {
    return [
      'Login' => ['user.login', 'noindex, follow'],
      'Passwort' => ['user.pass', 'noindex, follow'],
      'Profil' => ['entity.user.canonical', 'noindex, follow'],
      'Suche' => ['aeo_hub.search', 'noindex, follow'],
      'Core-Suche' => ['search.view_node_search', 'noindex, follow'],
      'Node' => ['entity.node.canonical', 'index, follow'],
      'Autorenliste bei offenem Gate' => ['view.autoren.page_1', 'index, follow'],
    ];
  }

  /**
   * Autorenliste: noindex, solange Gaeste keine Inhalte sehen duerfen.
   */
  public function testAuthorListIsNoindexWhileGateIsClosed(): void {
    Role::load('anonymous')->revokePermission('access content')->save();
    $this->assertSame('noindex, follow', $this->alter('view.autoren.page_1', ['robots' => 'index, follow'])['robots']);

    $attachments = [];
    $this->hooks('view.autoren.page_1', 'https://www.watercraft-fishing.com/')->pageAttachments($attachments);
    $this->assertSame(['config:user.role.anonymous'], $attachments['#cache']['tags']);
  }

  /**
   * Rechtstexte: hreflang zeigt auf den Canonical, andere Links bleiben.
   */
  public function testHreflangFollowsCanonical(): void {
    NodeType::create(['type' => 'page', 'name' => 'Seite'])->save();
    $node = Node::create(['type' => 'page', 'title' => 'Impressum']);
    $node->save();
    $links = [
      [['rel' => 'alternate', 'hreflang' => 'de', 'href' => 'https://schnuere.watercraft-fishing.com/de/impressum']],
      [['rel' => 'alternate', 'type' => 'application/rss+xml', 'href' => '/feed']],
    ];
    _aeo_multihub_align_hreflang($links, $node);
    $this->assertSame('https://www.watercraft-fishing.com/node/' . $node->id(), $links[0][0]['href']);
    $this->assertSame('/feed', $links[1][0]['href']);
  }

  /**
   * Produkte: hreflang zeigt nicht auf den Shop.
   */
  public function testHreflangOfProductsIsUntouched(): void {
    NodeType::create(['type' => 'product', 'name' => 'Produkt'])->save();
    foreach (['field_shopify_handle' => 'string', 'field_hub_reference' => 'entity_reference'] as $name => $type) {
      if (FieldStorageConfig::loadByName('node', $name) === NULL) {
        FieldStorageConfig::create([
          'field_name' => $name,
          'entity_type' => 'node',
          'type' => $type,
          'settings' => $type === 'entity_reference' ? ['target_type' => 'aeo_hub'] : [],
        ])->save();
      }
      FieldConfig::create(['field_name' => $name, 'entity_type' => 'node', 'bundle' => 'product'])->save();
    }
    $node = Node::create([
      'type' => 'product',
      'title' => 'Schnur',
      'field_shopify_handle' => 'schnur',
      'field_hub_reference' => 'tackle',
    ]);
    $node->save();
    $href = 'https://schnuere.watercraft-fishing.com/de/produkte/schnur';
    $links = [[['rel' => 'alternate', 'hreflang' => 'de', 'href' => $href]]];
    $before = $links;
    _aeo_multihub_align_hreflang($links, $node);
    $this->assertSame($before, $links);
  }

  /**
   * Wendet den Metatag-Hook auf einer Route an.
   *
   * @param string $route
   *   Der Routen-Name.
   * @param array<string, string> $tags
   *   Die Metatags.
   * @param string $url
   *   Die Request-URL.
   * @param mixed $entity
   *   Die Entity im Hook-Kontext.
   *
   * @return array<string, string>
   *   Die geaenderten Metatags.
   */
  private function alter(string $route, array $tags, string $url = 'https://www.watercraft-fishing.com/', mixed $entity = NULL): array {
    $context = ['entity' => $entity];
    $this->hooks($route, $url)->metatagsAlter($tags, $context);
    return $tags;
  }

  /**
   * Baut die Hook-Klasse mit fester Route und URL.
   */
  private function hooks(string $route, string $url): SeoMetatagHooks {
    $routeMatch = $this->createStub(RouteMatchInterface::class);
    $routeMatch->method('getRouteName')->willReturn($route);
    return new SeoMetatagHooks($routeMatch, $this->resolver($url), \Drupal::entityTypeManager());
  }

  /**
   * Hub-Resolver fuer einen Request auf die URL.
   */
  private function resolver(string $url): HubResolver {
    $stack = new RequestStack();
    $stack->push(Request::create($url));
    return new HubResolver(\Drupal::entityTypeManager(), $stack);
  }

}
