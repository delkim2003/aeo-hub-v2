<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_hub\Unit;

use Drupal\aeo_hub\Service\JsonLdGenerator;
use Drupal\aeo_multihub\Service\HubResolverInterface;
use Drupal\Core\Controller\TitleResolverInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Path\PathMatcherInterface;
use Drupal\node\NodeInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Unit tests for JsonLdGenerator (nur noch Instantiierung).
 *
 * Die Container-abhaengigen Generatoren (generateForNode, generateProductJsonLd,
 * generateBlogJsonLd, generateSiteJsonLd, generateBreadcrumbList) sind in
 * \Drupal\Tests\aeo_hub\Kernel\JsonLdKernelTest abgedeckt.
 */
class JsonLdGeneratorTest extends TestCase {

  /**
   * Service ist instantiierbar.
   */
  public function testServiceInstantiable(): void {
    $loggerFactory = $this->createMock(LoggerChannelFactoryInterface::class);
    $hubResolver = $this->createMock(HubResolverInterface::class);
    $entityTypeManager = $this->createMock(EntityTypeManagerInterface::class);
    $fileUrlGenerator = $this->createMock(FileUrlGeneratorInterface::class);
    $requestStack = $this->createMock(RequestStack::class);
    $pathMatcher = $this->createMock(PathMatcherInterface::class);

    $generator = new JsonLdGenerator($loggerFactory, $hubResolver, $entityTypeManager, $fileUrlGenerator, $requestStack, $pathMatcher, $this->createMock(TitleResolverInterface::class));
    $this->assertInstanceOf(JsonLdGenerator::class, $generator);
  }

  /**
   * GenerateProductJsonLd liefert fuer Nicht-Products ein leeres Array.
   */
  public function testGenerateProductJsonLdNonProductReturnsEmpty(): void {
    $loggerFactory = $this->createMock(LoggerChannelFactoryInterface::class);
    $hubResolver = $this->createMock(HubResolverInterface::class);
    $entityTypeManager = $this->createMock(EntityTypeManagerInterface::class);
    $fileUrlGenerator = $this->createMock(FileUrlGeneratorInterface::class);
    $requestStack = $this->createMock(RequestStack::class);
    $pathMatcher = $this->createMock(PathMatcherInterface::class);

    $node = $this->createMock(NodeInterface::class);
    $node->method('bundle')->willReturn('blog');

    $generator = new JsonLdGenerator($loggerFactory, $hubResolver, $entityTypeManager, $fileUrlGenerator, $requestStack, $pathMatcher, $this->createMock(TitleResolverInterface::class));
    $result = $generator->generateProductJsonLd($node);

    $this->assertIsArray($result);
    $this->assertEmpty($result);
  }

  /**
   * GeneratePersonJsonLd liefert fuer Nicht-Autoren ein leeres Array.
   */
  public function testGeneratePersonJsonLdNonAutorReturnsEmpty(): void {
    $loggerFactory = $this->createMock(LoggerChannelFactoryInterface::class);
    $hubResolver = $this->createMock(HubResolverInterface::class);
    $entityTypeManager = $this->createMock(EntityTypeManagerInterface::class);
    $fileUrlGenerator = $this->createMock(FileUrlGeneratorInterface::class);
    $requestStack = $this->createMock(RequestStack::class);
    $pathMatcher = $this->createMock(PathMatcherInterface::class);

    $node = $this->createMock(NodeInterface::class);
    $node->method('bundle')->willReturn('blog');

    $generator = new JsonLdGenerator($loggerFactory, $hubResolver, $entityTypeManager, $fileUrlGenerator, $requestStack, $pathMatcher, $this->createMock(TitleResolverInterface::class));
    $result = $generator->generatePersonJsonLd($node);

    $this->assertIsArray($result);
    $this->assertEmpty($result);
  }

}
