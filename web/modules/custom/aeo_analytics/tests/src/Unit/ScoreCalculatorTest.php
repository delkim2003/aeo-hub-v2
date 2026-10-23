<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_analytics\Unit;

use Drupal\aeo_analytics\Service\ScoreCalculator;
use Drupal\aeo_hub\Service\JsonLdGeneratorInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\node\NodeInterface;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for ScoreCalculator.
 */
class ScoreCalculatorTest extends TestCase {

  /**
   *
   */
  public function testServiceInstantiable(): void {
    $jsonLdGen = $this->createMock(JsonLdGeneratorInterface::class);
    $configFactory = $this->createMock(ConfigFactoryInterface::class);

    $calc = new ScoreCalculator($jsonLdGen, $configFactory);
    $this->assertInstanceOf(ScoreCalculator::class, $calc);
  }

  /**
   *
   */
  public function testCalculateNodeScoreReturnsStructure(): void {
    $jsonLdGen = $this->createMock(JsonLdGeneratorInterface::class);

    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturnMap([
      ['score_threshold_green', NULL, NULL],
      ['score_threshold_yellow', NULL, NULL],
    ]);

    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->with('aeo_hub.settings')->willReturn($config);

    $node = $this->createMock(NodeInterface::class);
    $node->method('hasField')->willReturn(FALSE);
    $node->method('getTitle')->willReturn('');

    $calc = new ScoreCalculator($jsonLdGen, $configFactory);
    $result = $calc->calculateNodeScore($node);

    $this->assertIsArray($result);
    $this->assertArrayHasKey('score', $result);
    $this->assertIsInt($result['score']);
    $this->assertArrayHasKey('level', $result);
    $this->assertIsString($result['level']);
    $this->assertArrayHasKey('factors', $result);
    $this->assertIsArray($result['factors']);
    $this->assertCount(12, $result['factors']);
  }

  /**
   *
   */
  public function testAnswerFirstScoring(): void {
    $jsonLdGen = $this->createMock(JsonLdGeneratorInterface::class);
    $jsonLdGen->method('generateForNode')->willReturn('');

    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturnMap([
      ['score_threshold_green', NULL, NULL],
      ['score_threshold_yellow', NULL, NULL],
    ]);

    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->with('aeo_hub.settings')->willReturn($config);

    $answerField = new class {
      public mixed $value;

      /**
       *
       */
      public function isEmpty(): bool {
        return FALSE;
      }

    };
    $answerField->value = str_repeat('a', 100);

    $node = $this->createMock(NodeInterface::class);
    $node->method('hasField')->willReturnCallback(fn(string $field): bool => $field === 'field_aeo_answer');
    $node->method('getTitle')->willReturn('Test Title');
    $node->method('get')->willReturnCallback(fn(string $field) => $answerField);

    $calc = new ScoreCalculator($jsonLdGen, $configFactory);
    $result = $calc->calculateNodeScore($node);

    $answerFactor = $this->findFactor($result, 'answer');
    $this->assertNotNull($answerFactor);
    $this->assertEquals(20, $answerFactor['score']);

    $node2 = $this->createMock(NodeInterface::class);
    $node2->method('hasField')->willReturn(FALSE);
    $node2->method('getTitle')->willReturn('');

    $result2 = $calc->calculateNodeScore($node2);

    $answerFactor2 = $this->findFactor($result2, 'answer');
    $this->assertNotNull($answerFactor2);
    $this->assertEquals(0, $answerFactor2['score']);
  }

