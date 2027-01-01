<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_challenges\Kernel;

use Drupal\aeo_challenges\Entity\TeamChallenge;
use Drupal\aeo_challenges\Entity\TeamSocialSubmission;
use Drupal\aeo_challenges\Form\SocialSubmissionApproveForm;
use Drupal\aeo_challenges\Form\SocialSubmissionForm;
use Drupal\aeo_challenges\Form\SocialSubmissionTeamerEditForm;
use Drupal\Core\Form\FormState;
use Drupal\file\Entity\File;
use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\User;
use Drupal\user\UserInterface;

/**
 * Gewaehlter Einreichungstyp: Pruefung, Matching und Verguetung.
 *
 * @group aeo_challenges
 */
final class SubmissionTypeKernelTest extends KernelTestBase {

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
   * Der angemeldete Teamer.
   */
  private UserInterface $teamer;

  /**
   * {@inheritdoc}
   */
  protected function setUpFilesystem(): void {
    parent::setUpFilesystem();
    mkdir($this->siteDirectory . '/private', 0775);
    $this->setSetting('file_private_path', $this->siteDirectory . '/private');
  }

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    foreach (['user', 'node', 'file', 'team_challenge', 'team_social_submission', 'team_contribution', 'team_credit'] as $type) {
      $this->installEntitySchema($type);
    }
    $this->installSchema('dblog', ['watchdog']);
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('node', ['node_access']);
    $this->installSchema('aeo_challenges', ['team_submission_file_hash']);
    $this->installConfig(['system', 'user']);
    $this->config('system.site')->set('mail', 'site@example.com')->save();
    $this->config('system.mail')->set('interface.default', 'test_mail_collector')->save();

