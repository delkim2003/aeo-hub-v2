<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_hub\Kernel;

use Drupal\aeo_hub\StackMiddleware\CrawlerTrackingMiddleware;
use Drupal\KernelTests\KernelTestBase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * KI-Crawler auf Inhaltsseiten und Statistik je Hub (Audit F7).
 *
 * @group aeo_hub
 */
final class CrawlerTrackingKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'node', 'field', 'text', 'file', 'image', 'link',
    'block_content', 'dblog', 'media', 'ai', 'options', 'datetime', 'filter',
    'taxonomy', 'entity_reference_revisions', 'paragraphs', 'aeo_multihub',
    'aeo_sov', 'aeo_hub',
  ];

  /**
   * Zaehlt Typ und Hub, verwirft Browser, private IPs und Wiederholungen.
   */
  public function testContentPagesAreCountedPerHub(): void {
    $gptBot = 'Mozilla/5.0 (compatible; GPTBot/1.2)';
    $this->visit('7;blog;default', $gptBot, '203.0.113.5');
    // Derselbe Abruf innerhalb einer Stunde zaehlt nicht doppelt.
    $this->visit('7;blog;default', $gptBot, '203.0.113.5');
    $this->visit('9;product;boilies', $gptBot, '203.0.113.5');
    $this->visit('9;product;boilies', 'ClaudeBot/1.0', '2001:0db8:85a3:0000:0000:8a2e:0370:7334');
    $this->visit('9;product;boilies', 'Mozilla/5.0 Firefox', '203.0.113.6');
    $this->visit('9;product;boilies', $gptBot, '192.168.1.5');
    // Ohne Marker (z. B. 403 oder Uebersicht) wird nichts gezaehlt.
    $this->visit(NULL, $gptBot, '203.0.113.7');

    $tracker = \Drupal::service('aeo_hub.llm_tracker');
    $stats = $tracker->getCrawlerStats();
    $this->assertSame(3, $stats['total_requests']);
    $this->assertSame(3, $stats['total_content']);
    $this->assertSame(['product' => 2, 'blog' => 1], $stats['content_breakdown']);
    $this->assertSame([
      'boilies' => ['GPTBot' => 1, 'ClaudeBot' => 1],
      'default' => ['GPTBot' => 1],
    ], $tracker->getHubCrawlerStats());
  }

  /**
   * Alte Tageswerte ohne die neuen Schluessel bleiben lesbar.
   */
  public function testOldStatsStayReadable(): void {
    \Drupal::state()->set('aeo_hub.llm_stats', [
      '2026-12-01' => ['total' => 2, 'jsonld' => 2, 'llmstxt' => 0, 'sitemap' => 0, 'crawlers' => ['GPTBot' => 2]],
    ]);
    $tracker = \Drupal::service('aeo_hub.llm_tracker');
    $this->assertSame(2, $tracker->getCrawlerStats()['total_requests']);
    $this->assertSame(0, $tracker->getCrawlerStats()['total_content']);
    $this->assertSame([], $tracker->getHubCrawlerStats());
  }

  /**
   * Schickt eine Antwort mit Marker durch die Middleware.
   */
  private function visit(?string $marker, string $userAgent, string $ip): void {
    $kernel = $this->createStub(HttpKernelInterface::class);
    $kernel->method('handle')->willReturn(new Response('', 200, $marker === NULL ? [] : [CrawlerTrackingMiddleware::HEADER => $marker]));
    $middleware = new CrawlerTrackingMiddleware(
      static fn () => $kernel,
      static fn () => \Drupal::service('aeo_hub.llm_tracker'),
      static fn () => new NullLogger(),
    );
    $server = ['HTTP_USER_AGENT' => $userAgent, 'REMOTE_ADDR' => $ip];
    $response = $middleware->handle(Request::create('/', 'GET', [], [], [], $server));
    $this->assertFalse($response->headers->has(CrawlerTrackingMiddleware::HEADER), 'Der Marker geht nie nach aussen.');
  }

}
