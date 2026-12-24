<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_challenges\Kernel;

use Drupal\aeo_challenges\Entity\TeamChallenge;
use Drupal\aeo_challenges\Entity\TeamCredit;
use Drupal\aeo_challenges\Entity\TeamReward;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\KernelTests\KernelTestBase;

/**
 * Update-Hooks: alte DB-Staende und kein Verlust vorhandener Werte (Audit R4).
 *
 * @group aeo_challenges
 */
final class UpdateHooksKernelTest extends KernelTestBase {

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
    $this->installEntitySchema('team_challenge');
    $this->installEntitySchema('team_reward');
    $this->container->get('module_handler')->loadInclude('aeo_challenges', 'install');
  }

  /**
   * Hook 8009: ein zweiter Lauf laesst umgestellte Datumswerte stehen.
   */
  public function testUpdate8009KeepsMigratedDates(): void {
    $challenge = TeamChallenge::create([
      'title' => 'C',
      'target' => 1,
      'credits_per_unit' => 1,
      'start_date' => '2026-12-01',
    ]);
    $challenge->save();
    $sandbox = [];
    aeo_challenges_update_8009($sandbox);
    $this->container->get('entity_type.manager')->getStorage('team_challenge')->resetCache();
    $this->assertSame('2026-12-01', TeamChallenge::load($challenge->id())->get('start_date')->value);
  }

  /**
   * Hook 8009: belegte Alt-Spalte stoppt, leere Alt-Spalte wird umgestellt.
   */
  public function testUpdate8009StopsOnLegacyValues(): void {
    $database = $this->container->get('database');
    $repository = $this->container->get('entity.last_installed_schema.repository');
    $challenge = TeamChallenge::create(['title' => 'C', 'target' => 1, 'credits_per_unit' => 1]);
    $challenge->save();
    $database->schema()->dropField('team_challenge', 'start_date');
    $database->schema()->addField('team_challenge', 'start_date', ['type' => 'int']);
    $repository->setLastInstalledFieldStorageDefinition(
      BaseFieldDefinition::create('timestamp')->setName('start_date')->setTargetEntityTypeId('team_challenge')
    );
    $database->update('team_challenge')->fields(['start_date' => 1764547200])->execute();

    $sandbox = [];
    try {
      aeo_challenges_update_8009($sandbox);
      $this->fail('8009 haette abbrechen muessen.');
    }
    catch (\RuntimeException $e) {
      $this->assertStringContainsString('start_date hat 1 Werte', $e->getMessage());
    }
    $this->assertSame('1764547200', (string) $database->query('SELECT start_date FROM {team_challenge}')->fetchField());

    $database->update('team_challenge')->fields(['start_date' => NULL])->execute();
    aeo_challenges_update_8009($sandbox);
    $this->assertSame('datetime', $repository->getLastInstalledFieldStorageDefinitions('team_challenge')['start_date']->getType());
  }

  /**
   * Hook 8021: befuellt Bestandszeilen, laesst Gepflegtes stehen.
   */
  public function testUpdate8021KeepsEditedRewards(): void {
    $ids = [];
    foreach (['alt', 'gepflegt', 'perk'] as $name) {
      $reward = TeamReward::create(['name' => $name, 'credits_cost' => 100]);
      $reward->save();
      $ids[$name] = $reward->id();
    }
    $database = $this->container->get('database');
    $set = static fn (string $name, ?string $type, ?string $text) => $database->update('team_reward')
      ->fields(['reward_type' => $type, 'description' => $text])
      ->condition('id', $ids[$name])
      ->execute();
    $set('alt', NULL, NULL);
    $set('gepflegt', 'voucher', 'Eigener Text');
    $set('perk', 'perk', NULL);

    $sandbox = [];
    aeo_challenges_update_8021($sandbox);
    $rows = $database->query('SELECT name, reward_type, description FROM {team_reward}')->fetchAllAssoc('name');
    $this->assertSame('voucher', $rows['alt']->reward_type);
    $this->assertSame('EK 10 € | Barwert 10 € | Rabatt 0 %', $rows['alt']->description);
    $this->assertSame('Eigener Text', $rows['gepflegt']->description);
    $this->assertSame('perk', $rows['perk']->reward_type);
  }

  /**
   * Hook 8002: fehlende Alt-Spalten werden uebersprungen, vorhandene migriert.
   */
  public function testUpdate8002HandlesMissingLegacyColumns(): void {
    $this->installSchema('dblog', ['watchdog']);
    $database = $this->container->get('database');
    $schema = $database->schema();
    TeamChallenge::create(['title' => 'C', 'target' => 3, 'credits_per_unit' => 1, 'bonus_credits' => 7])->save();
    $this->assertFalse($schema->fieldExists('team_challenge', 'unit'));

    $sandbox = [];
    $message = (string) aeo_challenges_update_8002($sandbox);
    $this->assertStringContainsString('credits, unit', $message);
    $this->assertSame(1, $sandbox['#finished']);
    $row = $database->query('SELECT target_units, bonus_credits FROM {team_challenge}')->fetchObject();
    $this->assertSame('3', (string) $row->target_units);
    $this->assertSame('7', (string) $row->bonus_credits);

    $schema->addField('team_challenge', 'unit', ['type' => 'varchar', 'length' => 32]);
    $schema->addField('team_challenge', 'credits', ['type' => 'int']);
    $database->update('team_challenge')->fields(['credits' => 40])->execute();
    $sandbox = [];
    aeo_challenges_update_8002($sandbox);
    $row = $database->query('SELECT unit, bonus_credits FROM {team_challenge}')->fetchObject();
    $this->assertSame('beitrag', $row->unit);
    $this->assertSame('40', (string) $row->bonus_credits);
  }

  /**
   * Hook 8012: der Marker bleibt, wenn das Konto eine echte Gutschrift kennt.
   */
  public function testUpdate8012KeepsPaidCompletionMarkers(): void {
    $this->installEntitySchema('team_credit');
    $sandbox = [];
    aeo_challenges_update_8001($sandbox);
    $database = $this->container->get('database');
    $database->schema()->addField('team_challenge', 'metric', ['type' => 'varchar', 'length' => 255]);

    // User 1: nur die 0-Buchung. User 2: zusaetzlich bezahlt. User 3: bezahlt,
    // aber fuer eine andere Challenge.
    foreach ([[1, 5, 0], [2, 5, 0], [2, 5, 50], [3, 5, 0], [3, 6, 50]] as [$uid, $challenge_id, $amount]) {
      TeamCredit::create([
        'user_id' => $uid,
        'challenge_id' => $challenge_id,
        'amount' => $amount,
        'source' => 'Challenge completed: C',
      ])->save();
    }
    foreach ([1, 2, 3] as $uid) {
      $database->insert('aeo_challenge_completions')
        ->fields(['user_id' => $uid, 'challenge_id' => 5, 'completed_at' => 1])
        ->execute();
    }

    $sandbox = [];
    aeo_challenges_update_8012($sandbox);
    $this->assertSame(['2'], array_map('strval', $database->query('SELECT user_id FROM {aeo_challenge_completions}')->fetchCol()));
    $this->assertSame(['50', '50'], array_map('strval', $database->query('SELECT amount FROM {team_credit}')->fetchCol()));
    $this->assertSame(1, $sandbox['#finished']);
  }

}
