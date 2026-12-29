<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_challenges\Kernel;

use Drupal\aeo_challenges\Entity\TeamChallenge;
use Drupal\aeo_challenges\Entity\TeamContribution;
use Drupal\aeo_challenges\Entity\TeamReward;
use Drupal\aeo_challenges\Exception\CreditRedeemException;
use Drupal\aeo_challenges\Form\RewardRedeemForm;
use Drupal\aeo_challenges\Service\ChallengeCompletionService;
use Drupal\aeo_challenges\Service\CreditService;
use Drupal\aeo_challenges\Service\CreditServiceInterface;
use Drupal\Core\Form\FormState;
use Drupal\Core\Lock\DatabaseLockBackend;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\User;
use Drupal\user\UserInterface;

/**
 * Atomarer Abschluss (N6) und Einloesung hinter dem Lock (N7).
 *
 * @group aeo_challenges
 */
final class BookingAtomicityKernelTest extends KernelTestBase {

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
    $this->installEntitySchema('team_challenge');
    $this->installEntitySchema('team_contribution');
    $this->installEntitySchema('team_reward');
    $this->installEntitySchema('team_credit');
    $this->installEntitySchema('team_redemption');
    $this->installSchema('dblog', ['watchdog']);
    $this->installSchema('user', ['users_data']);
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['system', 'user']);

    User::create(['uid' => 1, 'name' => 'chef', 'mail' => 'admin@example.com'])->save();
    $this->teamer = User::create(['name' => 'teamer', 'mail' => 'teamer@example.com']);
    $this->teamer->save();
    $this->reward = TeamReward::create(['name' => 'Reward', 'credits_cost' => 8]);
    $this->reward->save();
  }

  /**
   * Scheitert die zweite Gutschrift, bleibt alles im alten Zustand.
   *
   * @dataProvider openStatusProvider
   */
  public function testFailedPayoutKeepsChallengeAndBonus(string $status): void {
    $other = User::create(['name' => 'other']);
    $other->save();
    $uids = [(int) $this->teamer->id(), (int) $other->id()];
    $id = $this->challenge($status, $uids);

    $real = $this->credits();
    $calls = 0;
    $failing = $this->createMock(CreditServiceInterface::class);
    $failing->method('addCredits')->willReturnCallback(
      function (int $uid, int $challengeId, int $amount, string $description) use ($real, &$calls): void {
        if (++$calls === 2) {
          throw new \RuntimeException('Buchung kaputt');
        }
        $real->addCredits($uid, $challengeId, $amount, $description);
      }
    );
    $service = new ChallengeCompletionService(
      $failing,
      $this->container->get('entity_type.manager'),
      $this->container->get('database'),
      $this->container->get('datetime.time'),
      $this->container->get('logger.channel.aeo_challenges'),
    );

    try {
      $service->complete($id);
      $this->fail('Der Abschluss muss scheitern.');
    }
    catch (\RuntimeException $e) {
      $this->assertSame('Buchung kaputt', $e->getMessage());
    }

    $this->assertSame(2, $calls);
    $this->assertSame([$status, NULL], $this->challengeRow($id));
    $challenge = $this->container->get('entity_type.manager')->getStorage('team_challenge')->load($id);
    $this->assertSame($status, $challenge->get('status')->value);
    foreach ($uids as $uid) {
      $this->assertSame(0, $real->getBalance($uid));
    }

    // Der Neuversuch zahlt den vollen Bonus, ein weiterer nichts mehr.
    $retry = $this->container->get('aeo_challenges.completion_service');
    $this->assertSame('completed', $retry->complete($id)['status']);
    $this->assertSame('already_completed', $retry->complete($id)['status']);
    foreach ($uids as $uid) {
      $this->assertSame(5, $real->getBalance($uid));
    }
    $this->assertSame('completed', $this->challengeRow($id)[0]);
  }

  /**
   * Status, aus denen abgeschlossen werden darf.
   */
  public static function openStatusProvider(): array {
    return [['active'], ['frozen']];
  }

  /**
   * Ein paralleler Request bucht, waehrend dieser auf den Lock wartet.
   *
   * Laege die Pruefung vor dem Lock, haette dieser Request sie schon bestanden
   * und wuerde ein zweites Mal buchen.
   */
  public function testParallelRedemptionBooksOnce(): void {
    $this->grant(20);
    $lock = $this->createMock(LockBackendInterface::class);
    $lock->expects($this->exactly(2))->method('acquire')
      ->willReturnOnConsecutiveCalls(FALSE, TRUE);
    $lock->expects($this->once())->method('wait')->willReturnCallback(function (): bool {
      $this->redeem($this->credits());
      return FALSE;
    });
    $lock->expects($this->once())->method('release');

    try {
      $this->redeem($this->creditsWithLock($lock));
      $this->fail('Die zweite Einloesung muss abgelehnt werden.');
    }
    catch (CreditRedeemException $e) {
      $this->assertStringContainsString('bereits offen', $e->getMessage());
    }

    $this->assertSame(1, $this->redemptionCount());
    $this->assertSame(12, $this->credits()->getBalance((int) $this->teamer->id()));
  }

  /**
   * Haelt ein anderer Request den Lock dauerhaft, wird nichts gebucht.
   */
  public function testHeldLockRefusesRedemption(): void {
    $this->grant(20);
    $lock = $this->createMock(LockBackendInterface::class);
    $lock->method('acquire')->willReturn(FALSE);
    $lock->expects($this->never())->method('release');

    try {
      $this->redeem($this->creditsWithLock($lock));
      $this->fail('Ohne Lock darf nicht gebucht werden.');
    }
    catch (CreditRedeemException $e) {
      $this->assertStringContainsString('läuft bereits', $e->getMessage());
    }

    $this->assertSame(0, $this->redemptionCount());
    $this->assertSame(20, $this->credits()->getBalance((int) $this->teamer->id()));
  }

  /**
   * Der Lock gilt je User und wird erst nach dem Commit freigegeben.
   */
  public function testLockIsReleasedAfterCommit(): void {
    $this->grant(20);
    $name = 'aeo_challenges_redeem:' . $this->teamer->id();
    $inTransaction = [];
    $lock = $this->createMock(LockBackendInterface::class);
    $lock->method('acquire')->with($name)->willReturn(TRUE);
    $lock->expects($this->exactly(2))->method('release')->with($name)
      ->willReturnCallback(function () use (&$inTransaction): void {
        $inTransaction[] = $this->container->get('database')->inTransaction();
      });
    $service = $this->creditsWithLock($lock);

    $this->redeem($service);
    try {
      $this->redeem($service);
      $this->fail('Die zweite Einloesung muss abgelehnt werden.');
    }
    catch (CreditRedeemException) {
      // Auch die Ablehnung gibt den Lock frei.
    }

    $this->assertSame([FALSE, FALSE], $inTransaction);
  }

  /**
   * Nach einer Einloesung kann ein anderer Request den Lock holen.
   */
  public function testRealLockIsFreeAfterRedemption(): void {
    $this->grant(20);
    $this->redeem($this->credits());

    $otherRequest = new DatabaseLockBackend($this->container->get('database'));
    $this->assertTrue($otherRequest->acquire('aeo_challenges_redeem:' . $this->teamer->id()));
  }

  /**
   * Die zweite Einloesung im Formular wird sichtbar abgelehnt.
   */
  public function testSecondSubmitShowsError(): void {
    $this->grant(20);
    $this->container->get('current_user')->setAccount($this->teamer);
    $form_object = RewardRedeemForm::create($this->container);

    for ($i = 0; $i < 2; $i++) {
      $form = [];
      $state = new FormState();
      $state->setTriggeringElement(['#reward_id' => (int) $this->reward->id()]);
      $form_object->submitForm($form, $state);
    }

    $errors = array_map('strval', $this->container->get('messenger')->messagesByType('error'));
    $this->assertCount(1, $errors);
    $this->assertStringContainsString('bereits offen', $errors[0]);
    $this->assertSame(1, $this->redemptionCount());
    $this->assertSame(12, $this->credits()->getBalance((int) $this->teamer->id()));
  }

  /**
   * Creates a challenge with a bonus pot of 10 and one contribution per user.
   */
  private function challenge(string $status, array $uids): int {
    $challenge = TeamChallenge::create([
      'title' => 'Bonus',
      'target' => 2,
      'status' => $status,
      'bonus_credits' => 10,
      'bonus_mode' => 'equal',
    ]);
    $challenge->save();
    foreach ($uids as $uid) {
      TeamContribution::create([
        'user_id' => $uid,
        'challenge_id' => $challenge->id(),
      ])->save();
    }
    return (int) $challenge->id();
  }

  /**
   * Returns status and completed_at straight from the database.
   */
  private function challengeRow(int $id): array {
    $row = $this->container->get('database')
      ->query('SELECT status, completed_at FROM {team_challenge} WHERE id = :id', [':id' => $id])
      ->fetchObject();
    return [$row->status, $row->completed_at];
  }

  /**
   * Returns the credit service from the container.
   */
  private function credits(): CreditServiceInterface {
    return $this->container->get('aeo_challenges.credit_service');
  }

  /**
   * Returns a credit service that uses the given lock backend.
   */
  private function creditsWithLock(LockBackendInterface $lock): CreditService {
    return new CreditService(
      $this->container->get('entity_type.manager'),
      $this->container->get('database'),
      $this->container->get('datetime.time'),
      $this->container->get('logger.factory'),
      $this->container->get('aeo_challenges.notification_service'),
      $this->container->get('messenger'),
      $this->container->get('request_stack'),
      $lock,
    );
  }

  /**
   * Books credits for the teamer.
   */
  private function grant(int $amount): void {
    $this->credits()->addCredits((int) $this->teamer->id(), 0, $amount);
  }

  /**
   * Redeems the reward for the teamer.
   */
  private function redeem(CreditServiceInterface $service): void {
    $service->redeemCredits((int) $this->teamer->id(), (int) $this->reward->id(), 8);
  }

  /**
   * Counts all redemptions.
   */
  private function redemptionCount(): int {
    return (int) $this->container->get('database')
      ->query('SELECT COUNT(*) FROM {team_redemption}')
      ->fetchField();
  }

}
