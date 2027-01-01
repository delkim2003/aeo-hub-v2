<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_challenges\Kernel;

use Drupal\aeo_challenges\Entity\TeamSocialSubmission;
use Drupal\aeo_challenges\Form\SocialSubmissionForm;
use Drupal\aeo_challenges\Form\SocialSubmissionTeamerEditForm;
use Drupal\Core\Form\EnforcedResponseException;
use Drupal\Core\Form\FormState;
use Drupal\file\Entity\File;
use Drupal\file\FileInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\User;
use Drupal\user\UserInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * N1: Fremde Dateien werden weder angenommen noch mitgeloescht.
 *
 * @group aeo_challenges
 */
final class SubmissionFilesKernelTest extends KernelTestBase {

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
   * Ein anderes Konto.
   */
  private UserInterface $other;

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
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('file');
    $this->installEntitySchema('team_challenge');
    $this->installEntitySchema('team_social_submission');
    $this->installSchema('dblog', ['watchdog']);
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('node', ['node_access']);
    $this->installSchema('aeo_challenges', ['team_submission_file_hash']);
    $this->installConfig(['system', 'user']);

    User::create(['name' => 'root', 'status' => 1])->save();
    $this->teamer = User::create(['name' => 'teamer_a', 'status' => 1]);
    $this->teamer->save();
    $this->other = User::create(['name' => 'teamer_b', 'status' => 1]);
    $this->other->save();
    $this->container->get('current_user')->setAccount($this->teamer);
    $directory = 'private://social-submissions';
    $this->container->get('file_system')->prepareDirectory($directory, 1);
  }

  /**
   * Fremder Besitzer oder falscher Pfad geben einen Formular-Fehler.
   *
   * @dataProvider foreignFiles
   */
  public function testForeignFileIsRejected(string $owner, string $directory): void {
    $file = $this->createFile($directory . 'fremd.jpg', $owner === 'own' ? $this->teamer : $this->other);
    $submission = $this->createRejectedSubmission([]);

    foreach (['images', 'video'] as $field_name) {
      $type = $field_name === 'video' ? 'video' : 'social_post';
      $values = ['challenge_id' => 0, 'submission_type' => $type, 'text' => 'x', 'images' => [], 'video' => []];
      $values[$field_name] = [(int) $file->id()];

      $form = [];
      $form_state = (new FormState())->setValues($values);
      SocialSubmissionForm::create($this->container)->validateForm($form, $form_state);
      $this->assertStringContainsString('darf nicht verwendet werden', (string) ($form_state->getErrors()[$field_name] ?? ''));

      $form_state = (new FormState())->setValues($values);
      $form_state->set('submission_id', (int) $submission->id());
      SocialSubmissionTeamerEditForm::create($this->container)->validateForm($form, $form_state);
      $this->assertStringContainsString('darf nicht verwendet werden', (string) ($form_state->getErrors()[$field_name] ?? ''));
    }
    $this->assertNotNull(File::load($file->id()));
  }

  /**
   * Die Faelle, die einzeln schon zur Ablehnung fuehren.
   */
  public static function foreignFiles(): array {
    return [
      'anderer Besitzer' => ['other', 'private://social-submissions/'],
      'falscher Pfad' => ['own', 'public://'],
      'beides' => ['other', 'public://'],
    ];
  }

  /**
   * Eigene Uploads und bereits gespeicherte Dateien bleiben erlaubt.
   */
  public function testOwnAndAttachedFilesAreAccepted(): void {
    $own = $this->createFile('private://social-submissions/eigen.jpg', $this->teamer);
    $attached = $this->createFile('public://alt.jpg', $this->other);
    $submission = $this->createRejectedSubmission([(int) $attached->id()]);
    // Nachbessern prueft den Inhalt, beide muessen echte Bilder sein.
    foreach ([$own, $attached] as $index => $file) {
      $image = imagecreatetruecolor(2 + $index, 2);
      imagepng($image, $file->getFileUri());
    }

    $form = [];
    $form_state = (new FormState())->setValues([
      'submission_type' => 'social_post',
      'text' => 'x',
      'images' => [(int) $attached->id(), (int) $own->id()],
      'video' => [],
    ]);
    $form_state->set('submission_id', (int) $submission->id());
    SocialSubmissionTeamerEditForm::create($this->container)->validateForm($form, $form_state);
    $this->assertSame([], $form_state->getErrors());
  }

  /**
   * Der Angriff aus dem Audit: manipuliertes images[fids] im echten POST.
   */
  public function testManipulatedRequestIsRejected(): void {
    $product = $this->createFile('public://produkt.jpg', $this->other, TRUE);
    $submission = $this->createRejectedSubmission([]);

    $form_state = $this->post(SocialSubmissionForm::class, $product);
    $this->assertStringContainsString('darf nicht verwendet werden', (string) ($form_state->getErrors()['images'] ?? ''));

    $form_state = $this->post(SocialSubmissionTeamerEditForm::class, $product, (int) $submission->id());
    $this->assertStringContainsString('darf nicht verwendet werden', (string) ($form_state->getErrors()['images'] ?? ''));

    $storage = $this->container->get('entity_type.manager')->getStorage('team_social_submission');
    $this->assertCount(1, $storage->loadMultiple(), 'Es entsteht keine neue Einreichung.');
    $this->assertTrue($storage->loadUnchanged($submission->id())->get('images')->isEmpty());
    $this->assertNotNull(File::load($product->id()));
    $this->assertFileExists('public://produkt.jpg');
  }

  /**
   * Eine fremde Nutzung schuetzt die Datei, nur die eigene wird ausgetragen.
   *
   * @dataProvider otherUsages
   */
  public function testSharedFileSurvivesDelete(string $module, string $type, int $id): void {
    $file = $this->createFile('public://geteilt.jpg', $this->other, TRUE);
    $usage = $this->container->get('file.usage');
    $usage->add($file, 'aeo_challenges', 'team_social_submission', '7');
    $usage->add($file, $module, $type, (string) $id);

    $deleted = $this->container->get('aeo_challenges.submission_files')->deleteSubmissionFile($file, 7);

    $this->assertFalse($deleted);
    $this->assertNotNull(File::load($file->id()));
    $this->assertFileExists('public://geteilt.jpg');
    $this->assertEquals([$module => [$type => [$id => 1]]], $usage->listUsage($file));
  }

  /**
   * Andere Nutzungen: fremdes Modul oder eine weitere Einreichung.
   */
  public static function otherUsages(): array {
    return [
      'Produktbild' => ['file', 'node', 7],
      'andere Einreichung' => ['aeo_challenges', 'team_social_submission', 8],
    ];
  }

  /**
   * Ohne weitere Nutzung wird die Datei geloescht.
   */
  public function testExclusiveFileIsDeleted(): void {
    $file = $this->createFile('private://social-submissions/nur-eigen.jpg', $this->teamer, TRUE);
    $usage = $this->container->get('file.usage');
    $usage->add($file, 'aeo_challenges', 'team_social_submission', '7', 2);

    $deleted = $this->container->get('aeo_challenges.submission_files')->deleteSubmissionFile($file, 7);

    $this->assertTrue($deleted);
    $this->assertNull(File::load($file->id()));
    $this->assertFileDoesNotExist('private://social-submissions/nur-eigen.jpg');
  }

  /**
   * Sendet ein Formular als POST mit der Datei-ID in images[fids].
   */
  private function post(string $class, FileInterface $file, mixed ...$args): FormState {
    $builder = $this->container->get('form_builder');
    $stack = $this->container->get('request_stack');
    // Route-Parameter reicht buildForm() nur ueber die Build-Info durch.
    $get_state = (new FormState())->addBuildInfo('args', $args);
    $form = $builder->buildForm($class, $get_state);
    $request = Request::create('/test', 'POST', [
      'form_id' => $form['form_id']['#value'],
      'form_token' => $this->container->get('csrf_token')->get($form['#token']),
      'op' => (string) $form['actions']['submit']['#value'],
      'text' => 'Angriff',
      'challenge_id' => '0',
      'consent_checkbox' => '1',
      'images' => ['fids' => (string) $file->id()],
    ]);
    $request->setSession($stack->getSession());
    $stack->push($request);
    $form_state = (new FormState())->addBuildInfo('args', $args);
    try {
      $builder->buildForm($class, $form_state);
    }
    catch (EnforcedResponseException) {
      // Redirect: Das Formular wurde angenommen.
    }
    finally {
      $stack->pop();
    }
    return $form_state;
  }

  /**
   * Legt eine abgelehnte Einreichung des Teamers an.
   */
  private function createRejectedSubmission(array $image_fids): TeamSocialSubmission {
    $submission = TeamSocialSubmission::create([
      'user_id' => $this->teamer->id(),
      'challenge_id' => 0,
      'text' => 'alter Text',
      'status' => 'rejected',
      'images' => $image_fids,
    ]);
    $submission->save();
    return $submission;
  }

  /**
   * Legt eine Datei samt Inhalt an.
   */
  private function createFile(string $uri, UserInterface $owner, bool $permanent = FALSE): FileInterface {
    file_put_contents($uri, 'Inhalt ' . $uri);
    $file = File::create([
      'uri' => $uri,
      'filename' => basename($uri),
      'uid' => $owner->id(),
      'status' => $permanent ? 1 : 0,
    ]);
    $file->save();
    return $file;
  }

}
