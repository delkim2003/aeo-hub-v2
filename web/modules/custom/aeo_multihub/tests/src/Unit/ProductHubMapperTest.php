<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_multihub\Unit;

use Drupal\aeo_multihub\Service\ProductHubMapper;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\node\NodeInterface;
use PHPUnit\Framework\TestCase;

/**
 * @coversDefaultClass \Drupal\aeo_multihub\Service\ProductHubMapper
 */
final class ProductHubMapperTest extends TestCase {

  /**
   * @covers ::mapProduct
   * T1 Tag-Match "Boilies 12mm" → boilies + chip boilies
   */
  public function testTagMatchBoilies(): void {
    $mapper = $this->createMapper([
      'boilies' => '{"tags": ["boilies"]}',
    ]);
    $product = $this->createProductNode(
      productType: '',
      tags: 'Boilies 12mm',
    );

    $product->expects($this->once())->method('save');

    $setCalls = [];
    $product->method('set')->willReturnCallback(function (string $field, mixed $value) use (&$setCalls, $product) {
      $setCalls[] = ['field' => $field, 'value' => $value];
      return $product;
    });

    $result = $mapper->mapProduct($product);

    $this->assertSame('boilies', $result);
    $this->assertCount(2, $setCalls);
    $this->assertSame('field_hub_reference', $setCalls[0]['field']);
    $this->assertSame('boilies', $setCalls[0]['value']);
    $this->assertSame('field_category_chip', $setCalls[1]['field']);
    $this->assertSame('boilies', $setCalls[1]['value']);
  }

  /**
   * @covers ::mapProduct
   * T2 product_type "Boilie" gewinnt gegen Tag "rod" → boilies + chip Boilie
   */
  public function testProductTypeWinsAgainstTag(): void {
    $mapper = $this->createMapper([
      'boilies' => '{"product_types": ["Boilie"], "tags": ["rod"]}',
    ]);
    $product = $this->createProductNode(
      productType: 'Boilie',
      tags: 'rod, other',
    );

    $product->expects($this->once())->method('save');

    $setCalls = [];
    $product->method('set')->willReturnCallback(function (string $field, mixed $value) use (&$setCalls, $product) {
      $setCalls[] = ['field' => $field, 'value' => $value];
      return $product;
    });

    $result = $mapper->mapProduct($product);

    $this->assertSame('boilies', $result);
    $this->assertCount(2, $setCalls);
    $this->assertSame('field_hub_reference', $setCalls[0]['field']);
    $this->assertSame('boilies', $setCalls[0]['value']);
    $this->assertSame('field_category_chip', $setCalls[1]['field']);
    $this->assertSame('Boilie', $setCalls[1]['value']);
  }

  /**
   * @covers ::mapProduct
   * T3 Guard: bereits zugeordnet + ohne force → NULL, save() NICHT aufgerufen
   */
  public function testGuardAlreadyMappedWithoutForce(): void {
    $etm = $this->createMock(EntityTypeManagerInterface::class);
    $loggerFactory = $this->createMock(LoggerChannelFactoryInterface::class);
    $mapper = new ProductHubMapper($etm, $loggerFactory);

    $product = $this->createMock(NodeInterface::class);
    $hubRefField = $this->createFieldItemList(value: 'existing-hub', isEmpty: FALSE);
    $product->method('get')->with('field_hub_reference')->willReturn($hubRefField);
    $product->expects($this->never())->method('save');

    $result = $mapper->mapProduct($product, FALSE);

    $this->assertNull($result);
  }

  /**
   * @covers ::mapProduct
   * T4 No-Match → NULL
   */
  public function testNoMatchReturnsNull(): void {
    $mapper = $this->createMapper([
      'boilies' => '{"product_types": ["Boilie"]}',
    ]);
    $product = $this->createProductNode(
      productType: 'Rod',
      tags: 'something',
    );

    $product->expects($this->never())->method('save');
    $product->expects($this->never())->method('set');

    $result = $mapper->mapProduct($product);

    $this->assertNull($result);
  }

  /**
   * @covers ::mapProduct
   * T5 Case-insensitive "BOILIE" → boilies
   */
  public function testCaseInsensitiveProductType(): void {
    $mapper = $this->createMapper([
      'boilies' => '{"product_types": ["Boilie"]}',
    ]);
    $product = $this->createProductNode(
      productType: 'BOILIE',
      tags: '',
    );

    $product->expects($this->once())->method('save');

    $setCalls = [];
    $product->method('set')->willReturnCallback(function (string $field, mixed $value) use (&$setCalls, $product) {
      $setCalls[] = ['field' => $field, 'value' => $value];
      return $product;
    });

    $result = $mapper->mapProduct($product);

    $this->assertSame('boilies', $result);
    $this->assertCount(2, $setCalls);
    $this->assertSame('field_category_chip', $setCalls[1]['field']);
    $this->assertSame('Boilie', $setCalls[1]['value']);
  }

