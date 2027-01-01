<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_challenges\Kernel;

use Drupal\aeo_challenges\Controller\ChallengeAdminController;
use Drupal\aeo_challenges\Entity\TeamChallenge;
use Drupal\aeo_challenges\Entity\TeamSocialSubmission;
use Drupal\aeo_challenges\Form\SocialSubmissionAdminDeleteForm;
use Drupal\aeo_challenges\Form\SocialSubmissionApproveForm;
use Drupal\aeo_challenges\Form\SocialSubmissionTeamerDeleteForm;
use Drupal\Core\Form\FormState;
use Drupal\Core\Logger\RfcLogLevel;
use Drupal\file\Entity\File;
use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\Role;
use Drupal\user\Entity\User;
use Drupal\user\UserInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * R10: Loeschwege entfernen auch die oeffentlichen Mediathek-Kopien.
 *
 * @group aeo_challenges
 */
final class SubmissionCopiesKernelTest extends KernelTestBase {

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
    $this->container->get('module_handler')->loadInclude('aeo_challenges', 'install');

    User::create(['name' => 'root', 'status' => 1])->save();
    Role::create(['id' => 'challenge_admin', 'label' => 'Admin'])
      ->grantPermission('administer team challenges')
      ->save();
    $this->admin = User::create(['name' => 'admin_a', 'status' => 1, 'roles' => ['challenge_admin']]);
    $this->admin->save();
    $this->teamer = User::create(['name' => 'teamer_a', 'status' => 1]);
    $this->teamer->save();
    $directory = 'private://social-submissions';
    $this->container->get('file_system')->prepareDirectory($directory, 1);
  }

  /**
   * Admin-Loeschung einer freigegebenen Einreichung: nichts bleibt uebrig.
   */
  public function testAdminDeleteRemovesOriginalsAndCopies(): void {
    $submission = $this->approvedSubmission();
    $files = $this->allFiles();
    $this->assertCount(4, $files, 'Foto und Video, je Original und Kopie.');

    $this->submitDelete(SocialSubmissionAdminDeleteForm::class, $submission);

    $this->assertNull($this->reload($submission));
    $this->assertGone($files);
  }

  /**
   * Die Pfade in media_public_path reichen auch ohne file_usage.
   */
  public function testCopyIsFoundByPathAlone(): void {
    $submission = $this->approvedSubmission();
    $files = $this->allFiles();
    $this->container->get('database')->delete('file_usage')
      ->condition('module', 'aeo_challenges')
      ->execute();

    $this->submitDelete(SocialSubmissionAdminDeleteForm::class, $submission);
    $this->assertGone($files);
  }

  /**
   * Die Nutzung reicht auch ohne media_public_path.
   */
  public function testCopyIsFoundByUsageAlone(): void {
    $submission = $this->approvedSubmission();
    $files = $this->allFiles();
    $submission->set('media_public_path', '')->save();

    $this->submitDelete(SocialSubmissionAdminDeleteForm::class, $submission);
    $this->assertGone($files);
  }

  /**
   * Teamer-Loeschung (pending) entfernt Originale und eine vorhandene Kopie.
   */
  public function testTeamerDeleteRemovesOriginalsAndCopies(): void {
    $this->approvedSubmission();
    $other = $this->allFiles();
    $submission = $this->approvedSubmission();
    $files = array_diff_key($this->allFiles(), $other);
    $submission->set('status', 'pending')->save();
    $this->container->get('current_user')->setAccount($this->teamer);

    // Die erste Einreichung (ID 1) darf nicht zufaellig getroffen werden.
    $this->submitDelete(SocialSubmissionTeamerDeleteForm::class, $submission, $submission->id());

    $this->assertNull($this->reload($submission));
    $this->assertGone($files);
    $this->assertSame($other, $this->allFiles());
  }

  /**
   * Der Aufbewahrungs-Job entfernt auch die Kopien.
   */
  public function testRetentionPurgeRemovesCopies(): void {
    $submission = $this->approvedSubmission();
    $files = $this->allFiles();
    $challenge = TeamChallenge::load($submission->get('challenge_id')->value);
    $challenge->set('status', 'completed')->set('completed_at', time() - 181 * 86400)->save();

    aeo_challenges_purge_expired_social_submissions();

    $this->assertNull($this->reload($submission));
    $this->assertGone($files);
  }

  /**
   * Eine im Artikel genutzte Kopie wird geloescht und gemeldet.
   */
  public function testCopyUsedElsewhereIsDeletedAndLogged(): void {
    $submission = $this->approvedSubmission();
    $files = $this->allFiles();
    $copy = $this->copies()[0];
    $this->container->get('file.usage')->add($copy, 'editor', 'node', '42');

    $this->submitDelete(SocialSubmissionAdminDeleteForm::class, $submission);

    $this->assertGone($files);
    $messages = $this->warnings();
    $this->assertCount(1, $messages);
    $this->assertSame($copy->getFilename(), $messages[0]['@name']);
    $this->assertSame('editor: node 42', $messages[0]['@usage']);
  }

  /**
   * Ein Original mit fremder Nutzung bleibt erhalten.
   */
  public function testOriginalUsedElsewhereSurvives(): void {
    $submission = $this->approvedSubmission();
    $original = $submission->get('images')->referencedEntities()[0];
    $this->container->get('file.usage')->add($original, 'file', 'node', '42');

    $this->submitDelete(SocialSubmissionAdminDeleteForm::class, $submission);

    $this->assertNotNull(File::load($original->id()));
    $this->assertFileExists($original->getFileUri());
    $this->assertSame([], $this->copies());
    $this->assertSame([], $this->warnings());
  }

  /**
   * Der Loesch-Link steht auch bei freigegebenen Einreichungen.
   */
  public function testAdminListOffersDeleteForApproved(): void {
    $submission = $this->approvedSubmission();
    $controller = ChallengeAdminController::create($this->container);
    $build = $controller->socialReviews(Request::create('/', 'GET', ['status' => 'approved']));
    $html = (string) json_encode($build, JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
    $this->assertStringContainsString('/social-reviews/' . $submission->id() . '/delete-confirm', $html);
    $this->assertStringNotContainsString('/social-reviews/' . $submission->id() . '/reject', $html);
  }

  /**
   * Update 8023 loescht nur Kopien ohne Einreichung, auch ueber mehrere Laeufe.
   */
  public function testUpdate8023DeletesOrphanCopies(): void {
    $living = $this->approvedSubmission();
    $kept = $this->allFiles();
    $orphan = $this->approvedSubmission();
    $usage = $this->container->get('file.usage');
    for ($i = 0; $i < 25; $i++) {
      $usage->add($this->createFile('public://social/rest_' . $i . '.jpg'), 'aeo_challenges', 'team_social_submission', (string) $orphan->id());
    }
    $gone = array_diff_key($this->allFiles(), $kept);
    $originals = array_filter($gone, static fn (string $uri): bool => str_starts_with($uri, 'private://'));
    $gone = array_diff_key($gone, $originals);
    $this->assertCount(27, $gone);
    // Alter Loeschweg: Einreichung weg, Kopien und Nutzung bleiben.
    $orphan->delete();

    $sandbox = [];
    $passes = 0;
    do {
      aeo_challenges_update_8023($sandbox);
      $passes++;
    } while ($sandbox['#finished'] < 1 && $passes < 10);

    $this->assertSame(2, $passes);
    $this->assertSame([], _aeo_challenges_orphan_copy_usage());
    $this->assertGone($gone);
    foreach ($kept as $fid => $uri) {
      $this->assertNotNull(File::load($fid));
      $this->assertFileExists($uri);
    }
    $this->assertNotNull($this->reload($living));
  }

  /**
   * Die Post-Condition bricht ab, wenn nichts geloescht wurde.
   */
  public function testUpdate8023PostConditionThrows(): void {
    $this->approvedSubmission()->delete();
    $this->container->set('aeo_challenges.submission_files', new class() {

      /**
       * Loescht absichtlich nichts.
       */
      public function deleteSubmissionFile(): bool {
        return FALSE;
      }

    });

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('update_8023: 2 verwaiste Nutzungen');
    $sandbox = [];
    aeo_challenges_update_8023($sandbox);
  }

  /**
   * Gibt eine Einreichung mit Foto und Video ueber das echte Formular frei.
   */
  private function approvedSubmission(): TeamSocialSubmission {
    static $number = 0;
    $number++;
    $challenge = TeamChallenge::create([
      'title' => 'C',
      'status' => 'active',
      'target' => 100,
      'credits_per_unit' => 70,
    ]);
    $challenge->save();
    $submission = TeamSocialSubmission::create([
      'challenge_id' => $challenge->id(),
      'user_id' => $this->teamer->id(),
      'submission_type' => 'video',
      'text' => 'Social',
      'status' => 'pending',
      'images' => [$this->createFile('private://social-submissions/foto' . $number . '.jpg')->id()],
      'video' => [$this->createFile('private://social-submissions/film' . $number . '.mp4')->id()],
    ]);
    $submission->save();
    $this->container->get('current_user')->setAccount($this->admin);
    $form_object = SocialSubmissionApproveForm::create($this->container);
    $form_state = new FormState();
    $form = $form_object->buildForm([], $form_state, $submission);
    $form_object->submitForm($form, $form_state);
    $submission = $this->reload($submission);
    $this->assertNotEmpty($submission->get('media_public_path')->value);
    return $submission;
  }

  /**
   * Bestaetigt ein Loesch-Formular.
   */
  private function submitDelete(string $class, TeamSocialSubmission $submission, int|string|null $argument = NULL): void {
    $form_object = $class::create($this->container);
    $form_state = new FormState();
    $form = $form_object->buildForm([], $form_state, $argument ?? $submission);
    $form_object->submitForm($form, $form_state);
  }

  /**
   * Legt eine Datei samt Inhalt an.
   */
  private function createFile(string $uri): File {
    $directory = dirname($uri);
    $this->container->get('file_system')->prepareDirectory($directory, 1);
    file_put_contents($uri, 'x');
    $file = File::create(['uri' => $uri, 'uid' => $this->teamer->id(), 'status' => 1]);
    $file->save();
    return $file;
  }

  /**
   * Alle verwalteten Dateien.
   *
   * @return array<int, string>
   *   URIs nach Datei-ID.
   */
  private function allFiles(): array {
    return array_map('strval', $this->container->get('database')->query('SELECT fid, uri FROM {file_managed}')->fetchAllKeyed());
  }

  /**
   * Die Mediathek-Kopien.
   *
   * @return \Drupal\file\Entity\File[]
   *   Die Dateien unter public://social/.
   */
  private function copies(): array {
    $copies = array_filter($this->allFiles(), static fn (string $uri): bool => str_starts_with($uri, 'public://social/'));
    return array_values(File::loadMultiple(array_keys($copies)));
  }

  /**
   * Weder file_managed-Zeile noch Datei noch Nutzung sind uebrig.
   *
   * @param array<int, string> $files
   *   URIs nach Datei-ID.
   */
  private function assertGone(array $files): void {
    $this->assertNotEmpty($files);
    $this->assertSame([], array_intersect_key($this->allFiles(), $files));
    foreach ($files as $uri) {
      $this->assertFileDoesNotExist($uri);
    }
    $usage = $this->container->get('database')->select('file_usage', 'u')
      ->condition('fid', array_keys($files), 'IN')
      ->countQuery()
      ->execute()
      ->fetchField();
    $this->assertSame(0, (int) $usage);
  }

  /**
   * Die Meldungen zu geloeschten, noch eingebundenen Kopien.
   *
   * @return array<int, array<string, string>>
   *   Die Platzhalter je Meldung.
   */
  private function warnings(): array {
    $rows = $this->container->get('database')->select('watchdog', 'w')
      ->fields('w', ['variables'])
      ->condition('type', 'aeo_challenges')
      ->condition('severity', RfcLogLevel::WARNING)
      ->condition('message', '%noch eingebunden%', 'LIKE')
      ->execute()
      ->fetchCol();
    return array_map(static fn (string $row): array => unserialize($row, ['allowed_classes' => FALSE]), $rows);
  }

  /**
   * Laedt die Einreichung frisch.
   */
  private function reload(TeamSocialSubmission $submission): ?TeamSocialSubmission {
    $storage = $this->container->get('entity_type.manager')->getStorage('team_social_submission');
    $loaded = $storage->loadUnchanged($submission->id());
    return $loaded instanceof TeamSocialSubmission ? $loaded : NULL;
  }

}
