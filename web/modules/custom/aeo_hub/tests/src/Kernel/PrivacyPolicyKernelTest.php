<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_hub\Kernel;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;

/**
 * Update 8009: Shopify und mtm_consent_removed in der Datenschutzerklaerung.
 *
 * @group aeo_hub
 */
final class PrivacyPolicyKernelTest extends KernelTestBase {

  private const string BEFORE = '<h3>11. Social Media</h3><p>Links.</p>'
    . "\n\n<h3>12. Eingebettete Inhalte und Schriften</h3>\n<p>Die Schriften werden lokal ausgeliefert.</p>";

  private const string BETWEEN = "\n\n<h3>13. Speicherdauer</h3><p>14 Tage</p>\n\n<h3>18. Auftragsverarbeiter</h3>\n"
    . '<p>Wir setzen folgende Auftragsverarbeiter ein: World4You (Hosting) sowie ';

  private const string OPENROUTER = 'OpenRouter, Inc. (KI-Chat, USA &ndash; Standardvertragsklauseln)';

  private const string END = '. Mit allen bestehen Vertr&auml;ge.</p>' . "\n\n<h3>19. Stand</h3><p>Dezember, sowie Rest.</p>";

  private const string AFTER = self::BETWEEN . self::OPENROUTER . self::END;

