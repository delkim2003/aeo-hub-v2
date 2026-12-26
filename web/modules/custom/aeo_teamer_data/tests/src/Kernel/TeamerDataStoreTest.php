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
      foreach (glob($this->dataDir . '/*') ?: [] as $file) {
        if (is_file($file)) {
          unlink($file);
        }
      }
      rmdir($this->dataDir);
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

    $this->assertTrue($this->store->toggleStatus('eins@example.com'));
    $this->assertFileExists($this->store->getStatusPath());

    $decoded = json_decode(
      (string) file_get_contents($this->store->getStatusPath()),
      TRUE
    );
    $this->assertIsArray($decoded);
    $this->assertSame('abgearbeitet', $decoded['eins@example.com']['status']);
    $geaendert = (string) $decoded['eins@example.com']['geaendert'];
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

    $this->assertFalse($this->store->toggleStatus('eins@example.com'));
    $this->assertSame(
      ['gesamt' => 2, 'offen' => 2, 'abgearbeitet' => 0],
      $this->store->getCounts()
    );
    $decoded = json_decode(
      (string) file_get_contents($this->store->getStatusPath()),
      TRUE
    );
    $this->assertSame('offen', $decoded['eins@example.com']['status']);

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
   * Kaputte status.json wird wie ein leerer Status behandelt.
   */
  public function testCorruptStatusFileIsIgnored(): void {
    file_put_contents($this->store->getBewerbungenPath(), json_encode([
      'zeit' => '2026-04-01T10:00:00+02:00',
      'name' => 'Kaputt',
      'email' => 'kaputt@example.com',
    ]) . "\n");
    file_put_contents($this->store->getStatusPath(), '{kaputt');

    $entries = $this->store->getEntries();
    $this->assertSame('offen', $entries[0]['status']);
  }

  /**
   * Leere E-Mail-Adresse wird beim Setzen des Status abgelehnt.
   */
  public function testSetStatusRejectsEmptyEmail(): void {
    $this->expectException(\InvalidArgumentException::class);
    $this->store->setStatus('   ', TRUE);
  }

}
