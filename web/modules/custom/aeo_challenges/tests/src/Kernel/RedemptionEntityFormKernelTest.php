<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_challenges\Kernel;

use Drupal\aeo_challenges\Entity\TeamRedemption;
use Drupal\aeo_challenges\Entity\TeamReward;
use Drupal\Core\Entity\EntityFormInterface;
use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\User;
use Drupal\user\UserInterface;

/**
 * Das Entity-Formular nutzt die Buchungslogik (N10).
 *
 * @group aeo_challenges
 */
final class RedemptionEntityFormKernelTest extends KernelTestBase {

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
   * The teamer account.
   */
  private UserInterface $teamer;

  /**
   * A reward costing 8 credits.
   */
  private TeamReward $reward;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('team_reward');
    $this->installEntitySchema('team_credit');
    $this->installEntitySchema('team_redemption');
    $this->installSchema('dblog', ['watchdog']);
    $this->installSchema('user', ['users_data']);
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['system', 'user', 'filter']);

    $admin = User::create(['uid' => 1, 'name' => 'chef', 'mail' => 'admin@example.com']);
    $admin->save();
    $this->container->get('current_user')->setAccount($admin);
    $this->teamer = User::create(['name' => 'teamer', 'mail' => 'teamer@example.com']);
    $this->teamer->save();
    $this->reward = TeamReward::create(['name' => 'Reward', 'credits_cost' => 8]);
    $this->reward->save();
  }

  /**
   * Anlegen bucht wie der normale Pfad, Kosten und Status bestimmt der Dienst.
   */
  public function testAddBooksLikeRedeem(): void {
    $this->grant(20);

    $state = $this->submitAdd([
      'admin_note' => [['value' => 'Telefonisch']],
      'credits_cost' => [['value' => 1]],
      'status' => [['value' => 'approved']],
    ]);

    $this->assertSame([], $state->getErrors());
    $redemption = $this->onlyRedemption();
    $this->assertSame('pending', $redemption->get('status')->value);
    $this->assertSame('8', (string) $redemption->get('credits_cost')->value);
    $this->assertNull($redemption->get('resolved_at')->value);
    $this->assertSame('Telefonisch', $redemption->get('admin_note')->value);
    $this->assertSame(
      [['20', NULL], ['-8', (string) $redemption->id()]],
      $this->bookings(),
    );
  }

  /**
   * Scheitert die Einloesung, gibt es eine Meldung und keine Datensaetze.
   */
  public function testAddWithoutBalanceShowsError(): void {
    $this->grant(5);

    $state = $this->submitAdd();

    $this->assertTrue($state->isRebuilding());
    $this->assertCount(1, $this->errors());
    $this->assertStringContainsString('Zu wenig Guthaben', $this->errors()[0]);
    $this->assertSame(0, $this->redemptionCount());
    $this->assertCount(1, $this->bookings());
  }

  /**
   * Ein technischer Buchungsfehler hinterlaesst keine Einloesung.
   */
  public function testAddBookingFailureKeepsState(): void {
    $this->grant(20);
    $this->container->get('database')->schema()->dropField('team_credit', 'source');

    $state = $this->submitAdd();

    $this->assertTrue($state->isRebuilding());
    $this->assertNotEmpty($this->errors());
    $this->assertSame(0, $this->redemptionCount());
    $this->assertCount(1, $this->bookings());
  }

  /**
   * Wiederholtes Speichern bucht nicht erneut.
   */
  public function testRepeatedSaveBooksOnce(): void {
    $this->grant(20);
    $form_object = $this->formObject('add', TeamRedemption::create());
    $this->submit($form_object, $this->addValues());

    // Nach der Bestaetigung greift die Sperre fuer offene Einloesungen nicht
    // mehr. Dasselbe Formularobjekt darf trotzdem nicht erneut buchen.
    $this->container->get('aeo_challenges.credit_service')
      ->approveRedemption((int) $this->onlyRedemption()->id());
    $form = [];
    $state = new FormState();
    $form_object->save($form, $state);
    $this->assertSame(1, $this->redemptionCount());
    $this->assertCount(2, $this->bookings());
    $this->assertCount(2, $this->bookings());

    // Auch das Bearbeiten bucht nichts.
    $this->submit($this->formObject('edit', $this->onlyRedemption()), []);
    $this->assertCount(2, $this->bookings());
  }

  /**
   * Ein zweites Formular mit gleichen Angaben bucht keine offene doppelt.
   */
  public function testSecondAddFormIsRefusedWhilePending(): void {
    $this->grant(20);
    $this->submitAdd();

    $this->submitAdd();

    $this->assertStringContainsString('bereits offen', implode(' ', $this->errors()));
    $this->assertSame(1, $this->redemptionCount());
    $this->assertCount(2, $this->bookings());
  }

  /**
   * Beim Bearbeiten aendert sich nur die Notiz.
   */
  public function testEditCannotChangeBookingFields(): void {
    $this->grant(20);
    $this->submitAdd();
    $other = TeamReward::create(['name' => 'Other', 'credits_cost' => 1]);
    $other->save();
    $before = $this->onlyRedemption();

    $state = $this->submit($this->formObject('edit', $before), [
      'user_id' => [['target_id' => 'chef (1)']],
      'reward_id' => [['target_id' => 'Other (' . $other->id() . ')']],
      'credits_cost' => [['value' => 100]],
      'status' => [['value' => 'rejected']],
      'admin_note' => [['value' => 'Notiz']],
    ]);

    $this->assertSame([], $state->getErrors());
    $after = $this->onlyRedemption();
    $this->assertSame('Notiz', $after->get('admin_note')->value);
    foreach (['user_id', 'reward_id', 'credits_cost', 'status', 'resolved_at'] as $field) {
      $this->assertSame($before->get($field)->getString(), $after->get($field)->getString(), $field);
    }
    $this->assertCount(2, $this->bookings());
  }

  /**
   * Ein veraltetes Formular setzt eine Entscheidung nicht zurueck.
   */
  public function testStaleEditKeepsDecision(): void {
    $this->grant(20);
    $this->submitAdd();
    $stale = $this->onlyRedemption();
    $this->container->get('aeo_challenges.credit_service')
      ->approveRedemption((int) $stale->id());

    $this->submit($this->formObject('edit', $stale), []);

    $this->assertSame('approved', $this->onlyRedemption()->get('status')->value);
  }

  /**
   * Offene Einloesungen bleiben stehen, auch bei veraltetem Formular.
   */
  public function testDeletePendingIsRefused(): void {
    $this->grant(20);
    $this->submitAdd();

    $state = $this->submit($this->formObject('delete', $this->onlyRedemption()), []);

    $this->assertStringContainsString(
      'Offene Einlösungen',
      (string) ($state->getErrors()[''] ?? ''),
    );
    $this->assertSame(1, $this->redemptionCount());
    $this->assertCount(2, $this->bookings());
  }

  /**
   * Entschiedene Einloesungen: Datensatz weg, Buchung bleibt (R2).
   */
  public function testDeleteResolvedKeepsBookings(): void {
    $this->grant(20);
    $this->submitAdd();
    $redemption = $this->onlyRedemption();
    $this->container->get('aeo_challenges.credit_service')
      ->approveRedemption((int) $redemption->id());
    $bookings = $this->bookings();

    // Das Objekt traegt noch 'pending': es zaehlt der gespeicherte Stand.
    $state = $this->submit($this->formObject('delete', $redemption), []);

    $this->assertSame([], $state->getErrors());
    $this->assertSame(0, $this->redemptionCount());
    $this->assertSame($bookings, $this->bookings());
    $this->assertSame(12, $this->container->get('aeo_challenges.credit_service')
      ->getBalance((int) $this->teamer->id()));
  }

  /**
   * Returns a form object for the given operation.
   */
  private function formObject(string $operation, TeamRedemption $entity): EntityFormInterface {
    $form_object = $this->container->get('entity_type.manager')
      ->getFormObject('team_redemption', $operation);
    $form_object->setEntity($entity);
    return $form_object;
  }

  /**
   * Submits a form object programmatically.
   */
  private function submit(EntityFormInterface $form_object, array $values): FormState {
    $this->container->get('messenger')->deleteAll();
    $state = new FormState();
    // Das Textfeld verlangt immer ein Format.
    if ($form_object->getOperation() !== 'delete') {
      $values += ['admin_note' => [['value' => '']]];
      $values['admin_note'][0] += ['format' => 'plain_text'];
    }
    $state->setValues($values);
    $state->setValue('op', $form_object->getOperation() === 'delete' ? 'Delete' : 'Save');
    $this->container->get('form_builder')->submitForm($form_object, $state);
    return $state;
  }

  /**
   * Returns the input of the add form.
   */
  private function addValues(): array {
    return [
      'user_id' => [['target_id' => 'teamer (' . $this->teamer->id() . ')']],
      'reward_id' => [['target_id' => 'Reward (' . $this->reward->id() . ')']],
    ];
  }

  /**
   * Submits a fresh add form.
   */
  private function submitAdd(array $values = []): FormState {
    return $this->submit(
      $this->formObject('add', TeamRedemption::create()),
      $values + $this->addValues(),
    );
  }

  /**
   * Books credits for the teamer.
   */
  private function grant(int $amount): void {
    $this->container->get('aeo_challenges.credit_service')
      ->addCredits((int) $this->teamer->id(), 0, $amount);
  }

  /**
   * Returns amount and redemption ID of all bookings.
   */
  private function bookings(): array {
    $rows = $this->container->get('database')
      ->query('SELECT amount, redemption_id FROM {team_credit} ORDER BY id')
      ->fetchAll();
    return array_map(static fn ($row) => [
      (string) $row->amount,
      $row->redemption_id === NULL ? NULL : (string) $row->redemption_id,
    ], $rows);
  }

  /**
   * Loads the single redemption from storage.
   */
  private function onlyRedemption(): TeamRedemption {
    $storage = $this->container->get('entity_type.manager')->getStorage('team_redemption');
    $storage->resetCache();
    $all = $storage->loadMultiple();
    $this->assertCount(1, $all);
    $redemption = reset($all);
    assert($redemption instanceof TeamRedemption);
    return $redemption;
  }

  /**
   * Counts all redemptions.
   */
  private function redemptionCount(): int {
    return (int) $this->container->get('database')
      ->query('SELECT COUNT(*) FROM {team_redemption}')
      ->fetchField();
  }

  /**
   * Returns the visible error messages.
   */
  private function errors(): array {
    return array_map('strval', $this->container->get('messenger')->messagesByType('error'));
  }

}
