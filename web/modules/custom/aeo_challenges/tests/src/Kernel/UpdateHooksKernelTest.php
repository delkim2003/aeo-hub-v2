<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_challenges\Kernel;

use Drupal\aeo_challenges\Entity\TeamChallenge;
use Drupal\aeo_challenges\Entity\TeamReward;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\KernelTests\KernelTestBase;

/**
 * Update-Hooks 8009/8021: kein Verlust vorhandener Werte (Audit R4).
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

}
