<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_hub\Kernel;

use Drupal\aeo_analytics\Service\ScoreCalculatorInterface;
use Drupal\aeo_hub\Commands\AeoHubCommands;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\workflows\Entity\Workflow;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Kernel-Test fuer aeo:score-bulk --save mit echtem content_moderation.
 *
 * @group aeo_hub
 */
final class ScoreBulkKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'node', 'field', 'text', 'workflows', 'content_moderation',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('content_moderation_state');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['system', 'user', 'content_moderation']);

    FieldStorageConfig::create([
      'field_name' => 'field_aeo_score',
      'entity_type' => 'node',
      'type' => 'integer',
    ])->save();
    foreach (['blog', 'page'] as $bundle) {
      NodeType::create(['type' => $bundle, 'name' => $bundle])->save();
      FieldConfig::create([
        'field_name' => 'field_aeo_score',
        'entity_type' => 'node',
        'bundle' => $bundle,
        'label' => 'Score',
      ])->save();
    }
    // Wie workflows.workflow.editorial: nur blog ist moderiert.
    $workflow = Workflow::create(['id' => 'editorial', 'label' => 'Editorial', 'type' => 'content_moderation']);
    $type = $workflow->getTypePlugin();
    $type->addEntityTypeAndBundle('node', 'blog');
    $type->addState('needs_review', 'Needs Review');
    // Zweiter veroeffentlichter Zustand: den gibt es live nicht (Vorsorge).
    $type->addState('live2', 'Live 2');
    $configuration = $type->getConfiguration();
    $configuration['states']['live2'] = ['published' => TRUE, 'default_revision' => TRUE] + $configuration['states']['live2'];
    $configuration['states']['needs_review'] = ['published' => FALSE, 'default_revision' => TRUE] + $configuration['states']['needs_review'];
    $type->setConfiguration($configuration);
    $workflow->save();
  }

  /**
   * Abweichender status/moderation_state wird in beide Richtungen geskippt.
   */
  public function testSaveSkipsStatusMismatchInBothDirections(): void {
    $online = $this->createNode('blog', 'published', TRUE);
    $draft = $this->createNode('blog', 'draft', FALSE);
    $unmoderated = $this->createNode('page', NULL, TRUE);
    $onlineDraft = $this->createNode('blog', 'draft', TRUE);
    $offlinePublished = $this->createNode('blog', 'published', FALSE);

    $output = $this->runScoreBulk();

    // Erwartet je Node: status, moderation_state, Score.
    $expected = [
      'published + online' => [$online, TRUE, 'published', 42],
      'draft + offline' => [$draft, FALSE, 'draft', 42],
      'unmoderiert' => [$unmoderated, TRUE, NULL, 42],
      'draft + online' => [$onlineDraft, TRUE, 'draft', 1],
      'published + offline' => [$offlinePublished, FALSE, 'published', 1],
    ];
    foreach ($expected as $name => [$nid, $published, $state, $score]) {
      $node = $this->reloadNode($nid);
      $this->assertSame($published, $node->isPublished(), $name);
      $this->assertSame($state, $node->get('moderation_state')->value, $name);
      $this->assertSame($score, (int) $node->get('field_aeo_score')->value, $name);
      $this->assertSame(1000, (int) $node->getChangedTime(), $name);
    }
    $this->assertStringContainsString('3 scores saved', $output);
    $this->assertStringContainsString('2 nodes skipped', $output);
  }

  /**
   * Der Zustand needs_review gilt als nicht veroeffentlicht.
   */
  public function testNeedsReviewCombinations(): void {
    $offline = $this->createNode('blog', 'needs_review', FALSE);
    $online = $this->createNode('blog', 'needs_review', TRUE);

    $output = $this->runScoreBulk();

    $this->assertNodeState($offline, FALSE, 'needs_review', 42);
    $this->assertNodeState($online, TRUE, 'needs_review', 1);
    $this->assertStringContainsString('1 scores saved', $output);
    $this->assertStringContainsString('1 nodes skipped', $output);
  }

  /**
   * Ob ein Zustand veroeffentlicht ist, entscheidet der Workflow.
   */
  public function testSecondPublishedStateUsesWorkflow(): void {
    $online = $this->createNode('blog', 'live2', TRUE);
    $offline = $this->createNode('blog', 'live2', FALSE);

    $output = $this->runScoreBulk();

    $this->assertNodeState($online, TRUE, 'live2', 42);
    $this->assertNodeState($offline, FALSE, 'live2', 1);
    $this->assertStringContainsString('1 scores saved', $output);
    $this->assertStringContainsString('1 nodes skipped', $output);
  }

  /**
   * Ein zweiter Lauf mit gleichem Score speichert nichts.
   */
  public function testSecondRunSavesNothing(): void {
    $this->createNode('blog', 'published', TRUE);
    $this->createNode('page', NULL, TRUE);

    $this->assertStringContainsString('2 scores saved', $this->runScoreBulk());
    $this->assertStringContainsString('0 scores saved', $this->runScoreBulk());
  }

  /**
   * Prueft status, moderation_state und Score eines Nodes.
   */
  private function assertNodeState(int $nid, bool $published, string $state, int $score): void {
    $node = $this->reloadNode($nid);
    $this->assertSame($published, $node->isPublished());
    $this->assertSame($state, $node->get('moderation_state')->value);
    $this->assertSame($score, (int) $node->get('field_aeo_score')->value);
  }

  /**
   * Legt einen Node mit Score 1 an und erzwingt den status in der Datenbank.
   *
   * Die Abweichung laesst sich nur per SQL herstellen, weil content_moderation
   * den status bei jedem save() angleicht.
   */
  private function createNode(string $bundle, ?string $state, bool $published): int {
    $values = ['type' => $bundle, 'title' => 'Test', 'field_aeo_score' => 1, 'changed' => 1000];
    if ($state !== NULL) {
      $values['moderation_state'] = $state;
    }
    $node = Node::create($values);
    $node->save();
    foreach (['node_field_data', 'node_field_revision'] as $table) {
      $this->container->get('database')->update($table)
        ->fields(['status' => (int) $published])
        ->condition('nid', $node->id())
        ->execute();
    }
    return (int) $node->id();
  }

  /**
   * Fuehrt aeo:score-bulk --save mit festem Score 42 aus.
   */
  private function runScoreBulk(): string {
    $this->resetNodes();
    $calculator = $this->createMock(ScoreCalculatorInterface::class);
    $calculator->method('calculateNodeScore')
      ->willReturn(['score' => 42, 'level' => 'yellow', 'factors' => []]);
    $command = new AeoHubCommands(
      $this->container->get('state'),
      $this->container->get('entity_type.manager'),
      $this->container->get('queue'),
      $calculator,
      $this->container->get('content_moderation.moderation_information'),
    );
    $output = new BufferedOutput();
    $command->setOutput($output);
    $command->scoreBulk(['save' => TRUE]);
    return $output->fetch();
  }

  /**
   * Laedt einen Node frisch aus der Datenbank.
   */
  private function reloadNode(int $nid): NodeInterface {
    $this->resetNodes();
    $node = Node::load($nid);
    $this->assertInstanceOf(NodeInterface::class, $node);
    return $node;
  }

  /**
   * Leert den Entity-Cache der Nodes.
   */
  private function resetNodes(): void {
    $this->container->get('entity_type.manager')->getStorage('node')->resetCache();
  }

}
