<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_teamer_data\Kernel;

use Drupal\aeo_challenges\Controller\ChallengeAdminController;
use Drupal\aeo_challenges\Controller\ChallengeTeamerController;
use Drupal\aeo_challenges\Controller\RulesController;
use Drupal\aeo_challenges\Entity\TeamChallenge;
use Drupal\aeo_challenges\Entity\TeamRedemption;
use Drupal\aeo_challenges\Entity\TeamReward;
use Drupal\aeo_challenges\Entity\TeamSocialSubmission;
use Drupal\aeo_challenges\Exception\CreditRedeemException;
use Drupal\aeo_challenges\Form\RedemptionApproveForm;
use Drupal\aeo_challenges\Form\RedemptionRejectForm;
use Drupal\aeo_challenges\Form\RewardRedeemForm;
use Drupal\aeo_challenges\Form\SocialSubmissionAdminDeleteForm;
use Drupal\aeo_challenges\Form\SocialSubmissionApproveForm;
use Drupal\aeo_challenges\Form\SocialSubmissionForm;
use Drupal\aeo_challenges\Form\SocialSubmissionRejectForm;
use Drupal\aeo_challenges\Form\SocialSubmissionTeamerDeleteForm;
use Drupal\aeo_challenges\Form\SocialSubmissionTeamerEditForm;
use Drupal\aeo_gdpr_center\Controller\GdprCenterController;
use Drupal\aeo_teamer_data\Controller\TeamerDataController;
use Drupal\aeo_teamer_data\Controller\TeamerSubmitController;
use Drupal\aeo_teamer_data\Form\TeamerDataTableForm;
use Drupal\aeo_teamer_data\TeamerDataStore;
use Drupal\aeo_teamer_terms\Controller\TeamerTerminController;
use Drupal\aeo_teamer_terms\Entity\TeamerTermin;
use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Form\FormInterface;
use Drupal\Core\Form\FormState;
use Drupal\Core\Lock\DatabaseLockBackend;
use Drupal\file\Entity\File;
use Drupal\file\FileInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\user\Entity\Role;
use Drupal\user\Entity\User;
use Drupal\user\UserInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Die Reise eines Teamers von der Anmeldung bis zum Abschluss.
 *
 * Jede Testmethode ist ein Abschnitt, testReiseInEinemFluss() spielt die
 * Abschnitte am Stueck durch. Die Matrix dazu steht in
 * deploy/TEAMER-WORKFLOW-TEST.md.
 *
 * @group aeo_teamer_data
 */
final class TeamerWorkflowEndToEndTest extends KernelTestBase {

  private const ADMIN_MAIL = 'admin@example.com';

