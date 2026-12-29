<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_teamer_data\Kernel;

use Drupal\aeo_teamer_data\Controller\TeamerDataController;
use Drupal\aeo_teamer_data\TeamerDataStore;
use Drupal\KernelTests\KernelTestBase;

/**
 * R13: Der Teamer-Daten-Export entschaerft Formeln und beginnt mit BOM.
 *
 * @group aeo_teamer_data
 */
final class TeamerDataCsvExportTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'aeo_teamer_data'];

  /**
   * Temporaeres Datenverzeichnis.
   */
  private string $dataDir;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->dataDir = sys_get_temp_dir() . '/teamer-csv-' . bin2hex(random_bytes(6));
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    foreach (['/bewerbungen.jsonl', '/.htaccess'] as $file) {
      @unlink($this->dataDir . $file);
    }
    @rmdir($this->dataDir);
    parent::tearDown();
  }

  /**
   * Gefaehrliche Zellen bekommen ein Hochkomma, der Inhalt bleibt.
   *
   * @dataProvider formulaValues
   */
  public function testFormulaCellsAreEscaped(string $value): void {
    $rows = $this->export(['zeit' => $value, 'name' => $value, 'email' => 'max@example.com']);

    $this->assertSame("'" . $value, $rows[1][0]);
    $this->assertSame("'" . $value, $rows[1][1]);
    $this->assertSame('max@example.com', $rows[1][2]);
  }

  /**
   * Werte, die eine Tabellenkalkulation als Formel lesen kann.
   *
   * @return array<string, array{string}>
   *   Je ein Wert pro Praefix.
   */
  public static function formulaValues(): array {
    return [
      'gleich' => ['=1+1'],
      'plus' => ['+1+1'],
      'minus' => ['-1+1'],
      'at' => ['@SUM(A1)'],
      'tab' => ["\t=1+1"],
      'cr' => ["\r=1+1"],
    ];
  }

  /**
   * Die Datei beginnt mit BOM, normale Werte bleiben unveraendert.
   */
  public function testBomAndPlainValues(): void {
    $rows = $this->export([
      'zeit' => '2026-12-29T10:00:00+01:00',
      'name' => 'Jürgen Müller-Groß',
      'email' => 'max@example.com',
    ]);

    $this->assertSame(['zeit', 'name', 'email', 'status'], $rows[0]);
    $this->assertSame(
      ['2026-12-29T10:00:00+01:00', 'Jürgen Müller-Groß', 'max@example.com', 'offen'],
      $rows[1]
    );
  }

  /**
   * Speichert einen Eintrag, exportiert ihn und liest die CSV zurueck.
   *
   * @param array<string, string> $entry
   *   Der zu speichernde Eintrag.
   *
   * @return array<int, array<int, string|null>>
   *   Kopfzeile und Datenzeile ohne BOM.
   */
  private function export(array $entry): array {
    $store = new TeamerDataStore($this->dataDir);
    $store->appendEntry($entry);
    $csv = (string) (new TeamerDataController($store))->export()->getContent();
    $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);

    $handle = fopen('php://temp', 'r+');
    fwrite($handle, substr($csv, 3));
    rewind($handle);
    $rows = [];
    while (($row = fgetcsv($handle, NULL, ';', '"', '')) !== FALSE) {
      $rows[] = $row;
    }
    fclose($handle);
    return $rows;
  }

}
