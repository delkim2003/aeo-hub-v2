<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_challenges\Kernel;

use Drupal\aeo_challenges\Controller\ChallengeAdminController;
use Drupal\aeo_challenges\Controller\ChallengeTeamerController;
use Drupal\aeo_challenges\Entity\TeamChallenge;
use Drupal\aeo_challenges\Entity\TeamRedemption;
use Drupal\aeo_challenges\Entity\TeamReward;
use Drupal\aeo_challenges\Entity\TeamSocialSubmission;
use Drupal\aeo_challenges\Form\SocialSubmissionForm;
use Drupal\aeo_challenges\Form\SocialSubmissionTeamerEditForm;
use Drupal\Core\Form\EnforcedResponseException;
use Drupal\Core\Form\FormState;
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
 * Teamer-Ablaeufe aus dem Audit vom 25.12.2026 (T3, T4, T5, T34, T35).
 *
 * @group aeo_challenges
 */
final class TeamerFlowKernelTest extends KernelTestBase {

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
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('file');
    $this->installEntitySchema('team_challenge');
    $this->installEntitySchema('team_reward');
    $this->installEntitySchema('team_credit');
    $this->installEntitySchema('team_contribution');
    $this->installEntitySchema('team_redemption');
    $this->installEntitySchema('team_social_submission');
    $this->installSchema('dblog', ['watchdog']);
    $this->installSchema('user', ['users_data']);
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('node', ['node_access']);
    $this->installSchema('aeo_challenges', ['team_submission_file_hash']);
    $this->installConfig(['system', 'user', 'filter']);
    NodeType::create(['type' => 'autor', 'name' => 'Autor'])->save();
    NodeType::create(['type' => 'blog', 'name' => 'Blog'])->save();

    // Konto 1 umgeht alle Rechte und taugt deshalb nicht als Testkonto.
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
   * T3: Der Klick in Zeile 2 trifft die Einloesung aus Zeile 2.
   *
   * @dataProvider redemptionActions
   */
  public function testRedemptionActionHitsClickedRow(string $action, string $expected): void {
    $reward = TeamReward::create(['name' => 'Gutschein', 'credits_cost' => 100]);
    $reward->save();
    $other = User::create(['name' => 'teamer_b', 'status' => 1]);
    $other->save();
    $first = $this->createRedemption($this->teamer, (int) $reward->id());
    $second = $this->createRedemption($other, (int) $reward->id());

    $this->container->get('current_user')->setAccount($this->admin);
    $controller = ChallengeAdminController::create($this->container);
    $form = NULL;
    foreach ($controller->redemptions()['table']['#rows'] as $row) {
      $candidate = $row[5]['data'][$action];
      if ((int) $candidate['redemption_id']['#value'] === (int) $second->id()) {
        $form = $candidate;
      }
    }
    $this->assertNotNull($form, 'Die zweite Einloesung hat ein eigenes Formular.');

    $request = Request::create('/admin/team-challenges/manage-redemptions', 'POST', [
      'form_id' => $form['form_id']['#value'],
      'form_build_id' => $form['form_build_id']['#value'],
      'form_token' => $this->container->get('csrf_token')->get($form['#token']),
      'op' => (string) $form['actions']['submit']['#value'],
    ]);
    $request->setSession($this->container->get('request_stack')->getSession());
    $this->container->get('request_stack')->push($request);
    try {
      $controller->redemptions();
      $this->fail('Das Formular wurde nicht abgesendet.');
    }
    catch (EnforcedResponseException) {
      // Der Redirect nach dem Absenden.
    }

    $storage = $this->container->get('entity_type.manager')->getStorage('team_redemption');
    $this->assertSame('pending', $storage->loadUnchanged($first->id())->get('status')->value, 'Die erste Einloesung bleibt offen.');
    $this->assertSame($expected, $storage->loadUnchanged($second->id())->get('status')->value);
  }

  /**
   * Die beiden Aktionen der Einloesungs-Liste.
   */
  public static function redemptionActions(): array {
    return [
      'Ablehnen' => ['reject', 'rejected'],
      'Bestaetigen' => ['approve', 'approved'],
    ];
  }

