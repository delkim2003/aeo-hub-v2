<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_teamer_data\Kernel;

use Drupal\aeo_teamer_data\Controller\TeamerSubmitController;
use Drupal\aeo_teamer_data\TeamerDataStore;
use Drupal\KernelTests\KernelTestBase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Kernel-Tests fuer Loeschfrist und Admin-Mail der Teamer-Anmeldung.
 *
 * @group aeo_teamer_data
 */
final class TeamerDataRetentionTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'aeo_teamer_data'];

  /**
   * Temporaeres Datenverzeichnis.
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
      . '/aeo_teamer_retention_test_' . bin2hex(random_bytes(8));
    mkdir($this->dataDir, 0777, TRUE);
    $this->store = new TeamerDataStore($this->dataDir);
    $this->container->set('aeo_teamer_data.store', $this->store);
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    foreach (glob($this->dataDir . '/{,.}*', GLOB_BRACE) ?: [] as $file) {
      if (is_file($file)) {
        unlink($file);
      }
    }
    rmdir($this->dataDir);
    parent::tearDown();
  }

  /**
   * Abgearbeitet und aelter als die Frist: Zeile und Status sind weg.
   */
  public function testExpiredDoneEntryIsDeleted(): void {
    $this->addEntry('alt@example.com');
    $this->addEntry('offen@example.com');
    $this->writeStatus([$this->key('alt@example.com') => $this->done('-31 days')]);

    $this->assertSame(1, $this->store->purgeExpired());

    $this->assertSame(['offen@example.com'], array_column($this->store->getEntries(), 'email'));
    $this->assertStringNotContainsString('alt@example.com', $this->read($this->store->getBewerbungenPath()));
    $this->assertStringNotContainsString($this->key('alt@example.com'), $this->read($this->store->getStatusPath()));
  }

  /**
   * Vor Fristablauf, offen oder wieder geoeffnet: nichts wird geloescht.
   */
  public function testRecentAndOpenEntriesStay(): void {
    $this->addEntry('frisch@example.com');
    $this->addEntry('offen@example.com');
    $this->addEntry('ohne@example.com');
    $this->writeStatus([
      $this->key('frisch@example.com') => $this->done('-29 days'),
      $this->key('offen@example.com') => ['status' => 'offen'] + $this->done('-90 days'),
    ]);
    $before = $this->read($this->store->getBewerbungenPath());

    $this->assertSame(0, $this->store->purgeExpired());

    $this->assertSame($before, $this->read($this->store->getBewerbungenPath()));
  }

  /**
   * Der Cron-Hook loest den Loeschlauf aus.
   */
  public function testCronPurges(): void {
    $this->addEntry('alt@example.com');
    $this->writeStatus([$this->key('alt@example.com') => $this->done('-31 days')]);

    $this->container->get('module_handler')->invoke('aeo_teamer_data', 'cron');

    $this->assertSame([], $this->store->getEntries());
  }

  /**
   * Der Legacy-Schluessel (E-Mail im Klartext) wird mitgeloescht.
   */
  public function testLegacyStatusKeyIsRemoved(): void {
    $this->addEntry('legacy@example.com');
    $this->writeStatus(['legacy@example.com' => $this->done('-31 days')]);

    $this->assertSame(1, $this->store->purgeExpired());

    $this->assertStringNotContainsString('legacy@example.com', $this->read($this->store->getStatusPath()));
  }

  /**
   * Eine offene Zweitanmeldung erbt den alten Legacy-Status nicht.
   */
  public function testSecondSignupDoesNotInheritLegacyStatus(): void {
    $this->addEntry('doppelt@example.com', '2026-01-01T10:00:00+01:00');
    $this->addEntry('doppelt@example.com', '2026-02-01T10:00:00+01:00');
    $this->writeStatus([
      'doppelt@example.com' => $this->done('-90 days'),
      $this->key('doppelt@example.com', '2026-01-01T10:00:00+01:00') => $this->done('-31 days'),
    ]);

    $this->assertSame(1, $this->store->purgeExpired());
    $this->assertSame(0, $this->store->purgeExpired());

    $this->assertSame(['offen'], array_column($this->store->getEntries(), 'status'));
  }

  /**
   * Ohne Zeitstempel beginnt die Frist beim ersten Lauf.
   */
  public function testMissingTimestampStartsRetention(): void {
    $this->addEntry('ohnezeit@example.com');
    $this->writeStatus([$this->key('ohnezeit@example.com') => ['status' => 'abgearbeitet']]);

    $this->assertSame(0, $this->store->purgeExpired());

    $this->assertNotSame('', $this->store->getEntries()[0]['geaendert']);
    $later = new \DateTimeImmutable('+31 days');
    $this->assertSame(1, $this->store->purgeExpired($later));
  }

  /**
   * Bei defekter Statusdatei wird nichts geloescht.
   */
  public function testDefectiveStatusFileDeletesNothing(): void {
    $this->addEntry('alt@example.com');
    file_put_contents($this->store->getStatusPath(), '{kaputt');
    $before = $this->read($this->store->getBewerbungenPath());

    try {
      $this->store->purgeExpired();
      $this->fail('RuntimeException erwartet.');
    }
    catch (\RuntimeException) {
      $this->assertSame($before, $this->read($this->store->getBewerbungenPath()));
    }
  }

  /**
   * Die Admin-Mail enthaelt weder Name noch E-Mail der Anmeldung.
   */
  public function testAdminMailContainsNoPersonalData(): void {
    $this->config('system.site')->set('mail', 'admin@example.com')->save();
    $request = Request::create('/teamer-anmeldung/submit', 'POST', [
      'name' => 'Zacharias Quittenbaum',
      'email' => 'zacharias.quittenbaum@example.org',
      'consent' => '1',
    ], ['teamer_form' => '1'], [], [
      'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
    ]);
    $controller = new TeamerSubmitController($this->store, $this->container->get('flood'));

    $this->assertSame(303, $controller->submit($request)->getStatusCode());

    $mails = $this->container->get('state')->get('system.test_mail_collector', []);
    $this->assertCount(1, $mails);
    $this->assertStringContainsString('neue Anmeldung', $mails[0]['body']);
    $all = print_r($mails[0], TRUE);
    $this->assertStringNotContainsStringIgnoringCase('Zacharias', $all);
    $this->assertStringNotContainsStringIgnoringCase('Quittenbaum', $all);
  }

  /**
   * Haengt eine Anmeldung an.
   */
  private function addEntry(string $email, string $zeit = '2026-01-10T09:00:00+01:00'): void {
    $this->store->appendEntry(['zeit' => $zeit, 'name' => 'Test', 'email' => $email]);
  }

  /**
   * Bildet den Status-Schluessel wie der Store.
   */
  private function key(string $email, string $zeit = '2026-01-10T09:00:00+01:00'): string {
    return hash('sha256', $zeit . '|' . $email);
  }

  /**
   * Baut einen Status 'abgearbeitet' mit relativem Zeitstempel.
   *
   * @return array{status: string, geaendert: string}
   *   Der Statuswert.
   */
  private function done(string $relative): array {
    return [
      'status' => 'abgearbeitet',
      'geaendert' => (new \DateTimeImmutable($relative))->format(\DateTimeInterface::ATOM),
    ];
  }

  /**
   * Schreibt status.json direkt.
   *
   * @param array<string, array<string, string>> $status
   *   Statusdaten.
   */
  private function writeStatus(array $status): void {
    file_put_contents($this->store->getStatusPath(), json_encode($status));
  }

  /**
   * Liest eine Datei.
   */
  private function read(string $path): string {
    return (string) file_get_contents($path);
  }

}