  private const TEAMER_MAIL = 'teamer@example.com';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'node', 'field', 'text', 'file', 'image', 'link',
    'block_content', 'dblog', 'media', 'ai', 'options', 'datetime', 'filter',
    'entity_reference_revisions', 'paragraphs', 'views', 'entity',
    'checklistapi', 'gdpr', 'anonymizer', 'gdpr_fields', 'gdpr_tasks',
    'aeo_multihub', 'aeo_sov', 'aeo_hub', 'aeo_analytics', 'aeo_challenges',
    'aeo_teamer_data', 'aeo_teamer_terms', 'aeo_gdpr_center',
  ];

  /**
   * Datenspeicher der Anmeldungen in einem Temp-Verzeichnis.
   */
  private TeamerDataStore $store;

  /**
   * Temporaeres Verzeichnis fuer Anmeldungen und private Dateien.
   */
  private string $tmpDir;

  /**
   * Konto mit allen Verwaltungsrechten.
   */
  private UserInterface $admin;

  /**
   * Teamer mit der Rolle content_editor aus config/sync.
   */
  private UserInterface $teamer;

  /**
   * {@inheritdoc}
   */
  protected function setUpFilesystem(): void {
    parent::setUpFilesystem();
    $this->tmpDir = sys_get_temp_dir() . '/teamer-e2e-' . bin2hex(random_bytes(6));
    mkdir($this->tmpDir . '/private', 0775, TRUE);
    mkdir($this->tmpDir . '/data', 0775, TRUE);
    $this->setSetting('file_private_path', $this->tmpDir . '/private');
  }

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    foreach ([
      'user', 'node', 'file', 'team_challenge', 'team_reward', 'team_credit',
      'team_contribution', 'team_redemption', 'team_social_submission',
      'teamer_termin', 'gdpr_task', 'block_content',
    ] as $entity_type) {
      $this->installEntitySchema($entity_type);
    }
    $this->installSchema('dblog', ['watchdog']);
    $this->installSchema('user', ['users_data']);
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('node', ['node_access']);
    $this->installSchema('aeo_challenges', ['team_submission_file_hash']);
    $this->installConfig(['system', 'user', 'filter', 'aeo_challenges']);
    $this->config('system.mail')->set('interface.default', 'test_mail_collector')->save();
    $this->config('system.site')->set('mail', self::ADMIN_MAIL)->save();
    foreach (['article', 'autor', 'blog', 'faq', 'video'] as $type) {
      NodeType::create(['type' => $type, 'name' => $type])->save();
    }

    $this->store = new TeamerDataStore($this->tmpDir . '/data');
    $this->container->set('aeo_teamer_data.store', $this->store);

    // Konto 1 umgeht alle Rechte und taugt deshalb nicht als Testkonto.
    User::create(['name' => 'root', 'mail' => self::ADMIN_MAIL, 'status' => 1])->save();
    Role::create(['id' => 'team_admin', 'label' => 'Admin'])
      ->grantPermission('administer team challenges')
      ->grantPermission('administer teamer data')
      ->grantPermission('administer teamer terms')
      ->save();
    $this->admin = User::create(['name' => 'chef', 'status' => 1, 'roles' => ['team_admin']]);
    $this->admin->save();
    $this->createSyncedRole('content_editor');
    $this->createSyncedRole('influencer');
    $this->teamer = User::create([
      'name' => 'teamer',
      'mail' => self::TEAMER_MAIL,
      'status' => 1,
      'roles' => ['content_editor'],
    ]);
    $this->teamer->save();
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    $items = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($this->tmpDir, \FilesystemIterator::SKIP_DOTS),
      \RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($items as $item) {
      $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($this->tmpDir);
    parent::tearDown();
  }

  /**
   * Abschnitt 1: Anmeldung mit Pflicht-Einwilligung.
   */
  public function testAbschnitt01Anmeldung(): void {
    $this->assertSame(400, $this->submitRegistration(['consent' => '0']), 'Ohne Einwilligung abgelehnt.');
    $this->assertSame([], $this->store->getEntries());
    $this->assertSame([], $this->mails('new_registration'));

    $this->assertSame(303, $this->submitRegistration());
    $entries = $this->store->getEntries();
    $this->assertCount(1, $entries);
    $this->assertSame(self::TEAMER_MAIL, $entries[0]['email']);
    $this->assertSame('offen', $entries[0]['status']);

    $mails = $this->mails('new_registration');
    $this->assertCount(1, $mails);
    $this->assertSame(self::ADMIN_MAIL, $mails[0]['to']);
    $text = $mails[0]['subject'] . $mails[0]['body'];
    $this->assertStringNotContainsString(self::TEAMER_MAIL, $text);
    $this->assertStringNotContainsString('Tina Teamer', $text);
  }

  /**
   * Abschnitt 2: Admin prueft die Anmeldung und setzt den Status.
   */
  public function testAbschnitt02AdminFreigabeDerAnmeldung(): void {
    $this->submitRegistration();
    $this->assertAccess('aeo_teamer_data.overview', [], $this->teamer, FALSE);
    $this->assertAccess('aeo_teamer_data.export', [], $this->teamer, FALSE);
    $this->assertAccess('aeo_teamer_data.overview', [], $this->admin, TRUE);
    $this->actAs($this->admin);
    $dashboard = TeamerDataController::create($this->container)->dashboard();
    $this->assertNotEmpty($dashboard['summary']);
    $users_before = count(User::loadMultiple());

    $this->toggleRegistration();
    $this->assertSame('abgearbeitet', $this->store->getEntries()[0]['status']);
    $csv = (string) TeamerDataController::create($this->container)->export()->getContent();
    $this->assertStringContainsString(self::TEAMER_MAIL, $csv);
    $this->assertStringContainsString('abgearbeitet', $csv);

    // Zurueck auf offen und wieder auf abgearbeitet.
    $this->toggleRegistration();
    $this->assertSame('offen', $this->store->getEntries()[0]['status']);
    $this->toggleRegistration();
    $this->assertSame('abgearbeitet', $this->store->getEntries()[0]['status']);

    // Der Status legt kein Konto an und verschickt keine Mail an den Teamer.
    $this->assertCount($users_before, User::loadMultiple());
    $this->assertCount(1, $this->mails());
  }

  /**
   * Abschnitt 3: Rollen und Zugriff auf die Teamer-Seiten.
   */
  public function testAbschnitt03RollenUndZugriff(): void {
    $routes = [
      'aeo_challenges.teamer_challenges',
      'aeo_challenges.teamer_rules',
      'aeo_challenges.teamer_catalog',
      'aeo_challenges.teamer_credits',
      'aeo_challenges.teamer_submissions',
      'aeo_challenges.social_submit',
      'aeo_challenges.teamer_redeem',
      'aeo_challenges.leaderboard',
      'aeo_teamer_terms.monatsansicht',
      'entity.teamer_termin.add_form',
    ];
    $influencer = User::create(['name' => 'infl', 'status' => 1, 'roles' => ['influencer']]);
    $influencer->save();
    $plain = User::create(['name' => 'neu', 'status' => 1]);
    $plain->save();
    foreach ($routes as $route) {
      $this->assertAccess($route, [], $this->teamer, TRUE);
      // Die Rolle influencer reicht fuer keine dieser Seiten.
      $this->assertAccess($route, [], $influencer, FALSE);
      $this->assertAccess($route, [], $plain, FALSE);
    }
    foreach ([
      'aeo_challenges.admin_social_reviews',
      'aeo_challenges.admin_redemptions',
      'aeo_challenges.admin_overview',
      'entity.team_credit.add_form',
    ] as $route) {
      $this->assertAccess($route, [], $this->teamer, FALSE);
    }
    $this->assertAccess('aeo_challenges.admin_social_reviews', [], $this->admin, TRUE);
  }

  /**
   * Abschnitt 4: Einreichung mit Datei und Pruefregeln.
   */
  public function testAbschnitt04Einreichung(): void {
    $challenge = $this->createChallenge();
    $this->actAs($this->teamer);

    $wrong = $this->createFile('notiz.txt', 'kein Bild');
    $state = $this->submitSocial($challenge, images: [$wrong]);
    $this->assertArrayHasKey('images', $state->getErrors(), 'Ungueltiger Typ abgelehnt.');
    $fake = $this->createFile('falsch.mp4', 'kein Video');
    $state = $this->submitSocial($challenge, video: $fake);
    $this->assertArrayHasKey('video', $state->getErrors(), 'Falscher MIME-Typ abgelehnt.');
    $this->assertSame([], $this->submissions());

    $image = $this->createImage('fang.png', 'A');
    $state = $this->submitSocial($challenge, images: [$image]);
    $this->assertSame([], $state->getErrors());
    $submission = $this->onlySubmission();
    $this->assertSame('pending', $submission->get('status')->value);
    $this->assertTrue((bool) $submission->get('consent_given')->value);
    $this->assertTrue(File::load($image->id())->isPermanent());
    $this->assertCount(1, $this->mails('social_submission_created'));

    $copy = $this->createImage('kopie.png', 'A');
    $state = $this->submitSocial($challenge, images: [$copy]);
    $this->assertStringContainsString('bereits eingereicht', (string) ($state->getErrors()['images'] ?? ''));
    $this->assertCount(1, $this->submissions());

    // Ein zu kurzes Video wird angenommen, aber mit Warnung.
    $this->container->get('messenger')->deleteAll();
    $state = $this->submitSocial($challenge, video: $this->createVideo('kurz.mp4', 10));
    $this->assertSame([], $state->getErrors());
    $warnings = implode(' ', array_map('strval', $this->container->get('messenger')->messagesByType('warning')));
    $this->assertStringContainsString('10.0 Sekunden', $warnings);
    $this->assertCount(2, $this->submissions());
  }

  /**
   * Abschnitt 5: Admin verlangt Nachbesserung, der Teamer ersetzt die Datei.
   */
  public function testAbschnitt05Nachbesserung(): void {
    $challenge = $this->createChallenge();
    $old = $this->createImage('alt.png', 'alt');
    $submission = $this->submitAsTeamer($challenge, $old);
    $old_uri = $old->getFileUri();

    $this->requestRevision($submission, 'Bitte schärfer.');
    $this->assertSame('rejected', $this->reload($submission)->get('status')->value);
    $this->assertSame('Bitte schärfer.', $this->reload($submission)->get('admin_note')->value);
    $mails = $this->mails('social_submission_rejected');
    $this->assertCount(1, $mails);
    $this->assertSame(self::TEAMER_MAIL, $mails[0]['to']);
    $this->assertStringContainsString('Bitte schärfer.', $mails[0]['body']);

    $new = $this->createImage('neu.png', 'neu');
    $this->revise($submission, $new);
    $saved = $this->reload($submission);
    $this->assertSame('pending', $saved->get('status')->value);
    $this->assertSame((int) $new->id(), (int) $saved->get('images')->target_id);
    $this->assertCount(1, $this->mails('social_submission_revised'));
    $this->assertNull($this->container->get('entity_type.manager')->getStorage('file')->loadUnchanged($old->id()));
    $this->assertFileDoesNotExist($old_uri);
    $this->assertSame(0, $this->orphanUsage(), 'Keine verwaiste file_usage.');
  }

  /**
   * Abschnitt 6: Annahme bucht die Gutschrift und nennt sie in der Mail.
   */
  public function testAbschnitt06Annahme(): void {
    $challenge = $this->createChallenge();
    $inside = $this->submitAsTeamer($challenge, $this->createImage('a.png', 'a'));
    $this->approve($inside);
    $this->assertSame('approved', $this->reload($inside)->get('status')->value);
    $this->assertSame(200, $this->balance());
    $body = $this->mails('social_submission_approved')[0]['body'];
    $this->assertStringContainsString('200 Credits wurden gutgeschrieben', $body);
    $this->assertNotEmpty($this->reload($inside)->get('media_public_path')->value);

    // Ein zweiter Klick bucht nicht noch einmal.
    $this->approve($inside);
    $this->assertSame(200, $this->balance());
    $this->assertCount(1, $this->mails('social_submission_approved'));

    // Ausserhalb des Zeitfensters: Freigabe ohne Gutschrift und ohne Zusage.
    $late = $this->submitAsTeamer($challenge, $this->createImage('b.png', 'b'));
    $challenge->set('start_date', '2000-01-01')->set('end_date', '2000-01-31')->save();
    $this->approve($late);
    $this->assertSame('approved', $this->reload($late)->get('status')->value);
    $this->assertSame(200, $this->balance());
    $body = $this->mails('social_submission_approved')[1]['body'];
    $this->assertStringContainsString('keine Credits', $body);
    $this->assertStringNotContainsString('gutgeschrieben', $body);
  }

  /**
   * Abschnitt 7: Saldo, atomare Buchung, Sperre und Verfall nach 730 Tagen.
   */
  public function testAbschnitt07Credits(): void {
    // KernelTestBase haengt eine Attrappe ein; hier zaehlt die echte Sperre.
    $this->container->set('lock', new DatabaseLockBackend($this->container->get('database')));
    $service = $this->container->get('aeo_challenges.credit_service');
    $uid = (int) $this->teamer->id();
    $reward = $this->createReward('Gutschein', 100);
    $before = time();
    $service->addCredits($uid, 0, 300, 'Start');
    $this->assertSame(300, $this->balance());
    $this->assertSame(730 * 86400, $service->getCreditExpirySeconds());
    $credit = current($this->container->get('entity_type.manager')->getStorage('team_credit')->loadMultiple());
    $this->assertEqualsWithDelta($before + 730 * 86400, (int) $credit->get('expires_at')->value, 60);

    // Eine laufende Einloesung desselben Kontos sperrt die zweite.
    $other = new DatabaseLockBackend($this->container->get('database'));
    $this->assertTrue($other->acquire('aeo_challenges_redeem:' . $uid, 60));
    try {
      $service->redeemCredits($uid, (int) $reward->id(), 100);
      $this->fail('Die Sperre wurde nicht beachtet.');
    }
    catch (CreditRedeemException $e) {
      $this->assertStringContainsString('läuft bereits', $e->getMessage());
    }
    $other->release('aeo_challenges_redeem:' . $uid);
    $this->assertSame(300, $this->balance());

    // Vor der Frist verfaellt nichts, danach genau einmal.
    $this->assertSame(0, $service->expireCredits(time() + 729 * 86400));
    $this->assertSame(1, $service->expireCredits(time() + 731 * 86400));
    $this->assertSame(0, $service->expireCredits(time() + 731 * 86400));
    $this->assertSame(0, $this->balance());

    // Scheitert die Abbuchung, bleibt auch keine Einloesung zurueck.
    $service->addCredits($uid, 0, 300, 'Neu');
    $this->container->get('database')->schema()->dropField('team_credit', 'redemption_id');
    try {
      $service->redeemCredits($uid, (int) $reward->id(), 100);
      $this->fail('Die Buchung haette scheitern muessen.');
    }
    catch (\Exception $e) {
      $this->assertNotInstanceOf(CreditRedeemException::class, $e);
    }
    $this->assertSame([], $this->redemptions(), 'Rollback der Einloesung.');
    $this->assertSame(300, $this->balance());
  }

  /**
   * Abschnitt 8: Nur gueltige Rewards, Admin-Mail, keine zweite offene.
   */
  public function testAbschnitt08Einloesung(): void {
    $good = $this->createReward('Gutschein', 100);
    $this->createReward('inaktiv', 10, ['is_active' => 0]);
    $this->createReward('kuenftig', 10, ['valid_from' => '2999-01-01']);
    $this->createReward('abgelaufen', 10, ['valid_until' => '2000-01-01']);
    $expensive = $this->createReward('teuer', 5000);
    $this->grant(300);
    $this->actAs($this->teamer);

    $form_object = RewardRedeemForm::create($this->container);
    $form = $form_object->buildForm([], new FormState());
    $buttons = array_values(array_filter(array_keys($form['actions']), static fn (string $key): bool => str_starts_with($key, 'redeem_')));
    $this->assertSame(['redeem_' . $good->id(), 'redeem_' . $expensive->id()], $buttons);
    $this->assertTrue($form['actions']['redeem_' . $expensive->id()]['#disabled']);

    $this->redeem($good);
    $this->assertSame(200, $this->balance());
    $redemptions = $this->redemptions();
    $this->assertCount(1, $redemptions);
    $this->assertSame('pending', current($redemptions)->get('status')->value);
    $mails = $this->mails('redemption_created');
    $this->assertCount(1, $mails);
    $this->assertNotSame(self::TEAMER_MAIL, $mails[0]['to']);

    $this->container->get('messenger')->deleteAll();
    $this->redeem($good);
    $errors = implode(' ', array_map('strval', $this->container->get('messenger')->messagesByType('error')));
    $this->assertStringContainsString('bereits offen', $errors);
    $this->assertCount(1, $this->redemptions());
    $this->assertSame(200, $this->balance());

    // Rueckbuchungs-Anfrage (den Knopf gibt es erst nach 2 Tagen).
    $redemption = current($this->redemptions());
    ChallengeTeamerController::create($this->container)->reversalRequest($redemption);
    $this->assertCount(1, $this->mails('redemption_reversal_requested'));
    $build = ChallengeTeamerController::create($this->container)->redeem();
    $this->assertStringContainsString('200', (string) $build['content']['balance']['#value']);
    $this->assertCount(1, $build['content']['pending']['#rows']);
  }

  /**
   * Abschnitt 9: Admin bearbeitet Einloesungen.
   */
  public function testAbschnitt09AdminEinloesungen(): void {
    $first = $this->createReward('Gutschein', 100);
    $second = $this->createReward('Shirt', 50);
    $this->grant(300);
    $this->redeem($first);
    $this->redeem($second);
    [$approved, $rejected] = array_values($this->redemptions());
    $this->assertSame(150, $this->balance());

    // Offene Einloesungen lassen sich nicht loeschen.
    $this->actAs($this->admin);
    $state = $this->deleteRedemption($approved);
    $this->assertNotSame([], $state->getErrors());
    $this->assertCount(2, $this->redemptions());

    $this->resolve(RedemptionApproveForm::class, $approved);
    $this->resolve(RedemptionApproveForm::class, $approved);
    $this->resolve(RedemptionRejectForm::class, $rejected);
    $this->resolve(RedemptionRejectForm::class, $rejected);
    $storage = $this->container->get('entity_type.manager')->getStorage('team_redemption');
    $this->assertSame('approved', $storage->loadUnchanged($approved->id())->get('status')->value);
    $this->assertSame('rejected', $storage->loadUnchanged($rejected->id())->get('status')->value);
    $this->assertSame(200, $this->balance(), 'Genau eine Rueckbuchung.');
    $this->assertCount(1, $this->mails('redemption_approved'));
    $this->assertCount(1, $this->mails('redemption_rejected'));

    // Erledigte Einloesungen loeschen: die Buchungen bleiben.
    $bookings = $this->bookingCount();
    $state = $this->deleteRedemption($storage->loadUnchanged($approved->id()));
    $this->assertSame([], $state->getErrors());
    $this->assertCount(1, $this->redemptions());
    $this->assertSame($bookings, $this->bookingCount());
    $this->assertSame(200, $this->balance());
  }

  /**
   * Abschnitt 10: Die Rangliste zaehlt nur Verdienst.
   */
  public function testAbschnitt10Leaderboard(): void {
    $challenge = $this->createChallenge();
    $this->approve($this->submitAsTeamer($challenge, $this->createImage('a.png', 'a')));
    $reward = $this->createReward('Gutschein', 100);
    $this->redeem($reward);
    $board = $this->container->get('aeo_challenges.leaderboard_service');
    $this->assertSame(100, $this->balance());
    $this->assertSame(200, $board->getLeaderboard()[0]['credits']);
    $this->assertSame(200, $board->getWeeklyLeaderboard()[0]['credits']);
    $this->assertSame(1, $board->getLeaderboard()[0]['contributions']);
    $this->assertSame(200, $board->getUserWeeklyProgress((int) $this->teamer->id())['this_week']);

    // Der Verfall nach 730 Tagen leert das Guthaben, nicht den Verdienst.
    $this->container->get('aeo_challenges.credit_service')->expireCredits(time() + 731 * 86400);
    $this->assertSame(0, $this->balance());
    $this->assertSame(200, $board->getLeaderboard()[0]['credits']);
    $this->actAs($this->teamer);
    $this->assertNotEmpty(ChallengeAdminController::create($this->container)->leaderboard());
  }

  /**
   * Abschnitt 11: Storno bis 0, Loeschfrist und DSGVO-Statusliste.
   */
  public function testAbschnitt11Abschluss(): void {
    $node = Node::create([
      'type' => 'blog',
      'title' => 'Fangbericht',
      'uid' => $this->teamer->id(),
      'status' => 1,
    ]);
    $node->save();
    $earned = $this->balance();
    $this->assertGreaterThan(0, $earned);
    $this->redeem($this->createReward('Gutschein', $earned - 10));
    $this->assertSame(10, $this->balance());
    $node->delete();
    $this->assertSame(0, $this->balance(), 'Storno nur bis 0.');

    // Anmeldungen werden erst 30 Tage nach der Bearbeitung geloescht.
    $this->submitRegistration();
    $this->actAs($this->admin);
    $zone = new \DateTimeZone('Europe/Vienna');
    $this->assertSame(0, $this->store->purgeExpired(new \DateTimeImmutable('+60 days', $zone)), 'Offen bleibt.');
    $this->toggleRegistration();
    $this->assertSame(0, $this->store->purgeExpired(new \DateTimeImmutable('+29 days', $zone)));
    $this->assertCount(1, $this->store->getEntries());
    $this->assertSame(1, $this->store->purgeExpired(new \DateTimeImmutable('+31 days', $zone)));
    $this->assertSame([], $this->store->getEntries());

    // Offene DSGVO-Anfragen stehen im Cockpit, erledigte nicht.
    $this->assertSame(['requested', 'building', 'reviewing'], GdprCenterController::OPEN_STATUSES);
    $storage = $this->container->get('entity_type.manager')->getStorage('gdpr_task');
    foreach ([...GdprCenterController::OPEN_STATUSES, 'processed', 'closed'] as $status) {
      $storage->create([
        'type' => 'gdpr_sar',
        'user_id' => $this->teamer->id(),
        'status' => $status,
      ])->save();
    }
    $overview = GdprCenterController::create($this->container)->overview();
    $this->assertCount(3, $overview['tasks']['#rows']);
  }

  /**
   * Regel "bis 0" gilt auch fuer Social-Einreichungen (R21 Folge-Entscheidung).
   *
   * ContributionService::revoke() begrenzt den Storno fuer ALLE Quellen auf
   * das aktuelle Guthaben: Saldo faellt nie negativ.
   */
  public function testAbschnitt11bSocialStornoNachAdminLoeschung(): void {
    $challenge = $this->createChallenge();
    $submission = $this->submitAsTeamer($challenge, $this->createImage('a.png', 'a'));
    $this->approve($submission);
    $this->redeem($this->createReward('Gutschein', 150));
    $this->assertSame(50, $this->balance());

    $this->actAs($this->admin);
    $this->runForm(SocialSubmissionAdminDeleteForm::create($this->container), [], $this->reload($submission));
    $this->assertSame([], $this->submissions());
    $this->assertSame(0, $this->balance(), 'Saldo bleibt bei 0, nie negativ.');
    $this->assertSame(0, $this->orphanUsage());
  }

  /**
   * Die Teamer-Seiten und das Loeschen einer eigenen offenen Einreichung.
   */
  public function testTeamerSeitenUndEigeneLoeschung(): void {
    $challenge = $this->createChallenge();
    $image = $this->createImage('a.png', 'a');
    $submission = $this->submitAsTeamer($challenge, $image);
    $this->grant(120);

    $controller = ChallengeTeamerController::create($this->container);
    $rows = $controller->challenges()['content']['table']['#rows'];
    $this->assertSame('Herbstfang', (string) $rows[0][0]['data']);
    $renderer = $this->container->get('renderer');
    foreach ([
      $controller->credits(),
      $controller->mySubmissions(),
      RulesController::create($this->container)->rules(),
      RulesController::create($this->container)->catalog(),
    ] as $build) {
      $this->assertNotSame('', trim((string) $renderer->renderRoot($build)));
    }

    $uri = $image->getFileUri();
    $this->runForm(SocialSubmissionTeamerDeleteForm::create($this->container), [], (int) $submission->id());
    $this->assertSame([], $this->submissions());
    $this->assertFileDoesNotExist($uri);
    $this->assertSame(0, $this->orphanUsage());
    $this->assertSame(120, $this->balance());
  }

  /**
   * Termine: anlegen, ansehen, zu- und absagen, Rechte.
   */
  public function testTeamerTermine(): void {
    $this->actAs($this->teamer);
    $form_object = $this->container->get('entity_type.manager')->getFormObject('teamer_termin', 'add');
    $form_object->setEntity(TeamerTermin::create(['uid' => $this->teamer->id()]));
    $state = (new FormState())->setValues([
      'title' => [['value' => 'Saisonstart']],
      'datum' => [['value' => ['date' => date('Y-m-d', strtotime('+10 days')), 'time' => '18:00:00']]],
      'typ' => 'event',
      'op' => 'Save',
    ]);
    $this->container->get('form_builder')->submitForm($form_object, $state);
    $this->assertSame([], $state->getErrors());
    $storage = $this->container->get('entity_type.manager')->getStorage('teamer_termin');
    $termine = $storage->loadMultiple();
    $this->assertCount(1, $termine);
    $termin = current($termine);

    $month = TeamerTerminController::create($this->container)->monatsansicht();
    $this->assertSame('teamer_termine_monat', $month['#theme']);
    $block = $this->container->get('plugin.manager.block')->createInstance('next_termine_block');
    $build = $block->build();
    $this->assertStringContainsString('Saisonstart', (string) $this->container->get('renderer')->renderRoot($build));

    foreach ([TRUE, FALSE] as $registered) {
      $token = $this->container->get('csrf_token')->get('aeo_teamer_terms.anmelden:' . $termin->id());
      $request = Request::create('/teamer/termine/' . $termin->id() . '/anmelden?token=' . $token, 'POST');
      TeamerTerminController::create($this->container)->toggleAnmeldung($storage->loadUnchanged($termin->id()), $request);
      $this->assertSame($registered, $storage->loadUnchanged($termin->id())->hasTeilnehmer((int) $this->teamer->id()));
    }

    $other = User::create(['name' => 'zweiter', 'status' => 1, 'roles' => ['content_editor']]);
    $other->save();
    foreach (['update', 'delete'] as $operation) {
      $this->assertTrue($termin->access($operation, $this->teamer), $operation);
      $this->assertFalse($termin->access($operation, $other), $operation);
      $this->assertTrue($termin->access($operation, $this->admin), $operation);
    }
  }

  /**
   * Die ganze Reise am Stueck, ohne Zustand von Hand anzulegen.
   */
  public function testReiseInEinemFluss(): void {
    $this->assertSame(303, $this->submitRegistration());
    $this->actAs($this->admin);
    $this->toggleRegistration();
    $this->assertAccess('aeo_challenges.social_submit', [], $this->teamer, TRUE);

    $challenge = $this->createChallenge();
    $reward = $this->createReward('Gutschein', 150);
    $submission = $this->submitAsTeamer($challenge, $this->createImage('a.png', 'a'));
    $this->requestRevision($submission, 'Anderes Foto, bitte.');
    $this->revise($submission, $this->createImage('b.png', 'b'));
    $this->approve($submission);
    $this->assertSame(200, $this->balance());

    $this->redeem($reward);
    $this->actAs($this->admin);
    $this->resolve(RedemptionApproveForm::class, current($this->redemptions()));
    $this->assertSame(50, $this->balance());
    $this->assertSame(200, $this->container->get('aeo_challenges.leaderboard_service')->getLeaderboard()[0]['credits']);
    $this->assertSame(0, $this->orphanUsage());

    $keys = array_column($this->mails(), 'key');
    $this->assertSame([
      'new_registration',
      'social_submission_created',
      'social_submission_rejected',
      'social_submission_revised',
      'social_submission_approved',
      'redemption_created',
      'redemption_approved',
    ], $keys);
  }

  /**
   * Legt eine Rolle mit den Rechten aus config/sync an.
   */
  private function createSyncedRole(string $id): void {
    $config = Yaml::decode((string) file_get_contents(DRUPAL_ROOT . '/../config/sync/user.role.' . $id . '.yml'));
    $known = array_keys($this->container->get('user.permissions')->getPermissions());
    $role = Role::create(['id' => $id, 'label' => $id]);
    foreach (array_intersect($config['permissions'], $known) as $permission) {
      $role->grantPermission($permission);
    }
    $role->save();
  }

  /**
   * Setzt das angemeldete Konto.
   */
  private function actAs(UserInterface $account): void {
    $this->container->get('current_user')->setAccount($account);
  }

  /**
   * Prueft den Routen-Zugriff eines Kontos.
   */
  private function assertAccess(string $route, array $parameters, UserInterface $account, bool $expected): void {
    $allowed = $this->container->get('access_manager')->checkNamedRoute($route, $parameters, $account);
    $this->assertSame($expected, $allowed, $route . ' fuer ' . $account->getAccountName());
  }

  /**
   * Baut, prueft und sendet ein Formular.
   */
  private function runForm(FormInterface $form_object, array $values, mixed ...$args): FormState {
    $form_state = new FormState();
    $form = $form_object->buildForm([], $form_state, ...$args);
    $form_state->setValues($values);
    $form_object->validateForm($form, $form_state);
    if ($form_state->getErrors() === []) {
      $form_object->submitForm($form, $form_state);
    }
    return $form_state;
  }

  /**
   * Schickt die oeffentliche Anmeldung ab und liefert den HTTP-Status.
   */
  private function submitRegistration(array $override = []): int {
    $request = Request::create('/teamer-anmeldung/submit', 'POST', $override + [
      'name' => 'Tina Teamer',
      'email' => self::TEAMER_MAIL,
      'consent' => '1',
    ], ['teamer_form' => '1'], [], ['CONTENT_TYPE' => 'application/x-www-form-urlencoded']);
    return TeamerSubmitController::create($this->container)->submit($request)->getStatusCode();
  }

  /**
   * Klickt den Status-Knopf der ersten Anmeldung.
   */
  private function toggleRegistration(): void {
    $form_object = TeamerDataTableForm::create($this->container);
    $form_state = new FormState();
    $form = $form_object->buildForm([], $form_state);
    $button = $form['table'][0]['action'];
    $form_state->setTriggeringElement($button);
    $form_state->setUserInput([$button['#name'] => $button['#value']]);
    $form_object->validateForm($form, $form_state);
    $this->assertSame([], $form_state->getErrors());
    $form_object->submitForm($form, $form_state);
  }

  /**
   * Legt eine laufende Challenge an.
   */
  private function createChallenge(): TeamChallenge {
    $challenge = TeamChallenge::create([
      'title' => 'Herbstfang',
      'target' => 50,
      'credits_per_unit' => 200,
      'status' => 'active',
      'start_date' => date('Y-m-d', strtotime('-5 days')),
      'end_date' => date('Y-m-d', strtotime('+5 days')),
    ]);
    $challenge->save();
    return $challenge;
  }

  /**
   * Legt eine Belohnung an.
   */
  private function createReward(string $name, int $cost, array $values = []): TeamReward {
    $reward = TeamReward::create($values + ['name' => $name, 'credits_cost' => $cost]);
    $reward->save();
    return $reward;
  }

  /**
   * Legt eine temporaere Datei an, wie nach einem Upload.
   */
  private function createFile(string $name, string $content): FileInterface {
    $directory = 'private://social-submissions';
    $this->container->get('file_system')->prepareDirectory($directory, 1);
    $uri = $directory . '/' . $name;
    file_put_contents($uri, $content);
    $file = File::create([
      'uri' => $uri,
      'filename' => $name,
      'uid' => $this->teamer->id(),
      'status' => 0,
    ]);
    $file->save();
    return $file;
  }

  /**
   * Ein echtes 1x1-PNG, der Zusatz macht den Inhalt eindeutig.
   */
  private function createImage(string $name, string $marker): FileInterface {
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
    return $this->createFile($name, $png . $marker);
  }

  /**
   * Ein minimales MP4 mit lesbarer Dauer.
   */
  private function createVideo(string $name, int $seconds): FileInterface {
    $ftyp = pack('N', 24) . 'ftypisom' . pack('N', 512) . 'isommp42';
    $mvhd = pack('N', 108) . 'mvhd' . pack('NNNNN', 0, 0, 0, 1000, $seconds * 1000) . str_repeat("\0", 80);
    return $this->createFile($name, $ftyp . pack('N', 116) . 'moov' . $mvhd);
  }

  /**
   * Sendet das Einreichungs-Formular ab.
   */
  private function submitSocial(TeamChallenge $challenge, array $images = [], ?FileInterface $video = NULL): FormState {
    return $this->runForm(SocialSubmissionForm::create($this->container), [
      'challenge_id' => (int) $challenge->id(),
      'submission_type' => $video === NULL ? 'social_post' : 'video',
      'text' => 'Mein Fang',
      'images' => array_map(static fn (FileInterface $file): int => (int) $file->id(), $images),
      'video' => $video === NULL ? [] : [(int) $video->id()],
    ]);
  }

  /**
   * Reicht als Teamer ein Bild ein und liefert die neue Einreichung.
   */
  private function submitAsTeamer(TeamChallenge $challenge, FileInterface $image): TeamSocialSubmission {
    $this->actAs($this->teamer);
    $known = array_keys($this->submissions());
    $this->assertSame([], $this->submitSocial($challenge, images: [$image])->getErrors());
    $new = array_diff_key($this->submissions(), array_flip($known));
    $this->assertCount(1, $new);
    return current($new);
  }

  /**
   * Admin lehnt mit Grund ab.
   */
  private function requestRevision(TeamSocialSubmission $submission, string $reason): void {
    $this->actAs($this->admin);
    $this->runForm(SocialSubmissionRejectForm::create($this->container), ['reason' => $reason], $this->reload($submission));
  }

  /**
   * Teamer bessert mit neuem Bild nach.
   */
  private function revise(TeamSocialSubmission $submission, FileInterface $image): void {
    $this->actAs($this->teamer);
    $state = $this->runForm(SocialSubmissionTeamerEditForm::create($this->container), [
      'submission_type' => 'social_post',
      'text' => 'Nachgebessert',
      'images' => [(int) $image->id()],
      'video' => [],
    ], (int) $submission->id());
    $this->assertSame([], $state->getErrors());
  }

  /**
   * Admin gibt eine Einreichung frei.
   */
  private function approve(TeamSocialSubmission $submission): void {
    $this->actAs($this->admin);
    $this->runForm(SocialSubmissionApproveForm::create($this->container), [], $this->reload($submission));
  }

  /**
   * Teamer klickt den Einloese-Knopf einer Belohnung.
   */
  private function redeem(TeamReward $reward): void {
    $this->actAs($this->teamer);
    $form_object = RewardRedeemForm::create($this->container);
    $form_state = new FormState();
    $form = $form_object->buildForm([], $form_state);
    $button = $form['actions']['redeem_' . $reward->id()];
    $form_state->setTriggeringElement($button);
    $form_state->setUserInput([$button['#name'] => (string) $button['#value']]);
    $form_object->validateForm($form, $form_state);
    $this->assertSame([], $form_state->getErrors());
    $form_object->submitForm($form, $form_state);
  }

  /**
   * Admin bestaetigt oder lehnt eine Einloesung ab.
   *
   * @param class-string $class
   *   Die Formularklasse.
   * @param \Drupal\aeo_challenges\Entity\TeamRedemption $redemption
   *   Die Einloesung.
   */
  private function resolve(string $class, TeamRedemption $redemption): void {
    $form_object = $class::create($this->container)->forRedemption((int) $redemption->id());
    $form_state = new FormState();
    $form = $form_object->buildForm([], $form_state);
    $form_state->setValues(['redemption_id' => (int) $redemption->id()]);
    $form_object->submitForm($form, $form_state);
  }

  /**
   * Sendet das Loesch-Formular einer Einloesung ab.
   */
  private function deleteRedemption(TeamRedemption $redemption): FormState {
    $form_object = $this->container->get('entity_type.manager')->getFormObject('team_redemption', 'delete');
    $form_object->setEntity($redemption);
    $form_state = (new FormState())->setValues([]);
    $this->container->get('form_builder')->submitForm($form_object, $form_state);
    return $form_state;
  }

  /**
   * Bucht Credits gut.
   */
  private function grant(int $amount): void {
    $this->container->get('aeo_challenges.credit_service')
      ->addCredits((int) $this->teamer->id(), 0, $amount, 'Test');
  }

  /**
   * Guthaben des Teamers.
   */
  private function balance(): int {
    return $this->container->get('aeo_challenges.credit_service')->getBalance((int) $this->teamer->id());
  }

  /**
   * Anzahl aller Buchungen.
   */
  private function bookingCount(): int {
    return (int) $this->container->get('database')->select('team_credit', 'c')
      ->countQuery()->execute()->fetchField();
  }

  /**
   * Alle Einreichungen, frisch geladen.
   */
  private function submissions(): array {
    $storage = $this->container->get('entity_type.manager')->getStorage('team_social_submission');
    $storage->resetCache();
    return $storage->loadMultiple();
  }

  /**
   * Die einzige Einreichung.
   */
  private function onlySubmission(): TeamSocialSubmission {
    $submissions = $this->submissions();
    $this->assertCount(1, $submissions);
    return current($submissions);
  }

  /**
   * Laedt eine Einreichung neu.
   */
  private function reload(TeamSocialSubmission $submission): TeamSocialSubmission {
    return $this->container->get('entity_type.manager')
      ->getStorage('team_social_submission')
      ->loadUnchanged($submission->id());
  }

  /**
   * Alle Einloesungen, frisch geladen.
   */
  private function redemptions(): array {
    $storage = $this->container->get('entity_type.manager')->getStorage('team_redemption');
    $storage->resetCache();
    return $storage->loadMultiple();
  }

  /**
   * Zaehlt file_usage-Zeilen ohne Datei oder ohne Einreichung.
   */
  private function orphanUsage(): int {
    $rows = $this->container->get('database')->select('file_usage', 'u')
      ->fields('u', ['fid', 'id', 'type'])
      ->execute()->fetchAll();
    $submissions = $this->submissions();
    $orphans = 0;
    foreach ($rows as $row) {
      if (File::load($row->fid) === NULL || ($row->type === 'team_social_submission' && !isset($submissions[$row->id]))) {
        $orphans++;
      }
    }
    return $orphans;
  }

  /**
   * Gesammelte Mails, optional nach Schluessel gefiltert.
   */
  private function mails(?string $key = NULL): array {
    $this->container->get('state')->resetCache();
    $mails = $this->container->get('state')->get('system.test_mail_collector') ?: [];
    if ($key === NULL) {
      return $mails;
    }
    // Der Mail-Umbruch darf die Textpruefung nicht stoeren.
    foreach ($mails as &$mail) {
      $mail['body'] = (string) preg_replace('/\s+/', ' ', (string) $mail['body']);
    }
    unset($mail);
    return array_values(array_filter($mails, static fn (array $mail): bool => $mail['key'] === $key));
  }

}