  /**
   * T4: Laufende Challenges mit Enddatum sind sichtbar, kuenftige nicht.
   */
  public function testChallengeListRespectsDates(): void {
    $this->createChallenge('laeuft', '-5 days', '+5 days');
    $this->createChallenge('endet heute', '-5 days', 'today');
    $this->createChallenge('nur Start', '-5 days', NULL);
    $this->createChallenge('ohne Datum', NULL, NULL);
    $this->createChallenge('kuenftig', '+10 days', '+20 days');
    $this->createChallenge('vorbei', '-20 days', '-1 day');

    $this->container->get('current_user')->setAccount($this->teamer);
    $build = ChallengeTeamerController::create($this->container)->challenges();
    $period = [];
    foreach ($build['content']['table']['#rows'] ?? [] as $row) {
      $period[(string) $row[0]['data']] = (string) $row[5]['data'];
    }

    $this->assertArrayHasKey('laeuft', $period);
    $this->assertArrayHasKey('endet heute', $period);
    $this->assertArrayHasKey('nur Start', $period);
    $this->assertArrayHasKey('ohne Datum', $period);
    $this->assertArrayNotHasKey('kuenftig', $period);
    $this->assertStringContainsString($this->day('-5 days', 'd.m.Y'), $period['nur Start']);
    $this->assertStringContainsString($this->day('+5 days', 'd.m.Y'), $period['laeuft']);
    // Beendete Challenges bleiben sichtbar, sind aber klar gekennzeichnet.
    $this->assertStringContainsString('Beendet', $period['vorbei'] ?? '');
    $this->assertSame('vorbei', array_key_last($period), 'Beendete Challenges stehen am Ende.');
  }

  /**
   * T35: Das Blog-Formular bietet nur Challenges an, die Credits bringen.
   */
  public function testBlogFormOffersOnlyRunningChallenges(): void {
    $running = $this->createChallenge('laeuft', '-5 days', 'today');
    $over = $this->createChallenge('vorbei', '-20 days', '-1 day');
    $future = $this->createChallenge('kuenftig', '+10 days', '+20 days');
    $completed = $this->createChallenge('abgeschlossen', '-5 days', '+5 days', 'completed');
    $social = $this->createChallenge('nur Social', '-5 days', '+5 days', 'active', 'social');

    $this->container->get('current_user')->setAccount($this->teamer);
    $options = $this->challengeOptions(Node::create(['type' => 'blog', 'title' => 'Neu', 'uid' => $this->teamer->id()]));
    $this->assertArrayHasKey((int) $running->id(), $options);
    foreach ([$over, $future, $completed, $social] as $challenge) {
      $this->assertArrayNotHasKey((int) $challenge->id(), $options, $challenge->label() . ' darf nicht waehlbar sein.');
    }

    // Ein Alt-Beitrag behaelt seine Challenge, aber mit klarem Hinweis: sonst
    // ginge die Zuordnung beim naechsten Speichern verloren.
    $node = Node::create([
      'type' => 'blog',
      'title' => 'Alt',
      'uid' => $this->teamer->id(),
      'status' => 0,
      'team_challenge_id' => $over->id(),
    ]);
    $node->save();
    $options = $this->challengeOptions($node);
    $this->assertStringContainsString('keine Credits', (string) ($options[(int) $over->id()] ?? ''));
  }

  /**
   * T35: Am letzten Tag gibt es Credits, danach nicht mehr.
   */
  public function testCreditsOnLastDay(): void {
    $service = $this->container->get('aeo_challenges.credit_service');
    $today = $this->createChallenge('endet heute', '-5 days', 'today');
    $over = $this->createChallenge('vorbei', '-20 days', '-1 day');
    foreach ([[$over, 0], [$today, 200]] as [$challenge, $expected]) {
      Node::create([
        'type' => 'blog',
        'title' => 'Beitrag ' . $challenge->label(),
        'uid' => $this->teamer->id(),
        'status' => 1,
        'team_challenge_id' => $challenge->id(),
      ])->save();
      $this->assertSame($expected, $service->getBalance((int) $this->teamer->id()), $challenge->label());
    }
    // Wer veroeffentlicht, erfaehrt von der ausgebliebenen Gutschrift.
    $warnings = $this->container->get('messenger')->messagesByType('warning');
    $this->assertCount(1, $warnings);
    $this->assertStringContainsString('Beitrag vorbei', (string) $warnings[0]);
  }