    User::create(['name' => 'root', 'status' => 1])->save();
    $this->teamer = User::create(['name' => 'teamer_a', 'status' => 1, 'mail' => 't@example.com']);
    $this->teamer->save();
    $this->container->get('current_user')->setAccount($this->teamer);
    $directory = 'private://social-submissions';
    $this->container->get('file_system')->prepareDirectory($directory, 1);
  }

  /**
   * Alle Kombinationen Typ und Datei, in beiden Formularen.
   *
   * @dataProvider combinations
   */
  public function testTypeAndFileCombinations(string $type, bool $image, bool $video, string $text, ?string $error_field): void {
    $values = [
      'challenge_id' => 0,
      'submission_type' => $type,
      'text' => $text,
      'images' => $image ? [$this->createImage()] : [],
      'video' => $video ? [$this->createVideo()] : [],
    ];
    $expected = $error_field === NULL ? [] : [$error_field];
    $this->assertSame($expected, array_keys($this->validate(SocialSubmissionForm::class, $values)), 'Einreichen');
    $id = (int) $this->createSubmission(['status' => 'rejected'])->id();
    $this->assertSame($expected, array_keys($this->validate(SocialSubmissionTeamerEditForm::class, $values, $id)), 'Nachbessern');
  }

  /**
   * Typ, Bild, Video, Text und das erwartete Fehlerfeld.
   */
  public static function combinations(): array {
    return [
      'Post mit Bild' => ['social_post', TRUE, FALSE, '', NULL],
      'Post mit Text' => ['social_post', FALSE, FALSE, 'Fang', NULL],
      'Post mit Video' => ['social_post', TRUE, TRUE, 'Fang', 'submission_type'],
      'Video mit Datei' => ['video', FALSE, TRUE, '', NULL],
      'Video mit Bild dazu' => ['video', TRUE, TRUE, '', NULL],
      'Video ohne Datei' => ['video', TRUE, FALSE, 'Fang', 'video'],
      'ohne Typ' => ['', TRUE, FALSE, 'Fang', 'submission_type'],
    ];
  }

  /**
   * Keine Vorauswahl, und das Video-Feld behaelt seinen Wert-Schluessel.
   */
  public function testFormStructure(): void {
    $form = $this->container->get('form_builder')->getForm(SocialSubmissionForm::class);
    $this->assertTrue($form['submission_type']['#required']);
    $this->assertEmpty($form['submission_type']['#default_value'] ?? NULL);
    $this->assertSame(['video'], $form['video_wrapper']['video']['#parents']);
    $this->assertArrayHasKey('#states', $form['video_wrapper']);
  }

  /**
   * Die Challenge nimmt nur die genannten Typen an.
   */
  public function testChallengeContentTypes(): void {
    $cases = [
      'social' => ['social_post' => TRUE, 'video' => FALSE],
      'video' => ['social_post' => FALSE, 'video' => TRUE],
      'social,video' => ['social_post' => TRUE, 'video' => TRUE],
      '' => ['social_post' => TRUE, 'video' => TRUE],
    ];
    foreach ($cases as $types => $accepted) {
      $challenge = $this->createChallenge($types);
      foreach ($accepted as $type => $ok) {
        $errors = $this->validate(SocialSubmissionForm::class, [
          'challenge_id' => (int) $challenge->id(),
          'submission_type' => $type,
          'text' => 'Fang',
          'images' => [],
          'video' => $type === 'video' ? [$this->createVideo()] : [],
        ]);
        $this->assertSame($ok, !isset($errors['submission_type']), $types . ' / ' . $type);
      }
    }
  }

  /**
   * Ohne Challenge entscheidet der gespeicherte Typ: 50 oder 100 Credits.
   */
  public function testStandardCompensationFollowsType(): void {
    foreach (['social_post' => 50, 'video' => 100] as $type => $credits) {
      $submission = $this->createSubmission(['submission_type' => $type]);
      $this->assertSame($credits, $this->approve($submission), $type);
    }
  }

  /**
   * In der Challenge gilt deren Satz, ein falscher Typ bringt nichts.
   */
  public function testChallengeRateAndWarning(): void {
    $challenge = $this->createChallenge('video');
    $wrong = $this->createSubmission(['challenge_id' => $challenge->id(), 'submission_type' => 'social_post']);
    $form = SocialSubmissionApproveForm::create($this->container)->buildForm([], new FormState(), $wrong);
    $this->assertArrayHasKey('type_warning', $form);
    $this->assertSame(0, $this->approve($wrong));

    $right = $this->createSubmission(['challenge_id' => $challenge->id(), 'submission_type' => 'video']);
    $form = SocialSubmissionApproveForm::create($this->container)->buildForm([], new FormState(), $right);
    $this->assertArrayNotHasKey('type_warning', $form);
    $this->assertSame(200, $this->approve($right));
  }

  /**
   * Nach dem Freeze Eingereichtes bucht nicht, vorher Eingereichtes schon.
   */
  public function testFreeze(): void {
    $now = $this->container->get('datetime.time')->getRequestTime();
    $challenge = $this->createChallenge('social');
    $challenge->set('status', 'frozen')->set('frozen_at', $now - 100)->save();
    $values = ['challenge_id' => $challenge->id(), 'submission_type' => 'social_post'];
    $this->assertSame(200, $this->approve($this->createSubmission($values + ['created' => $now - 200])));
    $this->assertSame(0, $this->approve($this->createSubmission($values + ['created' => $now - 50])));
  }

  /**
   * Beim Nachbessern kann der Typ gewechselt werden.
   */
  public function testTypeChangeOnRevision(): void {
    $submission = $this->createSubmission(['status' => 'rejected']);
    $this->assertSame('social_post', $submission->getSubmissionType());
    $form = [];
    $form_state = (new FormState())->setValues([
      'submission_type' => 'video',
      'text' => 'neu',
      'images' => [],
      'video' => [$this->createVideo()],
    ]);
    $form_state->set('submission_id', (int) $submission->id());
    SocialSubmissionTeamerEditForm::create($this->container)->submitForm($form, $form_state);
    $storage = $this->container->get('entity_type.manager')->getStorage('team_social_submission');
    $this->assertSame('video', $storage->loadUnchanged($submission->id())->get('submission_type')->value);
  }

  /**
   * Derselbe Inhalt bleibt gesperrt, auch unter einem anderen Typ.
   */
  public function testDuplicateStaysBlockedAcrossTypes(): void {
    $fid = $this->createVideo();
    $this->container->get('database')->insert('team_submission_file_hash')
      ->fields([
        'submission_id' => 999,
        'user_id' => 1,
        'file_hash' => hash_file('sha256', File::load($fid)->getFileUri()),
        'created' => 1,
      ])
      ->execute();
    $errors = $this->validate(SocialSubmissionForm::class, [
      'challenge_id' => 0,
      'submission_type' => 'video',
      'text' => '',
      'images' => [],
      'video' => [$fid],
    ]);
    $this->assertStringContainsString('bereits eingereicht', (string) ($errors['images'] ?? ''));
  }

  /**
   * Ruft die Formular-Pruefung auf.
   */
  private function validate(string $class, array $values, int $submission_id = 0): array {
    $form = [];
    $form_state = (new FormState())->setValues($values);
    if ($submission_id > 0) {
      $form_state->set('submission_id', $submission_id);
    }
    // FormState merkt sich Fehler statisch.
    $form_state->clearErrors();
    $class::create($this->container)->validateForm($form, $form_state);
    return $form_state->getErrors();
  }

  /**
   * Gibt eine Einreichung frei und liefert die gebuchten Credits.
   */
  private function approve(TeamSocialSubmission $submission): int {
    $form_object = SocialSubmissionApproveForm::create($this->container);
    $form_state = new FormState();
    $form = $form_object->buildForm([], $form_state, $submission);
    $form_object->submitForm($form, $form_state);
    return (int) $this->container->get('database')->query('SELECT COALESCE(SUM(credits_awarded), 0) FROM {team_contribution} WHERE ref_id = :id', [':id' => $submission->id()])->fetchField();
  }

  /**
   * Legt eine Einreichung an.
   */
  private function createSubmission(array $values = []): TeamSocialSubmission {
    $submission = TeamSocialSubmission::create($values + [
      'user_id' => $this->teamer->id(),
      'challenge_id' => 0,
      'text' => 'Fang',
      'status' => 'pending',
    ]);
    $submission->save();
    return $submission;
  }

  /**
   * Legt eine laufende Challenge an.
   */
  private function createChallenge(string $types): TeamChallenge {
    $challenge = TeamChallenge::create([
      'title' => 'C ' . $types,
      'target' => 50,
      'credits_per_unit' => 200,
      'status' => 'active',
      'content_types' => $types,
    ]);
    $challenge->save();
    return $challenge;
  }

  /**
   * Legt ein eigenes Bild an.
   */
  private function createImage(): int {
    ob_start();
    imagepng(imagecreatetruecolor(2, 2));
    return $this->createFile('bild.png', (string) ob_get_clean());
  }

  /**
   * Legt ein eigenes minimales MP4 an.
   */
  private function createVideo(): int {
    $box = static fn (string $type, string $data): string => pack('N', strlen($data) + 8) . $type . $data;
    $mvhd = $box('mvhd', pack('N5', 0, 0, 0, 1000, 45000) . str_repeat("\0", 80));
    return $this->createFile('clip.mp4', $box('ftyp', 'isom' . pack('N', 512) . 'isomiso2mp41') . $box('moov', $mvhd));
  }

  /**
   * Schreibt eine Datei wie nach einem Upload.
   */
  private function createFile(string $name, string $content): int {
    $uri = 'private://social-submissions/' . uniqid() . $name;
    file_put_contents($uri, $content);
    $file = File::create(['uri' => $uri, 'uid' => $this->teamer->id(), 'status' => 0]);
    $file->save();
    return (int) $file->id();
  }

}
