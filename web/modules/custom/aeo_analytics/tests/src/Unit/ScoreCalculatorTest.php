<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_analytics\Unit;

use Drupal\aeo_analytics\Service\ScoreCalculator;
use Symfony\Component\HttpFoundation\RequestStack;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Field\EntityReferenceFieldItemListInterface;
use Drupal\node\NodeInterface;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for ScoreCalculator.
 */
class ScoreCalculatorTest extends TestCase {

  /**
   * Der Service laesst sich instanziieren.
   */
  public function testServiceInstantiable(): void {
    $configFactory = $this->createMock(ConfigFactoryInterface::class);

    $calc = new ScoreCalculator($configFactory, new RequestStack());
    $this->assertInstanceOf(ScoreCalculator::class, $calc);
  }

  /**
   * Das Ergebnis hat die erwartete Struktur.
   */
  public function testCalculateNodeScoreReturnsStructure(): void {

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

    $calc = new ScoreCalculator($configFactory, new RequestStack());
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
   * Bewertet den answer-Faktor mit und ohne Feld.
   */
  public function testAnswerFirstScoring(): void {

    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturnMap([
      ['score_threshold_green', NULL, NULL],
      ['score_threshold_yellow', NULL, NULL],
    ]);

    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->with('aeo_hub.settings')->willReturn($config);

    $answerField = new class {

      /**
       * Wert des Test-Feldes.
       */
      public mixed $value;

      /**
       * Meldet, ob das Feld leer ist.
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

    $calc = new ScoreCalculator($configFactory, new RequestStack());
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
   * Prueft die Level zu den Schwellenwerten.
   */
  public function testThresholdLevels(): void {

    $answerField = new class {

      /**
       * Wert des Test-Feldes.
       */
      public mixed $value;

      /**
       * Meldet, ob das Feld leer ist.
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

    $calc = new ScoreCalculator($configFactory, new RequestStack());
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

    $calc2 = new ScoreCalculator($configFactory2, new RequestStack());
    $result2 = $calc2->calculateNodeScore($emptyNode);
    $this->assertEquals('red', $result2['level']);
  }

  /**
   * Sucht einen Faktor im Ergebnis.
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
   * Der Tags-Faktor erreicht die volle Punktzahl.
   */
  public function testTagsFactorFullScore(): void {

    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturnMap([
      ['score_threshold_green', NULL, NULL],
      ['score_threshold_yellow', NULL, NULL],
    ]);

    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->with('aeo_hub.settings')->willReturn($config);

    $tagsField = new class {

      /**
       * Wert des Test-Feldes.
       */
      public array $items = [];

      /**
       * Meldet, ob das Feld leer ist.
       */
      public function isEmpty(): bool {
        return $this->items === [];
      }

      /**
       * Liefert die Anzahl der Werte.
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

    $calc = new ScoreCalculator($configFactory, new RequestStack());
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
   * Bewertet den Tags-Faktor bei leerem Feld.
   */
  public function testTagsFactorEmptyField(): void {

    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturnMap([
      ['score_threshold_green', NULL, NULL],
      ['score_threshold_yellow', NULL, NULL],
    ]);

    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->with('aeo_hub.settings')->willReturn($config);

    $tagsField = new class {

      /**
       * Wert des Test-Feldes.
       */
      public array $items = [];

      /**
       * Meldet, ob das Feld leer ist.
       */
      public function isEmpty(): bool {
        return $this->items === [];
      }

      /**
       * Liefert die Anzahl der Werte.
       */
      public function count(): int {
        return count($this->items);
      }

    };

    $node = $this->createMock(NodeInterface::class);
    $node->method('hasField')->willReturnCallback(fn(string $field): bool => $field === 'field_tags');
    $node->method('getTitle')->willReturn('');
    $node->method('get')->willReturnCallback(fn(string $field) => $tagsField);

    $calc = new ScoreCalculator($configFactory, new RequestStack());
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
   * Bewertet den Tags-Faktor ohne Feld.
   */
  public function testTagsFactorMissingField(): void {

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

    $calc = new ScoreCalculator($configFactory, new RequestStack());
    $result = $calc->calculateNodeScore($node);

    $tagsFactor = $this->findFactor($result, 'tags');
    $this->assertNotNull($tagsFactor);
    $this->assertEquals(0, $tagsFactor['score']);
    $this->assertEquals(3, $tagsFactor['max']);
    $this->assertEquals(1, $result['score']);
    $this->assertEquals('red', $result['level']);
  }

  /**
   * Die bisherige Bewertung der Tags bleibt erhalten.
   */
  public function testTagsFactorKeepsExistingScoring(): void {

    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturnMap([
      ['score_threshold_green', NULL, NULL],
      ['score_threshold_yellow', NULL, NULL],
    ]);

    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->with('aeo_hub.settings')->willReturn($config);

    $answerField = new class {

      /**
       * Wert des Test-Feldes.
       */
      public mixed $value;

      /**
       * Meldet, ob das Feld leer ist.
       */
      public function isEmpty(): bool {
        return FALSE;
      }

    };
    $answerField->value = str_repeat('a', 100);

    $tagsField = new class {

      /**
       * Wert des Test-Feldes.
       */
      public array $items = [];

      /**
       * Meldet, ob das Feld leer ist.
       */
      public function isEmpty(): bool {
        return $this->items === [];
      }

      /**
       * Liefert die Anzahl der Werte.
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

    $calc = new ScoreCalculator($configFactory, new RequestStack());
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

  /**
   * Konstruktionsbeweis: 100/100 sind realistisch erreichbar.
   *
   * Ein vollstaendiger Beitrag (Answer 50–300, 2 FAQs, 2 H2 + H3 + Frage-H2,
   * 800+ Woerter mit Liste und Tabelle, kurze Antworten unter jeder H2,
   * Titel 30–65, 2 interne Links, Bilder mit Alt, 2 Tags, 1 Produkt) muss
   * exakt 100 Punkte erreichen; kein Faktor darf sein Max uebersteigen.
   */
  public function testPerfectNodeReachesExactly100(): void {
    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturnMap([
      ['score_threshold_green', NULL, NULL],
      ['score_threshold_yellow', NULL, NULL],
    ]);
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->with('aeo_hub.settings')->willReturn($config);

    $answer = 'Boilies für kühles Wasser sind proteinreiche, weiche 14–18-mm-Fischmischungen – sie halten länger und fangen im Herbst zuverlässig.';

    $body = '<h2>Welche Boilies für kühles Wasser?</h2>' . "\n"
      . '<p>Boilies für kühles Wasser: Proteinreiche, weiche 14–18-mm-Fischmischungen fangen bei 8–12 °C zuverlässig.</p>' . "\n"
      . '<h3>Die besten Sorten</h3>' . "\n"
      . '<p>' . trim(str_repeat('Fischmischung ', 900)) . '</p>' . "\n"
      . '<p>Zweiter ausführlicher Absatz mit weiteren Details zur Montage.</p>' . "\n"
      . '<ul><li>Sorte A</li><li>Sorte B</li></ul>' . "\n"
      . '<table><tr><td>Sorte</td><td>Einsatz</td></tr><tr><td>A</td><td>Herbst</td></tr></table>' . "\n"
      . '<h2>Wann fangen Boilies im Winter?</h2>' . "\n"
      . '<p>Ab 8 °C Wassertemperatur fangen Boilies zuverlässig, wenn die Köder weich und proteinreich sind.</p>' . "\n"
      . '<p><a href="/de/produkte">Unsere Produkte</a> und <a href="https://boilies.watercraft-fishing.com/test">Boilies Hub</a></p>' . "\n"
      . '<p><img src="/pub/test.webp" alt="16-mm-Fischboilies für kaltes Wasser"></p>';

    $faqList = [];
    foreach ([
      [
        'Welche Boilies fangen im kühlen Wasser?',
        'Proteinreiche 14–18-mm-Fischmischungen, weicher gerollt, fangen bei 8–12 °C zuverlässig.',
      ],
      [
        'Wann sollte ich kühles Wasser bevorraten?',
        'Ab September lohnt sich die Vorratshaltung für die kalte Jahreszeit am Karpfengewässer.',
      ],
    ] as [$q, $a]) {
      $faq = new class($q, $a) {

        /**
         * Uebernimmt die Testwerte.
         */
        public function __construct(private string $q, private string $a) {}

        /**
         * Meldet, ob das Feld vorhanden ist.
         */
        public function hasField(string $f): bool {
          return in_array($f, ['field_question', 'field_answer'], TRUE);
        }

        /**
         * Liefert das Feld.
         */
        public function get(string $f): object {
          $o = new class {

            /**
             * Wert des Test-Feldes.
             */
            public string $value = '';
          };
          $o->value = $f === 'field_question' ? $this->q : $this->a;
          return $o;
        }

      };
      $faqList[] = $faq;
    }

    $faqItems = new class($faqList) {

      /**
       * Uebernimmt die Testwerte.
       */
      public function __construct(private array $items) {}

      /**
       * Liefert die referenzierten Entities.
       */
      public function referencedEntities(): array {
        return $this->items;
      }

    };

    $imageField = new class {

      /**
       * Liefert die Anzahl der Werte.
       */
      public function count(): int {
        return 1;
      }

      /**
       * Liefert den ersten Eintrag.
       */
      public function first(): object {
        return new class {

          /**
           * Liefert die Feldwerte.
           */
          public function getValue(): array {
            return ['alt' => 'Titelbild Boilies'];
          }

        };
      }

    };

    $tagsField = new class {

      /**
       * Liefert die Anzahl der Werte.
       */
      public function count(): int {
        return 3;
      }

    };

    $productsField = new class {

      /**
       * Meldet, ob das Feld leer ist.
       */
      public function isEmpty(): bool {
        return FALSE;
      }

      /**
       * Liefert die Anzahl der Werte.
       */
      public function count(): int {
        return 2;
      }

    };
    $embed = new class($productsField) {

      /**
       * Uebernimmt die Testwerte.
       */
      public function __construct(private object $pf) {}

      /**
       * Meldet, ob das Feld vorhanden ist.
       */
      public function hasField(string $f): bool {
        return $f === 'field_products';
      }

      /**
       * Liefert das Feld.
       */
      public function get(string $f): object {
        return $this->pf;
      }

    };
    $embeds = new class($embed) {

      /**
       * Uebernimmt die Testwerte.
       */
      public function __construct(private object $e) {}

      /**
       * Liefert die referenzierten Entities.
       */
      public function referencedEntities(): array {
        return [$this->e];
      }

    };

    $bodyField = new class($body) {

      /**
       * Uebernimmt die Testwerte.
       */
      public function __construct(public string $value) {}

    };
    $answerField = new class($answer) {

      /**
       * Uebernimmt die Testwerte.
       */
      public function __construct(public string $value) {}

    };

    $node = $this->createMock(NodeInterface::class);
    $node->method('label')->willReturn('Boilies für kühles Wasser – 6 Sorten für den Herbst');
    $node->method('hasField')->willReturnCallback(
      fn(string $f): bool => in_array($f, [
        'body', 'field_aeo_answer', 'field_faq_items', 'field_image',
        'field_tags', 'field_product_embeds',
      ], TRUE)
    );
    $node->method('get')->willReturnCallback(fn(string $f): object => match ($f) {
      'body' => $bodyField,
      'field_aeo_answer' => $answerField,
      'field_faq_items' => $faqItems,
      'field_image' => $imageField,
      'field_tags' => $tagsField,
      'field_product_embeds' => $embeds,
    });

    $calc = new ScoreCalculator($configFactory, new RequestStack());
    $result = $calc->calculateNodeScore($node);

    // Kein Faktor darf sein Max uebersteigen (Deckel-Regression).
    foreach ($result['factors'] as $factor) {
      $this->assertLessThanOrEqual($factor['max'], $factor['score'], 'Faktor ' . $factor['name'] . ' uebersteigt sein Max.');
    }
    // Max-Summe bleibt die 100er-Skala.
    $this->assertEquals(100, array_sum(array_column($result['factors'], 'max')));
    // Summe = angezeigter Score.
    $this->assertEquals($result['score'], array_sum(array_column($result['factors'], 'score')));
    // 100/100 muessen erreichbar sein.
    $this->assertEquals(100, $result['score']);
    $this->assertEquals('green', $result['level']);

    $content = $this->findFactor($result, 'content');
    $this->assertEquals(12, $content['score']);
    $this->assertEquals(12, $content['max']);
  }

  /**
   * Regression: content-Skala ist gedeckelt (6/2/2/2 = 12, nicht 15).
   */
  public function testContentFactorCeilingMatchesMax(): void {
    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturnMap([
      ['score_threshold_green', NULL, NULL],
      ['score_threshold_yellow', NULL, NULL],
    ]);
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->with('aeo_hub.settings')->willReturn($config);

    $body = '<p>' . trim(str_repeat('Wort ', 900)) . '</p><p>Zweiter Absatz.</p>'
      . '<p>Dritter Absatz.</p><p>Vierter Absatz.</p>'
      . '<ul><li>A</li></ul><table><tr><td>B</td></tr></table>';
    $bodyField = new class($body) {

      /**
       * Uebernimmt die Testwerte.
       */
      public function __construct(public string $value) {}

    };
    $node = $this->createMock(NodeInterface::class);
    $node->method('label')->willReturn('Test');
    $node->method('hasField')->willReturnCallback(fn(string $f): bool => $f === 'body');
    $node->method('get')->willReturnCallback(fn(string $f): object => $bodyField);

    $calc = new ScoreCalculator($configFactory, new RequestStack());
    $result = $calc->calculateNodeScore($node);
    $content = $this->findFactor($result, 'content');

    $this->assertEquals(12, $content['max']);
    $this->assertEquals(12, $content['score']);
  }

  /**
   * Regression: kurze Titelwoerter im keyword-Faktor.
   *
   * Sie duerfen den Faktor nicht unschlagbar machen (Fallback-Extraktion).
   */
  public function testKeywordFallbackForShortTitleWords(): void {
    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturnMap([
      ['score_threshold_green', NULL, NULL],
      ['score_threshold_yellow', NULL, NULL],
    ]);
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->with('aeo_hub.settings')->willReturn($config);

    $body = '<p>Der Lenz ist da und bringt die ersten warmen Tage am Wasser.</p>';
    $bodyField = new class($body) {

      /**
       * Uebernimmt die Testwerte.
       */
      public function __construct(public string $value) {}

    };
    $node = $this->createMock(NodeInterface::class);
    $node->method('label')->willReturn('Der Lenz ist da!');
    $node->method('hasField')->willReturnCallback(fn(string $f): bool => $f === 'body');
    $node->method('get')->willReturnCallback(fn(string $f): object => $bodyField);

    $calc = new ScoreCalculator($configFactory, new RequestStack());
    $result = $calc->calculateNodeScore($node);
    $keyword = $this->findFactor($result, 'keyword');

    $this->assertNotEmpty($keyword['detail']['keyword']);
    $this->assertTrue($keyword['detail']['in_body']);
    $this->assertEquals(5, $keyword['score']);
  }

  /**
   * Regression: Links auf andere Hubs zaehlen als intern.
   *
   * Gilt fuer *.watercraft-fishing.com, auch ohne Request-Host (CLI/Tests).
   */
  public function testCrossHubLinksCountAsInternal(): void {
    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturnMap([
      ['score_threshold_green', NULL, NULL],
      ['score_threshold_yellow', NULL, NULL],
    ]);
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->with('aeo_hub.settings')->willReturn($config);

    $body = '<p>Text</p><p><a href="https://boilies.watercraft-fishing.com/a">A</a></p>'
      . '<p><a href="https://schnuere.watercraft-fishing.com/b">B</a></p>';
    $bodyField = new class($body) {

      /**
       * Uebernimmt die Testwerte.
       */
      public function __construct(public string $value) {}

    };
    $node = $this->createMock(NodeInterface::class);
    $node->method('label')->willReturn('Test');
    $node->method('hasField')->willReturnCallback(fn(string $f): bool => $f === 'body');
    $node->method('get')->willReturnCallback(fn(string $f): object => $bodyField);

    $calc = new ScoreCalculator($configFactory, new RequestStack());
    $result = $calc->calculateNodeScore($node);
    $links = $this->findFactor($result, 'links');

    $this->assertEquals(2, $links['detail']['internal']);
    $this->assertEquals(4, $links['score']);
  }

  /**
   * Regression R2: abgestufte Anerkennung bei answer_sections.
   *
   * Halbe Anerkennung fuer 401-800 Zeichen (vorher 0 fuer 1 Zeichen zu lang).
   */
  public function testAnswerSectionsGraduatedCredit(): void {
    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturnMap([
      ['score_threshold_green', NULL, NULL],
      ['score_threshold_yellow', NULL, NULL],
    ]);
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->with('aeo_hub.settings')->willReturn($config);

    $answer500 = trim(str_repeat('Wort ', 100));
    $body = '<h2>Erste Frage zum Thema?</h2>' . "\n"
      . '<p>' . $answer500 . '</p>' . "\n"
      . '<h2>Zweite Frage zum Thema?</h2>' . "\n"
      . '<p>' . $answer500 . '</p>';
    $bodyField = new class($body) {

      /**
       * Uebernimmt die Testwerte.
       */
      public function __construct(public string $value) {}

    };
    $node = $this->createMock(NodeInterface::class);
    $node->method('label')->willReturn('Test');
    $node->method('hasField')->willReturnCallback(fn(string $f): bool => $f === 'body');
    $node->method('get')->willReturnCallback(fn(string $f): object => $bodyField);

    $calc = new ScoreCalculator($configFactory, new RequestStack());
    $result = $calc->calculateNodeScore($node);
    $as = $this->findFactor($result, 'answer_sections');

    // 2 x halbe Anerkennung = ratio 0.5 -> 6 Punkte (vorher 0).
    $this->assertEquals(2, $as['detail']['near']);
    $this->assertEquals(0, $as['detail']['direct']);
    $this->assertEquals(6, $as['score']);
  }

  /**
   * Regression R2: Titel 66-80 Zeichen bekommt 5 Punkte statt 3.
   */
  public function testTitleSoftCliffAfter65(): void {
    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturnMap([
      ['score_threshold_green', NULL, NULL],
      ['score_threshold_yellow', NULL, NULL],
    ]);
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->with('aeo_hub.settings')->willReturn($config);

    $node = $this->createMock(NodeInterface::class);
    $node->method('label')->willReturn(str_repeat('a', 70));
    $node->method('hasField')->willReturn(FALSE);

    $calc = new ScoreCalculator($configFactory, new RequestStack());
    $result = $calc->calculateNodeScore($node);
    $title = $this->findFactor($result, 'title');

    $this->assertEquals(5, $title['score']);
  }

  /**
   * Regression R2: images toleriert bis zu 20% fehlende Alt-Texte.
   *
   * 1 von 5 ohne Alt war vorher 0/1; kleine Mengen bleiben streng.
   */
  public function testImagesAltTolerance(): void {
    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturnMap([
      ['score_threshold_green', NULL, NULL],
      ['score_threshold_yellow', NULL, NULL],
    ]);
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->with('aeo_hub.settings')->willReturn($config);

    $calc = new ScoreCalculator($configFactory, new RequestStack());

    $imgs = '';
    for ($i = 0; $i < 5; $i++) {
      $imgs .= $i < 4 ? '<img src="a.webp" alt="Gut">' : '<img src="b.webp">';
    }
    $bodyField = new class($imgs) {

      /**
       * Uebernimmt die Testwerte.
       */
      public function __construct(public string $value) {}

    };
    $node = $this->createMock(NodeInterface::class);
    $node->method('label')->willReturn('Test');
    $node->method('hasField')->willReturnCallback(fn(string $f): bool => $f === 'body');
    $node->method('get')->willReturnCallback(fn(string $f): object => $bodyField);

    $result = $calc->calculateNodeScore($node);
    $images = $this->findFactor($result, 'images');
    $this->assertEquals(1, $images['score']);

    $single = new class {
      /**
       * Wert des Test-Feldes.
       */
      public string $value = '<img src="a.webp">';
    };
    $node2 = $this->createMock(NodeInterface::class);
    $node2->method('label')->willReturn('Test');
    $node2->method('hasField')->willReturnCallback(fn(string $f): bool => $f === 'body');
    $node2->method('get')->willReturnCallback(fn(string $f): object => $single);

    $result2 = $calc->calculateNodeScore($node2);
    $images2 = $this->findFactor($result2, 'images');
    $this->assertEquals(0, $images2['score']);
  }

  /**
   * Regression R2: Ultra-Kurztitel bleibt schlagbar.
   *
   * Alle Woerter <= 2 Zeichen greifen in die 4. Fallback-Stufe.
   */
  public function testKeywordUltraShortTitle(): void {
    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturnMap([
      ['score_threshold_green', NULL, NULL],
      ['score_threshold_yellow', NULL, NULL],
    ]);
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->with('aeo_hub.settings')->willReturn($config);

    $body = '<p>GO ist das Thema am Wasser.</p>';
    $bodyField = new class($body) {

      /**
       * Uebernimmt die Testwerte.
       */
      public function __construct(public string $value) {}

    };
    $node = $this->createMock(NodeInterface::class);
    $node->method('label')->willReturn('GO HI');
    $node->method('hasField')->willReturnCallback(fn(string $f): bool => $f === 'body');
    $node->method('get')->willReturnCallback(fn(string $f): object => $bodyField);

    $calc = new ScoreCalculator($configFactory, new RequestStack());
    $result = $calc->calculateNodeScore($node);
    $keyword = $this->findFactor($result, 'keyword');

    $this->assertNotEmpty($keyword['detail']['keyword']);
    $this->assertGreaterThan(0, $keyword['score']);
  }

  /**
   * Coverage: Faktor faq (max 15).
   */
  public function testFaqFactorLevels(): void {
    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturnMap([
      ['score_threshold_green', NULL, NULL],
      ['score_threshold_yellow', NULL, NULL],
    ]);
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->with('aeo_hub.settings')->willReturn($config);

    $mkFaq = function (string $q, string $a): object {
      return new class($q, $a) {

        /**
         * Uebernimmt die Testwerte.
         */
        public function __construct(private string $q, private string $a) {}

        /**
         * Meldet, ob das Feld vorhanden ist.
         */
        public function hasField(string $f): bool {
          return in_array($f, ['field_question', 'field_answer'], TRUE);
        }

        /**
         * Liefert das Feld.
         */
        public function get(string $f): object {
          $o = new class {

            /**
             * Wert des Test-Feldes.
             */
            public string $value = '';
          };
          $o->value = $f === 'field_question' ? $this->q : $this->a;
          return $o;
        }

      };
    };
    $mkList = function (array $items): object {
      return new class($items) {

        /**
         * Uebernimmt die Testwerte.
         */
        public function __construct(private array $items) {}

        /**
         * Liefert die referenzierten Entities.
         */
        public function referencedEntities(): array {
          return $this->items;
        }

      };
    };

    $faqOne = $mkList([$mkFaq('Frage ab zehn Zeichen?', str_repeat('Antwort ', 8))]);
    $node = $this->createMock(NodeInterface::class);
    $node->method('label')->willReturn('Test');
    $node->method('hasField')->willReturnCallback(fn(string $f): bool => $f === 'field_faq_items');
    $node->method('get')->willReturnCallback(fn(string $f): object => $faqOne);

    $calc = new ScoreCalculator($configFactory, new RequestStack());
    $result = $calc->calculateNodeScore($node);
    $faq = $this->findFactor($result, 'faq');
    $this->assertEquals(8, $faq['score']);

    $faqTwo = $mkList([
      $mkFaq('Frage ab zehn Zeichen?', str_repeat('Antwort ', 8)),
      $mkFaq('Zweite Frage hier?', str_repeat('Antwort ', 8)),
    ]);
    $node2 = $this->createMock(NodeInterface::class);
    $node2->method('label')->willReturn('Test');
    $node2->method('hasField')->willReturnCallback(fn(string $f): bool => $f === 'field_faq_items');
    $node2->method('get')->willReturnCallback(fn(string $f): object => $faqTwo);

    $result2 = $calc->calculateNodeScore($node2);
    $faq2 = $this->findFactor($result2, 'faq');
    $this->assertEquals(15, $faq2['score']);
  }

  /**
   * Coverage: Faktor headings (max 15 = 7 + 4 + 4).
   */
  public function testHeadingsFactorFullScore(): void {
    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturnMap([
      ['score_threshold_green', NULL, NULL],
      ['score_threshold_yellow', NULL, NULL],
    ]);
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->with('aeo_hub.settings')->willReturn($config);

    $body = '<h2>Welche Boilies im Winter?</h2><p>x</p><h2>Zweite Ueberschrift</h2>'
      . '<p>y</p><h3>Unterpunkt</h3><p>z</p>';
    $bodyField = new class($body) {

      /**
       * Uebernimmt die Testwerte.
       */
      public function __construct(public string $value) {}

    };
    $node = $this->createMock(NodeInterface::class);
    $node->method('label')->willReturn('Test');
    $node->method('hasField')->willReturnCallback(fn(string $f): bool => $f === 'body');
    $node->method('get')->willReturnCallback(fn(string $f): object => $bodyField);

    $calc = new ScoreCalculator($configFactory, new RequestStack());
    $result = $calc->calculateNodeScore($node);
    $headings = $this->findFactor($result, 'headings');

    $this->assertEquals(15, $headings['score']);
  }

  /**
   * Coverage: Faktor titelbild (max 2) — vorher komplett ungetestet.
   */
  public function testTitleImageFactorLevels(): void {
    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturnMap([
      ['score_threshold_green', NULL, NULL],
      ['score_threshold_yellow', NULL, NULL],
    ]);
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->with('aeo_hub.settings')->willReturn($config);
    $calc = new ScoreCalculator($configFactory, new RequestStack());

    // Mit Alt-Text: 2 Punkte.
    $imgAlt = new class {

      /**
       * Liefert die Anzahl der Werte.
       */
      public function count(): int {
        return 1;
      }

      /**
       * Liefert den ersten Eintrag.
       */
      public function first(): object {
        return new class {

          /**
           * Liefert die Feldwerte.
           */
          public function getValue(): array {
            return ['alt' => 'Boilies im Winter'];
          }

        };
      }

    };
    $node = $this->createMock(NodeInterface::class);
    $node->method('label')->willReturn('Test');
    $node->method('hasField')->willReturnCallback(
      fn(string $f): bool => in_array($f, ['body', 'field_image'], TRUE)
    );
    $node->method('get')->willReturnCallback(fn(string $f): object => $f === 'field_image' ? $imgAlt : $this->emptyBody());
    $result = $calc->calculateNodeScore($node);
    $factor = $this->findFactor($result, 'titelbild');
    $this->assertEquals(2, $factor['score']);

    // Ohne Alt-Text: 1 Punkt.
    $imgNoAlt = new class {

      /**
       * Liefert die Anzahl der Werte.
       */
      public function count(): int {
        return 1;
      }

      /**
       * Liefert den ersten Eintrag.
       */
      public function first(): object {
        return new class {

          /**
           * Liefert die Feldwerte.
           */
          public function getValue(): array {
            return ['alt' => ''];
          }

        };
      }

    };
    $node2 = $this->createMock(NodeInterface::class);
    $node2->method('label')->willReturn('Test');
    $node2->method('hasField')->willReturnCallback(
      fn(string $f): bool => in_array($f, ['body', 'field_image'], TRUE)
    );
    $node2->method('get')->willReturnCallback(fn(string $f): object => $f === 'field_image' ? $imgNoAlt : $this->emptyBody());
    $result2 = $calc->calculateNodeScore($node2);
    $factor2 = $this->findFactor($result2, 'titelbild');
    $this->assertEquals(1, $factor2['score']);

    // Kein field_image: 0 Punkte.
    $node3 = $this->createMock(NodeInterface::class);
    $node3->method('label')->willReturn('Test');
    $node3->method('hasField')->willReturnCallback(fn(string $f): bool => $f === 'body');
    $node3->method('get')->willReturnCallback(fn(string $f): object => $this->emptyBody());
    $result3 = $calc->calculateNodeScore($node3);
    $factor3 = $this->findFactor($result3, 'titelbild');
    $this->assertEquals(0, $factor3['score']);
  }

  /**
   * Coverage: Faktor products (max 3) — vorher komplett ungetestet.
   */
  public function testProductsFactorLevels(): void {
    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturnMap([
      ['score_threshold_green', NULL, NULL],
      ['score_threshold_yellow', NULL, NULL],
    ]);
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->with('aeo_hub.settings')->willReturn($config);
    $calc = new ScoreCalculator($configFactory, new RequestStack());

    // Paragraph mit field_products: 3 Punkte.
    $productsField = new class {

      /**
       * Meldet, ob das Feld leer ist.
       */
      public function isEmpty(): bool {
        return FALSE;
      }

      /**
       * Liefert die Anzahl der Werte.
       */
      public function count(): int {
        return 1;
      }

    };
    $embed = new class($productsField) {

      /**
       * Uebernimmt die Testwerte.
       */
      public function __construct(private object $pf) {}

      /**
       * Meldet, ob das Feld vorhanden ist.
       */
      public function hasField(string $f): bool {
        return $f === 'field_products';
      }

      /**
       * Liefert das Feld.
       */
      public function get(string $f): object {
        return $this->pf;
      }

    };
    $embeds = new class($embed) {

      /**
       * Uebernimmt die Testwerte.
       */
      public function __construct(private object $e) {}

      /**
       * Liefert die referenzierten Entities.
       */
      public function referencedEntities(): array {
        return [$this->e];
      }

    };
    $node = $this->createMock(NodeInterface::class);
    $node->method('label')->willReturn('Test');
    $node->method('hasField')->willReturnCallback(
      fn(string $f): bool => in_array($f, ['body', 'field_product_embeds'], TRUE)
    );
    $node->method('get')->willReturnCallback(fn(string $f): object => $f === 'field_product_embeds' ? $embeds : $this->emptyBody());
    $result = $calc->calculateNodeScore($node);
    $factor = $this->findFactor($result, 'products');
    $this->assertEquals(3, $factor['score']);

    // Kein field_product_embeds: 0 Punkte.
    $node2 = $this->createMock(NodeInterface::class);
    $node2->method('label')->willReturn('Test');
    $node2->method('hasField')->willReturnCallback(fn(string $f): bool => $f === 'body');
    $node2->method('get')->willReturnCallback(fn(string $f): object => $this->emptyBody());
    $result2 = $calc->calculateNodeScore($node2);
    $factor2 = $this->findFactor($result2, 'products');
    $this->assertEquals(0, $factor2['score']);
  }

  /**
   * Regression 24.12.2026: H3/H4 + div-Wrapper in answer_sections.
   *
   * Vorher zaehlten H3-Antworten 0 Punkte und Antworten in <div>-Wrapper
   * wurden nicht erkannt.
   */
  public function testAnswerSectionsH3AndDivWrapper(): void {
    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturnMap([
      ['score_threshold_green', NULL, NULL],
      ['score_threshold_yellow', NULL, NULL],
    ]);
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->with('aeo_hub.settings')->willReturn($config);

    $p1 = '<p>Antwort Text mit mindestens zwanzig Zeichen.</p>';
    $p2 = '<p>Zweite Antwort ist auch lang genug hier.</p>';
    $body = '<h3>Frage eins?</h3><div>' . $p1 . '</div>'
      . '<h3>Frage zwei?</h3>' . $p2;
    $bodyField = new class($body) {

      /**
       * Uebernimmt die Testwerte.
       */
      public function __construct(public string $value) {}

    };
    $node = $this->createMock(NodeInterface::class);
    $node->method('label')->willReturn('Test');
    $node->method('hasField')->willReturnCallback(fn(string $f): bool => $f === 'body');
    $node->method('get')->willReturnCallback(fn(string $f): object => $bodyField);

    $calc = new ScoreCalculator($configFactory, new RequestStack());
    $result = $calc->calculateNodeScore($node);
    $as = $this->findFactor($result, 'answer_sections');

    // H3 + div-Wrapper und H3 + <p> direkt: beide Antworten erkannt.
    $this->assertEquals(2, $as['detail']['direct']);
    $this->assertEquals(10, $as['score']);
  }

  /**
   * Regression: H3 ohne volle Antwort darf die Quote nicht senken.
   */
  public function testAnswerSectionsH3DoesNotLowerRatio(): void {
    $h2 = '<h2>Frage?</h2><p>' . $this->textOfLength(100) . '</p>';
    $h3Long = '<h3>Unterpunkt</h3><p>' . $this->textOfLength(900) . '</p>';

    foreach ([$h2 . $h2 . $h3Long, $h3Long . $h2 . $h2] as $body) {
      $as = $this->scoreFactor($body, 'answer_sections');
      $this->assertSame(10, $as['score']);
      $this->assertSame(2, $as['detail']['headings']);
    }

    // H3 mit kurzer direkter Antwort zaehlt mit.
    $as = $this->scoreFactor($h2 . $h2 . '<h3>Unterpunkt</h3><p>' . $this->textOfLength(100) . '</p>', 'answer_sections');
    $this->assertSame(10, $as['score']);
    $this->assertSame(3, $as['detail']['headings']);
  }

  /**
   * Regression: unsichtbare Zeichen sind weder Antwort noch Wort.
   */
  public function testInvisibleCharactersAreNotContent(): void {
    foreach (['&nbsp;', '&#8203;', '&zwnj;', '&emsp;', '&#8239;', '&amp;nbsp;', '&amp;#8203;'] as $entity) {
      $body = '<h2>Frage?</h2><p>' . str_repeat($entity, 30) . '</p><p>' . str_repeat($entity . ' ', 30) . '</p>';
      $this->assertSame(0, $this->scoreFactor($body, 'answer_sections')['score'], $entity);
      $this->assertSame(1, $this->scoreFactor($body, 'content')['detail']['words'], $entity);
    }

    // Echter Text bleibt, das weiche Trennzeichen zerteilt kein Wort.
    $body = '<h2>Frage?</h2><p>Karpfen&shy;angeln&nbsp;im&emsp;Winter lohnt sich.</p>';
    $this->assertSame(1, $this->scoreFactor($body, 'answer_sections')['detail']['direct']);
    $this->assertSame(6, $this->scoreFactor($body, 'content')['detail']['words']);
  }

  /**
   * Absaetze ueber 1200 Zeichen blockieren den naechsten nicht.
   *
   * Nach so viel Vorlauf zaehlt die Antwort aber nur noch halb.
   */
  public function testAnswerSectionsSkipsOverlongParagraph(): void {
    $long = '<h2>Frage?</h2><p>' . $this->textOfLength(1300) . '</p>';
    $answered = $long . '<p>' . $this->textOfLength(100) . '</p>';

    $as = $this->scoreFactor($answered . $answered, 'answer_sections');
    $this->assertSame(2, $as['detail']['near']);
    $this->assertSame(6, $as['score']);

    // Ohne kurzen Folgeabsatz bleibt es bei 0.
    $this->assertSame(0, $this->scoreFactor($long . $long, 'answer_sections')['score']);
  }

  /**
   * Regression: Listen-Fallback ohne Link-Listen und mit Obergrenze.
   */
  public function testAnswerSectionsListFallback(): void {
    $toc = '<ul><li>1. <a href="#a">Kapitel eins der Anleitung</a></li>'
      . '<li>2. <a href="#b">Kapitel zwei der Anleitung</a></li></ul>';
    $list = '<ul><li>' . $this->textOfLength(60) . '</li></ul>';
    $longList = '<ul>' . str_repeat('<li>' . $this->textOfLength(500) . '</li>', 5) . '</ul>';
    $answer = '<p>' . $this->textOfLength(100) . '</p>';
    // Erwartete Anzahl halber Antworten je Abschnitt.
    $cases = [
      'Inhaltsverzeichnis' => [$toc, 0],
      'Echte Liste' => [$list, 1],
      'Text mit Link' => ['<ul><li><a href="/b">Boilies</a> fangen im Winter gut</li></ul>', 1],
      'Absatz in Liste' => ['<ul><li>' . $answer . '</li></ul>', 1],
      'Absatz nach Unterliste' => ['<ul><li>A<ul><li>B</li></ul></li><li>' . $answer . '</li></ul>', 1],
      'Nur lange Liste' => [$longList, 0],
      'Lange und kurze Liste' => [$longList . $list, 1],
      'Inhaltsverzeichnis und Liste' => [$toc . $list, 1],
    ];
    foreach ($cases as $name => [$section, $near]) {
      $as = $this->scoreFactor('<h2>Frage?</h2>' . $section, 'answer_sections');
      $this->assertSame($near, $as['detail']['near'], $name);
      $this->assertSame(0, $as['detail']['direct'], $name);
    }
  }

  /**
   * H3/H4 zaehlen so weit mit, wie der Endscore nicht sinkt.
   */
  public function testAnswerSectionsSubHeadingsNeverLowerScore(): void {
    // Je Fall: H2- und H3/H4-Antwortlaengen, erwartete Punkte und Anzahl.
    // Die alte Quoten-Logik gab in den ersten vier Faellen 3, 3, 3 und 2.
    $cases = [
      '1x H2 + near' => [[100], [600], 6, 2],
      '1x H2 + 5x near' => [[100], [600, 600, 600, 600, 600], 6, 6],
      'ohne H2: direct + near' => [[], [100, 600], 6, 2],
      '1x H2 near + partial' => [[600], [900], 3, 2],
      '1x H2' => [[100], [], 3, 1],
      '2x H2' => [[100, 100], [], 10, 2],
      '2x H2 + near' => [[100, 100], [600], 10, 2],
      '2x H2 + direct' => [[100, 100], [100], 10, 3],
      '2x H2 + near + direct' => [[100, 100], [600, 100], 10, 3],
      '3x H2, eine leer' => [[100, 100, 0], [], 6, 3],
      '3x H2, eine leer + near' => [[100, 100, 0], [600], 6, 4],
    ];
    foreach (['h3', 'h4'] as $tag) {
      foreach ($cases as $name => [$h2, $sub, $score, $headings]) {
        $as = $this->scoreFactor($this->sections('h2', $h2) . $this->sections($tag, $sub), 'answer_sections');
        $this->assertSame($score, $as['score'], "$name ($tag)");
        $this->assertSame($headings, $as['detail']['headings'], "$name ($tag)");
      }
    }
  }

  /**
   * Eine bessere Antwort senkt den Score nie (bis je 2x H2 und H3).
   */
  public function testAnswerSectionsImprovementNeverLowersScore(): void {
    // Von schlecht nach gut: keine, partial, near, direct.
    $lengths = [0, 900, 600, 100];
    $combos = [[]];
    foreach (array_keys($lengths) as $i) {
      $combos[] = [$i];
      foreach (array_slice(array_keys($lengths), $i) as $j) {
        $combos[] = [$i, $j];
      }
    }
    $score = fn(array $h2, array $h3): int => $this->scoreFactor(
      $this->sections('h2', array_map(fn(int $l): int => $lengths[$l], $h2))
      . $this->sections('h3', array_map(fn(int $l): int => $lengths[$l], $h3)),
      'answer_sections'
    )['score'];

    foreach ($combos as $h2) {
      foreach ($combos as $h3) {
        $before = $score($h2, $h3);
        $label = implode(',', $h2) . '|' . implode(',', $h3);
        foreach ($h2 as $i => $level) {
          if ($level < 3) {
            $this->assertGreaterThanOrEqual($before, $score(array_replace($h2, [$i => $level + 1]), $h3), "H2 $i in $label");
          }
        }
        foreach ($h3 as $i => $level) {
          if ($level < 3) {
            $this->assertGreaterThanOrEqual($before, $score($h2, array_replace($h3, [$i => $level + 1])), "H3 $i in $label");
          }
        }
      }
    }
  }

  /**
   * Exakte Grenzwerte der Absatzlaengen.
   */
  public function testAnswerSectionsParagraphLimits(): void {
    // Je Laenge des H3-Absatzes: Punkte und direct/near/partial mit einer
    // direkt beantworteten H2 davor.
    $cases = [
      19 => [3, 1, 0, 0],
      20 => [10, 2, 0, 0],
      400 => [10, 2, 0, 0],
      401 => [6, 1, 1, 0],
      800 => [6, 1, 1, 0],
      801 => [6, 1, 0, 1],
      1200 => [6, 1, 0, 1],
      1201 => [3, 1, 0, 0],
    ];
    foreach ($cases as $length => [$score, $direct, $near, $partial]) {
      $as = $this->scoreFactor($this->sections('h2', [100]) . $this->sections('h3', [$length]), 'answer_sections');
      $this->assertSame($score, $as['score'], "$length Zeichen");
      $this->assertSame($direct, $as['detail']['direct'], "$length Zeichen");
      $this->assertSame($near, $as['detail']['near'], "$length Zeichen");
      $this->assertSame($partial, $as['detail']['partial'], "$length Zeichen");
    }
  }

  /**
   * Listen/Tabellen: hoechstens 400 Zeichen pro Eintrag, Gesamtlaenge egal.
   */
  public function testAnswerSectionsListLimitPerEntry(): void {
    $li = fn(int $length): string => '<li>' . $this->textOfLength($length) . '</li>';
    $row = fn(int $length): string => '<tr><td>' . $this->textOfLength(50) . '</td><td>' . $this->textOfLength($length) . '</td></tr>';
    $cases = [
      'FAQ-Tabelle, 9 Antworten' => ['<table>' . str_repeat($row(200), 9) . '</table>', 6],
      'Anleitung, 10 Schritte' => ['<ol>' . str_repeat($li(220), 10) . '</ol>', 6],
      'li 400' => ['<ul>' . $li(30) . $li(400) . '</ul>', 6],
      'li 401' => ['<ul>' . $li(30) . $li(401) . '</ul>', 0],
      'td 400' => ['<table>' . $row(400) . '</table>', 6],
      'td 401' => ['<table>' . $row(401) . '</table>', 0],
      'th 401' => ['<table><tr><th>' . $this->textOfLength(401) . '</th></tr></table>', 0],
      'Unterliste, je 300' => ['<ul><li>' . $this->textOfLength(300) . '<ul>' . $li(300) . '</ul></li></ul>', 6],
    ];
    foreach ($cases as $name => [$section, $score]) {
      $this->assertSame($score, $this->scoreFactor(str_repeat('<h2>Frage?</h2>' . $section, 2), 'answer_sections')['score'], $name);
    }
  }

  /**
   * Absaetze nur aus Links (Inhaltsverzeichnis) sind keine Antwort.
   */
  public function testAnswerSectionsLinkOnlyParagraph(): void {
    $toc = '<h2>Inhalt</h2><p><a href="#a">Kapitel eins der Anleitung</a><br><a href="#b">Kapitel zwei der Anleitung</a></p>';
    $answer = '<p>' . $this->textOfLength(100) . '</p>';

    $this->assertSame(0, $this->scoreFactor($toc . $toc, 'answer_sections')['score']);
    // Ein Link im Antworttext schadet nicht, und ein Link-Absatz blockiert
    // die folgende Antwort nicht.
    $linked = '<h2>Frage?</h2><p><a href="/b">Boilies</a> fangen im Winter gut.</p>';
    $this->assertSame(10, $this->scoreFactor($linked . $linked, 'answer_sections')['score']);
    $this->assertSame(10, $this->scoreFactor($toc . $answer . $toc . $answer, 'answer_sections')['score']);
  }

  /**
   * Block-Tags trennen Woerter, Inline-Tags nicht.
   */
  public function testBlockTagsSeparateWords(): void {
    $cases = [
      '<p>Eins</p><p>Zwei</p>' => 2,
      'Eins<br>Zwei<br/>Drei' => 3,
      '<ul><li>Eins</li><li>Zwei</li></ul>' => 2,
      '<table><tr><td>Eins</td><td>Zwei</td></tr></table>' => 2,
      '<h2>Eins</h2><p>Zwei</p>' => 2,
      '<p><strong>Boilie</strong>s, <em>gut</em>.</p>' => 2,
    ];
    foreach ($cases as $body => $words) {
      $this->assertSame($words, $this->scoreFactor($body, 'content')['detail']['words'], $body);
    }
  }

  /**
   * H2-Fragen werden trotz unsichtbarer Zeichen erkannt.
   */
  public function testQuestionHeadingIgnoresInvisibleCharacters(): void {
    $questions = [
      'Ist das gut?&nbsp;',
      'Ist das gut?&#8203;',
      '&nbsp;Wie geht das',
      '<strong>Ist das gut?</strong>&nbsp;',
    ];
    foreach ($questions as $heading) {
      $this->assertSame(1, $this->scoreFactor("<h2>$heading</h2>", 'headings')['detail']['question_h2'], $heading);
    }
    $this->assertSame(0, $this->scoreFactor('<h2>Das ist gut&nbsp;</h2>', 'headings')['detail']['question_h2']);
  }

  /**
   * FAQ-Antworten aus Markup und Blindzeichen sind nicht vollstaendig.
   */
  public function testFaqAnswerCountsVisibleTextOnly(): void {
    $cases = [
      str_repeat('&nbsp;', 30) => 0,
      '<p><strong>' . $this->textOfLength(39) . '</strong></p>' => 0,
      '<p><strong>' . $this->textOfLength(40) . '</strong></p>' => 1,
    ];
    foreach ($cases as $answer => $complete) {
      $faq = $this->createMock(FieldableEntityInterface::class);
      $faq->method('hasField')->willReturn(TRUE);
      $faq->method('get')->willReturnCallback(function (string $f) use ($answer): object {
        $field = $this->emptyBody();
        $field->value = $f === 'field_question' ? 'Welche Boilies im Winter?' : $answer;
        return $field;
      });
      $list = $this->createMock(EntityReferenceFieldItemListInterface::class);
      $list->method('referencedEntities')->willReturn([$faq]);
      $node = $this->createMock(NodeInterface::class);
      $node->method('hasField')->willReturnCallback(fn(string $f): bool => $f === 'field_faq_items');
      $node->method('get')->willReturn($list);
      $configFactory = $this->createMock(ConfigFactoryInterface::class);
      $configFactory->method('get')->willReturn($this->createMock(ImmutableConfig::class));

      $result = (new ScoreCalculator($configFactory, new RequestStack()))->calculateNodeScore($node);
      $this->assertSame($complete, $this->findFactor($result, 'faq')['detail']['complete'], $answer);
    }
  }

  /**
   * Der beste Absatz im Abschnitt zaehlt, nicht der erste passende.
   */
  public function testAnswerSectionsBestParagraphWins(): void {
    $p = fn(int $length): string => '<p>' . $this->textOfLength($length) . '</p>';
    $list = '<ul><li>' . $this->textOfLength(100) . '</li></ul>';
    $cases = [
      '500 + 100' => [$p(500) . $p(100), 6],
      '100 + 500' => [$p(100) . $p(500), 10],
      '900 + 600' => [$p(900) . $p(600), 6],
      '1200 + 100' => [$p(1200) . $p(100), 6],
      '1201 + 100' => [$p(1201) . $p(100), 6],
      '1300 + 100' => [$p(1300) . $p(100), 6],
      '900 + Liste' => [$p(900) . $list, 6],
      '100 + Liste' => [$p(100) . $list, 10],
    ];
    foreach ($cases as $name => [$section, $score]) {
      $this->assertSame($score, $this->scoreFactor(str_repeat('<h2>Frage?</h2>' . $section, 2), 'answer_sections')['score'], $name);
    }
  }

  /**
   * Nach mehr als 400 Zeichen Vorlauf zaehlt eine Antwort hoechstens halb.
   */
  public function testAnswerSectionsLateAnswerCountsHalf(): void {
    $p = fn(int $length): string => '<p>' . $this->textOfLength($length) . '</p>';
    // Absaetze unter 20 Zeichen sind selbst keine Antwort, nur Vorlauf.
    $lead = str_repeat($p(19), 20);
    // Je Fall: Abschnitt, Punkte, direct, near, partial.
    $cases = [
      '100 + 100' => [$p(100) . $p(100), 10, 2, 0, 0],
      'Vorlauf 400' => [$lead . $p(10) . $p(10) . $p(100), 10, 2, 0, 0],
      'Vorlauf 401' => [$lead . $p(10) . $p(11) . $p(100), 6, 0, 2, 0],
      '500 + 100' => [$p(500) . $p(100), 6, 0, 2, 0],
      '1200 + 100' => [$p(1200) . $p(100), 6, 0, 2, 0],
      '1300 + 100' => [$p(1300) . $p(100), 6, 0, 2, 0],
      '8x 600 + Schlusssatz' => [str_repeat($p(600), 8) . $p(23), 6, 0, 2, 0],
      // Der Deckel hebt schwaechere Absaetze nicht an.
      '1300 + 900' => [$p(1300) . $p(900), 3, 0, 0, 2],
    ];
    foreach ($cases as $name => [$section, $score, $direct, $near, $partial]) {
      $as = $this->scoreFactor(str_repeat('<h2>Frage?</h2>' . $section, 2), 'answer_sections');
      $this->assertSame($score, $as['score'], $name);
      $this->assertSame($direct, $as['detail']['direct'], $name);
      $this->assertSame($near, $as['detail']['near'], $name);
      $this->assertSame($partial, $as['detail']['partial'], $name);
    }
  }

  /**
   * Listen, Tabellen und Text ohne <p> vor der Antwort zaehlen als Vorlauf.
   */
  public function testAnswerSectionsLeadCountsAllVisibleText(): void {
    $t = fn(int $length): string => $this->textOfLength($length);
    $answer = '<p>' . $t(100) . '</p>';
    // 20 Eintraege: Trenner dazwischen duerfen die Grenze nicht verschieben.
    $items = fn(int $last): string => str_repeat("<li>{$t(20)}</li>\n", 19) . "<li>{$t($last)}</li>";
    // Je Fall: Vorlauf und erwartete Punkte.
    $cases = [
      'Liste 1000' => ['<ul>' . str_repeat("<li>{$t(100)}</li>", 10) . '</ul>', 6],
      'p 400' => ["<p>{$t(400)}</p>", 10],
      'p 401' => ["<p>{$t(401)}</p>", 6],
      'Liste 400' => ["<ul>\n{$items(20)}\n</ul>\n", 10],
      'Liste 401' => ["<ul>\n{$items(21)}\n</ul>\n", 6],
      'Tabelle 400' => ["<table><tr><td>{$t(200)}</td><td>{$t(200)}</td></tr></table>", 10],
      'Tabelle 401' => ["<table><tr><td>{$t(200)}</td><td>{$t(201)}</td></tr></table>", 6],
      'dl 401' => ["<dl><dt>{$t(200)}</dt><dd>{$t(201)}</dd></dl>", 6],
      'div 400' => ["<div>{$t(400)}</div>", 10],
      'div 401' => ["<div>{$t(401)}</div>", 6],
      'Text ohne Tag 401' => [$t(401), 6],
      // <p> unter 20 Zeichen: selbst keine Antwort, nur Vorlauf.
      'gemischt 400' => ["<p>{$t(19)}</p><ul><li>{$t(181)}</li></ul><div>{$t(100)}</div>{$t(100)}", 10],
      'gemischt 401' => ["<p>{$t(19)}</p><ul><li>{$t(181)}</li></ul><div>{$t(100)}</div>{$t(101)}", 6],
      'Umlaute 400' => ['<ul><li>' . str_repeat('ä', 400) . '</li></ul>', 10],
      'Umlaute 401' => ['<ul><li>' . str_repeat('ä', 401) . '</li></ul>', 6],
      // Aufbau des letzten Abschnitts von nid 312.
      'nid 312' => ['<ul>' . str_repeat("<li>{$t(65)}</li>\n", 10) . '</ul>', 6],
    ];
    foreach ($cases as $name => [$lead, $score]) {
      $this->assertSame($score, $this->scoreFactor(str_repeat('<h2>Frage?</h2>' . $lead . $answer, 2), 'answer_sections')['score'], $name);
      // Text NACH der Antwort ist kein Vorlauf.
      $this->assertSame(10, $this->scoreFactor(str_repeat('<h2>Frage?</h2>' . $answer . $lead, 2), 'answer_sections')['score'], "$name danach");
    }
  }

  /**
   * Text vor und nach einer Unterliste gehoert zum selben Eintrag.
   */
  public function testAnswerSectionsNestedEntryLength(): void {
    $t = fn(int $length): string => $this->textOfLength($length);
    $sub = '<ul><li>Unterpunkt</li></ul>';
    $table = '<table><tr><td>Zelle</td></tr></table>';
    $cases = [
      'li 390 + 390' => ['<ul><li>' . $t(390) . $sub . $t(390) . '</li></ul>', 0],
      'li 190 + 190' => ['<ul><li>' . $t(190) . $sub . $t(190) . '</li></ul>', 6],
      'td 390 + 390' => ['<table><tr><td>' . $t(390) . $table . $t(390) . '</td></tr></table>', 0],
      'dd 390 + 390' => ['<dl><dt>F</dt><dd>' . $t(390) . $sub . $t(390) . '</dd></dl>', 0],
      'li 390 + Unterpunkt 390' => ['<ul><li>' . $t(390) . '<ul><li>' . $t(390) . '</li></ul></li></ul>', 6],
      'zwei li je 390' => ['<ul><li>' . $t(390) . '</li><li>' . $t(390) . '</li></ul>', 6],
    ];
    foreach ($cases as $name => [$section, $score]) {
      $this->assertSame($score, $this->scoreFactor(str_repeat('<h2>Frage?</h2>' . $section, 2), 'answer_sections')['score'], $name);
    }
  }

  /**
   * Definitionslisten zaehlen wie andere Listen halb.
   */
  public function testAnswerSectionsDefinitionList(): void {
    $dl = fn(int $length): string => '<dl><dt>F</dt><dd>' . $this->textOfLength($length) . '</dd></dl>';
    // Erwartete Anzahl halber Antworten je Laenge des dd-Eintrags.
    foreach ([100 => 1, 400 => 1, 401 => 0] as $length => $near) {
      $as = $this->scoreFactor('<h2>Frage?</h2>' . $dl($length), 'answer_sections');
      $this->assertSame($near, $as['detail']['near'], "$length Zeichen");
      $this->assertSame(0, $as['detail']['direct'], "$length Zeichen");
    }
    // Viele kurze Paare: die Grenze gilt je dt/dd, nicht fuer die ganze dl.
    $this->assertSame(1, $this->scoreFactor('<h2>Frage?</h2><dl>' . str_repeat('<dt>' . $this->textOfLength(50) . '</dt><dd>' . $this->textOfLength(200) . '</dd>', 5) . '</dl>', 'answer_sections')['detail']['near']);
  }

  /**
   * Listen zaehlen erst ab 20 sichtbaren Zeichen als Antwort.
   */
  public function testAnswerSectionsListMinimumLength(): void {
    foreach (['ul' => 'li', 'ol' => 'li', 'dl' => 'dd'] as $list => $entry) {
      foreach ([19 => 0, 20 => 1] as $length => $near) {
        $body = "<h2>Frage?</h2><$list><$entry>" . $this->textOfLength($length) . "</$entry></$list>";
        $this->assertSame($near, $this->scoreFactor($body, 'answer_sections')['detail']['near'], "$list, $length Zeichen");
      }
    }
  }

  /**
   * Alle weiteren Block-Tags trennen Woerter.
   */
  public function testMoreBlockTagsSeparateWords(): void {
    $this->assertSame(2, $this->scoreFactor('<details><summary>Frage</summary>Antwort</details>', 'content')['detail']['words']);
    $this->assertSame(2, $this->scoreFactor('<dl><dt>Eins</dt><dd>Zwei</dd></dl>', 'content')['detail']['words']);
    foreach (['div', 'dl', 'blockquote', 'pre', 'h2', 'h3', 'details', 'summary', 'main', 'nav', 'form', 'fieldset'] as $tag) {
      $this->assertSame(3, $this->scoreFactor("Eins<$tag>Zwei</$tag>Drei", 'content')['detail']['words'], $tag);
    }
  }

  /**
   * Kommentare, Skripte und Styles sind kein Inhalt.
   */
  public function testInvisibleBlocksAreNotContent(): void {
    $text = $this->textOfLength(100);
    $blocks = [
      'Kommentar' => "<!-- <h3>Alt</h3><p>$text</p> -->",
      'script' => "<script type=\"text/javascript\">\nvar a = '<p>$text</p>';\n</script>",
      'style' => "<STYLE>.a { color: red; }\n.b { color: blue; }</STYLE >",
    ];
    foreach ($blocks as $name => $block) {
      $body = '<h2>Frage?</h2>' . $block . '<p>Eins zwei.</p>';
      $this->assertSame(3, $this->scoreFactor($body, 'content')['detail']['words'], $name);
      $this->assertSame(0, $this->scoreFactor($body, 'answer_sections')['score'], $name);
      $this->assertSame(0, $this->scoreFactor($body, 'headings')['detail']['h3'], $name);
    }
    // Ein Kommentar mitten im Wort trennt nicht, Text dazwischen bleibt.
    $this->assertSame(2, $this->scoreFactor('Boi<!-- a -->lies gut<!-- b -->', 'content')['detail']['words']);
  }

  /**
   * Leere Ueberschriften zaehlen nicht und trennen keine Abschnitte.
   */
  public function testEmptyHeadingsAreIgnored(): void {
    $answer = '<p>' . $this->textOfLength(100) . '</p>';
    foreach (['', '&nbsp;', '&#8203;', '<br>', '<strong>&nbsp;</strong>', 'ab'] as $empty) {
      $body = "<h2>Frage A?</h2><h2>$empty</h2>$answer<h2>Frage B?</h2>";
      $as = $this->scoreFactor($body, 'answer_sections');
      $this->assertSame(2, $as['detail']['headings'], $empty);
      $this->assertSame(2, $as['detail']['h2'], $empty);
      // Die Antwort unter der leeren H2 gehoert zu Frage A.
      $this->assertSame(1, $as['detail']['direct'], $empty);
      $this->assertSame(2, $this->scoreFactor($body, 'headings')['detail']['h2'], $empty);
      $this->assertSame(0, $this->scoreFactor("<h3>$empty</h3>", 'headings')['detail']['h3'], $empty);
    }
    // Ab 3 Zeichen ist es eine Ueberschrift.
    $this->assertSame(1, $this->scoreFactor('<h2>PVA</h2>', 'headings')['detail']['h2']);
    // Nur eine leere H2: keine Ueberschrift, keine Punkte.
    $as = $this->scoreFactor('<h2>&nbsp;</h2>' . $answer, 'answer_sections');
    $this->assertSame(0, $as['detail']['headings']);
    $this->assertSame(0, $as['score']);
  }

  /**
   * Der Hinweis nennt den Grund, warum Antworten nur teilweise zaehlen.
   */
  public function testAnswerSectionsTipNamesReason(): void {
    $p = fn(int $length): string => '<p>' . $this->textOfLength($length) . '</p>';
    $h2 = '<h2>Frage?</h2>';
    $list = '<ul><li>' . $this->textOfLength(60) . '</li></ul>';
    // Je Fall: Body und Zahl der zu langen Antworten.
    $cases = [
      'near' => [$h2 . $p(100) . $h2 . $p(500), 1],
      'partial' => [$h2 . $p(100) . $h2 . $p(900), 1],
      'Liste' => [$h2 . $p(100) . $h2 . $list, 0],
      'partial und Liste' => [$h2 . $p(100) . $h2 . $p(900) . $list, 0],
      'spaete Antwort' => [$h2 . $p(100) . $h2 . $p(1300) . $p(100), 0],
    ];
    foreach ($cases as $name => [$body, $tooLong]) {
      $as = $this->scoreFactor($body, 'answer_sections');
      $this->assertSame($tooLong, $as['detail']['too_long'], $name);
      $this->assertStringStartsWith('1 von 2 Überschriften haben eine direkte Antwort; 1 weitere Antwort ', $as['tips'][0], $name);
      $this->assertSame($tooLong === 1, str_contains($as['tips'][0], 'ist zu lang'), $name);
    }
    // Ohne near/partial bleibt der allgemeine Tipp.
    $this->assertStringStartsWith('Platziere direkt', $this->scoreFactor($h2 . $p(100) . $h2, 'answer_sections')['tips'][0]);
  }

  /**
   * Exakte Grenzwerte der AEO-Kurzantwort.
   */
  public function testAnswerLengthLimits(): void {
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->willReturn($this->createMock(ImmutableConfig::class));
    foreach ([0 => 0, 1 => 8, 49 => 8, 50 => 20, 300 => 20, 301 => 14, 400 => 14, 401 => 14] as $length => $score) {
      $field = $this->emptyBody();
      $field->value = str_repeat('ä', $length);
      $node = $this->createMock(NodeInterface::class);
      $node->method('hasField')->willReturnCallback(fn(string $f): bool => $f === 'field_aeo_answer');
      $node->method('get')->willReturn($field);
      $result = (new ScoreCalculator($configFactory, new RequestStack()))->calculateNodeScore($node);
      $this->assertSame($score, $this->findFactor($result, 'answer')['score'], "$length Zeichen");
    }
  }

  /**
   * FAQ-Skala: perfekte FAQ 100, leere Antwort 0, Laenge staffelt.
   */
  public function testFaqScale(): void {
    $title = 'Welche Boilies fangen im Winter?';
    $first = 'Im Winter fangen kleine, helle Boilies am besten.';
    // Fuellt mit ganzen Saetzen auf die exakte Laenge auf.
    $fill = fn(int $length): string => $first . ' ' . $this->textOfLength($length - mb_strlen($first) - 2) . '.';
    // Je Fall: Titel, Antwort, Punkte, Stufe.
    $cases = [
      'perfekt' => [$title, $fill(200), 100, 'green'],
      'Laenge 300' => [$title, $fill(300), 100, 'green'],
      'Laenge 301' => [$title, $fill(301), 80, 'green'],
      'Laenge 351' => [$title, $fill(351), 66, 'yellow'],
      'Laenge 450' => [$title, $fill(450), 66, 'yellow'],
      'Laenge 451' => [$title, $fill(451), 58, 'yellow'],
      'leer' => [$title, '', 0, 'red'],
      'nur Leerraum' => [$title, "&nbsp; \n", 0, 'red'],
      'Titel ohne Frage' => ['Boilies im Winter', $fill(200), 80, 'green'],
      'Verweis' => [$title, 'Siehe unseren Blog.', 35, 'red'],
      'z.B. trennt nicht' => [$title, 'Im Winter fangen z.B. Boilies mit Fischmehl sehr gut.', 100, 'green'],
    ];
    foreach ($cases as $name => [$label, $answer, $score, $level]) {
      $result = $this->scoreFaq($label, $answer);
      $this->assertSame($score, $result['score'], $name);
      $this->assertSame($level, $result['level'], $name);
      $this->assertSame('faq', $result['scale'], $name);
      $this->assertSame(100, array_sum(array_column($result['factors'], 'max')), $name);
      foreach ($result['factors'] as $factor) {
        $this->assertSame('faq', $factor['detail']['scale'], $name);
      }
    }
  }

  /**
   * Fragewoerter zaehlen nicht als Keyword.
   */
  public function testFaqKeywordIgnoresQuestionWords(): void {
    $result = $this->scoreFaq('Welche Rute?', 'Welche es wird, hängt vom Gewässer und vom Budget ab.');
    $keyword = $this->findFactor($result, 'faq_keyword');
    $this->assertSame(['Rute'], $keyword['detail']['keyword']);
    $this->assertSame(0, $keyword['score']);
  }

  /**
   * Andere Bundles behalten die bisherige Skala.
   */
  public function testOtherBundlesKeepDefaultScale(): void {
    $result = $this->scoreFaq('Welche Boilies fangen im Winter?', 'Kurze Antwort.', 'blog');
    $this->assertArrayNotHasKey('scale', $result);
    $this->assertCount(12, $result['factors']);
  }

  /**
   * Scores a node that only has a title and an AEO answer.
   */
  private function scoreFaq(string $title, string $answer, string $bundle = 'faq'): array {
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->willReturn($this->createMock(ImmutableConfig::class));
    $field = $this->emptyBody();
    $field->value = $answer;
    $node = $this->createMock(NodeInterface::class);
    $node->method('bundle')->willReturn($bundle);
    $node->method('label')->willReturn($title);
    $node->method('hasField')->willReturnCallback(fn(string $f): bool => $f === 'field_aeo_answer');
    $node->method('get')->willReturn($field);
    return (new ScoreCalculator($configFactory, new RequestStack()))->calculateNodeScore($node);
  }

  /**
   * Builds one section per answer length; 0 means no answer.
   */
  private function sections(string $tag, array $lengths): string {
    $html = '';
    foreach ($lengths as $length) {
      $html .= "<$tag>Frage?</$tag>" . ($length > 0 ? '<p>' . $this->textOfLength($length) . '</p>' : '');
    }
    return $html;
  }

  /**
   * Returns visible text with exactly the given number of characters.
   */
  private function textOfLength(int $length): string {
    return substr(str_repeat('Wort ', $length), 0, $length - 1) . 'x';
  }

  /**
   * Scores a node that only has a body and returns one factor.
   */
  private function scoreFactor(string $body, string $name): array {
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->willReturn($this->createMock(ImmutableConfig::class));
    $bodyField = $this->emptyBody();
    $bodyField->value = $body;
    $node = $this->createMock(NodeInterface::class);
    $node->method('label')->willReturn('Test');
    $node->method('hasField')->willReturnCallback(fn(string $f): bool => $f === 'body');
    $node->method('get')->willReturnCallback(fn(string $f): object => $bodyField);

    $result = (new ScoreCalculator($configFactory, new RequestStack()))->calculateNodeScore($node);
    $factor = $this->findFactor($result, $name);
    $this->assertNotNull($factor);
    return $factor;
  }

  /**
   * Returns an empty body field stub for node mocks.
   */
  private function emptyBody(): object {
    return new class {
      /**
       * Wert des Test-Feldes.
       */
      public string $value = '';
    };
  }

}
