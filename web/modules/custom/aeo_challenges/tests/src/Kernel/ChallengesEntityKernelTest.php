<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_challenges\Kernel;

use Drupal\aeo_challenges\Entity\TeamChallenge;
use Drupal\aeo_challenges\Entity\TeamContribution;
use Drupal\aeo_challenges\Entity\TeamCredit;
use Drupal\aeo_challenges\Entity\TeamReward;
use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\User;

/**
 * Kernel-Tests: CRUD der Challenge-Entities + Schema-Stand nach 8018/8020.
 *
 * Schuetzt das PROD-Deploy: die von update_8017-8021 angelegten Felder
 * (reward_type/valid_from/valid_until, description) muessen existieren.
 *
 * @group aeo_challenges
 */
final class ChallengesEntityKernelTest extends KernelTestBase {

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
    $this->installSchema('dblog', ['watchdog']);
    $this->installSchema('user', ['users_data']);
    // Core loescht mit dem Konto auch dessen Autorenprofil.
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['system', 'user']);
  }

  /**
   * TeamChallenge: Pflichtfelder title/target/credits_per_unit, CRUD.
   */
  public function testTeamChallengeCrud(): void {
    $challenge = TeamChallenge::create([
      'title' => 'Kernel-Test Challenge',
      'target' => 10,
      'credits_per_unit' => 5,
    ]);
    $challenge->save();
    $this->assertNotEmpty($challenge->id());

    $loaded = TeamChallenge::load($challenge->id());
    $this->assertNotNull($loaded);
    $this->assertEquals('Kernel-Test Challenge', $loaded->label());
    $this->assertEquals(5, $loaded->get('credits_per_unit')->value);

    $loaded->delete();
    $this->assertNull(TeamChallenge::load($challenge->id()));
  }

  /**
   * TeamReward: Pflichtfelder name/credits_cost + 8018/8020-Schema.
   */
  public function testTeamRewardCrudAndSchema(): void {
    $reward = TeamReward::create([
      'name' => 'Kernel-Test Reward',
      'credits_cost' => 100,
    ]);
    $reward->save();
    $this->assertNotEmpty($reward->id());

    // Schema-Beweis 8018/8020: diese Felder duerfen nicht fehlen.
    $schema_fields = [
      'description',
      'reward_type',
      'valid_from',
      'valid_until',
      'is_active',
      'sort_weight',
    ];
    foreach ($schema_fields as $field) {
      $this->assertTrue($reward->hasField($field), "Feld '{$field}' muss existieren (8018/8020).");
    }

    $loaded = TeamReward::load($reward->id());
    $this->assertEquals(100, $loaded->get('credits_cost')->value);
    $loaded->delete();
    $this->assertNull(TeamReward::load($reward->id()));
  }

  /**
   * TeamCredit: amount + user_id, CRUD.
   */
  public function testTeamCreditCrud(): void {
    $user = User::create(['name' => 'kernel_credit_user']);
    $user->save();

    $credit = TeamCredit::create([
      'user_id' => $user->id(),
      'amount' => 42,
      'source' => 'kernel_test',
    ]);
    $credit->save();
    $this->assertNotEmpty($credit->id());

    $loaded = TeamCredit::load($credit->id());
    $this->assertEquals(42, $loaded->get('amount')->value);
    $loaded->delete();
    $this->assertNull(TeamCredit::load($credit->id()));
    $user->delete();
  }

  /**
   * TeamContribution: user_id/challenge_id/credits_awarded, CRUD.
   */
  public function testTeamContributionCrud(): void {
    $user = User::create(['name' => 'kernel_contrib_user']);
    $user->save();
    $challenge = TeamChallenge::create([
      'title' => 'Contrib-Test Challenge',
      'target' => 5,
      'credits_per_unit' => 1,
    ]);
    $challenge->save();

    $contribution = TeamContribution::create([
      'user_id' => $user->id(),
      'challenge_id' => $challenge->id(),
      'ref_type' => 'node',
      'ref_id' => 999,
      'credits_awarded' => 3,
    ]);
    $contribution->save();
    $this->assertNotEmpty($contribution->id());

    $loaded = TeamContribution::load($contribution->id());
    $this->assertEquals(3, $loaded->get('credits_awarded')->value);
    $loaded->delete();
    $this->assertNull(TeamContribution::load($contribution->id()));
    $challenge->delete();
    $user->delete();
  }

}
