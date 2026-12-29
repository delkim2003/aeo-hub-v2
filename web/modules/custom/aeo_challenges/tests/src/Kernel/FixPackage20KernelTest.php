<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_challenges\Kernel;

use Drupal\aeo_challenges\Controller\SocialDownloadController;
use Drupal\aeo_challenges\Entity\TeamChallenge;
use Drupal\aeo_challenges\Entity\TeamSocialSubmission;
use Drupal\aeo_challenges\Form\SocialSubmissionApproveForm;
use Drupal\Core\Form\FormState;
use Drupal\file\Entity\File;
use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\User;
use Drupal\user\UserInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * N19 (Freigabe-Mail) und N20 (ZIP mit fehlender Datei).
 *
 * @group aeo_challenges
 */
final class FixPackage20KernelTest extends KernelTestBase {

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
   * Echtes Verzeichnis, weil ZipArchive keine Stream-Wrapper kann.
   */
  private string $privateDir;

  /**
   * Ein normales Teamer-Konto.
   */
  private UserInterface $teamer;

  /**
   * {@inheritdoc}
   */
  protected function setUpFilesystem(): void {
    parent::setUpFilesystem();
    $this->privateDir = sys_get_temp_dir() . '/social-s20-' . bin2hex(random_bytes(6));
    mkdir($this->privateDir, 0775);
    $this->setSetting('file_private_path', $this->privateDir);
  }

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    foreach ([
      'user', 'node', 'file', 'team_challenge', 'team_credit',
      'team_contribution', 'team_social_submission',
    ] as $entity_type) {
      $this->installEntitySchema($entity_type);
    }
    $this->installSchema('dblog', ['watchdog']);
    $this->installSchema('user', ['users_data']);
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('node', ['node_access']);
    $this->installSchema('aeo_challenges', ['team_submission_file_hash']);
    $this->installConfig(['system', 'user', 'aeo_challenges']);
    $this->config('system.mail')->set('interface.default', 'test_mail_collector')->save();

    User::create(['name' => 'root', 'status' => 1])->save();
    $this->teamer = User::create(['name' => 'teamer_a', 'mail' => 'a@example.com', 'status' => 1]);
    $this->teamer->save();
    $this->container->get('current_user')->setAccount(User::load(1));
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    array_map('unlink', glob($this->privateDir . '/*.jpg') ?: []);
    @rmdir($this->privateDir);
    parent::tearDown();
  }

  /**
   * N19: Ausserhalb des Zeitfensters verspricht die Mail keine Credits.
   */
  public function testApprovalMailOutsideWindow(): void {
    $body = $this->approvalMail(['end_date' => '2000-01-01']);
    $this->assertStringContainsString('wurde freigegeben', $body);
    $this->assertStringContainsString('keine Credits', $body);
    $this->assertStringNotContainsString('gutgeschrieben', $body);
  }

  /**
   * N19: Innerhalb des Zeitfensters nennt die Mail den Betrag.
   */
  public function testApprovalMailInsideWindow(): void {
    $body = $this->approvalMail(['end_date' => '2999-01-01']);
    $this->assertStringContainsString('70 Credits wurden gutgeschrieben', $body);
    $this->assertStringNotContainsString('keine Credits', $body);
  }

  /**
   * N20: Das Einzel-ZIP entsteht trotz fehlender Datei.
   */
  public function testZipSkipsMissingFile(): void {
    $submission = $this->submission([
      $this->image('da.jpg', TRUE),
      $this->image('weg.jpg', FALSE),
    ]);
    $response = SocialDownloadController::create($this->container)->zip($submission);
    $this->assertZip($response, 1);
  }

  /**
   * N20: Auch das Sammel-ZIP ueberspringt die fehlende Datei.
   */
  public function testZipAllSkipsMissingFile(): void {
    $this->submission([$this->image('weg.jpg', FALSE)]);
    $this->submission([$this->image('da.jpg', TRUE)]);
    $response = SocialDownloadController::create($this->container)->zipAll('pending');
    $this->assertZip($response, 1);
  }

  /**
   * N20: Fehlen alle Dateien, nennt ein ZIP mit CSV die Luecke.
   */
  public function testZipWithOnlyMissingFiles(): void {
    $submission = $this->submission([$this->image('weg.jpg', FALSE)]);
    $response = SocialDownloadController::create($this->container)->zip($submission);
    $this->assertZip($response, 0);
  }

  /**
   * Prueft Dateien und CSV eines ZIP mit genau einer fehlenden Datei.
   */
  private function assertZip(object $response, int $present): void {
    $this->assertInstanceOf(BinaryFileResponse::class, $response);
    $path = $response->getFile()->getPathname();
    $zip = new \ZipArchive();
    $this->assertTrue($zip->open($path));
    $this->assertSame($present + 1, $zip->numFiles);
    $csv = (string) $zip->getFromName('metadata.csv');
    $zip->close();
    unlink($path);

    $rows = [];
    foreach (array_slice(explode("\r\n", rtrim($csv, "\r\n")), 1) as $line) {
      $cells = str_getcsv($line, ';', '"', '');
      $rows[$cells[6]] = $cells;
    }
    $this->assertCount($present + 1, $rows);
    $this->assertSame('', $rows['weg.jpg'][5]);
    $this->assertSame('Datei fehlt, nicht im ZIP', $rows['weg.jpg'][8]);
    if ($present > 0) {
      $this->assertStringEndsWith('da.jpg', $rows['da.jpg'][5]);
      $this->assertSame('', $rows['da.jpg'][8]);
    }
  }

  /**
   * Gibt eine Einreichung frei und liefert den Text der Teamer-Mail.
   *
   * @param array<string, string> $values
   *   Zusaetzliche Werte der Challenge.
   */
  private function approvalMail(array $values): string {
    $challenge = TeamChallenge::create($values + [
      'title' => 'Aktion',
      'status' => 'active',
      'target' => 100,
      'credits_per_unit' => 70,
    ]);
    $challenge->save();
    $submission = $this->submission([], (int) $challenge->id());

    $form_object = SocialSubmissionApproveForm::create($this->container);
    $form_state = new FormState();
    $form = $form_object->buildForm([], $form_state, $submission);
    $form_object->submitForm($form, $form_state);

    $mails = array_values(array_filter(
      $this->container->get('state')->get('system.test_mail_collector', []),
      static fn (array $mail): bool => $mail['key'] === 'social_submission_approved',
    ));
    $this->assertCount(1, $mails);
    return (string) preg_replace('/\s+/', ' ', (string) $mails[0]['body']);
  }

  /**
   * Legt eine Datei-Entity an, auf Wunsch ohne Datei auf der Platte.
   */
  private function image(string $name, bool $exists): int {
    if ($exists) {
      file_put_contents('private://' . $name, 'x');
    }
    $file = File::create(['uri' => 'private://' . $name, 'filename' => $name]);
    $file->save();
    return (int) $file->id();
  }

  /**
   * Legt eine offene Einreichung an.
   *
   * @param int[] $images
   *   Datei-IDs.
   * @param int $challenge_id
   *   Die Challenge, 0 ohne Challenge.
   */
  private function submission(array $images, int $challenge_id = 0): TeamSocialSubmission {
    $submission = TeamSocialSubmission::create([
      'challenge_id' => $challenge_id,
      'user_id' => $this->teamer->id(),
      'text' => 'Social',
      'status' => 'pending',
      'images' => $images,
    ]);
    $submission->save();
    return $submission;
  }

}
