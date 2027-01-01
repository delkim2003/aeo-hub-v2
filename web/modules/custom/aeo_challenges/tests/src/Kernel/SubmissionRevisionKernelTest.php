<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_challenges\Kernel;

use Drupal\aeo_challenges\Entity\TeamChallenge;
use Drupal\aeo_challenges\Entity\TeamSocialSubmission;
use Drupal\aeo_challenges\Form\SocialSubmissionTeamerEditForm;
use Drupal\Core\Form\FormState;
use Drupal\file\Entity\File;
use Drupal\file\FileInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\User;
use Drupal\user\UserInterface;

/**
 * R16 + N8: Nachbessern prueft wie das Einreichen und raeumt auf.
 *
 * @group aeo_challenges
 */
final class SubmissionRevisionKernelTest extends KernelTestBase {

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
    $this->config('system.site')->set('mail', 'site@example.com')->save();
    $this->config('system.mail')->set('interface.default', 'test_mail_collector')->save();

    User::create(['name' => 'root', 'status' => 1, 'mail' => 'root@example.com'])->save();
    $this->teamer = User::create(['name' => 'teamer_a', 'status' => 1, 'mail' => 'teamer@example.com']);
    $this->teamer->save();
    $this->container->get('current_user')->setAccount($this->teamer);
    $directory = 'private://social-submissions';
    $this->container->get('file_system')->prepareDirectory($directory, 1);
  }

  /**
   * Ein schon anderswo eingereichter Inhalt wird abgelehnt.
   */
  public function testDuplicateIsRejected(): void {
    $file = $this->createFile('doppelt.jpg', $this->png(3));
    $this->insertHash(999, $file);
    $errors = $this->validateRevision($this->createSubmission(), [$file], []);
    $this->assertStringContainsString('bereits eingereicht', (string) ($errors['images'] ?? ''));
  }

  /**
   * Zwei Dateien mit gleichem Inhalt in einer Nachbesserung.
   */
  public function testSameContentTwiceIsRejected(): void {
    $first = $this->createFile('eins.jpg', $this->png(3));
    $second = $this->createFile('zwei.jpg', $this->png(3));
    $errors = $this->validateRevision($this->createSubmission(), [$first, $second], []);
    $this->assertStringContainsString('bereits eingereicht', (string) ($errors['images'] ?? ''));
  }

  /**
   * Die eigenen Hashes sperren das Behalten der Datei nicht.
   */
  public function testOwnHashDoesNotBlock(): void {
    $file = $this->createFile('bleibt.jpg', $this->png(3));
    $submission = $this->createSubmission([(int) $file->id()]);
    $this->insertHash((int) $submission->id(), $file);
    $this->assertSame([], $this->validateRevision($submission, [$file], []));
  }

  /**
   * Die Upload-Regeln gelten auch beim Absenden.
   */
  public function testNonImageIsRejected(): void {
    $file = $this->createFile('kein-bild.jpg', 'nur Text');
    $errors = $this->validateRevision($this->createSubmission(), [$file], []);
    $this->assertStringContainsString('kein-bild.jpg', (string) ($errors['images'] ?? ''));
  }

  /**
   * Der Inhalt zaehlt, nicht die Endung.
   */
  public function testWrongVideoTypeIsRejected(): void {
    $file = $this->createFile('falsch.mp4', $this->png(3));
    $errors = $this->validateRevision($this->createSubmission(), [], [$file]);
    $this->assertStringContainsString('Videotyp nicht erlaubt', (string) ($errors['video'] ?? ''));
  }

  /**
   * Zu kurze Videos geben eine Warnung, aber keinen Fehler.
   */
  public function testShortVideoWarns(): void {
    $file = $this->createFile('kurz.mp4', $this->mp4(5));
    $this->assertSame([], $this->validateRevision($this->createSubmission(), [], [$file]));
    $warnings = $this->container->get('messenger')->messagesByType('warning');
    $this->assertStringContainsString('5.0 Sekunden', (string) ($warnings[0] ?? ''));
  }

  /**
   * Die content_types der gespeicherten Challenge gelten weiter.
   *
   * @dataProvider contentTypes
   */
  public function testContentTypesApply(string $types, bool $with_video, string $message): void {
    $challenge = TeamChallenge::create([
      'title' => 'Vorgabe',
      'target' => 50,
      'credits_per_unit' => 200,
      'status' => 'active',
      'content_types' => $types,
    ]);
    $challenge->save();
    $submission = $this->createSubmission([], (int) $challenge->id());
    $videos = $with_video ? [$this->createFile('clip.mp4', $this->mp4(45))] : [];
    $errors = $this->validateRevision($submission, [], $videos);
    $this->assertStringContainsString($message, (string) ($errors['submission_type'] ?? ''));
  }

  /**
   * Beide Richtungen der Vorgabe.
   */
  public static function contentTypes(): array {
    return [
      'Video bei social' => ['social', TRUE, 'keine Video-Einreichungen'],
      'ohne Video bei video' => ['video', FALSE, 'nur Video-Einreichungen'],
    ];
  }

  /**
   * Speichern: Hashes ersetzt, alte Datei ausgetragen, eine Admin-Mail.
   */
  public function testSubmitReplacesFiles(): void {
    $old = $this->createFile('alt.jpg', $this->png(3), TRUE);
    $keep = $this->createFile('bleibt.jpg', $this->png(4), TRUE);
    $new = $this->createFile('neu.jpg', $this->png(5));
    $submission = $this->createSubmission([(int) $old->id(), (int) $keep->id()]);
    $id = (int) $submission->id();
    foreach ([$old, $keep] as $file) {
      $this->container->get('file.usage')->add($file, 'aeo_challenges', 'team_social_submission', (string) $id);
      $this->insertHash($id, $file);
    }

    $this->submitRevision($submission, [$keep, $new]);

    $expected = [hash_file('sha256', $keep->getFileUri()), hash_file('sha256', $new->getFileUri())];
    $this->assertEqualsCanonicalizing($expected, $this->hashes($id));
    $this->assertNull(File::load($old->id()));
    $this->assertFileDoesNotExist('private://social-submissions/alt.jpg');
    $this->assertNotNull(File::load($keep->id()));
    $mails = $this->container->get('state')->get('system.test_mail_collector', []);
    $this->assertSame(['aeo_challenges_social_submission_revised'], array_column($mails, 'id'));
    $this->assertStringContainsString('#' . $id, $mails[0]['body']);
    // An die Site-Adresse, nicht an User 1, und ohne Personendaten.
    $this->assertSame('site@example.com', $mails[0]['to']);
    $this->assertSame(['submission_id' => $id], $mails[0]['params']);
    $text = $mails[0]['subject'] . $mails[0]['body'];
    $this->assertStringNotContainsString('teamer_a', $text);
    $this->assertStringNotContainsString('teamer@example.com', $text);
  }

  /**
   * Scheitert das Speichern, bleibt der alte Stand vollstaendig erhalten.
   */
  public function testFailedSubmitKeepsOldState(): void {
    $old = $this->createFile('alt.jpg', $this->png(3), TRUE);
    $new = $this->createFile('neu.jpg', $this->png(5));
    $submission = $this->createSubmission([(int) $old->id()]);
    $id = (int) $submission->id();
    $this->insertHash($id, $old);
    $before = $this->hashes($id);
    // Die Datei verschwindet zwischen Pruefung und Speichern.
    unlink($new->getFileUri());

    $this->submitRevision($submission, [$new]);

    $saved = $this->container->get('entity_type.manager')->getStorage('team_social_submission')->loadUnchanged($id);
    $this->assertSame('rejected', $saved->get('status')->value);
    $this->assertSame('alter Text', $saved->get('text')->value);
    $this->assertSame((int) $old->id(), (int) $saved->get('images')->target_id);
    $this->assertSame($before, $this->hashes($id));
    $this->assertNotNull(File::load($old->id()));
    $this->assertSame([], $this->container->get('state')->get('system.test_mail_collector', []));
    $this->assertNotEmpty($this->container->get('messenger')->messagesByType('error'));
  }

  /**
   * N8: Die alte Datei verliert ihre Nutzung, die neue bekommt genau eine.
   */
  public function testReplaceMovesUsage(): void {
    $old = $this->createFile('alt.jpg', $this->png(3), TRUE);
    $new = $this->createFile('neu.jpg', $this->png(5));
    $submission = $this->createSubmission([(int) $old->id()]);
    $id = (int) $submission->id();
    $this->addUsage($old, $id);
    $this->insertHash($id, $old);

    $this->submitRevision($submission, [$new]);

    $this->assertSame([], $this->usageRows($old));
    $this->assertSame(['aeo_challenges:team_social_submission:' . $id . ':1'], $this->usageRows($new));
    $this->assertSame([hash_file('sha256', $new->getFileUri())], $this->hashes($id));
  }

  /**
   * N8: Entfernen ohne Ersatz raeumt Nutzung, Datei und Hash weg.
   */
  public function testRemoveLeavesNothingBehind(): void {
    $image = $this->createFile('weg.jpg', $this->png(3), TRUE);
    $video = $this->createFile('weg.mp4', $this->mp4(45), TRUE);
    $submission = $this->createSubmission([(int) $image->id()]);
    $submission->set('video', [(int) $video->id()])->save();
    $id = (int) $submission->id();
    foreach ([$image, $video] as $file) {
      $this->addUsage($file, $id);
      $this->insertHash($id, $file);
    }

    $this->submitRevision($submission, []);

    foreach ([$image, $video] as $file) {
      $this->assertSame([], $this->usageRows($file));
      $this->assertNull(File::load($file->id()));
      $this->assertFileDoesNotExist($file->getFileUri());
    }
    $this->assertSame([], $this->hashes($id));
  }

  /**
   * N8: Eine anderswo genutzte Datei bleibt, die eigene Nutzung geht.
   */
  public function testSharedOldFileKeepsForeignUsage(): void {
    $old = $this->createFile('geteilt.jpg', $this->png(3), TRUE);
    $submission = $this->createSubmission([(int) $old->id()]);
    $this->addUsage($old, (int) $submission->id());
    $this->addUsage($old, 999);

    $this->submitRevision($submission, []);

    $this->assertNotNull(File::load($old->id()));
    $this->assertSame(['aeo_challenges:team_social_submission:999:1'], $this->usageRows($old));
  }

  /**
   * N8-Altbestand: Speichern gibt Dateien frei, die nur file_usage kennt.
   */
  public function testSubmitReleasesLegacyOrphan(): void {
    $orphan = $this->createFile('verwaist.jpg', $this->png(3), TRUE);
    $keep = $this->createFile('bleibt.jpg', $this->png(4), TRUE);
    $copy = $this->createFile('kopie.jpg', $this->png(6), TRUE, 'public://social/');
    $submission = $this->createSubmission([(int) $keep->id()]);
    $id = (int) $submission->id();
    foreach ([$orphan, $keep, $copy] as $file) {
      $this->addUsage($file, $id);
    }

    $this->submitRevision($submission, [$keep]);

    $this->assertSame([], $this->usageRows($orphan));
    $this->assertNull(File::load($orphan->id()));
    $this->assertFileDoesNotExist('private://social-submissions/verwaist.jpg');
    $this->assertCount(1, $this->usageRows($keep));
    // Mediathek-Kopien fasst das Nachbessern nicht an.
    $this->assertNotNull(File::load($copy->id()));
    $this->assertCount(1, $this->usageRows($copy));
  }

  /**
   * N8-Altbestand: Auch das Loeschen findet verwaiste Originale.
   */
  public function testDeleteAllFilesRemovesLegacyOrphan(): void {
    $orphan = $this->createFile('verwaist.jpg', $this->png(3), TRUE);
    $keep = $this->createFile('bleibt.jpg', $this->png(4), TRUE);
    $submission = $this->createSubmission([(int) $keep->id()]);
    foreach ([$orphan, $keep] as $file) {
      $this->addUsage($file, (int) $submission->id());
    }

    $deleted = $this->container->get('aeo_challenges.submission_files')->deleteAllFiles($submission);

    $this->assertSame(2, $deleted);
    foreach ([$orphan, $keep] as $file) {
      $this->assertSame([], $this->usageRows($file));
      $this->assertNull(File::load($file->id()));
    }
  }

  /**
   * Traegt die Nutzung durch eine Einreichung ein.
   */
  private function addUsage(FileInterface $file, int $submission_id): void {
    $this->container->get('file.usage')->add($file, 'aeo_challenges', 'team_social_submission', (string) $submission_id);
  }

  /**
   * Liefert die file_usage-Zeilen einer Datei.
   */
  private function usageRows(FileInterface $file): array {
    $rows = $this->container->get('database')->select('file_usage', 'u')
      ->fields('u', ['module', 'type', 'id', 'count'])
      ->condition('fid', (int) $file->id())
      ->execute()
      ->fetchAll(\PDO::FETCH_NUM);
    return array_map(static fn (array $row): string => implode(':', $row), $rows);
  }

  /**
   * Ruft die Pruefung des Nachbessern-Formulars auf.
   */
  private function validateRevision(TeamSocialSubmission $submission, array $images, array $videos): array {
    $form = [];
    $form_state = $this->formState($submission, $images, $videos);
    $form_state->clearErrors();
    SocialSubmissionTeamerEditForm::create($this->container)->validateForm($form, $form_state);
    return $form_state->getErrors();
  }

  /**
   * Speichert eine Nachbesserung.
   */
  private function submitRevision(TeamSocialSubmission $submission, array $images): void {
    $form = [];
    $form_state = $this->formState($submission, $images, []);
    SocialSubmissionTeamerEditForm::create($this->container)->submitForm($form, $form_state);
  }

  /**
   * Baut den Formularzustand.
   */
  private function formState(TeamSocialSubmission $submission, array $images, array $videos): FormState {
    $id = static fn (FileInterface $file): int => (int) $file->id();
    $form_state = (new FormState())->setValues([
      'submission_type' => $videos === [] ? 'social_post' : 'video',
      'text' => 'neuer Text',
      'images' => array_map($id, $images),
      'video' => array_map($id, $videos),
    ]);
    $form_state->set('submission_id', (int) $submission->id());
    return $form_state;
  }

  /**
   * Legt eine abgelehnte Einreichung an.
   */
  private function createSubmission(array $image_fids = [], int $challenge_id = 0): TeamSocialSubmission {
    $submission = TeamSocialSubmission::create([
      'user_id' => $this->teamer->id(),
      'challenge_id' => $challenge_id,
      'text' => 'alter Text',
      'status' => 'rejected',
      'images' => $image_fids,
    ]);
    $submission->save();
    return $submission;
  }

  /**
   * Legt eine eigene Datei samt Inhalt an.
   */
  private function createFile(string $name, string $content, bool $permanent = FALSE, string $directory = 'private://social-submissions/'): FileInterface {
    $this->container->get('file_system')->prepareDirectory($directory, 1);
    $uri = $directory . $name;
    file_put_contents($uri, $content);
    $file = File::create([
      'uri' => $uri,
      'filename' => $name,
      'uid' => $this->teamer->id(),
      'status' => $permanent ? 1 : 0,
    ]);
    $file->save();
    return $file;
  }

  /**
   * Erzeugt ein kleines Bild.
   */
  private function png(int $width): string {
    ob_start();
    imagepng(imagecreatetruecolor($width, 2));
    return (string) ob_get_clean();
  }

  /**
   * Erzeugt ein minimales MP4 mit der angegebenen Dauer.
   */
  private function mp4(int $seconds): string {
    $box = static fn (string $type, string $data): string => pack('N', strlen($data) + 8) . $type . $data;
    $mvhd = $box('mvhd', pack('N5', 0, 0, 0, 1000, $seconds * 1000) . str_repeat("\0", 80));
    return $box('ftyp', 'isom' . pack('N', 512) . 'isomiso2mp41') . $box('moov', $mvhd);
  }

  /**
   * Traegt den Hash einer Datei ein.
   */
  private function insertHash(int $submission_id, FileInterface $file): void {
    $this->container->get('database')->insert('team_submission_file_hash')
      ->fields([
        'submission_id' => $submission_id,
        'user_id' => (int) $this->teamer->id(),
        'file_hash' => hash_file('sha256', $file->getFileUri()),
        'created' => 1,
      ])
      ->execute();
  }

  /**
   * Liefert die gespeicherten Hashes einer Einreichung.
   */
  private function hashes(int $submission_id): array {
    return $this->container->get('database')->select('team_submission_file_hash', 'h')
      ->fields('h', ['file_hash'])
      ->condition('submission_id', $submission_id)
      ->execute()
      ->fetchCol();
  }

}
