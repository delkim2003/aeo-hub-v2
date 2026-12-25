<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_multihub\Unit;

use Drupal\aeo_multihub\Service\ConsentImageGate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Shopify-Bilder laden nie ohne Einwilligung (Audit F1).
 *
 * @group aeo_multihub
 */
final class ConsentImageGateTest extends TestCase {

  /**
   * Nur Shopify-Hosts brauchen eine Einwilligung.
   */
  #[DataProvider('urls')]
  public function testIsGated(string $url, bool $expected): void {
    $this->assertSame($expected, ConsentImageGate::isGated($url));
  }

  /**
   * Adressen mit erwartetem Ergebnis.
   *
   * @return array<int, array{string, bool}>
   *   Adresse und Erwartung.
   */
  public static function urls(): array {
    return [
      ['https://cdn.shopify.com/s/files/a.jpg?v=1', TRUE],
      ['//cdn.shopify.com/a.jpg', TRUE],
      ['HTTPS://CDN.SHOPIFY.COM/a.jpg', TRUE],
      ['https://shop.watercraft-fishing.com/cdn/shop/a.jpg', TRUE],
      ['https://watercraft.myshopify.com/a.jpg', TRUE],
      ['/pub/a.webp', FALSE],
      ['https://www.watercraft-fishing.com/a.jpg', FALSE],
      ['/pub/cdn.shopify.com.jpg', FALSE],
      ['', FALSE],
    ];
  }

  /**
   * Das src eines Shopify-Bilds zeigt auf den lokalen Platzhalter.
   */
  public function testAttributes(): void {
    $this->assertSame(
      'src="' . ConsentImageGate::PLACEHOLDER . '" data-klaro-service="shopify-cdn" data-src="https://cdn.shopify.com/a.jpg?a=1&amp;b=2"',
      (string) ConsentImageGate::attributes('https://cdn.shopify.com/a.jpg?a=1&b=2'),
    );
    $this->assertSame('src="/pub/a.jpg&quot; onerror=&quot;x"', (string) ConsentImageGate::attributes('/pub/a.jpg" onerror="x'));
  }

  /**
   * Der Platzhalter liegt im Theme und ruft selbst nichts Externes ab.
   */
  public function testPlaceholderIsLocal(): void {
    $svg = file_get_contents(dirname(__DIR__, 6) . ConsentImageGate::PLACEHOLDER);
    $this->assertIsString($svg);
    $this->assertDoesNotMatchRegularExpression('/href|url\(|<image|@import/', $svg);
  }

  /**
   * Keine Schreibweise im HTML laesst ein aktives Shopify-Bild uebrig.
   */
  #[DataProvider('markup')]
  public function testFilterHtmlLeavesNoActiveShopifyImage(string $html): void {
    $result = ConsentImageGate::filterHtml($html);
    $this->assertDoesNotMatchRegularExpression('/(?<!data-)\bsrc(set)?\s*=\s*["\']?[^>]*?(?<!data-src=")(?<!data-srcset=")https?:\/\/cdn\.shopify/i', preg_replace('/data-src(set)?="[^"]*"/', '', $result) ?? '');
    $this->assertStringContainsString('data-klaro-service="shopify-cdn"', $result);
    $this->assertStringContainsString('cdn.shopify.com/a.jpg', $result);
  }

  /**
   * Schreibweisen von Shopify-Bildern.
   *
   * @return array<string, array{string}>
   *   Das HTML.
   */
  public static function markup(): array {
    return [
      'doppelte Anfuehrungszeichen' => ['<p><img alt="x" src="https://cdn.shopify.com/a.jpg"></p>'],
      'einfache Anfuehrungszeichen' => ["<img src='https://cdn.shopify.com/a.jpg'/>"],
      'ohne Anfuehrungszeichen' => ['<img src=https://cdn.shopify.com/a.jpg alt=x>'],
      'ohne Leerzeichen dazwischen' => ['<img alt="x"src="https://cdn.shopify.com/a.jpg">'],
      'srcset' => ['<img src="/b.jpg" srcset="/b.jpg 1x, https://cdn.shopify.com/a.jpg 2x">'],
      'Zeilenumbruch und Grossschreibung' => ["<IMG\n SRC = \"https://cdn.shopify.com/a.jpg\">"],
      'spitze Klammer im alt' => ['<img alt="a > b" src="https://cdn.shopify.com/a.jpg">'],
      'picture-source' => ['<picture><source srcset="https://cdn.shopify.com/a.jpg"><img src="/b.jpg"></picture>'],
    ];
  }

  /**
   * Anderes HTML bleibt byte-gleich.
   */
  public function testFilterHtmlKeepsOtherMarkup(): void {
    $html = '<p>src="https://cdn.shopify.com/a.jpg" als Text</p><img src="/pub/b.jpg" alt="ä &amp; b"><a href="https://cdn.shopify.com/a.jpg">Link</a>';
    $this->assertSame($html, ConsentImageGate::filterHtml($html));
  }

}
