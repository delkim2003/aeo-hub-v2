<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_challenges\Kernel;

use Drupal\aeo_challenges\Entity\TeamChallenge;
use Drupal\aeo_challenges\Entity\TeamCredit;
use Drupal\aeo_challenges\Entity\TeamReward;
use Drupal\aeo_challenges\Entity\TeamSocialSubmission;
use Drupal\aeo_challenges\Form\RewardRedeemForm;
use Drupal\aeo_challenges\Form\SocialSubmissionApproveForm;
use Drupal\Component\Utility\Crypt;
use Drupal\Core\Form\EnforcedResponseException;
use Drupal\Core\Form\FormState;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\file\Entity\File;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\user\Entity\Role;
use Drupal\user\Entity\User;
use Drupal\user\UserInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Fix-Paket 3: Ablaufdatum, veraltete Klicks, Fristen und Aufbewahrung.
 *
 * @group aeo_challenges
 */
final class FixPackage3KernelTest extends KernelTestBase {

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
   * Ein Konto mit Admin-Recht fuer die Challenges.
   */
  private UserInterface $admin;

  /**
   * Ein normales Teamer-Konto.
   */
  private UserInterface $teamer;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    foreach ([
      'user', 'node', 'file', 'team_challenge', 'team_reward', 'team_credit',
      'team_contribution', 'team_redemption', 'team_social_submission',
    ] as $entity_type) {
      $this->installEntitySchema($entity_type);
    }
    $this->installSchema('dblog', ['watchdog']);
    $this->installSchema('user', ['users_data']);
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('node', ['node_access']);
    $this->installSchema('aeo_challenges', ['team_submission_file_hash']);
    $this->installConfig(['system', 'user', 'filter', 'aeo_challenges']);
    NodeType::create(['type' => 'blog', 'name' => 'Blog'])->save();

