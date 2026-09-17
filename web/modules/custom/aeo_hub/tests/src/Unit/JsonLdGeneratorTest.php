<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_hub\Unit;

use Drupal\aeo_hub\Service\JsonLdGenerator;
use Drupal\aeo_multihub\Service\HubResolverInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Path\PathMatcherInterface;
use Drupal\node\NodeInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Unit tests for JsonLdGenerator.
 *
 * @todo Convert generateProductJsonLd (product bundle), generateBlogJsonLd,
 *   generateSiteJsonLd, generateFaqPageJsonLd, generateArticleJsonLd,
 *   generateBreadcrumbList, generatePersonJsonLd, and generateForNode to
 *   Kernel tests — they require the Drupal container for toUrl(),
 *   Url::fromRoute(), entity storage, and file URL generation.
 */
class JsonLdGeneratorTest extends TestCase {

  /**
   *
   */
  public function testServiceInstantiable(): void {
    $loggerFactory = $this->createMock(LoggerChannelFactoryInterface::class);
    $hubResolver = $this->createMock(HubResolverInterface::class);
    $entityTypeManager = $this->createMock(EntityTypeManagerInterface::class);
    $fileUrlGenerator = $this->createMock(FileUrlGeneratorInterface::class);
    $requestStack = $this->createMock(RequestStack::class);
    $pathMatcher = $this->createMock(PathMatcherInterface::class);

    $generator = new JsonLdGenerator($loggerFactory, $hubResolver, $entityTypeManager, $fileUrlGenerator, $requestStack, $pathMatcher);
    $this->assertInstanceOf(JsonLdGenerator::class, $generator);
  }

  /**
   *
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

    $generator = new JsonLdGenerator($loggerFactory, $hubResolver, $entityTypeManager, $fileUrlGenerator, $requestStack, $pathMatcher);
    $result = $generator->generateProductJsonLd($node);

    $this->assertIsArray($result);
    $this->assertEmpty($result);
  }

  /**
   *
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

    $generator = new JsonLdGenerator($loggerFactory, $hubResolver, $entityTypeManager, $fileUrlGenerator, $requestStack, $pathMatcher);
    $result = $generator->generatePersonJsonLd($node);

    $this->assertIsArray($result);
    $this->assertEmpty($result);
  }

}