  /**
   *
   */
  public function testThresholdLevels(): void {
    $jsonLdGen = $this->createMock(JsonLdGeneratorInterface::class);
    $jsonLdGen->method('generateForNode')->willReturn('');

    $answerField = new class {
      public mixed $value;

      /**
       *
       */
      public function isEmpty(): bool {
        return FALSE;
      }

    };
    $answerField->value = str_repeat('a', 100);

    $node = $this->createMock(NodeInterface::class);
    $node->method('hasField')->willReturnCallback(fn(string $field): bool => $field === 'field_aeo_answer');
    $node->method('getTitle')->willReturn('Test Title');
    $node->method('get')->willReturnCallback(fn(string $field) => $answerField);

    $lowConfig = $this->createMock(ImmutableConfig::class);
    $lowConfig->method('get')->willReturnMap([
      ['score_threshold_green', NULL, 5],
      ['score_threshold_yellow', NULL, 2],
    ]);

    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->with('aeo_hub.settings')->willReturn($lowConfig);

    $calc = new ScoreCalculator($jsonLdGen, $configFactory);
    $result = $calc->calculateNodeScore($node);
    $this->assertEquals('green', $result['level']);

    $defaultConfig = $this->createMock(ImmutableConfig::class);
    $defaultConfig->method('get')->willReturnMap([
      ['score_threshold_green', NULL, NULL],
      ['score_threshold_yellow', NULL, NULL],
    ]);

    $configFactory2 = $this->createMock(ConfigFactoryInterface::class);
    $configFactory2->method('get')->with('aeo_hub.settings')->willReturn($defaultConfig);

    $emptyNode = $this->createMock(NodeInterface::class);
    $emptyNode->method('hasField')->willReturn(FALSE);
    $emptyNode->method('getTitle')->willReturn('');

    $calc2 = new ScoreCalculator($jsonLdGen, $configFactory2);
    $result2 = $calc2->calculateNodeScore($emptyNode);
    $this->assertEquals('red', $result2['level']);
  }

  /**
   *
   */
  private function findFactor(array $result, string $name): ?array {
    foreach ($result['factors'] as $factor) {
      if ($factor['name'] === $name) {
        return $factor;
      }
    }
    return NULL;
  }

  /**
   *
   */
  public function testTagsFactorFullScore(): void {
    $jsonLdGen = $this->createMock(JsonLdGeneratorInterface::class);
    $jsonLdGen->method('generateForNode')->willReturn('');

    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturnMap([
      ['score_threshold_green', NULL, NULL],
      ['score_threshold_yellow', NULL, NULL],
    ]);

    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->with('aeo_hub.settings')->willReturn($config);

    $tagsField = new class {
      public array $items = [];

      /**
       *
       */
      public function isEmpty(): bool {
        return $this->items === [];
      }

      /**
       *
       */
      public function count(): int {
        return count($this->items);
      }

    };
    $tagsField->items = ['term-1', 'term-2'];

    $node = $this->createMock(NodeInterface::class);
    $node->method('hasField')->willReturnCallback(fn(string $field): bool => $field === 'field_tags');
    $node->method('getTitle')->willReturn('');
    $node->method('get')->willReturnCallback(fn(string $field) => $tagsField);

    $calc = new ScoreCalculator($jsonLdGen, $configFactory);
    $result = $calc->calculateNodeScore($node);

    $tagsFactor = $this->findFactor($result, 'tags');
    $this->assertNotNull($tagsFactor);
    $this->assertEquals(3, $tagsFactor['score']);
    $this->assertEquals(3, $tagsFactor['max']);
    $this->assertNotEmpty($tagsFactor['tips']);
    $this->assertEquals(4, $result['score']);
    $this->assertEquals('red', $result['level']);
  }

