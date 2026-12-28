<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_challenges\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\user\Entity\User;
use Drupal\workflows\Entity\Workflow;

/**
 * Die Einreichzeit entsteht beim Wechsel auf needs_review, nicht im Entwurf.
 *
 * @group aeo_challenges
 */
final class SubmittedAtModerationKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'node', 'field', 'text', 'file', 'image', 'link',
    'block_content', 'dblog', 'media', 'ai', 'options', 'datetime', 'filter',
    'entity_reference_revisions', 'workflows', 'content_moderation',
    'paragraphs', 'aeo_multihub', 'aeo_sov', 'aeo_hub', 'aeo_analytics',
    'aeo_challenges',
  ];

  /**
   * Entwurf zaehlt nicht, die erste Einreichung bleibt bestehen.
   */
  public function testSubmissionTimeFollowsModeration(): void {
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('team_challenge');
    $this->installEntitySchema('content_moderation_state');
    $this->installSchema('node', ['node_access']);
    $this->installSchema('dblog', ['watchdog']);
    $this->installConfig(['content_moderation']);
    NodeType::create(['type' => 'blog', 'name' => 'Blog'])->save();
    $workflow = Workflow::create([
      'type' => 'content_moderation',
      'id' => 'editorial',
      'label' => 'Editorial',
    ]);
    $plugin = $workflow->getTypePlugin();
    $plugin->addState('needs_review', 'Needs Review');
    $plugin->addTransition('submit', 'Submit', ['draft', 'needs_review'], 'needs_review');
    $plugin->addEntityTypeAndBundle('node', 'blog');
    $workflow->save();

    User::create(['name' => 'root', 'status' => 1])->save();
    $teamer = User::create(['name' => 'teamer', 'status' => 1]);
    $teamer->save();
    $this->container->get('current_user')->setAccount($teamer);

    $node = Node::create([
      'type' => 'blog',
      'title' => 'Text',
      'uid' => $teamer->id(),
      'moderation_state' => 'draft',
    ]);
    $node->save();
    $this->assertTrue($node->get('submitted_at')->isEmpty());

    $node->set('moderation_state', 'needs_review')->save();
    $this->assertGreaterThan(0, (int) $node->get('submitted_at')->value);

    // Alt-Bestand: schon eingereicht, ohne Zeitpunkt – created zaehlt weiter.
    $node->set('submitted_at', NULL)->save();
    $this->assertTrue($node->get('submitted_at')->isEmpty());
  }

}