  /**
   * T35: Eine inzwischen beendete Challenge wird mit klarer Meldung abgelehnt.
   */
  public function testSocialFormRejectsEndedChallenge(): void {
    $over = $this->createChallenge('vorbei', '-20 days', '-1 day', 'active', 'social');
    $this->container->get('current_user')->setAccount($this->teamer);
    $form_object = SocialSubmissionForm::create($this->container);
    $form_state = new FormState();
    $form = $form_object->buildForm([], $form_state);
    $this->assertArrayNotHasKey((int) $over->id(), $form['challenge_id']['#options']);

    $form_state->setValues([
      'challenge_id' => $over->id(),
      'submission_type' => 'social_post',
      'text' => 'Mein Beitrag',
      'images' => [],
      'video' => [],
    ]);
    $form_object->validateForm($form, $form_state);
    $this->assertStringContainsString('beendet', (string) ($form_state->getErrors()['challenge_id'] ?? ''));
  }

  /**
   * T5: Bild und Video einer Einreichung werden beide dauerhaft gespeichert.
   */
  public function testImageAndVideoAreBothKept(): void {
    $this->container->get('current_user')->setAccount($this->teamer);
    $image = $this->createFile('bild.jpg');
    $video = $this->createFile('clip.mp4');
    $form_state = (new FormState())->setValues([
      'challenge_id' => 0,
      'submission_type' => 'video',
      'text' => 'Bild und Video',
      'images' => [(int) $image->id()],
      'video' => [(int) $video->id()],
    ]);
    $form = [];
    SocialSubmissionForm::create($this->container)->submitForm($form, $form_state);

    $storage = $this->container->get('entity_type.manager')->getStorage('file');
    $usage = $this->container->get('file.usage');
    foreach ([$image, $video] as $file) {
      $saved = $storage->loadUnchanged($file->id());
      $this->assertTrue($saved->isPermanent(), $file->getFilename() . ' ist dauerhaft.');
      $this->assertNotSame([], $usage->listUsage($saved), $file->getFilename() . ' ist in Benutzung.');
    }
    $hashes = $this->container->get('database')->select('team_submission_file_hash', 'h')->countQuery()->execute()->fetchField();
    $this->assertSame(2, (int) $hashes, 'Beide Dateien sind gegen Duplikate erfasst.');
  }

  /**
   * T34: Nachbessern speichert auch, wenn das Formular aus dem Cache kommt.
   */
  public function testReviseSurvivesFormCache(): void {
    $submission = $this->createRejectedSubmission($this->teamer);
    $this->container->get('current_user')->setAccount($this->teamer);
    $video = $this->createFile('neu.mp4');

    $form_state = $this->reviseThroughCache((int) $submission->id(), [
      'submission_type' => 'video',
      'text' => 'neuer Text',
      'images' => [],
      'video' => [(int) $video->id()],
    ]);

    $saved = $this->container->get('entity_type.manager')->getStorage('team_social_submission')->loadUnchanged($submission->id());
    $this->assertSame('pending', $saved->get('status')->value);
    $this->assertSame('neuer Text', $saved->get('text')->value);
    $this->assertSame((int) $video->id(), (int) $saved->get('video')->target_id);
    $this->assertTrue(File::load($video->id())->isPermanent());
    $this->assertNotEmpty($this->container->get('messenger')->messagesByType('status'));
    $this->assertSame('aeo_challenges.teamer_submissions', $form_state->getRedirect()->getRouteName());
  }