  /**
   *
   */
  public function testTagsFactorEmptyField(): void {
    $jsonLdGen = $this->createMock(JsonLdGeneratorInterface::class);
    $jsonLdGen->method('generateForNode')->willReturn('');

    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturnMap([
      ['score_threshold_green', NULL, NULL],
      ['score_threshold_yellow', NULL, NULL],
    ]);

    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->with('aeo_hub.settings')->willReturn($config);

    $tagsField = new class {
      public array $items = [];

      /**
       *
       */
      public function isEmpty(): bool {
        return $this->items === [];
      }

      /**
       *
       */
      public function count(): int {
        return count($this->items);
      }

    };

    $node = $this->createMock(NodeInterface::class);
    $node->method('hasField')->willReturnCallback(fn(string $field): bool => $field === 'field_tags');
    $node->method('getTitle')->willReturn('');
    $node->method('get')->willReturnCallback(fn(string $field) => $tagsField);

    $calc = new ScoreCalculator($jsonLdGen, $configFactory);
    $result = $calc->calculateNodeScore($node);

    $tagsFactor = $this->findFactor($result, 'tags');
    $this->assertNotNull($tagsFactor);
    $this->assertEquals(0, $tagsFactor['score']);
    $this->assertEquals(3, $tagsFactor['max']);
    $this->assertNotEmpty($tagsFactor['tips']);
    $this->assertEquals(1, $result['score']);
    $this->assertEquals('red', $result['level']);
  }

  /**
   *
   */
  public function testTagsFactorMissingField(): void {
    $jsonLdGen = $this->createMock(JsonLdGeneratorInterface::class);
    $jsonLdGen->method('generateForNode')->willReturn('');

    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturnMap([
      ['score_threshold_green', NULL, NULL],
      ['score_threshold_yellow', NULL, NULL],
    ]);

    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->with('aeo_hub.settings')->willReturn($config);

    $node = $this->createMock(NodeInterface::class);
    $node->method('hasField')->willReturn(FALSE);
    $node->method('getTitle')->willReturn('');
    $node->expects($this->never())->method('get');

    $calc = new ScoreCalculator($jsonLdGen, $configFactory);
    $result = $calc->calculateNodeScore($node);

    $tagsFactor = $this->findFactor($result, 'tags');
    $this->assertNotNull($tagsFactor);
    $this->assertEquals(0, $tagsFactor['score']);
    $this->assertEquals(3, $tagsFactor['max']);
    $this->assertEquals(1, $result['score']);
    $this->assertEquals('red', $result['level']);
  }

  /**
   *
   */
  public function testTagsFactorKeepsExistingScoring(): void {
    $jsonLdGen = $this->createMock(JsonLdGeneratorInterface::class);
    $jsonLdGen->method('generateForNode')->willReturn('');

    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturnMap([
      ['score_threshold_green', NULL, NULL],
      ['score_threshold_yellow', NULL, NULL],
    ]);

    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->with('aeo_hub.settings')->willReturn($config);

    $answerField = new class {
      public mixed $value;

      /**
       *
       */
      public function isEmpty(): bool {
        return FALSE;
      }

    };
    $answerField->value = str_repeat('a', 100);

    $tagsField = new class {
      public array $items = [];

      /**
       *
       */
      public function isEmpty(): bool {
        return $this->items === [];
      }

      /**
       *
       */
      public function count(): int {
        return count($this->items);
      }

    };
    $tagsField->items = ['term-1', 'term-2'];

    $node = $this->createMock(NodeInterface::class);
    $node->method('hasField')->willReturnCallback(fn(string $field): bool => $field === 'field_aeo_answer' || $field === 'field_tags');
    $node->method('getTitle')->willReturn('');
    $node->method('get')->willReturnCallback(fn(string $field) => $field === 'field_tags' ? $tagsField : $answerField);

    $calc = new ScoreCalculator($jsonLdGen, $configFactory);
    $result = $calc->calculateNodeScore($node);

    $this->assertCount(12, $result['factors']);

    $answerFactor = $this->findFactor($result, 'answer');
    $this->assertNotNull($answerFactor);
    $this->assertEquals(20, $answerFactor['score']);

    $tagsFactor = $this->findFactor($result, 'tags');
    $this->assertNotNull($tagsFactor);
    $this->assertEquals(3, $tagsFactor['score']);

    $this->assertEquals(24, $result['score']);
    $this->assertEquals($result['score'], array_sum(array_column($result['factors'], 'score')));
    $this->assertEquals('red', $result['level']);
  }

}
