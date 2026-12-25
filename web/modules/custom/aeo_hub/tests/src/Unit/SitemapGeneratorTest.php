<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_hub\Unit;

use Drupal\aeo_hub\Service\SitemapGenerator;
use Drupal\aeo_multihub\Service\HubResolverInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\Core\Path\PathValidatorInterface;
use Drupal\Core\Routing\UrlGeneratorInterface;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Schalter sitemap_exclude_products im SitemapGenerator.
 *
 * @group aeo_hub
 */
final class SitemapGeneratorTest extends TestCase {

  /**
   * Bundles der publizierten Test-Nodes, nach Node-ID.
   */
  private const BUNDLES = [1 => 'product', 2 => 'blog', 3 => 'product', 4 => 'page'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
    $urlGenerator->method('generateFromRoute')->willReturnCallback(
      static fn (string $route): string => 'https://hub.test/' . ($route === '<front>' ? '' : $route),
    );
    $pathValidator = $this->createStub(PathValidatorInterface::class);
    $pathValidator->method('getUrlIfValidWithoutAccessCheck')->willReturn(new Url('produkte'));

    $container = new ContainerBuilder();
    $container->set('url_generator', $urlGenerator);
    $container->set('path.validator', $pathValidator);
    \Drupal::setContainer($container);
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    \Drupal::unsetContainer();
    parent::tearDown();
  }

  /**
   * An: keine Produkte. Aus oder fehlend: Liste wie bisher.
   *
   * @param bool|null $switch
   *   Wert des Schalters, NULL = nie gesetzt.
   * @param int[] $expected
   *   Erwartete Node-IDs in der Sitemap.
   */
  #[DataProvider('switchProvider')]
  public function testProductExclusion(?bool $switch, array $expected): void {
    $xml = $this->createGenerator($switch)->generate();

    preg_match_all('#<loc>https://hub\.test/node/(\d+)</loc>#', $xml, $matches);
    $this->assertSame($expected, array_map('intval', $matches[1]));
    // Die Uebersicht /produkte ist eine Hub-Seite und bleibt immer gelistet.
    $this->assertStringContainsString('<loc>https://hub.test/produkte</loc>', $xml);
  }

  /**
   * Schalterwerte und erwartete Node-IDs.
   *
   * @return array<string, array{bool|null, int[]}>
   *   Die Testfaelle.
   */
  public static function switchProvider(): array {
    return [
      'an' => [TRUE, [2, 4]],
      'aus' => [FALSE, [1, 2, 3, 4]],
      'nie gesetzt' => [NULL, [1, 2, 3, 4]],
    ];
  }

  /**
   * Baut den Generator mit Test-Nodes und Schalterwert.
   */
  private function createGenerator(?bool $switch): SitemapGenerator {
    $nodeStorage = $this->createStub(EntityStorageInterface::class);
    $nodeStorage->method('getQuery')->willReturnCallback(fn (): QueryInterface => $this->createQuery(self::BUNDLES));
    $nodeStorage->method('loadMultiple')->willReturnCallback(
      fn (?array $ids): array => array_map($this->createNode(...), array_combine($ids ?? [], $ids ?? [])),
    );
    $termStorage = $this->createStub(EntityStorageInterface::class);
    $termStorage->method('getQuery')->willReturnCallback(fn (): QueryInterface => $this->createQuery([]));

    $entityTypeManager = $this->createStub(EntityTypeManagerInterface::class);
    $entityTypeManager->method('getStorage')->willReturnMap([
      ['node', $nodeStorage],
      ['taxonomy_term', $termStorage],
    ]);
    $hubResolver = $this->createStub(HubResolverInterface::class);
    $hubResolver->method('getHubId')->willReturn('boilies');

    return new SitemapGenerator($entityTypeManager, $hubResolver, $this->createConfigFactory($switch));
  }

  /**
   * Query-Stub, der Bedingungen auf 'type' wirklich auswertet.
   *
   * @param array<int, string> $bundles
   *   Bundles nach Entity-ID.
   */
  private function createQuery(array $bundles): QueryInterface {
    $query = $this->createStub(QueryInterface::class);
    $query->method('sort')->willReturnSelf();
    $query->method('accessCheck')->willReturnSelf();
    $query->method('condition')->willReturnCallback(
      static function (mixed $field, mixed $value = NULL, ?string $operator = NULL) use (&$bundles, $query): QueryInterface {
        if ($field === 'type') {
          $bundles = array_filter($bundles, static fn (string $bundle): bool => $operator === '<>' ? $bundle !== $value : $bundle === $value);
        }
        return $query;
      },
    );
    $query->method('execute')->willReturnCallback(
      static function () use (&$bundles): array {
        $ids = array_keys($bundles);
        return array_combine($ids, $ids);
      },
    );
    return $query;
  }

  /**
   * Publizierter, sichtbarer Node.
   */
  private function createNode(int $id): NodeInterface {
    $url = $this->createStub(Url::class);
    $url->method('toString')->willReturn('https://hub.test/node/' . $id);
    $node = $this->createStub(NodeInterface::class);
    $node->method('id')->willReturn($id);
    $node->method('bundle')->willReturn(self::BUNDLES[$id]);
    $node->method('isPublished')->willReturn(TRUE);
    $node->method('access')->willReturn(TRUE);
    $node->method('getChangedTime')->willReturn(1000);
    $node->method('toUrl')->willReturn($url);
    return $node;
  }

  /**
   * Config mit Schalterwert und Startseite /blog.
   */
  private function createConfigFactory(?bool $switch): ConfigFactoryInterface {
    $settings = $this->createStub(ImmutableConfig::class);
    $settings->method('get')->willReturnMap([['sitemap_exclude_products', $switch]]);
    $site = $this->createStub(ImmutableConfig::class);
    $site->method('get')->willReturnMap([['page.front', '/blog']]);
    $configFactory = $this->createStub(ConfigFactoryInterface::class);
    $configFactory->method('get')->willReturnMap([
      ['aeo_hub.settings', $settings],
      ['system.site', $site],
    ]);
    return $configFactory;
  }

}
