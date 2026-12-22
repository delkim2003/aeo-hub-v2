<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_multihub\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;

/**
 * Smoke-Tests der Hub-Services mit echten Field-Daten.
 *
 * QA-Plan Phase 2 (e): HubResolver + ScoreCalculator gegen reale Entities
 * — schuetzt vor stillen Regressions im Multi-Hub-Betrieb.
 *
 * @group aeo_multihub
 */
final class HubServiceSmokeKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'node', 'field', 'text', 'file', 'image', 'link',
    'block_content', 'dblog', 'media', 'ai', 'options', 'datetime', 'filter',
    'entity_reference_revisions',
    'paragraphs', 'aeo_multihub', 'aeo_sov', 'aeo_hub', 'aeo_analytics',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('aeo_hub');
    $this->installSchema('dblog', ['watchdog']);
    $this->installConfig(['system', 'user']);
    if (NodeType::load('blog') === NULL) {
      NodeType::create(['type' => 'blog', 'name' => 'Blog'])->save();
    }
  }

  /**
   * HubResolver: Hub-Entity wird erkannt und aufgeloest.
   */
  public function testHubResolver(): void {
    $hub_storage = \Drupal::entityTypeManager()->getStorage('aeo_hub');
    $hub = $hub_storage->create(['hub_id' => 'default', 'hub_name' => 'Smokehub']);
    $hub->save();

    $resolver = \Drupal::service('aeo_multihub.hub_resolver');
    $resolver->resolve();
    $this->assertNotEmpty($resolver->getHubId(), 'HubId muss erkannt werden.');
    $this->assertEquals('Smokehub', $resolver->getHubName());
    // getHubEntity() liefert by Design NULL fuer den Default-Hub (kein Request).
    $this->assertNull($resolver->getHubEntity(), 'Default-Hub hat keine Hub-Entity (gewollt).');
    $this->assertNotEmpty($resolver->getCacheTag(), 'Cache-Tag muss gesetzt sein.');
    $all = $resolver->getAllHubs();
    $this->assertNotEmpty($all, 'getAllHubs muss den Hub liefern.');
  }

  /**
   * ScoreCalculator: Score-Berechnung mit echtem Node.
   */
  public function testScoreCalculator(): void {
    $node = Node::create([
      'type' => 'blog',
      'title' => 'Smoke-Score-Blog',
      'body' => [
        'value' => '<h2>Frage</h2><p>Antwort mit Inhalt und Link <a href="/x">x</a>.</p>',
        'format' => 'basic_html',
      ],
    ]);
    $node->save();

    $score = \Drupal::service('aeo_analytics.score_calculator')->calculateNodeScore($node);
    $this->assertIsArray($score, 'Score muss ein Array sein.');
    $this->assertNotEmpty($score, 'Score darf nicht leer sein.');
    // Struktur: Score-Ergebnis muss die erwarteten Schluessel liefern.
    $this->assertArrayHasKey('score', $score, 'Score-Wert fehlt.');
    $this->assertIsNumeric($score['score'], 'Score muss numerisch sein.');
    $this->assertGreaterThanOrEqual(0, $score['score'], 'Score darf nicht negativ sein.');
    if (isset($score['factors'])) {
      $this->assertIsArray($score['factors'], 'Factors muss ein Array sein.');
      foreach ($score['factors'] as $factor) {
        $this->assertIsArray($factor, 'Jeder Factor muss ein Array sein.');
      }
    }
  }

}
