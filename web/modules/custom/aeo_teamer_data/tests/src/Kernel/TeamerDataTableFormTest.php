<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_teamer_data\Kernel;

use Drupal\aeo_teamer_data\Form\TeamerDataTableForm;
use Drupal\aeo_teamer_data\TeamerDataStore;
use Drupal\Core\Form\EnforcedResponseException;
use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Kernel-Tests fuer das TeamerDataTableForm.
 *
 * Prueft die beiden Regressionen am Umschalt-Formular:
 * 1. Das Form-Objekt uebersteht die Form-Cache-Serialisierung.
 * 2. Die Toggle-Buttons sind echte FAPI-Elemente und loesen submitForm aus.
 *
 * @group aeo_teamer_data
 */
final class TeamerDataTableFormTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'aeo_teamer_data'];

  /**
   * Meldung bei fehlgeschlagenem Speichern.
   */
  private const SAVE_FAILED = 'Der Status für fehler@example.com konnte nicht geändert werden. Der bisherige Stand bleibt unverändert.';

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
      . '/aeo_teamer_table_test_' . bin2hex(random_bytes(8));
    mkdir($this->dataDir, 0777, TRUE);
    $this->store = new TeamerDataStore($this->dataDir);
    $this->container->set('aeo_teamer_data.store', $this->store);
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
   * Das Form-Objekt uebersteht eine Form-Cache-Serialisierung.
   *
   * Vor dem Fix fiel das private readonly Store-Property bei der
   * Serialisierung weg und war nach dem Unserialisieren uninitialisiert.
   */
  public function testFormSurvivesFormCacheSerialization(): void {
    $this->store->appendEntry([
      'zeit' => '2026-05-01T10:00:00+02:00',
      'name' => 'Serie Eintrag',
      'email' => 'serie@example.com',
    ]);

    $form_builder = $this->container->get('form_builder');
    $form_state = new FormState();
    $form_builder->buildForm(TeamerDataTableForm::class, $form_state);

    $cacheable = $form_state->getCacheableArray();
    $restored = unserialize(serialize($cacheable), ['allowed_classes' => [TeamerDataTableForm::class]]);
    $this->assertIsArray($restored);

    $object = $restored['build_info']['callback_object'];
    $this->assertInstanceOf(TeamerDataTableForm::class, $object);

    $rebuilt = $object->buildForm([], new FormState());
    $this->assertArrayHasKey('table', $rebuilt);
    $this->assertArrayHasKey(0, $rebuilt['table']);
    $this->assertSame('submit', $rebuilt['table'][0]['action']['#type']);
  }

  /**
   * Der Toggle-Button ist ein echtes FAPI-Element und loest submitForm aus.
   */
  public function testToggleButtonTriggersSubmit(): void {
    $this->store->appendEntry([
      'zeit' => '2026-05-01T10:00:00+02:00',
      'name' => 'Offen Eintrag',
      'email' => 'offen@example.com',
    ]);
    $entries = $this->store->getEntries();
    $this->assertSame('offen', $entries[0]['status']);

    $this->submitToggle('toggle_' . $entries[0]['key'], 'Als abgearbeitet markieren');

    $this->assertSame('abgearbeitet', $this->store->getEntries()[0]['status']);
  }

  /**
   * Ein Klick aus einem veralteten Tab aendert nichts.
   */
  public function testStaleClickChangesNothing(): void {
    foreach (['a', 'b'] as $name) {
      $this->store->appendEntry([
        'zeit' => '2026-05-01T10:00:00+02:00',
        'name' => $name,
        'email' => $name . '@example.com',
      ]);
    }
    $key = $this->store->getEntries()[1]['key'];
    $done = 'Als abgearbeitet markieren';

    // Unbekannter Eintrag, sowie ein Button, der inzwischen anders heisst.
    $this->assertSame(['Seite veraltet, bitte neu laden.'], $this->post('toggle_weg', $done));
    $this->assertSame(['Seite veraltet, bitte neu laden.'], $this->post('toggle_' . $key, 'Als offen markieren'));
    $this->assertSame(['offen', 'offen'], array_column($this->store->getEntries(), 'status'));

    // Der korrekte Klick trifft genau diesen Eintrag.
    $this->assertNull($this->post('toggle_' . $key, $done));
    $this->assertSame(['offen', 'abgearbeitet'], array_column($this->store->getEntries(), 'status'));
    // Derselbe Klick noch einmal schaltet nicht zurueck.
    $this->assertSame(['Seite veraltet, bitte neu laden.'], $this->post('toggle_' . $key, $done));
    $this->assertSame(['offen', 'abgearbeitet'], array_column($this->store->getEntries(), 'status'));
  }

  /**
   * Ein Defekt erscheint als Meldung, nicht als Exception.
   */
  public function testDefectiveStatusFileShowsMessage(): void {
    $key = $this->addEntry();
    file_put_contents($this->store->getStatusPath(), '{kaputt');

    $this->assertNull($this->post('toggle_' . $key, 'Als abgearbeitet markieren'));

    $errors = $this->errorMessages();
    $this->assertContains('Die Statusdatei ist defekt, die Stati sind derzeit unbekannt. Bitte den Administrator verständigen.', $errors);
    $this->assertContains(self::SAVE_FAILED, $errors);
    $this->assertSame('{kaputt', file_get_contents($this->store->getStatusPath()));
  }

  /**
   * Schlaegt das Speichern fehl, bleibt der alte Zustand bestehen.
   */
  public function testWriteFailureShowsMessageAndKeepsState(): void {
    $key = $this->addEntry();
    $this->store->setStatus('anderer', TRUE);
    $before = file_get_contents($this->store->getStatusPath());
    // Ein Verzeichnis an Stelle der Sperrdatei laesst das Schreiben scheitern.
    unlink($this->store->getStatusPath() . '.lock');
    mkdir($this->store->getStatusPath() . '.lock');

    $this->assertNull($this->post('toggle_' . $key, 'Als abgearbeitet markieren'));

    $this->assertSame([self::SAVE_FAILED], $this->errorMessages());
    $this->assertSame($before, file_get_contents($this->store->getStatusPath()));
  }

  /**
   * Legt einen Eintrag an.
   *
   * @return string
   *   Schluessel des Eintrags.
   */
  private function addEntry(): string {
    $this->store->appendEntry([
      'zeit' => '2026-05-01T10:00:00+02:00',
      'name' => 'Eintrag',
      'email' => 'fehler@example.com',
    ]);
    return $this->store->getEntries()[0]['key'];
  }

  /**
   * Gibt die Fehlermeldungen des Messengers als Strings zurueck.
   *
   * @return string[]
   *   Die Meldungen.
   */
  private function errorMessages(): array {
    return array_values(array_map(
      'strval',
      $this->container->get('messenger')->messagesByType('error')
    ));
  }

  /**
   * Sendet einen echten POST ohne setProgrammed().
   *
   * @return string[]|null
   *   Die Fehler, oder NULL wenn abgesendet und umgeleitet wurde.
   */
  private function post(string $name, string $value): ?array {
    $stack = $this->container->get('request_stack');
    $request = Request::create('/admin/teamer-daten', 'POST', [
      'form_id' => 'aeo_teamer_data_table_form',
      $name => $value,
    ]);
    $request->setSession($stack->getSession());
    $stack->push($request);
    $form_state = new FormState();
    try {
      $this->container->get('form_builder')->buildForm(TeamerDataTableForm::class, $form_state);
      return array_values(array_map('strval', $form_state->getErrors()));
    }
    catch (EnforcedResponseException) {
      return NULL;
    }
    finally {
      $stack->pop();
      $form_state->clearErrors();
    }
  }

  /**
   * Sendet ein programmiertes Formular-Submit fuer einen Toggle-Button ab.
   *
   * @param string $name
   *   Name des Submit-Buttons (toggle_<index>).
   * @param string $value
   *   Beschriftung des Submit-Buttons.
   */
  private function submitToggle(string $name, string $value): void {
    $request_stack = $this->container->get('request_stack');
    $request = Request::create('/admin/teamer-daten', 'POST', [
      'form_id' => 'aeo_teamer_data_table_form',
      $name => $value,
    ]);
    $request->setSession($request_stack->getSession());

    $form_state = new FormState();
    $form_state->setRequestMethod('POST');
    $form_state->setProgrammed(TRUE);
    $form_state->setUserInput([
      'form_id' => 'aeo_teamer_data_table_form',
      $name => $value,
    ]);

    $request_stack->push($request);
    try {
      $this->container->get('form_builder')
        ->buildForm(TeamerDataTableForm::class, $form_state);
    }
    finally {
      $request_stack->pop();
    }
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
