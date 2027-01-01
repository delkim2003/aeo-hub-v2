<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_challenges\Kernel;

use Drupal\aeo_challenges\Controller\SocialDownloadController;
use Drupal\aeo_challenges\Entity\TeamSocialSubmission;
use Drupal\file\Entity\File;
use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\User;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * R13: metadata.csv im Social-ZIP entschaerft Formeln und beginnt mit BOM.
 *
 * @group aeo_challenges
 */
final class SocialCsvExportKernelTest extends KernelTestBase {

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
   * {@inheritdoc}
   */
  protected function setUpFilesystem(): void {
    parent::setUpFilesystem();
    $this->privateDir = sys_get_temp_dir() . '/social-csv-' . bin2hex(random_bytes(6));
    mkdir($this->privateDir, 0775);
    $this->setSetting('file_private_path', $this->privateDir);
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
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    @unlink($this->privateDir . '/bild.jpg');
    @rmdir($this->privateDir);
    parent::tearDown();
  }

  /**
   * Gefaehrliche Textauszuege bekommen ein Hochkomma, der Inhalt bleibt.
   *
   * @dataProvider textValues
   */
  public function testMetadataCsv(string $text, string $expected): void {
    $user = User::create(['name' => 'max@example.com', 'status' => 1]);
    $user->save();
    file_put_contents('private://bild.jpg', 'x');
    $file = File::create(['uri' => 'private://bild.jpg', 'filename' => 'bild.jpg']);
    $file->save();
    $submission = TeamSocialSubmission::create([
      'user_id' => $user->id(),
      'text' => $text,
      'images' => [$file->id()],
      'status' => 'pending',
    ]);
    $submission->save();

    $response = SocialDownloadController::create($this->container)->zip($submission);
    $this->assertInstanceOf(BinaryFileResponse::class, $response);
    $path = $response->getFile()->getPathname();
    $zip = new \ZipArchive();
    $this->assertTrue($zip->open($path));
    $csv = (string) $zip->getFromName('metadata.csv');
    $zip->close();
    unlink($path);

    $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
    $lines = explode("\r\n", rtrim($csv, "\r\n"));
    $cells = str_getcsv($lines[1], ';', '"', '');
    $this->assertSame('max@example.com', $cells[1]);
    $this->assertSame($expected, $cells[7]);
    $header = str_getcsv($lines[0], ';', '"', '');
    $this->assertSame('Einreichungstyp', $header[9]);
    $this->assertSame('Social-Beitrag', $cells[9]);
  }

  /**
   * Eingabetext und erwartete Zelle.
   *
   * @return array<string, array{string, string}>
   *   Je ein Fall pro Praefix plus ein normaler Text.
   */
  public static function textValues(): array {
    return [
      'gleich' => ['=1+1', "'=1+1"],
      'plus' => ['+1+1', "'+1+1"],
      'minus' => ['-1+1', "'-1+1"],
      'at' => ['@SUM(A1)', "'@SUM(A1)"],
      'tab' => ["\t=1+1", "'\t=1+1"],
      'cr' => ["\r=1+1", "' =1+1"],
      'formel mit Semikolon' => ['=HYPERLINK("x";"y")', '\'=HYPERLINK("x";"y")'],
      'normal' => ['Grüße aus Österreich', 'Grüße aus Österreich'],
    ];
  }

}
