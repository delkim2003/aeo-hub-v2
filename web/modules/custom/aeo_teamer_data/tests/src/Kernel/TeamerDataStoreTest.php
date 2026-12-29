<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_teamer_data\Kernel;

use Drupal\aeo_teamer_data\TeamerDataStore;
use Drupal\KernelTests\KernelTestBase;

/**
 * Kernel-Tests fuer den TeamerDataStore.
 *
 * @group aeo_teamer_data
 */
final class TeamerDataStoreTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'aeo_teamer_data'];

  /**
   * Temporaires Datenverzeichnis.
   */
  private string $dataDir;

  /**
   * Zu testender Store.
   */
  private TeamerDataStore $store;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->dataDir = sys_get_temp_dir()
      . '/aeo_teamer_data_test_' . bin2hex(random_bytes(8));
    mkdir($this->dataDir, 0777, TRUE);
    $this->store = new TeamerDataStore($this->dataDir);
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    if (is_dir($this->dataDir)) {
      $this->removeTree($this->dataDir);
    }
    parent::tearDown();
  }

  /**
   * Leerzustand: fehlende Dateien liefern keine Eintraege und Zaehler 0.
   */
  public function testEmptyState(): void {
    $this->assertSame([], $this->store->getEntries());
    $this->assertSame(
      ['gesamt' => 0, 'offen' => 0, 'abgearbeitet' => 0],
      $this->store->getCounts()
    );
  }

  /**
   * Leere Bewerbungsdatei liefert ebenfalls keine Eintraege.
   */
  public function testEmptyFile(): void {
    file_put_contents($this->store->getBewerbungenPath(), "\n");
    $this->assertSame([], $this->store->getEntries());
  }

  /**
   * Eintraege werden gelesen, ungueltige Zeilen ignoriert, neueste zuerst.
   */
  public function testReadsAndSortsNewestFirst(): void {
    $lines = [
      json_encode([
        'zeit' => '2026-01-10T09:00:00+01:00',
        'name' => 'Alt',
        'email' => 'alt@example.com',
      ]),
      'kein json',
      json_encode([
        'zeit' => '2026-03-20T12:00:00+01:00',
        'name' => 'Neu',
        'email' => 'neu@example.com',
      ]),
      json_encode([
        'zeit' => '2026-02-15T08:30:00+01:00',
        'name' => 'Mitte',
        'email' => 'mitte@example.com',
      ]),
    ];
    file_put_contents(
      $this->store->getBewerbungenPath(),
      implode("\n", $lines) . "\n"
    );

    $entries = $this->store->getEntries();
    $this->assertCount(3, $entries);
    $this->assertSame(
      ['neu@example.com', 'mitte@example.com', 'alt@example.com'],
      array_column($entries, 'email')
    );
    $this->assertSame('offen', $entries[0]['status']);
    $this->assertSame('Neu', $entries[0]['name']);
    $this->assertSame('2026-03-20T12:00:00+01:00', $entries[0]['zeit']);
  }

  /**
   * Umschalten schreibt status.json, setzt Wien-Zeit und aktualisiert Zaehler.
   */
  public function testTogglePersistsStatus(): void {
    $lines = [
      json_encode([
        'zeit' => '2026-01-10T09:00:00+01:00',
        'name' => 'Eins',
        'email' => 'Eins@Example.com',
      ]),
      json_encode([
        'zeit' => '2026-01-11T09:00:00+01:00',
        'name' => 'Zwei',
        'email' => 'zwei@example.com',
      ]),
    ];
    file_put_contents(
      $this->store->getBewerbungenPath(),
      implode("\n", $lines) . "\n"
    );

    $this->assertSame(
      ['gesamt' => 2, 'offen' => 2, 'abgearbeitet' => 0],
      $this->store->getCounts()
    );

    $key = hash('sha256', '2026-01-10T09:00:00+01:00|eins@example.com');

    $this->assertTrue(
      $this->store->toggleEntry('2026-01-10T09:00:00+01:00', 'eins@example.com')
    );
    $this->assertFileExists($this->store->getStatusPath());

    $decoded = json_decode(
      (string) file_get_contents($this->store->getStatusPath()),
      TRUE
    );
    $this->assertIsArray($decoded);
    $this->assertSame('abgearbeitet', $decoded[$key]['status']);
    $geaendert = (string) $decoded[$key]['geaendert'];
    $expected_offset = (new \DateTimeImmutable(
      'now',
      new \DateTimeZone('Europe/Vienna')
    ))->format('P');
    $this->assertStringEndsWith($expected_offset, $geaendert);

    $entries = $this->store->getEntries();
    $statuses = [];
    foreach ($entries as $entry) {
      $statuses[$entry['email']] = $entry['status'];
    }
    $this->assertSame('abgearbeitet', $statuses['Eins@Example.com']);
    $this->assertSame('offen', $statuses['zwei@example.com']);
    $this->assertSame(
      ['gesamt' => 2, 'offen' => 1, 'abgearbeitet' => 1],
      $this->store->getCounts()
    );

    $this->assertFalse(
      $this->store->toggleEntry('2026-01-10T09:00:00+01:00', 'eins@example.com')
    );
    $this->assertSame(
      ['gesamt' => 2, 'offen' => 2, 'abgearbeitet' => 0],
      $this->store->getCounts()
    );
    $decoded = json_decode(
      (string) file_get_contents($this->store->getStatusPath()),
      TRUE
    );
    $this->assertSame('offen', $decoded[$key]['status']);

    $remaining = glob($this->dataDir . '/*.tmp.*') ?: [];
    $this->assertSame([], $remaining);
  }

  /**
   * Vorhandene status.json wird gelesen und unbekannte E-Mails erkannt.
   */
  public function testReadsExistingStatusFile(): void {
    file_put_contents(
      $this->store->getBewerbungenPath(),
      json_encode([
        'zeit' => '2026-04-01T10:00:00+02:00',
        'name' => 'Bestehend',
        'email' => 'best@example.com',
      ]) . "\n"
    );
    file_put_contents(
      $this->store->getStatusPath(),
      json_encode([
        'best@example.com' => [
          'status' => 'abgearbeitet',
          'geaendert' => '2026-04-02T10:00:00+02:00',
        ],
      ])
    );

    $entries = $this->store->getEntries();
    $this->assertSame('abgearbeitet', $entries[0]['status']);
    $this->assertSame(
      '2026-04-02T10:00:00+02:00',
      $entries[0]['geaendert']
    );
    $this->assertTrue($this->store->hasEntryEmail('BEST@example.com'));
    $this->assertFalse($this->store->hasEntryEmail('fremd@example.com'));
  }

  /**
   * Jede Defekt-Art wird gemeldet und die Datei nie ueberschrieben.
   *
   * @param string|null $content
   *   Inhalt der status.json, NULL fuer ein Verzeichnis (nicht lesbar).
   * @param string $error
   *   Erwartete Fehlerbeschreibung.
   *
   * @dataProvider defectProvider
   */
  public function testDefectiveStatusFile(?string $content, string $error): void {
    $this->store->appendEntry([
      'zeit' => '2026-04-01T10:00:00+02:00',
      'name' => 'Kaputt',
      'email' => 'kaputt@example.com',
    ]);
    $path = $this->store->getStatusPath();
    $content === NULL ? mkdir($path) : file_put_contents($path, $content);

    $this->assertSame($error, $this->store->getStatusError());
    $this->assertSame('unbekannt', $this->store->getEntries()[0]['status']);
    $this->assertSame(
      ['gesamt' => 1, 'offen' => 0, 'abgearbeitet' => 0],
      $this->store->getCounts()
    );

    $writers = [
      fn() => $this->store->toggleEntry('2026-04-01T10:00:00+02:00', 'kaputt@example.com'),
      fn() => $this->store->setStatus('abc', TRUE),
    ];
    foreach ($writers as $write) {
      try {
        $write();
        $this->fail('Schreiben auf defekte Statusdatei muss werfen.');
      }
      catch (\RuntimeException $e) {
        $this->assertSame($error, $e->getMessage());
      }
    }

    if ($content === NULL) {
      $this->assertDirectoryExists($path);
    }
    else {
      $this->assertSame($content, file_get_contents($path));
    }
  }

  /**
   * Die Defekt-Arten der Statusdatei.
   *
   * @return array<string, array{string|null, string}>
   *   Inhalt und erwartete Fehlerbeschreibung.
   */
  public static function defectProvider(): array {
    $unreadable = 'Statusdatei ist nicht lesbar.';
    $empty = 'Statusdatei ist leer.';
    $json = 'Statusdatei ist kein gueltiges JSON.';
    $structure = 'Statusdatei hat eine ungueltige Struktur.';
    return [
      'nicht lesbar' => [NULL, $unreadable],
      'null Bytes' => ['', $empty],
      'nur Leerraum' => [" \n", $empty],
      'kaputtes JSON' => ['{kaputt', $json],
      'Skalar' => ['42', $structure],
      'null' => ['null', $structure],
      'Liste' => ['[{"status":"abgearbeitet"}]', $structure],
      'numerischer Schluessel' => ['{"7":{"status":"abgearbeitet"}}', $structure],
      'leerer Schluessel' => ['{" ":{"status":"abgearbeitet"}}', $structure],
      'Wert kein Objekt' => ['{"a@example.com":"abgearbeitet"}', $structure],
      'Status kein String' => ['{"a@example.com":{"status":[]}}', $structure],
      'doppelter Schluessel' => ['{"a@x.at":{},"A@x.at":{}}', $structure],
    ];
  }

  /**
   * Erstanlage ohne status.json ist kein Defekt.
   */
  public function testMissingStatusFileAllowsFirstWrite(): void {
    $this->assertNull($this->store->getStatusError());
    $this->store->setStatus('abc', TRUE);
    $this->assertNull($this->store->getStatusError());
    $this->assertFileExists($this->store->getStatusPath());
  }

  /**
   * Das Ersetzen der Datei uebernimmt alle vorhandenen Stati und Felder.
   */
  public function testWriteKeepsExistingStatuses(): void {
    $old = [
      'alt@example.com' => [
        'status' => 'abgearbeitet',
        'geaendert' => '2026-04-02T10:00:00+02:00',
        'notiz' => 'Rückruf',
      ],
      'fremd' => [
        'status' => 'offen',
        'geaendert' => '2026-04-03T10:00:00+02:00',
      ],
    ];
    file_put_contents($this->store->getStatusPath(), json_encode($old));

    $this->store->setStatus('neu', TRUE);

    $written = json_decode((string) file_get_contents($this->store->getStatusPath()), TRUE);
    $this->assertEquals($old, array_intersect_key($written, $old));
    $this->assertSame('abgearbeitet', $written['neu']['status']);
    $this->assertCount(3, $written);
  }

  /**
   * Leerer Schluessel wird beim Setzen des Status abgelehnt.
   */
  public function testSetStatusRejectsEmptyKey(): void {
    $this->expectException(\InvalidArgumentException::class);
    $this->store->setStatus('   ', TRUE);
  }

  /**
   * Haengt eine JSONL-Zeile mit UTF-8-Zeichen an.
   */
  public function testAppendEntryWritesJsonlLine(): void {
    $this->store->appendEntry([
      'zeit' => '2026-04-10T10:00:00+02:00',
      'name' => 'Schütze',
      'email' => 'neu@example.com',
    ]);

    $content = (string) file_get_contents($this->store->getBewerbungenPath());
    $line = $this->getLastNonEmptyLine($content);

    $this->assertSame($line, rtrim($content, "\n"));
    $this->assertStringContainsString(
      'Schütze',
      $line,
      'UTF-8-Zeichen bleiben unescaped erhalten.'
    );
    $this->assertStringNotContainsString('\u', $line);

    $entries = $this->store->getEntries();
    $this->assertCount(1, $entries);
    $this->assertSame('neu@example.com', $entries[0]['email']);
    $this->assertSame('Schütze', $entries[0]['name']);
  }

  /**
   * Legt das Datenverzeichnis samt .htaccess an.
   */
  public function testAppendEntryCreatesDataDirAndHtaccess(): void {
    $nested = $this->dataDir . '/nested/sub';
    $store = new TeamerDataStore($nested);
    $store->appendEntry([
      'zeit' => '2026-04-10T10:00:00+02:00',
      'name' => 'Neu',
      'email' => 'neu@example.com',
    ]);

    $this->assertDirectoryExists($nested);
    $this->assertFileExists($nested . '/.htaccess');
    $this->assertStringContainsString(
      'Require all denied',
      (string) file_get_contents($nested . '/.htaccess')
    );
    $this->assertFileExists($store->getBewerbungenPath());

    if (is_dir($nested)) {
      $this->removeTree($nested);
    }
  }

  /**
   * Wirft eine RuntimeException, wenn der Ort nicht beschreibbar ist.
   */
  public function testAppendEntryFailureThrows(): void {
    $badStore = new TeamerDataStore('/proc/forbidden-aeo-teamer');
    $this->expectException(\RuntimeException::class);
    $badStore->appendEntry([
      'zeit' => '2026-04-10T10:00:00+02:00',
      'name' => 'Neu',
      'email' => 'neu@example.com',
    ]);
  }

  /**
   * Gibt die letzte nicht-leere Zeile eines Inhalts zurueck.
   *
   * @param string $content
   *   Datei-Inhalt.
   *
   * @return string
   *   Letzte nicht-leere Zeile.
   */
  private function getLastNonEmptyLine(string $content): string {
    $lines = explode("\n", $content);
    for ($i = count($lines) - 1; $i >= 0; $i--) {
      if ($lines[$i] !== '') {
        return $lines[$i];
      }
    }
    return '';
  }

  /**
   * Entfernt ein Verzeichnis rekursiv.
   *
   * @param string $dir
   *   Zu entfernendes Verzeichnis.
   */
  private function removeTree(string $dir): void {
    $items = glob($dir . '/{,.}*', GLOB_BRACE) ?: [];
    foreach ($items as $item) {
      $base = basename($item);
      if ($base === '.' || $base === '..') {
        continue;
      }
      if (is_dir($item)) {
        $this->removeTree($item);
      }
      else {
        unlink($item);
      }
    }
    rmdir($dir);
  }

}