  private const string COOKIE = '<h3>4. Cookies</h3><ul><li><strong>mtm_consent_removed</strong> &ndash; technischer Marker, '
    . 'der speichert, dass keine Einwilligung f&uuml;r die Reichweitenmessung vorliegt; '
    . 'wird bei Erteilung der Einwilligung entfernt. Technisch notwendig.</li></ul>';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'node', 'field', 'text', 'file', 'image', 'link',
    'block_content', 'dblog', 'media', 'ai', 'options', 'datetime', 'filter',
    'taxonomy', 'entity_reference_revisions', 'paragraphs', 'path_alias',
    'views', 'contact', 'redirect', 'aeo_multihub', 'aeo_sov', 'aeo_hub',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    foreach (['user', 'node', 'path_alias', 'redirect'] as $type) {
      $this->installEntitySchema($type);
    }
    $this->installSchema('node', ['node_access']);
    NodeType::create(['type' => 'page', 'name' => 'Seite'])->save();
    FieldStorageConfig::create(['field_name' => 'body', 'entity_type' => 'node', 'type' => 'text_long'])->save();
    FieldConfig::create(['field_name' => 'body', 'entity_type' => 'node', 'bundle' => 'page'])->save();
    $this->container->get('module_handler')->loadInclude('aeo_hub', 'install');
  }

  /**
   * Legt Node 49 mit diesem Text an.
   */
  private function createPolicy(string $body): void {
    Node::create([
      'nid' => 49,
      'type' => 'page',
      'title' => 'Datenschutzerklaerung',
      'body' => ['value' => $body, 'format' => 'full_html'],
    ])->save();
  }

  /**
   * Liest Node 49 am Cache vorbei.
   */
  private function loadPolicy(): Node {
    $node = $this->container->get('entity_type.manager')->getStorage('node')->loadUnchanged(49);
    $this->assertInstanceOf(Node::class, $node);
    return $node;
  }

  /**
   * Ziffer 12 und 18 werden je einmal ergaenzt, der Rest bleibt gleich.
   */
  public function testInsertsPassageOnce(): void {
    $this->createPolicy(self::BEFORE . self::AFTER);
    $oldRevision = $this->loadPolicy()->getRevisionId();

    $sandbox = [];
    $this->assertStringContainsString('ergaenzt', aeo_hub_update_8009($sandbox));
    $this->assertSame(1, $sandbox['#finished']);
    $node = $this->loadPolicy();
    $body = (string) $node->get('body')->value;
    $this->assertStringStartsWith(self::BEFORE . "\n<p>Auf Seiten des Portals", $body);
    $this->assertStringEndsWith(
      'im Footer).</p>' . str_replace(' sowie ', ', ', self::BETWEEN) . self::OPENROUTER
      . ' sowie Shopify International Limited, Dublin/Irland (Auslieferung der Produktbilder &uuml;ber cdn.shopify.com)' . self::END,
      $body,
    );
    $this->assertStringNotContainsString('mtm_consent_removed', $body);
    $this->assertSame('full_html', $node->get('body')->format);
    $this->assertNotSame($oldRevision, $node->getRevisionId());

    $sandbox = [];
    $this->assertStringContainsString('schon vorhanden', aeo_hub_update_8009($sandbox));
    $this->assertSame($node->getRevisionId(), $this->loadPolicy()->getRevisionId());
    $this->assertSame($body, (string) $this->loadPolicy()->get('body')->value);
  }

  /**
   * Nennt nur Ziffer 12 Shopify schon, wird Ziffer 18 trotzdem ergaenzt.
   */
  public function testCompletesProcessorList(): void {
    $this->createPolicy(self::BEFORE . '<p>Anbieter ist die Shopify International Limited, Dublin (Irland)</p>' . self::AFTER);
    $sandbox = [];
    $this->assertStringEndsWith('ergaenzt in Ziffer 18.', aeo_hub_update_8009($sandbox));
    $this->assertSame(2, substr_count((string) $this->loadPolicy()->get('body')->value, 'Shopify International Limited'));
  }

  /**
   * Der Eintrag mtm_consent_removed nennt nur noch den Widerruf.
   */
  public function testNarrowsCookieEntry(): void {
    $this->createPolicy(self::COOKIE . self::BEFORE . self::AFTER);
    $sandbox = [];
    $this->assertStringContainsString('Ziffer 4', aeo_hub_update_8009($sandbox));
    $body = (string) $this->loadPolicy()->get('body')->value;
    $this->assertStringContainsString('widerrufen wurde; wird nur bei einem Widerruf auf einer ge&ouml;ffneten Seite gesetzt', $body);
    $this->assertStringContainsString('entfernt. Technisch notwendig.</li>', $body);
    $this->assertStringNotContainsString('keine Einwilligung', $body);

    $sandbox = [];
    $this->assertStringContainsString('schon vorhanden', aeo_hub_update_8009($sandbox));
    $this->assertSame($body, (string) $this->loadPolicy()->get('body')->value);
  }

  /**
   * Ein unbekannter Wortlaut des Cookie-Eintrags faellt auf.
   */
  public function testFailsOnUnknownCookieEntry(): void {
    $this->createPolicy('<p>mtm_consent_removed: anders</p>' . self::BEFORE . self::AFTER);
    $sandbox = [];
    $this->expectExceptionMessage('unbekannten Wortlaut');
    aeo_hub_update_8009($sandbox);
  }

  /**
   * Ohne die Liste in Ziffer 18 bricht das Update ab und aendert nichts.
   */
  public function testFailsWithoutProcessorList(): void {
    $text = self::BEFORE . "\n\n<h3>13. Speicherdauer</h3><p>14 Tage</p>";
    $this->createPolicy($text);
    $sandbox = [];
    try {
      aeo_hub_update_8009($sandbox);
      $this->fail('Erwartet: RuntimeException.');
    }
    catch (\RuntimeException $e) {
      $this->assertStringContainsString('Ziffer 18', $e->getMessage());
    }
    $this->assertSame($text, (string) $this->loadPolicy()->get('body')->value);
  }

  /**
   * Ohne Ziffer 12 bricht das Update ab und aendert nichts.
   */
  public function testFailsWithoutSection(): void {
    $this->createPolicy('<p>Anderer Aufbau</p>');
    $sandbox = [];
    try {
      aeo_hub_update_8009($sandbox);
      $this->fail('Erwartet: RuntimeException.');
    }
    catch (\RuntimeException $e) {
      $this->assertStringContainsString('Ziffer 12', $e->getMessage());
    }
    $this->assertSame('<p>Anderer Aufbau</p>', (string) $this->loadPolicy()->get('body')->value);
    $this->assertArrayNotHasKey('#finished', $sandbox);
  }

  /**
   * Ein Verweis auf Google Fonts verletzt die Post-Condition.
   */
  public function testFailsOnGoogleFonts(): void {
    $this->createPolicy('<p>Wir nutzen Google Fonts.</p>' . self::BEFORE . self::AFTER);
    $sandbox = [];
    $this->expectExceptionMessage('nennt noch Google Fonts');
    aeo_hub_update_8009($sandbox);
  }

}