    User::create(['name' => 'root', 'status' => 1])->save();
    Role::create(['id' => 'challenge_admin', 'label' => 'Admin'])
      ->grantPermission('administer team challenges')
      ->save();
    $this->admin = User::create(['name' => 'admin_a', 'status' => 1, 'roles' => ['challenge_admin']]);
    $this->admin->save();
    $this->teamer = User::create(['name' => 'teamer_a', 'status' => 1]);
    $this->teamer->save();
  }

  /**
   * Handbuchung ohne Ablaufdatum: 24 Monate Laufzeit, Cron laesst sie stehen.
   */
  public function testManualCreditWithoutExpirySurvivesCron(): void {
    $this->container->get('current_user')->setAccount($this->admin);
    $credit = TeamCredit::create([]);
    $form = $this->container->get('entity.form_builder')->getForm($credit, 'add');
    $this->assertStringContainsString('24 Monate', (string) $form['group_settings']['expires_hint']['#markup']);

    $errors = $this->post(
      fn () => $this->container->get('entity.form_builder')->getForm(TeamCredit::create([]), 'add'),
      $form['form_id']['#value'],
      [
        'user_id' => [['target_id' => 'teamer_a (' . $this->teamer->id() . ')']],
        'amount' => [['value' => '150']],
        'source' => [['value' => 'admin:manual']],
        'expires_at' => [['value' => ['date' => '', 'time' => '']]],
        'op' => 'Save',
      ],
      $form['#token'],
    );
    $this->assertNull($errors, 'Das Formular wurde abgesendet.');

    $credits = $this->container->get('entity_type.manager')->getStorage('team_credit')->loadMultiple();
    $this->assertCount(1, $credits);
    $saved = reset($credits);
    $this->assertSame(
      (int) $saved->get('created')->value + 24 * 30 * 86400,
      (int) $saved->get('expires_at')->value,
    );

    aeo_challenges_cron();
    $this->assertSame(150, $this->balance());
  }

  /**
   * Ein veralteter Klick loest keine andere Praemie aus.
   */
  public function testStaleRedeemClickChangesNothing(): void {
    $this->container->get('aeo_challenges.credit_service')->addCredits((int) $this->teamer->id(), 0, 500, 'test');
    $first = TeamReward::create(['name' => 'Erste', 'credits_cost' => 100]);
    $first->save();
    $second = TeamReward::create(['name' => 'Zweite', 'credits_cost' => 200]);
    $second->save();
    $this->container->get('current_user')->setAccount($this->teamer);
    $build = fn () => $this->container->get('form_builder')->getForm(RewardRedeemForm::class);
    $name = 'redeem_' . $second->id();
    $label = 'Zweite einlösen';

    // Alter Button-Name, unbekannte Praemie und geaenderte Beschriftung.
    foreach ([['reward_id', $label], ['redeem_999', $label], [$name, 'Alt einlösen']] as [$button, $value]) {
      $errors = $this->post($build, 'aeo_reward_redeem', [$button => $value]);
      $this->assertContains('Seite veraltet, bitte neu laden.', array_map('strval', $errors ?? []), $button);
      $this->assertSame(500, $this->balance(), $button);
    }
    $storage = $this->container->get('entity_type.manager')->getStorage('team_redemption');
    $this->assertCount(0, $storage->loadMultiple());

    $this->assertNull($this->post($build, 'aeo_reward_redeem', [$name => $label]));
    $redemptions = $storage->loadMultiple();
    $this->assertCount(1, $redemptions);
    $this->assertSame((int) $second->id(), (int) reset($redemptions)->get('reward_id')->target_id);
    $this->assertSame(300, $this->balance());
  }

  /**
   * Blog und Social liefern im gleichen Fall die gleiche Buchung.
   *
   * @dataProvider windowCases
   */
  public function testBlogAndSocialShareTheWindow(int $end_offset, string $submitted, int $expected): void {
    $end = $this->day($end_offset . ' days');
    $start = $this->day(($end_offset - 10) . ' days');
    $at = match ($submitted) {
      'last_second' => $this->timestamp($end . ' 23:59:59'),
      'last_day' => $this->timestamp($end . ' 12:00:00'),
      'after_end' => $this->timestamp($end . ' 23:59:59') + 1,
      'before_start' => $this->timestamp($start . ' 00:00:00') - 1,
    };
    foreach (['blog', 'social'] as $channel) {
      $challenge = TeamChallenge::create([
        'title' => $channel,
        'status' => 'active',
        'start_date' => $start,
        'end_date' => $end,
        'target' => 100,
        'credits_per_unit' => 70,
      ]);
      $challenge->save();
      $before = $this->balance();
      $channel === 'blog' ? $this->publishBlog($challenge, $at) : $this->approveSocial($challenge, $at);
      $this->assertSame($expected, $this->balance() - $before, $channel);
    }
  }

  /**
   * Die Fristfaelle: Ende relativ zu heute, Einreichzeit, erwartete Credits.
   */
  public static function windowCases(): array {
    return [
      'letzter Tag zaehlt' => [0, 'last_day', 70],
      'letzte Sekunde zaehlt' => [-1, 'last_second', 70],
      'Freigabe am Tag 14' => [-14, 'last_day', 70],
      'Freigabe nach 14 Tagen' => [-15, 'last_day', 0],
      'Einreichung nach Ende' => [-2, 'after_end', 0],
      'Einreichung vor Start' => [-2, 'before_start', 0],
    ];
  }

  /**
   * Das Speichern durch den Autor setzt submitted_at genau einmal.
   */
  public function testAuthorSaveSetsSubmittedAt(): void {
    $this->container->get('current_user')->setAccount($this->admin);
    $node = Node::create(['type' => 'blog', 'title' => 'Fremd', 'uid' => $this->teamer->id(), 'status' => 0]);
    $node->save();
    $this->assertTrue($node->get('submitted_at')->isEmpty(), 'Speichern durch andere zaehlt nicht.');

    $this->container->get('current_user')->setAccount($this->teamer);
    $node->save();
    $first = (int) $node->get('submitted_at')->value;
    $this->assertGreaterThan(0, $first);
    $node->set('submitted_at', $first - 500)->save();
    $node->save();
    $this->assertSame($first - 500, (int) $node->get('submitted_at')->value);
  }

  /**
   * Update 8022 legt die Spalten an.
   */
  public function testUpdate8022InstallsSubmittedAt(): void {
    $manager = \Drupal::entityDefinitionUpdateManager();
    $definition = $manager->getFieldStorageDefinition('submitted_at', 'node');
    if ($definition !== NULL) {
      $manager->uninstallFieldStorageDefinition($definition);
    }
    $schema = \Drupal::database()->schema();
    $this->assertFalse($schema->fieldExists('node_field_data', 'submitted_at'));

    require_once __DIR__ . '/../../../aeo_challenges.install';
    $sandbox = [];
    aeo_challenges_update_8022($sandbox);
    $this->assertTrue($schema->fieldExists('node_field_data', 'submitted_at'));
    $this->assertTrue($schema->fieldExists('node_field_revision', 'submitted_at'));
  }

  /**
   * Die Aufbewahrungs-Loeschung entfernt Daten, aber keine Buchung.
   */
  public function testRetentionPurgeKeepsCredits(): void {
    $challenge = TeamChallenge::create([
      'title' => 'Alt',
      'status' => 'active',
      'target' => 100,
      'credits_per_unit' => 70,
    ]);
    $challenge->save();
    file_put_contents('public://alt.jpg', 'x');
    $file = File::create(['uri' => 'public://alt.jpg', 'status' => 1]);
    $file->save();
    $submission = $this->approveSocial($challenge, time(), [(int) $file->id()]);
    $this->container->get('database')->insert('team_submission_file_hash')
      ->fields(['submission_id', 'user_id', 'file_hash', 'created'])
      ->values([(int) $submission->id(), (int) $this->teamer->id(), 'abc', time()])
      ->execute();
    $storage = $this->container->get('entity_type.manager')->getStorage('team_social_submission');

    $challenge = TeamChallenge::load($challenge->id());
    $challenge->set('status', 'completed')->set('completed_at', time() - 179 * 86400)->save();
    aeo_challenges_purge_expired_social_submissions();
    $this->assertNotNull($storage->loadUnchanged($submission->id()));
    $at_179 = $this->balance();
    $this->assertSame(70, $at_179);

    $challenge->set('completed_at', time() - 181 * 86400)->save();
    aeo_challenges_purge_expired_social_submissions();
    $this->assertNull($storage->loadUnchanged($submission->id()));
    $this->assertNull($this->container->get('entity_type.manager')->getStorage('file')->loadUnchanged($file->id()));
    $hashes = $this->container->get('database')->select('team_submission_file_hash', 'h')->countQuery()->execute()->fetchField();
    $this->assertSame(0, (int) $hashes);
    $this->assertSame($at_179, $this->balance());
  }

  /**
   * Fristen fuer Einreichungen ohne abgeschlossene Challenge (N4).
   *
   * @param string|null $case
   *   'none' (ID 0), 'null' (ohne Wert), 'deleted' oder 'open'.
   * @param int|null $end_offset
   *   Enddatum relativ zu heute, NULL ohne Enddatum.
   * @param int $age
   *   Alter der Einreichung in Tagen.
   * @param bool $purged
   *   Ob die Einreichung geloescht wird.
   *
   * @dataProvider openRetentionCases
   */
  public function testRetentionWithoutCompletedChallenge(?string $case, ?int $end_offset, int $age, bool $purged): void {
    $challenge = TeamChallenge::create([
      'title' => 'Offen',
      'status' => 'active',
      'target' => 100,
      'credits_per_unit' => 70,
    ]);
    $challenge->save();
    $without = $case === 'none' || $case === 'null';
    $submitted = time() - $age * 86400;
    $uri = 'public://offen.jpg';
    file_put_contents($uri, 'x');
    $file = File::create(['uri' => $uri, 'status' => 1]);
    $file->save();
    $submission = TeamSocialSubmission::create([
      'challenge_id' => $without ? 0 : $challenge->id(),
      'user_id' => $this->teamer->id(),
      'text' => 'Social',
      'status' => 'pending',
      'created' => $submitted,
      'images' => [(int) $file->id()],
    ]);
    $submission->save();
    $this->approve($submission);
    $balance = $this->balance();
    $this->assertGreaterThan(0, $balance);
    // Erst nach der Freigabe, sonst bucht sie nach Fristende nichts.
    if ($end_offset !== NULL) {
      $challenge = TeamChallenge::load($challenge->id());
      $challenge->set('end_date', $this->day($end_offset . ' days'))->save();
    }
    $storage = $this->container->get('entity_type.manager')->getStorage('team_social_submission');
    if ($case === 'null') {
      $storage->loadUnchanged($submission->id())->set('challenge_id', NULL)->save();
    }
    if ($case === 'deleted') {
      $challenge->delete();
    }

    // Wie im Cron: ohne Konto, die User-Isolation darf nicht greifen.
    $this->container->get('current_user')->setAccount(new AnonymousUserSession());
    aeo_challenges_purge_expired_social_submissions();

    $this->assertSame($purged, $storage->loadUnchanged($submission->id()) === NULL);
    $files = $this->container->get('entity_type.manager')->getStorage('file');
    $this->assertSame($purged, $files->loadUnchanged($file->id()) === NULL);
    $this->assertSame($balance, $this->balance());
  }

  /**
   * Faelle: Art, Enddatum relativ zu heute, Alter in Tagen, geloescht.
   */
  public static function openRetentionCases(): array {
    return [
      'ohne Challenge, 366 Tage' => ['none', NULL, 366, TRUE],
      'ohne Challenge, 100 Tage' => ['none', NULL, 100, FALSE],
      'ohne Challenge, 364 Tage' => ['none', NULL, 364, FALSE],
      'ohne Wert, 366 Tage' => ['null', NULL, 366, TRUE],
      'geloeschte Challenge, 366 Tage' => ['deleted', NULL, 366, TRUE],
      'geloeschte Challenge, 100 Tage' => ['deleted', NULL, 100, FALSE],
      'ohne Enddatum, 366 Tage' => ['open', NULL, 366, TRUE],
      'ohne Enddatum, 100 Tage' => ['open', NULL, 100, FALSE],
      'Ende vor 181 Tagen' => ['open', -181, 200, TRUE],
      'Ende vor 179 Tagen, alte Einreichung' => ['open', -179, 400, FALSE],
      'Ende in der Zukunft, alte Einreichung' => ['open', 10, 400, FALSE],
    ];
  }

  /**
   * Die manuelle Loeschung storniert weiterhin.
   */
  public function testManualDeleteStillRevokes(): void {
    $challenge = TeamChallenge::create([
      'title' => 'Neu',
      'status' => 'active',
      'target' => 100,
      'credits_per_unit' => 70,
    ]);
    $challenge->save();
    $submission = $this->approveSocial($challenge, time());
    $this->assertSame(70, $this->balance());

    TeamSocialSubmission::load($submission->id())->delete();
    $this->assertSame(0, $this->balance());
  }

  /**
   * Sendet einen echten POST (ohne setProgrammed) an ein Formular.
   *
   * @return array<mixed>|null
   *   Die Fehler, oder NULL wenn das Formular abgesendet und umgeleitet hat.
   */
  private function post(callable $build, string $form_id, array $values, ?string $token = NULL): ?array {
    $messenger = $this->container->get('messenger');
    $messenger->deleteAll();
    $stack = $this->container->get('request_stack');
    // Ohne gestartete Session ginge der CSRF-Seed des Tokens verloren.
    $stack->getSession()->start();
    $request = Request::create('/', 'POST', $values + [
      'form_id' => $form_id,
      'form_token' => $this->container->get('csrf_token')->get($token ?? 'form_token_placeholder_' . Crypt::hashBase64($form_id)),
    ]);
    $request->setSession($stack->getSession());
    $stack->push($request);
    try {
      $build();
      return $messenger->messagesByType('error');
    }
    catch (EnforcedResponseException) {
      return NULL;
    }
    finally {
      $stack->pop();
      // Jeder Request beginnt ohne die Fehler des vorigen.
      (new FormState())->clearErrors();
    }
  }

  /**
   * Veroeffentlicht einen Blog-Beitrag mit fester Einreichzeit.
   */
  private function publishBlog(TeamChallenge $challenge, int $submitted): void {
    $node = Node::create([
      'type' => 'blog',
      'title' => 'Beitrag',
      'uid' => $this->teamer->id(),
      'status' => 0,
      'team_challenge_id' => $challenge->id(),
      'submitted_at' => $submitted,
    ]);
    $node->save();
    $node->setPublished()->save();
  }

  /**
   * Gibt eine Social-Einreichung mit fester Einreichzeit frei.
   *
   * @param \Drupal\aeo_challenges\Entity\TeamChallenge $challenge
   *   Die Challenge.
   * @param int $submitted
   *   Die Einreichzeit.
   * @param int[] $images
   *   Datei-IDs.
   */
  private function approveSocial(TeamChallenge $challenge, int $submitted, array $images = []): TeamSocialSubmission {
    $submission = TeamSocialSubmission::create([
      'challenge_id' => $challenge->id(),
      'user_id' => $this->teamer->id(),
      'text' => 'Social',
      'status' => 'pending',
      'created' => $submitted,
      'images' => $images,
    ]);
    $submission->save();
    $this->approve($submission);
    return $submission;
  }

  /**
   * Gibt eine vorhandene Einreichung als Admin frei.
   */
  private function approve(TeamSocialSubmission $submission): void {
    $this->container->get('current_user')->setAccount($this->admin);
    $form_object = SocialSubmissionApproveForm::create($this->container);
    $form_state = new FormState();
    $form = $form_object->buildForm([], $form_state, $submission);
    $form_object->submitForm($form, $form_state);
  }

  /**
   * Das Guthaben des Teamers.
   */
  private function balance(): int {
    return $this->container->get('aeo_challenges.credit_service')->getBalance((int) $this->teamer->id());
  }

  /**
   * Ein Datum relativ zu heute in der Site-Zeitzone.
   */
  private function day(string $modifier): string {
    return (new \DateTimeImmutable('now', $this->timezone()))->modify($modifier)->format('Y-m-d');
  }

  /**
   * Zeitstempel einer Ortszeit.
   */
  private function timestamp(string $local): int {
    return (new \DateTimeImmutable($local, $this->timezone()))->getTimestamp();
  }

  /**
   * Die Zeitzone der Website.
   */
  private function timezone(): \DateTimeZone {
    $timezone = (string) $this->config('system.date')->get('timezone.default');
    return new \DateTimeZone($timezone !== '' ? $timezone : date_default_timezone_get());
  }

}
