<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_multihub\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Produkt-Meta-Titles bleiben eindeutig (SEO-Audit H3).
 *
 * @group aeo_multihub
 */
final class ProductTitleTest extends TestCase {

  /**
   * {@inheritdoc}
   */
  public static function setUpBeforeClass(): void {
    parent::setUpBeforeClass();
    require_once dirname(__DIR__, 3) . '/aeo_multihub.module';
  }

  /**
   * Erwartete Titel je Rohtitel.
   */
  #[DataProvider('titleProvider')]
  public function testProductTitle(string $raw, string $expected): void {
    $this->assertSame($expected, _aeo_multihub_product_title($raw));
  }

  /**
   * Rohtitel und erwarteter Meta-Title.
   *
   * @return array<string, array{string, string}>
   *   Testfaelle.
   */
  public static function titleProvider(): array {
    return [
      'kurz: Praefix bleibt' => [
        'WATERCRAFT Hanf 5kg',
        'WATERCRAFT Hanf 5kg | Watercraft Hub',
      ],
      'genau 60 Zeichen: Praefix bleibt' => [
        'Watercraft ' . str_repeat('x', 32),
        'Watercraft ' . str_repeat('x', 32) . ' | Watercraft Hub',
      ],
      '61 Zeichen: Praefix entfaellt' => [
        'Watercraft ' . str_repeat('x', 33),
        str_repeat('x', 33) . ' | Watercraft Hub',
      ],
      'Grossschreibung aus dem Import' => [
        'WATERCRAFT Boilies The Secret of the Sea 1kg 20mm',
        'Boilies The Secret of the Sea 1kg 20mm | Watercraft Hub',
      ],
      'ueberlang: Sorte bleibt vollstaendig' => [
        'Watercraft DNA Enzym Activated Smoke Wafter 25/30mm The Secret of the Sea',
        'DNA Enzym Activated Smoke Wafter 25/30mm The Secret of the Sea | Watercraft Hub',
      ],
      'Umlaute, ohne Praefix' => [
        'Hakenschärfer für große Karpfenhaken in der Übergröße 50ml',
        'Hakenschärfer für große Karpfenhaken in der Übergröße 50ml | Watercraft Hub',
      ],
      'Marke mitten im Titel bleibt' => [
        'Futterstrategie Bundle 14kg Watercraft Pro Range Sweet Girl',
        'Futterstrategie Bundle 14kg Watercraft Pro Range Sweet Girl | Watercraft Hub',
      ],
      'nur Wortanfang gleich' => [
        'Watercrafters Futterstrategie Bundle 14kg Sweet Girl',
        'Watercrafters Futterstrategie Bundle 14kg Sweet Girl | Watercraft Hub',
      ],
    ];
  }

  /**
   * Varianten, die frueher auf denselben Titel gekuerzt wurden.
   */
  public function testVariantsStayUnique(): void {
    $raw = [];
    foreach (['16/20mm', '25/30mm'] as $size) {
      foreach (['Caribbean Dream', 'Fortuna HR17', 'Loki SP', 'Royal Corn', 'The Secret of the Sea'] as $flavour) {
        $raw[] = "Watercraft DNA Enzym Activated Smoke Wafter $size $flavour";
      }
    }
    foreach (['0,26-0,45mm', '0,28-0,47mm', '0,30-0,50mm'] as $diameter) {
      $raw[] = "Watercraft Fluro V2 Tapered Snag Leader 5x15m $diameter";
    }

    $titles = array_map('_aeo_multihub_product_title', $raw);
    $this->assertCount(count($raw), array_unique($titles));
  }

}