  /**
   * @covers ::mapProduct
   * T6 kaputtes JSON im Hub → Hub übersprungen, kein Crash
   */
  public function testBrokenJsonHubSkipped(): void {
    $logger = $this->createMock(LoggerChannelInterface::class);
    $logger->expects($this->once())->method('error')
      ->with($this->stringContains('Invalid category_mapping'));
    $loggerFactory = $this->createMock(LoggerChannelFactoryInterface::class);
    $loggerFactory->method('get')->with('aeo_hub')->willReturn($logger);

    $hub = $this->createMock(ContentEntityInterface::class);
    $hub->method('id')->willReturn('broken');
    $hub->method('hasField')->with('category_mapping')->willReturn(TRUE);
    $catField = $this->createFieldItemList(value: '{invalid', isEmpty: FALSE);
    $hub->method('get')->with('category_mapping')->willReturn($catField);

    $storage = $this->createMock(EntityStorageInterface::class);
    $storage->method('loadMultiple')->willReturn(['broken' => $hub]);

    $etm = $this->createMock(EntityTypeManagerInterface::class);
    $etm->method('getStorage')->with('aeo_hub')->willReturn($storage);

    $mapper = new ProductHubMapper($etm, $loggerFactory);

    $product = $this->createProductNode(
      productType: 'Boilie',
      tags: '',
    );

    $product->expects($this->never())->method('save');

    $result = $mapper->mapProduct($product);

    $this->assertNull($result);
  }

  /**
   * Creates a field-item-list-like object with an explicit value property.
   */
  private function createFieldItemList(?string $value, bool $isEmpty): object {
    return new class($value, $isEmpty) {

      /**
       * Wert des Test-Feldes.
       */
      public ?string $value;
      /**
       * Wert des Test-Feldes.
       */
      private readonly bool $empty;

      public function __construct(?string $value, bool $empty) {
        $this->value = $value;
        $this->empty = $empty;
      }

      /**
       * Meldet, ob das Feld leer ist.
       */
      public function isEmpty(): bool {
        return $this->empty;
      }

    };
  }

  /**
   * Baut einen Mapper mit den angegebenen Hub-Zuordnungen.
   */
  private function createMapper(array $hubMappings): ProductHubMapper {
    $logger = $this->createMock(LoggerChannelInterface::class);
    $loggerFactory = $this->createMock(LoggerChannelFactoryInterface::class);
    $loggerFactory->method('get')->with('aeo_hub')->willReturn($logger);

    $hubs = [];
    foreach ($hubMappings as $hubId => $json) {
      $hub = $this->createMock(ContentEntityInterface::class);
      $hub->method('id')->willReturn($hubId);
      $hub->method('hasField')->with('category_mapping')->willReturn(TRUE);
      $hub->method('get')->with('category_mapping')
        ->willReturn($this->createFieldItemList(value: $json, isEmpty: FALSE));
      $hubs[$hubId] = $hub;
    }

    $storage = $this->createMock(EntityStorageInterface::class);
    $storage->method('loadMultiple')->willReturn($hubs);

    $etm = $this->createMock(EntityTypeManagerInterface::class);
    $etm->method('getStorage')->with('aeo_hub')->willReturn($storage);

    return new ProductHubMapper($etm, $loggerFactory);
  }

  /**
   * Baut einen Produkt-Node als Mock.
   */
  private function createProductNode(string $productType, string $tags): NodeInterface {
    $product = $this->createMock(NodeInterface::class);
    $product->method('get')->willReturnMap([
      ['field_hub_reference', $this->createFieldItemList(value: NULL, isEmpty: TRUE)],
      ['field_shopify_product_type', $this->createFieldItemList(value: $productType, isEmpty: FALSE)],
      ['field_shopify_tags', $this->createFieldItemList(value: $tags, isEmpty: FALSE)],
    ]);
    $product->method('hasField')->willReturnMap([
      ['field_shopify_product_type', TRUE],
      ['field_shopify_tags', TRUE],
    ]);
    $product->method('id')->willReturn('123');

    return $product;
  }

}