  /**
   * T34: Fremde Einreichungen bleiben auch ueber den Form-State geschuetzt.
   */
  public function testReviseRejectsForeignSubmission(): void {
    $submission = $this->createRejectedSubmission($this->admin);
    $this->container->get('current_user')->setAccount($this->teamer);
    $form_state = (new FormState())->setValues(['text' => 'fremd', 'images' => [], 'video' => []]);
    $form_state->set('submission_id', (int) $submission->id());
    $form = [];
    SocialSubmissionTeamerEditForm::create($this->container)->submitForm($form, $form_state);

    $saved = $this->container->get('entity_type.manager')->getStorage('team_social_submission')->loadUnchanged($submission->id());
    $this->assertSame('rejected', $saved->get('status')->value);
    $this->assertSame('alter Text', $saved->get('text')->value);
    $this->assertNotEmpty($this->container->get('messenger')->messagesByType('error'), 'Ein Fehlschlag wird gemeldet.');
  }

  /**
   * Baut das Formular, schickt es durch den Form-Cache und sendet es ab.
   */
  private function reviseThroughCache(int $id, array $values): FormState {
    $form_state = new FormState();
    $form_object = SocialSubmissionTeamerEditForm::create($this->container);
    $form = $form_object->buildForm([], $form_state, $id);
    // Genau das macht der Form-Cache nach einem Ajax-Upload.
    $form_object = unserialize(serialize($form_object), ['allowed_classes' => [SocialSubmissionTeamerEditForm::class]]);
    $form_state->setValues($values);
    $form_object->submitForm($form, $form_state);
    return $form_state;
  }

  /**
   * Liefert die Auswahl des Challenge-Felds im Blog-Formular.
   */
  private function challengeOptions(Node $node): array {
    $form = $this->container->get('entity.form_builder')->getForm($node);
    return $form['team_challenge_id']['widget']['#options'];
  }

  /**
   * Legt eine Challenge mit relativen Datumsangaben an.
   */
  private function createChallenge(string $title, ?string $start, ?string $end, string $status = 'active', string $types = ''): TeamChallenge {
    $challenge = TeamChallenge::create([
      'title' => $title,
      'target' => 50,
      'credits_per_unit' => 200,
      'status' => $status,
      'content_types' => $types === '' ? NULL : $types,
      'start_date' => $start === NULL ? NULL : $this->day($start, 'Y-m-d'),
      'end_date' => $end === NULL ? NULL : $this->day($end, 'Y-m-d'),
    ]);
    $challenge->save();
    return $challenge;
  }

  /**
   * Formatiert einen relativen Tag in der Zeitzone der Website.
   */
  private function day(string $relative, string $format): string {
    $timezone = $this->config('system.date')->get('timezone.default') ?: date_default_timezone_get();
    return (new \DateTimeImmutable($relative, new \DateTimeZone($timezone)))->format($format);
  }

  /**
   * Legt eine offene Einloesung an.
   */
  private function createRedemption(UserInterface $user, int $reward_id): TeamRedemption {
    $redemption = TeamRedemption::create([
      'user_id' => $user->id(),
      'reward_id' => $reward_id,
      'credits_cost' => 100,
      'status' => 'pending',
    ]);
    $redemption->save();
    return $redemption;
  }

  /**
   * Legt eine abgelehnte Einreichung an.
   */
  private function createRejectedSubmission(UserInterface $user): TeamSocialSubmission {
    $submission = TeamSocialSubmission::create([
      'user_id' => $user->id(),
      'challenge_id' => 0,
      'text' => 'alter Text',
      'status' => 'rejected',
    ]);
    $submission->save();
    return $submission;
  }

  /**
   * Legt eine temporaere Datei an, wie nach einem Upload.
   */
  private function createFile(string $name): FileInterface {
    file_put_contents('public://' . $name, 'Inhalt ' . $name);
    $file = File::create([
      'uri' => 'public://' . $name,
      'filename' => $name,
      'uid' => $this->teamer->id(),
      'status' => 0,
    ]);
    $file->save();
    return $file;
  }

}
