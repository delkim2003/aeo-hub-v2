<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_challenges\Kernel;

use Drupal\aeo_challenges\Controller\ChallengeTeamerController;
use Drupal\aeo_challenges\Entity\TeamChallenge;
use Drupal\aeo_challenges\Service\CreditServiceInterface;
use Drupal\aeo_challenges\Service\ProfileBonusService;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\file\Entity\File;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\user\Entity\Role;
use Drupal\user\Entity\User;
use Drupal\user\UserInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Einmaliger Bonus fuer ein vollstaendiges Autoren-Profil.
 */
#[Group('aeo_challenges')]
final class ProfileBonusKernelTest extends KernelTestBase {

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
   * Der Teamer.
   */
  private UserInterface $teamer;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    foreach (['user', 'node', 'file', 'team_challenge', 'team_contribution', 'team_credit', 'team_social_submission'] as $type) {
      $this->installEntitySchema($type);
    }
    $this->installSchema('dblog', ['watchdog']);
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['system', 'user']);
    $this->config('system.site')->set('mail', 'site@example.com')->save();
    $this->config('system.mail')->set('interface.default', 'test_mail_collector')->save();
    // Wie bei einer Neuinstallation: Unique-Key auf team_contribution.
    $this->container->get('module_handler')->loadInclude('aeo_challenges', 'install');
    aeo_challenges_install(FALSE);

    NodeType::create(['type' => 'autor', 'name' => 'Autor'])->save();
    $fields = [
      'field_autor_bio' => ['text_long', []],
      'field_autor_image' => ['image', []],
      'field_autor_social_youtube' => ['link', []],
      'field_autor_sortiment' => ['list_string', ['allowed_values' => ['ruten' => 'Ruten']]],
    ];
    foreach ($fields as $name => [$type, $settings]) {
      FieldStorageConfig::create([
        'field_name' => $name,
        'entity_type' => 'node',
        'type' => $type,
        'settings' => $settings,
      ])->save();
      FieldConfig::create(['field_name' => $name, 'entity_type' => 'node', 'bundle' => 'autor'])->save();
    }
    Role::create(['id' => 'content_editor', 'label' => 'Teamer'])->save();
    Role::create(['id' => 'administrator', 'label' => 'Admin'])->save();

    $this->createUser('root', []);
    $this->teamer = $this->createUser('teamer_a', ['content_editor']);
  }

  /**
   * Jedes Kriterium ist Pflicht, auch eine zu kurze oder leere Bio.
   */
  #[DataProvider('incompleteProfiles')]
  public function testIncompleteProfileGetsNothing(string $field, mixed $value): void {
    $this->createChallenge();
    $this->saveProfile([$field => $value] + $this->completeValues());
    $this->assertSame([], $this->credits());
  }

  /**
   * Je ein fehlendes Kriterium.
   */
  public static function incompleteProfiles(): array {
    return [
      'ohne Bio' => ['field_autor_bio', NULL],
      'leeres HTML' => ['field_autor_bio', '<p>&nbsp;</p>' . str_repeat('<br>', 60)],
      'Bio 99 Zeichen' => ['field_autor_bio', '<p>' . str_repeat('a', 99) . '</p>'],
      'ohne Bild' => ['field_autor_image', NULL],
      'ohne Kanal' => ['field_autor_social_youtube', NULL],
      'ohne Schwerpunkt' => ['field_autor_sortiment', NULL],
    ];
  }

  /**
   * Ein Entwurf bekommt genau einmal 100 Credits und eine Mail.
   */
  public function testCompleteDraftIsRewardedOnce(): void {
    $challenge = $this->createChallenge();
    $profile = $this->saveProfile($this->completeValues());
    $this->assertFalse($profile->isPublished());
    $this->assertSame([[(int) $this->teamer->id(), 100, 'Profil-Bonus']], $this->credits());
    $this->assertSame(['profile_bonus'], $this->sentMails());

    $profile->save();
    $profile->set('field_autor_bio', NULL)->save();
    $profile->set('field_autor_bio', str_repeat('b', 100))->save();
    $profile->delete();
    $this->saveProfile($this->completeValues());
    $this->saveProfile($this->completeValues());
    $this->assertCount(1, $this->credits());

    // Kein Freeze trotz target 1, total_credits bleibt leer.
    $this->container->get('entity_type.manager')->getStorage('team_challenge')->resetCache();
    $reloaded = TeamChallenge::load($challenge->id());
    $this->assertSame('active', $reloaded->get('status')->value);
    $this->assertNull($reloaded->get('total_credits')->value);
  }

  /**
   * Ohne laufende Profil-Challenge nichts, nach Aktivierung beim Speichern.
   */
  public function testNeedsRunningProfileChallenge(): void {
    // Leeres content_types ist keine Profil-Challenge.
    $this->createChallenge('active', '');
    $profile = $this->saveProfile($this->completeValues());
    $challenge = $this->createChallenge('draft');
    foreach (['draft', 'frozen', 'completed'] as $status) {
      $challenge->set('status', $status)->save();
      $profile->save();
      $this->assertSame([], $this->credits(), $status);
    }
    $challenge->set('status', 'active')->save();
    $profile->save();
    $this->assertCount(1, $this->credits());
  }

  /**
   * Speichert ein Admin das Profil, erhaelt der Eigentuemer die Gutschrift.
   */
  public function testAdminEditRewardsOwner(): void {
    $this->createChallenge();
    $this->container->get('current_user')->setAccount($this->createUser('admin', ['administrator']));
    $this->saveProfile($this->completeValues());
    $this->assertSame((int) $this->teamer->id(), $this->credits()[0][0]);
  }

  /**
   * Eigentuemer ohne Teamer-Rolle, Admins und uid 0 bekommen nichts.
   */
  public function testOwnerWithoutTeamerRoleGetsNothing(): void {
    $this->createChallenge();
    $owners = [
      0,
      (int) $this->createUser('ohne', [])->id(),
      (int) $this->createUser('admin', ['administrator'])->id(),
      (int) $this->createUser('beides', ['content_editor', 'administrator'])->id(),
    ];
    foreach ($owners as $uid) {
      $this->saveProfile(['uid' => $uid] + $this->completeValues());
    }
    $this->assertSame([], $this->credits());
  }

  /**
   * Scheitert die Gutschrift, bleibt keine Contribution zurueck.
   */
  public function testFailedCreditLeavesNoContribution(): void {
    $profile = $this->saveProfile($this->completeValues());
    $this->createChallenge();
    $credit_service = $this->createMock(CreditServiceInterface::class);
    $credit_service->method('addCredits')->willThrowException(new \RuntimeException('kaputt'));
    $service = new ProfileBonusService(
      $this->container->get('entity_type.manager'),
      $this->container->get('database'),
      $credit_service,
      $this->container->get('datetime.time'),
      $this->container->get('logger.channel.aeo_challenges'),
      $this->container->get('aeo_challenges.notification_service'),
    );
    $this->assertFalse($service->grantIfComplete($profile));
    $this->assertSame(0, $this->contributionCount());
    $this->assertSame([], $this->sentMails());
    $this->assertSame(1, $this->profileErrorCount());
  }

  /**
   * Im Bestenlisten-Zaehler ist der Profil-Bonus ein Beitrag.
   */
  public function testProfileBonusCountsAsContribution(): void {
    $this->createChallenge();
    $this->saveProfile($this->completeValues());
    $board = $this->container->get('aeo_challenges.leaderboard_service');
    foreach ([$board->getLeaderboard(), $board->getWeeklyLeaderboard()] as $entries) {
      $this->assertCount(1, $entries);
      $this->assertSame(100, $entries[0]['credits']);
      $this->assertSame(1, $entries[0]['contributions']);
    }
  }

  /**
   * Das erste Konto (uid 1) bekommt nichts, auch mit Teamer-Rolle.
   */
  public function testUserOneGetsNothing(): void {
    $root = User::load(1);
    $root->addRole('content_editor');
    $root->save();
    $this->assertSame(1, (int) $root->id());
    $this->assertTrue($root->hasRole('content_editor'));
    $this->createChallenge();
    $this->saveProfile(['uid' => 1] + $this->completeValues());
    $this->assertSame([], $this->credits());
    $this->assertSame(0, $this->contributionCount());
  }

  /**
   * Ein paralleler Speichervorgang gewinnt: nichts doppelt, kein Fehlerlog.
   */
  public function testLostRaceIsSilent(): void {
    // Erst das Profil, dann die Challenge: der Node-Hook bucht so nichts.
    $profile = $this->saveProfile($this->completeValues());
    $this->createChallenge();
    // Reihenfolgen-Abhaengigkeit: Der erste Aufruf von getRequestTime() in
    // grantIfComplete() liegt (ohne Auswahl im Profil) nach hasBonus() und
    // vor der Transaktion (in
    // findRunningChallenge()). Dort entsteht die konkurrierende Buchung. Liest
    // der Service die Zeit frueher, muss dieser Test angepasst werden.
    $calls = 0;
    $time = $this->createMock(TimeInterface::class);
    $time->method('getRequestTime')->willReturnCallback(function () use (&$calls): int {
      if ($calls++ === 0) {
        $this->insertContribution('profile', (int) $this->teamer->id(), 100);
      }
      return time();
    });
    $service = new ProfileBonusService(
      $this->container->get('entity_type.manager'),
      $this->container->get('database'),
      $this->container->get('aeo_challenges.credit_service'),
      $time,
      $this->container->get('logger.channel.aeo_challenges'),
      $this->container->get('aeo_challenges.notification_service'),
    );
    $this->assertFalse($service->grantIfComplete($profile));
    // Mehr als ein Aufruf: der Service kam bis zum Speichern.
    $this->assertGreaterThan(1, $calls);
    $this->assertSame(1, $this->contributionCount());
    $this->assertSame([], $this->credits());
    $this->assertSame([], $this->sentMails());
    $this->assertSame(0, $this->profileErrorCount());
  }

  /**
   * Rollt die aeussere Transaktion zurueck, geht keine Mail raus.
   */
  public function testNoMailAfterOuterRollback(): void {
    $this->createChallenge();
    $transaction = $this->container->get('database')->startTransaction();
    $this->saveProfile($this->completeValues());
    $this->assertSame([], $this->sentMails());
    $transaction->rollBack();
    unset($transaction);
    $this->assertSame([], $this->sentMails());
    $this->assertSame(0, $this->contributionCount());
  }

  /**
   * Der Unique-Key faengt eine zweite Buchung ab.
   */
  public function testDuplicateContributionIsRejected(): void {
    $this->assertTrue($this->container->get('database')->schema()->indexExists('team_contribution', 'team_contribution__ref_type__ref_id'));
    $this->insertContribution('profile', 5, 100);
    $this->expectException(\Exception::class);
    $this->insertContribution('profile', 5, 100);
  }

  /**
   * Der Profil-Bonus loest keinen Mix-Bonus aus und zaehlt nicht zur Summe.
   */
  public function testProfileBonusIsNotPartOfMixBonus(): void {
    $this->config('aeo_challenges.settings')
      ->set('mix_bonus_enabled', 1)
      ->set('mix_bonus_factor', 2)
      ->save();
    $last_month = (int) strtotime(date('Y-m-15') . ' -1 month');
    $this->insertContribution('profile', 1, 100, $last_month);
    $this->insertContribution('node', 1, 200, $last_month);
    $this->assertSame(0, aeo_challenges_apply_mix_bonus());

    $this->insertContribution('social', 1, 50, $last_month);
    $this->assertSame(1, aeo_challenges_apply_mix_bonus());
    $this->assertSame(250, $this->credits()[0][1]);
  }

  /**
   * Ein veroeffentlichtes Profil wird nicht als Beitrag gebucht.
   */
  public function testProfileIsNeverBookedAsContent(): void {
    $blog_like = $this->createChallenge('active', '');
    $this->saveProfile(['status' => 1, 'team_challenge_id' => $blog_like->id()] + $this->completeValues());
    $this->assertSame(0, $this->contributionCount());
  }

  /**
   * Die Teamer-Seite nennt fehlende Angaben und danach die Gutschrift.
   */
  public function testTeamerPageShowsProfileStatus(): void {
    $this->createChallenge();
    $profile = Node::load((int) current($this->container->get('entity_type.manager')->getStorage('node')
      ->getQuery()->accessCheck(FALSE)->condition('uid', $this->teamer->id())->execute()));
    $this->container->get('current_user')->setAccount($this->teamer);
    $render = function (): string {
      $build = ChallengeTeamerController::create($this->container)->challenges();
      return (string) $this->container->get('renderer')->renderInIsolation($build);
    };
    $html = $render();
    $this->assertStringContainsString('Es fehlt: Biografie', $html);
    $this->assertStringContainsString('/node/' . $profile->id() . '/edit', $html);

    foreach ($this->completeValues() as $field => $value) {
      $profile->set($field, $value);
    }
    $profile->save();
    $this->assertStringContainsString('Profil-Bonus gutgeschrieben', $render());
  }

  /**
   * Das Profil-Formular bietet nur laufende Profil-Challenges an.
   */
  public function testProfileFormOffersRunningProfileChallenge(): void {
    $running = $this->createChallenge();
    $blog = $this->createChallenge('active', 'blog');
    $all_types = $this->createChallenge('active', '');
    $draft = $this->createChallenge('draft');
    $this->container->get('current_user')->setAccount($this->teamer);
    $node = Node::create(['type' => 'autor', 'uid' => $this->teamer->id()]);
    $form = $this->container->get('entity.form_builder')->getForm($node);
    $options = $form['team_challenge_id']['widget']['#options'];
    $this->assertArrayHasKey((int) $running->id(), $options);
    foreach ([$blog, $all_types, $draft] as $challenge) {
      $this->assertArrayNotHasKey((int) $challenge->id(), $options);
    }
  }

  /**
   * Die gewaehlte Profil-Challenge gewinnt vor der mit der niedrigsten ID.
   */
  public function testSelectedProfileChallengeIsBooked(): void {
    $this->createChallenge();
    $selected = $this->createChallenge();
    $selected->set('credits_per_unit', 150)->save();
    $this->saveProfile(['team_challenge_id' => $selected->id()] + $this->completeValues());
    $this->assertSame([[(int) $selected->id(), 150]], $this->contributions());
    $this->assertSame([[(int) $this->teamer->id(), 150, 'Profil-Bonus']], $this->credits());
  }

  /**
   * Eine ungueltige Auswahl faellt auf die laufende Profil-Challenge zurueck.
   */
  #[DataProvider('invalidSelections')]
  public function testInvalidSelectionFallsBack(string $status, string $types): void {
    $invalid = $this->createChallenge($status, $types);
    $invalid->set('credits_per_unit', 150)->save();
    $fallback = $this->createChallenge();
    $this->saveProfile(['team_challenge_id' => $invalid->id()] + $this->completeValues());
    $this->assertSame([[(int) $fallback->id(), 100]], $this->contributions());
  }

  /**
   * Challenges, die nicht gewaehlt werden duerfen.
   */
  public static function invalidSelections(): array {
    return [
      'Blog-Challenge' => ['active', 'blog'],
      'alle Typen' => ['active', ''],
      'nicht aktiv' => ['draft', 'profile'],
    ];
  }

  /**
   * Alle Contributions als [challenge_id, Credits].
   */
  private function contributions(): array {
    $rows = $this->container->get('database')->query('SELECT challenge_id, credits_awarded FROM {team_contribution} ORDER BY id')->fetchAll();
    return array_map(static fn (object $row): array => [(int) $row->challenge_id, (int) $row->credits_awarded], $rows);
  }

  /**
   * Legt ein Konto an.
   */
  private function createUser(string $name, array $roles): UserInterface {
    $user = User::create(['name' => $name, 'status' => 1, 'mail' => $name . '@example.com', 'roles' => $roles]);
    $user->save();
    return $user;
  }

  /**
   * Legt eine Challenge an.
   */
  private function createChallenge(string $status = 'active', string $types = 'profile'): TeamChallenge {
    $challenge = TeamChallenge::create([
      'title' => 'Autoren-Profil',
      'target' => 1,
      'credits_per_unit' => 100,
      'status' => $status,
      'content_types' => $types,
    ]);
    $challenge->save();
    return $challenge;
  }

  /**
   * Die Werte eines vollstaendigen Profils.
   */
  private function completeValues(): array {
    $file = File::create(['uri' => 'public://profil.png', 'uid' => $this->teamer->id()]);
    $file->save();
    return [
      'uid' => $this->teamer->id(),
      'field_autor_bio' => '<p>' . str_repeat('a', 100) . '</p>',
      'field_autor_image' => ['target_id' => $file->id()],
      'field_autor_social_youtube' => ['uri' => 'https://youtube.com/@angler'],
      'field_autor_sortiment' => ['ruten'],
    ];
  }

  /**
   * Speichert ein Profil, standardmaessig als Entwurf.
   */
  private function saveProfile(array $values): NodeInterface {
    $node = Node::create($values + ['type' => 'autor', 'title' => 'Profil', 'status' => 0]);
    $node->save();
    return $node;
  }

  /**
   * Bucht eine Contribution direkt.
   */
  private function insertContribution(string $ref_type, int $ref_id, int $credits, int $created = 1): void {
    $this->container->get('entity_type.manager')->getStorage('team_contribution')->create([
      'ref_type' => $ref_type,
      'ref_id' => $ref_id,
      'user_id' => $this->teamer->id(),
      'challenge_id' => 0,
      'credits_awarded' => $credits,
      'created' => $created,
    ])->save();
  }

  /**
   * Anzahl der Contributions.
   */
  private function contributionCount(): int {
    return (int) $this->container->get('database')->select('team_contribution', 'c')->countQuery()->execute()->fetchField();
  }

  /**
   * Alle Buchungen als [uid, Betrag, Quelle].
   */
  private function credits(): array {
    $rows = $this->container->get('database')->query('SELECT user_id, amount, source FROM {team_credit} ORDER BY id')->fetchAll();
    return array_map(static fn (object $row): array => [(int) $row->user_id, (int) $row->amount, (string) $row->source], $rows);
  }

  /**
   * Anzahl der Fehlerlogs zum Profil-Bonus.
   */
  private function profileErrorCount(): int {
    return (int) $this->container->get('database')->select('watchdog', 'w')
      ->condition('message', 'Profil-Bonus für User%', 'LIKE')
      ->countQuery()
      ->execute()
      ->fetchField();
  }

  /**
   * Die Keys der versendeten Modul-Mails.
   */
  private function sentMails(): array {
    $mails = $this->container->get('state')->get('system.test_mail_collector', []);
    return array_values(array_column(array_filter($mails, static fn (array $mail): bool => $mail['module'] === 'aeo_challenges'), 'key'));
  }

}
