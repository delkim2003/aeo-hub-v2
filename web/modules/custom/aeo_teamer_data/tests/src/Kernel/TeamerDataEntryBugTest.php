<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_teamer_data\Kernel;

use Drupal\aeo_teamer_data\Controller\TeamerSubmitController;
use Drupal\aeo_teamer_data\TeamerDataStore;
use Drupal\KernelTests\KernelTestBase;
use Psr\Log\AbstractLogger;
use Symfony\Component\HttpFoundation\Request;

/**
 * Regressionstests fuer Daten-Bugs im TeamerDataStore.
 *
 * @group aeo_teamer_data
 */
final class TeamerDataEntryBugTest extends KernelTestBase {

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
      . '/aeo_teamer_bug_test_' . bin2hex(random_bytes(8));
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
   * ToggleEntry trifft auch nach einer neuen Anmeldung den richtigen Eintrag.
   */
  public function testToggleEntryTargetsCorrectEntryAfterNewRegistration(): void {
    $this->writeBewerbungen([
      ['zeit' => '2026-01-10T09:00:00+01:00', 'name' => 'Alter', 'email' => 'alt@example.com'],
      ['zeit' => '2026-01-10T10:00:00+01:00', 'name' => 'Ziel', 'email' => 'ziel@example.com'],
    ]);

    // Eine neue Anmeldung trifft zwischen Laden und Klick ein und rutscht
    // nach ganz vorne in die Tabelle.
    $this->store->appendEntry([
      'zeit' => '2026-01-10T11:00:00+01:00',
      'name' => 'Neu',
      'email' => 'neu@example.com',
    ]);

    $this->assertTrue(
      $this->store->toggleEntry('2026-01-10T10:00:00+01:00', 'ziel@example.com')
    );

    $statuses = $this->statusByEmail();
    $this->assertSame('abgearbeitet', $statuses['ziel@example.com']);
    $this->assertSame('offen', $statuses['alt@example.com']);
    $this->assertSame('offen', $statuses['neu@example.com']);
  }

  /**
   * Zwei Eintraege derselben E-Mail bleiben unabhaengig voneinander.
   */
  public function testSecondEntrySameEmailStaysOpen(): void {
    $this->writeBewerbungen([
      ['zeit' => '2026-01-10T09:00:00+01:00', 'name' => 'Erste', 'email' => 'dup@example.com'],
      ['zeit' => '2026-01-11T10:00:00+01:00', 'name' => 'Zweite', 'email' => 'dup@example.com'],
    ]);

    $this->assertTrue(
      $this->store->toggleEntry('2026-01-10T09:00:00+01:00', 'dup@example.com')
    );

    $statuses = $this->statusByZeit();
    $this->assertSame('abgearbeitet', $statuses['2026-01-10T09:00:00+01:00']);
    $this->assertSame('offen', $statuses['2026-01-11T10:00:00+01:00']);
  }

  /**
   * Kaputte status.json wird nicht ueberschrieben und fuehrt zum Abbruch.
   */
  public function testToggleEntryAbortsOnCorruptStatusFile(): void {
    $this->writeBewerbungen([
      ['zeit' => '2026-01-10T09:00:00+01:00', 'name' => 'Alt', 'email' => 'alt@example.com'],
    ]);
    file_put_contents($this->store->getStatusPath(), '{kaputt');

    $thrown = FALSE;
    try {
      $this->store->toggleEntry('2026-01-10T09:00:00+01:00', 'alt@example.com');
    }
    catch (\RuntimeException $e) {
      $thrown = TRUE;
    }

    $this->assertTrue(
      $thrown,
      'toggleEntry muss bei kaputter status.json eine RuntimeException werfen.'
    );
    $this->assertSame(
      '{kaputt',
      (string) file_get_contents($this->store->getStatusPath())
    );
  }

  /**
   * Fehlgeschlagenes appendEntry wird protokolliert und an den Browser gereicht.
   */
  public function testFailedAppendLogsError(): void {
    $collector = new class extends AbstractLogger {

      /**
       * Gesammelte Meldungen.
       *
       * @var array<int, string>
       */
      public array $messages = [];

      /**
       * {@inheritdoc}
       */
      public function log($level, string|\Stringable $message, array $context = []): void {
        $this->messages[] = (string) $message;
      }

    };

    \Drupal::service('logger.factory')->addLogger($collector);

    $badStore = new TeamerDataStore('/proc/aeo_teamer_bug_test');
    $request = $this->buildPostRequest([
      'name' => 'Max Mustermann',
      'email' => 'max@example.com',
      'consent' => '1',
    ]);
    $request->cookies->set('teamer_form', '1');

    $controller = new TeamerSubmitController($badStore, $this->container->get('flood'));
    $response = $controller->submit($request);

    $this->assertSame(400, $response->getStatusCode());
    $this->assertNotEmpty($collector->messages);
    $this->assertStringContainsString(
      'nicht gespeichert',
      implode("\n", $collector->messages)
    );
  }

  /**
   * Schreibt JSONL-Zeilen in die Bewerbungsdatei.
   *
   * @param array<int, array<string, string>> $rows
   *   Die zu schreibenden Eintraege.
   */
  private function writeBewerbungen(array $rows): void {
    $lines = [];
    foreach ($rows as $row) {
      $lines[] = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    file_put_contents($this->store->getBewerbungenPath(), implode("\n", $lines) . "\n");
  }

  /**
   * Liefert den Status je E-Mail-Adresse.
   *
   * @return array<string, string>
   *   E-Mail-Adresse zu Status.
   */
  private function statusByEmail(): array {
    $statuses = [];
    foreach ($this->store->getEntries() as $entry) {
      $statuses[$entry['email']] = $entry['status'];
    }
    return $statuses;
  }

  /**
   * Liefert den Status je Zeitstempel.
   *
   * @return array<string, string>
   *   Zeitstempel zu Status.
   */
  private function statusByZeit(): array {
    $statuses = [];
    foreach ($this->store->getEntries() as $entry) {
      $statuses[$entry['zeit']] = $entry['status'];
    }
    return $statuses;
  }

  /**
   * Baut eine Formular-POST-Anfrage.
   *
   * @param array<string, string> $params
   *   POST-Parameter.
   *
   * @return \Symfony\Component\HttpFoundation\Request
   *   Die Anfrage.
   */
  private function buildPostRequest(array $params): Request {
    return Request::create(
      '/teamer-anmeldung/submit',
      'POST',
      $params,
      [],
      [],
      ['CONTENT_TYPE' => 'application/x-www-form-urlencoded']
    );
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
