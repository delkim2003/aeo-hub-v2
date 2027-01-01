<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_challenges\Kernel;

use Drupal\aeo_challenges\Exception\CreditRedeemException;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\aeo_challenges\Entity\TeamChallenge;
use Drupal\aeo_challenges\Entity\TeamReward;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\user\Entity\User;

/**
 * E2E-Flow-Test: Challenge -> Beitrag -> Credits -> Einloesen -> Approval.
 *
 * Deckt die geschaeftskritische Kette ab (P5 Einloesen) — der riskanteste
 * Teil fuer das PROD-Deploy, da sie alle 4 Challenge-Entities verbindet.
 *
 * @group aeo_challenges
 */
final class ChallengeRedeemFlowKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'node', 'field', 'text', 'file', 'image', 'link',
    'block_content', 'dblog', 'media', 'ai', 'options', 'datetime', 'filter',
    'entity_reference_revisions',
    'paragraphs', 'aeo_multihub', 'aeo_sov', 'aeo_hub', 'aeo_analytics',
    'aeo_challenges',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('team_challenge');
    $this->installEntitySchema('team_reward');
    $this->installEntitySchema('team_credit');
    $this->installEntitySchema('team_contribution');
    $this->installEntitySchema('team_redemption');
    $this->installSchema('dblog', ['watchdog']);
    $this->installSchema('user', ['users_data']);
    $this->installConfig(['system', 'user']);

    // team_challenge_id ist ein Base-Field auf node (update_8007) und fehlt
    // bei frischer Installation — wie im Update-Hook installieren.
    $base_fields = \Drupal::service('entity_field.manager')->getBaseFieldDefinitions('node');
    if (!isset($base_fields['team_challenge_id'])) {
      $definition = BaseFieldDefinition::create('entity_reference')
        ->setLabel('Challenge')
        ->setSetting('target_type', 'team_challenge')
        ->setTranslatable(FALSE);
      \Drupal::service('entity.definition_update_manager')
        ->installFieldStorageDefinition('team_challenge_id', 'node', 'aeo_challenges', $definition);
    }

    if (NodeType::load('blog') === NULL) {
      NodeType::create(['type' => 'blog', 'name' => 'Blog'])->save();
    }
  }

  /**
   * Volle Kette: Beitrag -> Credits -> Einloesen -> Approval.
   */
  public function testChallengeRedeemFlow(): void {
    $user = User::create(['name' => 'flow_user']);
    $user->save();

    // 1. Aktive Challenge mit Ziel + Credits pro Beitrag.
    $challenge = TeamChallenge::create([
      'title' => 'Flow-Challenge',
      'target' => 2,
      'credits_per_unit' => 10,
      'status' => 'active',
    ]);
    $challenge->save();

    // 2. Reward fuer das Einloesen (Kosten <= Guthaben aus 1 Beitrag).
    $reward = TeamReward::create([
      'name' => 'Flow-Reward',
      'credits_cost' => 8,
    ]);
    $reward->save();

    // 3. Beitrag buchen (published node auf die Challenge).
    $node = Node::create([
      'type' => 'blog',
      'title' => 'Flow-Beitrag',
      'uid' => $user->id(),
      'status' => 1,
      'team_challenge_id' => ['target_id' => $challenge->id()],
    ]);
    $node->save();

    $contribution_service = \Drupal::service('aeo_challenges.contribution');
    $result = $contribution_service->grantForPublishedNode($node);
    $this->assertContains($result['status'], ['granted', 'exists'], 'Beitrag muss gebucht werden.');

    $credit_service = \Drupal::service('aeo_challenges.credit_service');
    $balance_after_grant = $credit_service->getBalance((int) $user->id());
    $this->assertGreaterThan(0, $balance_after_grant, 'Guthaben muss nach Buchung > 0 sein.');

    // 4. Reward einloesen (Kosten <= Guthaben).
    $cost = (int) $reward->get('credits_cost')->value;
    $redemption = $credit_service->redeemCredits((int) $user->id(), (int) $reward->id(), $cost);
    $this->assertNotEmpty($redemption->id(), 'Redemption muss erzeugt werden.');

    $balance_after_redeem = $credit_service->getBalance((int) $user->id());
    $this->assertLessThan($balance_after_grant, $balance_after_redeem, 'Guthaben muss nach Einloesen sinken.');

    // 5. Redemption freigeben.
    $credit_service->approveRedemption((int) $redemption->id());
    $reloaded = \Drupal::entityTypeManager()->getStorage('team_redemption')->load($redemption->id());
    $this->assertNotEmpty($reloaded, 'Redemption muss erhalten bleiben.');

    // 6. Doppelte Buchung desselben Beitrags wird verhindert.
    $second = $contribution_service->grantForPublishedNode($node);
    $this->assertEquals('exists', $second['status'], 'Doppelte Buchung muss abgefangen werden.');
  }

  /**
   * Zu wenig Guthaben wird abgefangen, Balance bleibt unveraendert.
   */
  public function testRedeemInsufficientBalance(): void {
    $user = User::create(['name' => 'flow_poor']);
    $user->save();
    $challenge = TeamChallenge::create([
      'title' => 'Arme-Challenge',
      'target' => 2,
      'credits_per_unit' => 10,
      'status' => 'active',
    ]);
    $challenge->save();
    $reward = TeamReward::create(['name' => 'Teurer-Reward', 'credits_cost' => 99]);
    $reward->save();

    $credit_service = \Drupal::service('aeo_challenges.credit_service');
    $this->expectException(CreditRedeemException::class);
    $credit_service->redeemCredits((int) $user->id(), (int) $reward->id(), 99);
  }

  /**
   * Doppel-Einloesung desselben Rewards wird abgefangen.
   */
  public function testDoubleRedemption(): void {
    $user = User::create(['name' => 'flow_rich']);
    $user->save();
    $challenge = TeamChallenge::create([
      'title' => 'Reiche-Challenge',
      'target' => 2,
      'credits_per_unit' => 50,
      'status' => 'active',
    ]);
    $challenge->save();
    $reward = TeamReward::create(['name' => 'Doppelt-Reward', 'credits_cost' => 10]);
    $reward->save();

    $credit_service = \Drupal::service('aeo_challenges.credit_service');
    $credit_service->addCredits((int) $user->id(), (int) $challenge->id(), 30, 'Testguthaben');
    $first = $credit_service->redeemCredits((int) $user->id(), (int) $reward->id(), 10);
    $this->assertNotEmpty($first->id());

    $this->expectException(CreditRedeemException::class);
    $credit_service->redeemCredits((int) $user->id(), (int) $reward->id(), 10);
  }

  /**
   * Inaktive Challenge bucht nicht.
   */
  public function testInactiveChallengeGrantsNothing(): void {
    $user = User::create(['name' => 'flow_user2']);
    $user->save();
    $challenge = TeamChallenge::create([
      'title' => 'Draft-Challenge',
      'target' => 2,
      'credits_per_unit' => 10,
      'status' => 'draft',
    ]);
    $challenge->save();

    $node = Node::create([
      'type' => 'blog',
      'title' => 'Beitrag ohne Gutschrift',
      'uid' => $user->id(),
      'status' => 1,
      'team_challenge_id' => ['target_id' => $challenge->id()],
    ]);
    $node->save();

    $result = \Drupal::service('aeo_challenges.contribution')->grantForPublishedNode($node);
    $this->assertEquals('skipped', $result['status']);
    $this->assertEquals(0, $result['credits']);
    $this->assertEquals(0, \Drupal::service('aeo_challenges.credit_service')->getBalance((int) $user->id()));
  }

  /**
   * F2 (Re-Audit): content_types nur aus Kommas gilt wie leer, alle Typen.
   */
  public function testCommaOnlyContentTypesAcceptsAllBundles(): void {
    $user = User::create(['name' => 'comma_user']);
    $user->save();
    $challenge = TeamChallenge::create([
      'title' => 'Komma-Challenge',
      'target' => 2,
      'credits_per_unit' => 10,
      'status' => 'active',
      'content_types' => ',',
    ]);
    $challenge->save();

    $node = Node::create([
      'type' => 'blog',
      'title' => 'Beitrag bei Komma-Liste',
      'uid' => $user->id(),
      'status' => 1,
      'team_challenge_id' => ['target_id' => $challenge->id()],
    ]);
    $node->save();

    $result = \Drupal::service('aeo_challenges.contribution')->grantForPublishedNode($node);
    $this->assertContains($result['status'], ['granted', 'exists']);
    $this->assertEquals(10, \Drupal::service('aeo_challenges.credit_service')->getBalance((int) $user->id()));
  }

}
