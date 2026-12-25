<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_hub\Unit;

use Drupal\aeo_hub\Service\LlmCredentials;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\MemoryBackend;
use Drupal\Tests\UnitTestCase;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;

/**
 * API-Key-Pruefung gegen den genutzten Anbieter (Audit F5).
 *
 * @group aeo_hub
 */
final class LlmCredentialsTest extends UnitTestCase {

  /**
   * Gesendete Anfragen.
   *
   * @var array<int, array<string, mixed>>
   */
  private array $history = [];

  /**
   * OpenRouter wird ueber /key geprueft, /models waere dort oeffentlich.
   */
  public function testOpenRouterIsCheckedOnKeyEndpoint(): void {
    $credentials = $this->credentials([new Response(200)]);
    $this->assertSame(LlmCredentials::STATUS_VALID, $credentials->check('abc'));
    $this->assertSame('https://openrouter.ai/api/v1/key', (string) $this->history[0]['request']->getUri());
    $this->assertSame('Bearer abc', $this->history[0]['request']->getHeaderLine('Authorization'));

    // Zweite Pruefung kommt aus dem Cache.
    $this->assertSame(LlmCredentials::STATUS_VALID, $credentials->check('abc'));
    $this->assertCount(1, $this->history);
  }

  /**
   * Eine andere Basis-URL aus der Konfiguration wird respektiert.
   */
  public function testOtherProviderIsCheckedOnModels(): void {
    $credentials = $this->credentials([new Response(200)], 'https://llm.example.test/v1/');
    $credentials->check('abc');
    $this->assertSame('https://llm.example.test/v1/models', (string) $this->history[0]['request']->getUri());
  }

  /**
   * Abgelehnt, nicht erreichbar und fehlend sind verschiedene Zustaende.
   */
  public function testFailureStates(): void {
    $this->assertSame(LlmCredentials::STATUS_INVALID, $this->credentials([new Response(401)])->check('abc'));
    $this->assertSame(LlmCredentials::STATUS_UNREACHABLE, $this->credentials([new Response(500)])->check('abc'));
    $this->assertSame(LlmCredentials::STATUS_UNREACHABLE, $this->credentials([
      new ConnectException('aus', new Request('GET', 'https://openrouter.ai')),
    ])->check('abc'));
    $this->assertSame(LlmCredentials::STATUS_MISSING, $this->credentials([])->check(''));
  }

  /**
   * Baut den Dienst mit vorgegebenen HTTP-Antworten.
   *
   * @param array<int, \GuzzleHttp\Psr7\Response|\Throwable> $responses
   *   Die Antworten in Reihenfolge.
   * @param string|null $baseUrl
   *   Konfigurierte Basis-URL.
   */
  private function credentials(array $responses, ?string $baseUrl = NULL): LlmCredentials {
    $stack = HandlerStack::create(new MockHandler($responses));
    $stack->push(Middleware::history($this->history));
    $time = $this->createStub(TimeInterface::class);
    $time->method('getRequestTime')->willReturn(1000);
    return new LlmCredentials(
      new Client(['handler' => $stack]),
      $this->getConfigFactoryStub(['aeo_hub.settings' => ['chat_base_url' => $baseUrl]]),
      new MemoryBackend($time),
      $time,
    );
  }

}
