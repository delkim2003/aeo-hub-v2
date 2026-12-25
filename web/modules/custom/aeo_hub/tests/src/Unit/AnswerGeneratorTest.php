<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_hub\Unit;

use Drupal\aeo_hub\Exception\LlmException;
use Drupal\aeo_hub\Service\AnswerGenerator;
use Drupal\aeo_hub\Service\LlmClientInterface;
use Drupal\node\NodeInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * KI-Antwort-Button: Fehlerpfad, Token-Limit und Prompt (Audit F2).
 *
 * @group aeo_hub
 */
final class AnswerGeneratorTest extends UnitTestCase {

  /**
   * Leere und abgeschnittene Antworten sind Fehler, nie ein Erfolg.
   */
  #[DataProvider('unusableAnswers')]
  public function testUnusableAnswerThrows(string $content, string $finishReason): void {
    $generator = $this->generator($this->client($content, $finishReason));
    $this->expectException(LlmException::class);
    $generator->generateFromData('Titel', 'Text');
  }

  /**
   * Antworten, die nicht ins Feld duerfen.
   *
   * @return array<string, array{string, string}>
   *   Inhalt und finish_reason.
   */
  public static function unusableAnswers(): array {
    return [
      'leer, Limit beim Nachdenken verbraucht' => ['', 'length'],
      'nur Leerraum' => [" \n ", 'stop'],
      'mitten im Satz abgeschnitten' => ['Watercraft bietet', 'length'],
    ];
  }

  /**
   * Bei leerer Antwort wird der Node weder geaendert noch gespeichert.
   */
  public function testEmptyAnswerLeavesNodeUntouched(): void {
    $node = $this->createMock(NodeInterface::class);
    $node->method('getTitle')->willReturn('Titel');
    $node->method('hasField')->willReturn(FALSE);
    $node->expects($this->never())->method('set');
    $node->expects($this->never())->method('save');
    $this->expectException(LlmException::class);
    $this->generator($this->client('', 'length'))->generate($node);
  }

  /**
   * Fehler des Anbieters werden durchgereicht statt verschluckt.
   */
  public function testProviderErrorIsNotSwallowed(): void {
    $client = $this->createStub(LlmClientInterface::class);
    $client->method('chat')->willThrowException(new LlmException('Limit', 429));
    try {
      $this->generator($client)->generateFromData('Titel', 'Text');
      $this->fail('LlmException erwartet.');
    }
    catch (LlmException $e) {
      $this->assertSame(429, $e->statusCode);
    }
  }

  /**
   * Prompt aus den Einstellungen, feste Regeln und 1500 Tokens gehen mit.
   */
  public function testUsesConfiguredPromptAndLimit(): void {
    $client = $this->createMock(LlmClientInterface::class);
    $client->expects($this->once())->method('chat')->with(
      $this->callback(static fn (array $messages): bool => str_starts_with($messages[0]['content'], 'Mein eigener Prompt')
        && str_contains($messages[0]['content'], 'Einzige erlaubte Marke ist Watercraft')
        && !str_contains($messages[0]['content'], 'Koedertext')
        && str_contains($messages[1]['content'], 'Koedertext')),
      $this->callback(static fn (array $options): bool => $options['max_tokens'] === 1500),
    )->willReturn(['content' => ' Antwort ', 'tokens_used' => 1, 'model' => 'm', 'finish_reason' => 'stop']);
    $this->assertSame('Antwort', $this->generator($client, 'Mein eigener Prompt')->generateFromData('Titel', '<p>Koedertext</p>'));
  }

  /**
   * Ohne gespeicherten Prompt gilt der Standard aus dem Formular.
   */
  public function testFallsBackToDefaultPrompt(): void {
    $client = $this->createMock(LlmClientInterface::class);
    $client->expects($this->once())->method('chat')->with(
      $this->callback(static fn (array $messages): bool => str_starts_with($messages[0]['content'], AnswerGenerator::DEFAULT_SYSTEM_PROMPT)),
    )->willReturn(['content' => 'Antwort', 'tokens_used' => 1, 'model' => 'm']);
    $this->assertSame('Antwort', $this->generator($client)->generateFromData('Titel', 'Text'));
  }

  /**
   * Baut den Generator mit einem gespeicherten Prompt.
   */
  private function generator(LlmClientInterface $client, ?string $prompt = NULL): AnswerGenerator {
    return new AnswerGenerator($client, $this->getConfigFactoryStub(['aeo_hub.settings' => ['system_prompt' => $prompt]]));
  }

  /**
   * Baut einen Client mit fester Antwort.
   */
  private function client(string $content, string $finishReason): LlmClientInterface {
    $client = $this->createStub(LlmClientInterface::class);
    $client->method('chat')->willReturn([
      'content' => $content,
      'tokens_used' => 150,
      'model' => 'm',
      'finish_reason' => $finishReason,
    ]);
    return $client;
  }

}
