<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_hub\Unit;

use Drupal\aeo_hub\Routing\SitemapRouteSubscriber;
use Drupal\Core\Routing\RouteBuildEvent;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Yaml\Yaml;

/**
 * Crawler-Dateien: direkt erreichbar und eindeutig zugeordnet.
 *
 * @group aeo_hub
 */
final class CrawlerRoutesTest extends TestCase {

  /**
   * Robots.txt, sitemap.xml und llms.txt umgehen den Redirect-Normalizer.
   */
  public function testCrawlerFilesSkipRouteNormalizer(): void {
    $routes = Yaml::parseFile(dirname(__DIR__, 3) . '/aeo_hub.routing.yml');
    foreach (['robots_txt', 'sitemap', 'llms_txt'] as $name) {
      $this->assertSame('TRUE', $routes['aeo_hub.' . $name]['defaults']['_disable_route_normalizer']);
    }
  }

  /**
   * Nur aeo_hub.sitemap belegt /sitemap.xml, simple_sitemap ist nicht public.
   */
  public function testSimpleSitemapRoutesAreNotPublic(): void {
    $collection = new RouteCollection();
    $collection->add('aeo_hub.sitemap', new Route('/sitemap.xml'));
    $collection->add('simple_sitemap.sitemap_default', new Route('/sitemap.xml', [], ['_access' => 'TRUE']));
    $collection->add('simple_sitemap.sitemap_variant', new Route('/sitemaps/{variant}/sitemap.xml', [], ['_access' => 'TRUE']));
    (new SitemapRouteSubscriber())->onAlterRoutes(new RouteBuildEvent($collection));

    $owners = array_keys(array_filter($collection->all(), static fn (Route $route): bool => $route->getPath() === '/sitemap.xml'));
    $this->assertSame(['aeo_hub.sitemap'], $owners);
    foreach (['sitemap_default', 'sitemap_variant'] as $name) {
      $this->assertSame(['_permission' => 'administer sitemap settings'], $collection->get('simple_sitemap.' . $name)->getRequirements());
    }
  }

  /**
   * Ohne simple_sitemap passiert nichts.
   */
  public function testMissingSimpleSitemapIsIgnored(): void {
    $collection = new RouteCollection();
    (new SitemapRouteSubscriber())->onAlterRoutes(new RouteBuildEvent($collection));
    $this->assertCount(0, $collection);
  }

}
