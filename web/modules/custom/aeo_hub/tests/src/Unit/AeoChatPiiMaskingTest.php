<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_hub\Unit;

use Drupal\aeo_hub\Service\AeoChatService;
use Drupal\aeo_hub\Service\LlmClientInterface;
use Drupal\aeo_multihub\Service\HubResolverInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Routing\UrlGeneratorInterface;
use Drupal\Tests\UnitTestCase;

/**
 * Tests, dass Personendaten nicht unmaskiert an das LLM gehen (N5).
 *
 * @group aeo_hub
 */
final class AeoChatPiiMaskingTest extends UnitTestCase {

  /**
   * Die an das LLM uebergebenen Nachrichten je Aufruf.
   *
   * @var array<int, array<int, array{role: string, content: string}>>
   */
  private array $sent = [];

  /**
   * Baut den Service mit einem mitschneidenden LLM-Client.
   */
  private function service(): AeoChatService {
    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturn(NULL);
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->willReturn($config);
    $hubResolver = $this->createMock(HubResolverInterface::class);
    $hubResolver->method('getHubId')->willReturn('default');
    $llm = $this->createMock(LlmClientInterface::class);
    $llm->method('chat')->willReturnCallback(function (array $messages): array {
      $this->sent[] = $messages;
      return [
        'content' => '{"answer": "ok", "sources": []}',
        'tokens_used' => 1,
        'model' => 'test',
      ];
    });
    return new AeoChatService(
      $this->createMock(EntityTypeManagerInterface::class),
      $hubResolver,
      $llm,
      $configFactory,
      $this->createMock(UrlGeneratorInterface::class),
    );
  }

  /**
   * Die Frage erreicht das LLM nur maskiert.
   */
  public function testQuestionIsMaskedInPrompt(): void {
    $this->service()->generateAnswer('Mein Name ist Max, meine Mail max@example.com, Tel +49 170 1234567, Bestellung 12345678', []);

    $this->assertCount(1, $this->sent);
    $payload = implode("\n", array_column($this->sent[0], 'content'));
    $this->assertStringContainsString('<user_query>Mein Name ist Max, meine Mail [EMAIL], Tel [TEL], Bestellung [BESTELLUNG]</user_query>', $payload);
    $this->assertStringNotContainsString('max@example.com', $payload);
    $this->assertStringNotContainsString('1234567', $payload);
  }

  /**
   * Verlaufseintraege beider Rollen werden ebenfalls maskiert.
   */
  public function testHistoryIsMaskedOnSecondCall(): void {
    $service = $this->service();
    $first = 'Schreib mir an max@example.com';
    $service->generateAnswer($first, []);
    $service->generateAnswer('Und jetzt?', [], [
      ['role' => 'user', 'content' => $first],
      ['role' => 'assistant', 'content' => 'Ich rufe 0664/1234567 an.'],
    ]);

    $this->assertCount(2, $this->sent);
    $payload = implode("\n", array_column($this->sent[1], 'content'));
    $this->assertStringContainsString('User: Schreib mir an [EMAIL]', $payload);
    $this->assertStringContainsString('Assistant: Ich rufe [TEL] an.', $payload);
    $this->assertStringNotContainsString('max@example.com', $payload);
    $this->assertStringNotContainsString('1234567', $payload);
  }

  /**
   * Personendaten werden durch den passenden Platzhalter ersetzt.
   *
   * @dataProvider personalDataProvider
   */
  public function testPersonalData(string $input, string $expected): void {
    $this->assertSame($expected, $this->service()->maskPersonalData($input));
  }

  /**
   * Liefert Eingaben mit Personendaten.
   */
  public static function personalDataProvider(): array {
    return [
      'IBAN DE gruppiert' => ['IBAN DE89 3704 0044 0532 0130 00 bitte', 'IBAN [IBAN] bitte'],
      'IBAN DE kompakt klein' => ['de89370400440532013000', '[IBAN]'],
      'IBAN AT' => ['AT61 1904 3002 3457 3201', '[IBAN]'],
      'IBAN CH' => ['CH93 0076 2011 6238 5295 7', '[IBAN]'],
      'IBAN GB' => ['GB29 NWBK 6016 1331 9268 19', '[IBAN]'],
      'Kartennummer' => ['4111 1111 1111 1111', '[NUMMER]'],
      'Tel AT' => ['+43 (0)664 123 45 67', '[TEL]'],
      'Tel CH' => ['+41 79 123 45 67', '[TEL]'],
      'Tel CH national' => ['079 123 45 67', '[TEL]'],
      'Tel 0049' => ['0049-170-1234567', '[TEL]'],
      'Tel Klammern' => ['(030) 123 45 67', '[TEL]'],
      'Order' => ['Order #123456789', 'Order #[BESTELLUNG]'],
      'Bestellnummer' => ['Bestellnummer ist: 1234567890', 'Bestellnummer ist: [BESTELLUNG]'],
      'Nr' => ['Nr. 12345678', 'Nr. [BESTELLUNG]'],
      'kurze Shop-Nummer' => ['Bestellung #1023', 'Bestellung #[BESTELLUNG]'],
      'lange Zahl' => ['Kunde 987654321', 'Kunde [NUMMER]'],
      'Umlaut-Mail' => ['jörg@müller.de', '[EMAIL]'],
    ];
  }

  /**
   * Produktfragen ohne Personendaten bleiben unveraendert.
   *
   * @dataProvider harmlessProvider
   */
  public function testHarmlessTextUnchanged(string $input): void {
    $this->assertSame($input, $this->service()->maskPersonalData($input));
  }

  /**
   * Liefert harmlose Eingaben.
   */
  public static function harmlessProvider(): array {
    return [
      ['Welche Boilies für December?'],
      ['Was kosten 5 kg Boilies 20 mm für 39,90 Euro?'],
      ['Ich fische seit 2019, am 01.12.2026 bei 0,5 Grad.'],
      ['Sind 10 15 20 24 mm Pellets lieferbar?'],
      ['Ab 20 habe ich beim Ansitz keine Bisse mehr'],
      ['Kann ich 1000 g bestellen?'],
    ];
  }

}
