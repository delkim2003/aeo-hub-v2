<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_teamer_data\Kernel;

use Drupal\aeo_teamer_data\Controller\TeamerSubmitController;
use Drupal\aeo_teamer_data\TeamerDataStore;
use Drupal\KernelTests\KernelTestBase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kernel-Tests fuer den TeamerSubmitController.
 *
 * @group aeo_teamer_data
 */
final class TeamerSubmitRouteTest extends KernelTestBase {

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
      . '/aeo_teamer_submit_test_' . bin2hex(random_bytes(8));
    mkdir($this->dataDir, 0777, TRUE);
    $this->store = new TeamerDataStore($this->dataDir);
    $this->container->set('aeo_teamer_data.store', $this->store);
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    if (is_dir($this->dataDir)) {
      foreach (glob($this->dataDir . '/{,.}*', GLOB_BRACE) ?: [] as $file) {
        if (is_file($file)) {
          unlink($file);
        }
      }
      rmdir($this->dataDir);
    }
    parent::tearDown();
  }

  /**
   * Die Route ist ueber den Route-Provider vorhanden.
   */
  public function testRouteExists(): void {
    $provider = $this->container->get('router.route_provider');
    $route = $provider->getRouteByName('teamer_anmeldung.submit');
    $this->assertNotNull($route);
    $this->assertSame('/teamer-anmeldung/submit', $route->getPath());
    $this->assertContains('POST', $route->getMethods());
  }

  /**
   * Fuegt einen Formular-POST aus und liefert 303 mit Danke-Redirect.
   */
  public function testValidSubmitRedirectsAndStores(): void {
    $request = $this->buildPostRequest([
      'name' => 'Max Mustermann',
      'email' => 'max@example.com',
      'consent' => '1',
    ]);
    $request->cookies->set('teamer_form', '1');

    $response = $this->callController($request);

    $this->assertSame(303, $response->getStatusCode());
    $this->assertSame(
      '/teamer-anmeldung/danke.html',
      $response->headers->get('Location')
    );

    $entries = $this->store->getEntries();
    $this->assertCount(1, $entries);
    $this->assertSame('max@example.com', $entries[0]['email']);
    $this->assertSame('Max Mustermann', $entries[0]['name']);
  }

  /**
   * Honeypot gefuellt: stiller Erfolg, kein Eintrag.
   */
  public function testHoneypotSkipsStorage(): void {
    $request = $this->buildPostRequest([
      'name' => 'Bot',
      'email' => 'bot@example.com',
      'consent' => '1',
      'website' => 'https://spam.example.com',
    ]);
    $request->cookies->set('teamer_form', '1');

    $response = $this->callController($request);

    $this->assertSame(303, $response->getStatusCode());
    $this->assertSame(
      '/teamer-anmeldung/danke.html',
      $response->headers->get('Location')
    );
    $this->assertSame([], $this->store->getEntries());
  }

  /**
   * Fehlende Einwilligung fuehrt zu 400.
   */
  public function testMissingConsentReturns400(): void {
    $request = $this->buildPostRequest([
      'name' => 'Max Mustermann',
      'email' => 'max@example.com',
    ]);
    $request->cookies->set('teamer_form', '1');

    $response = $this->callController($request);

    $this->assertSame(400, $response->getStatusCode());
    $this->assertStringContainsString(
      '<title>Fehler - Watercraft Teamer-Programm</title>',
      (string) $response->getContent()
    );
    $this->assertSame([], $this->store->getEntries());
  }

  /**
   * Fehlendes Cookie fuehrt zu 400.
   */
  public function testMissingCookieReturns400(): void {
    $request = $this->buildPostRequest([
      'name' => 'Max Mustermann',
      'email' => 'max@example.com',
      'consent' => '1',
    ]);

    $response = $this->callController($request);

    $this->assertSame(400, $response->getStatusCode());
    $this->assertSame([], $this->store->getEntries());
  }

  /**
   * Falscher Content-Type fuehrt zu 400.
   */
  public function testWrongContentTypeReturns400(): void {
    $request = $this->buildPostRequest([
      'name' => 'Max Mustermann',
      'email' => 'max@example.com',
      'consent' => '1',
    ]);
    $request->cookies->set('teamer_form', '1');
    $request->server->set('CONTENT_TYPE', 'application/json');

    $response = $this->callController($request);

    $this->assertSame(400, $response->getStatusCode());
    $this->assertSame([], $this->store->getEntries());
  }

  /**
   * Ab dem Grenzwert wird weder gespeichert noch eine Mail verschickt.
   */
  public function testFloodLimitStopsStorageAndMail(): void {
    $this->config('system.site')->set('mail', 'admin@example.com')->save();
    $submit = function (): Response {
      $request = $this->buildPostRequest([
        'name' => 'Max Mustermann',
        'email' => 'max@example.com',
        'consent' => '1',
      ]);
      $request->cookies->set('teamer_form', '1');
      return $this->callController($request);
    };

    for ($i = 0; $i < 5; $i++) {
      $this->assertSame(303, $submit()->getStatusCode());
    }
    $response = $submit();

    $this->assertSame(429, $response->getStatusCode());
    $this->assertStringContainsString('Zu viele Versuche', (string) $response->getContent());
    $this->assertCount(5, $this->store->getEntries());
    $this->assertCount(5, $this->container->get('state')->get('system.test_mail_collector', []));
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
      [
        'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
      ]
    );
  }

  /**
   * Ruft den Controller direkt auf.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   Die Anfrage.
   *
   * @return \Symfony\Component\HttpFoundation\Response
   *   Die Antwort des Controllers.
   */
  private function callController(Request $request): Response {
    $controller = new TeamerSubmitController(
      $this->store,
      $this->container->get('flood')
    );
    return $controller->submit($request);
  }

}
