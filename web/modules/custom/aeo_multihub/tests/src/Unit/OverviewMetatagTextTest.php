<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_multihub\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Uebersichtsseiten tragen die freigegebenen Watercraft-Texte (SEO-Audit H1).
 *
 * @group aeo_multihub
 */
final class OverviewMetatagTextTest extends TestCase {

  /**
   * Title und Description stehen in config/sync, auch als OG und Twitter.
   */
  #[DataProvider('viewProvider')]
  public function testViewMetatags(string $view, string $title, string $description): void {
    $config = Yaml::parseFile(dirname(__DIR__, 7) . '/config/sync/views.view.' . $view . '.yml');
    $tags = $config['display']['page_1']['display_options']['display_extenders']['metatag_display_extender']['metatags'];

    foreach (['', 'og_', 'twitter_cards_'] as $prefix) {
      $this->assertSame($title, $tags[$prefix . 'title']);
      $this->assertSame($description, $tags[$prefix . 'description']);
    }
  }

  /**
   * Freigegebene Texte je View.
   *
   * @return array<string, array{string, string, string}>
   *   View-ID, Title und Description.
   */
  public static function viewProvider(): array {
    return [
      'Autoren' => [
        'autoren',
        'Autoren | Watercraft',
        'Die Köpfe hinter Watercraft: erfahrene Karpfenangler, die über Boilies, Ruten, Schnüre und ihre Erfahrungen am Wasser schreiben.',
      ],
      'FAQ' => [
        'faq_overview',
        'Häufige Fragen | Watercraft',
        'Antworten zu Watercraft Boilies, Waftern, Ruten und Schnüren – von Lieferung über Auswahl bis Lagerung. Die wichtigsten Fragen auf einen Blick.',
      ],
      'Videos' => [
        'video_overview',
        'Videos | Watercraft',
        'Videotipps zum Karpfenangeln mit Watercraft: Boilie-Präsentation, Rig-Setups, Futtertaktik und mehr zum Nachmachen.',
      ],
      'Produkte' => [
        'frontpage_products',
        'Alle Produkte | Watercraft',
        'Der komplette Watercraft-Katalog: Boilies, Wafter, Pop-Ups, Pellets, Ruten, Schnüre und Zubehör fürs Karpfenangeln – alle Produkte im Überblick.',
      ],
    ];
  }

}
