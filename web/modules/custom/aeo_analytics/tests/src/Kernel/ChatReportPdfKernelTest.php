<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_analytics\Kernel;

use Drupal\aeo_analytics\Controller\ChatReportPdfController;
use Drupal\aeo_analytics\Controller\DashboardController;
use Drupal\aeo_analytics\Form\ChatReportPdfForm;
use Drupal\aeo_analytics\Service\ChatAnalyticsServiceInterface;
use Drupal\aeo_hub\Exception\LlmException;
use Drupal\aeo_hub\Service\LlmClientInterface;
use Drupal\Core\Form\FormState;
use Drupal\Core\Lock\DatabaseLockBackend;
use Drupal\Core\Session\UserSession;
use Drupal\KernelTests\KernelTestBase;
use Pdo\Sqlite;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * S22 (N14-N18): PDF-Export, Queue-Lock und Nachladen des Berichts.
 *
 * @group aeo_analytics
 */
final class ChatReportPdfKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'node', 'field', 'text', 'file', 'image', 'link',
    'block_content', 'dblog', 'media', 'ai', 'options', 'datetime', 'filter',
    'entity_reference_revisions', 'workflows', 'content_moderation',
    'paragraphs', 'aeo_multihub', 'aeo_sov', 'aeo_hub', 'aeo_analytics',
  ];

  /**
   * Anzahl der LLM-Aufrufe.
   */
  private int $llmCalls = 0;

  /**
   * Ob der LLM-Mock einen Fehler wirft.
   */
  private bool $llmFails = FALSE;

  /**
   * Zuletzt an das LLM uebergebener User-Prompt.
   */
  private string $lastPrompt = '';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installSchema('aeo_analytics', ['aeo_chat_log']);
    $this->installSchema('dblog', ['watchdog']);
    foreach (['user', 'node', 'content_moderation_state', 'aeo_hub'] as $entity_type) {
      $this->installEntitySchema($entity_type);
    }
    $this->installConfig(['system']);

    // SQLite kennt FROM_UNIXTIME() nicht, getStats() liefe sonst leer.
    $database = $this->container->get('database');
    if ($database->databaseType() === 'sqlite') {
      // PHP 8.4+: PDO::sqliteCreateFunction() ist deprecated,
      // createFunction() ist eine Instanzmethode von Pdo\Sqlite.
      $client = $database->getClientConnection();
      if ($client instanceof Sqlite) {
        $client->createFunction(
          'FROM_UNIXTIME',
          static fn ($ts, string $format): string => date(strtr($format, ['%' => '']), (int) $ts),
          2,
        );
      }
    }

    $llm = $this->createMock(LlmClientInterface::class);
    $llm->method('chat')->willReturnCallback(function (array $messages): array {
      $this->llmCalls++;
      $this->lastPrompt = $messages[1]['content'];
      if ($this->llmFails) {
        throw new LlmException('nicht erreichbar');
      }
      return ['content' => '{"sentiment":"gut"}', 'finish_reason' => 'stop'];
    });
    $this->container->set('aeo_hub.llm_client', $llm);
  }

  /**
   * N14: Ein alter Zeitraum bleibt nach dem Speichern im Cache.
   */
  public function testOldRangeStaysCached(): void {
    $this->service()->generateBusinessReportForRange('2020-01-01', '2020-01-31');
    $this->service()->generateBusinessReportForRange('2020-01-01', '2020-01-31');

    $this->assertSame(1, $this->llmCalls);
    $this->assertNotNull($this->state()->get('aeo_chat_report_2020-01-01_2020-01-31'));
  }

  /**
   * N14: Geloescht wird nach Erzeugungsdatum.
   */
  public function testRangeCleanupUsesGenerationDate(): void {
    $stale = 'aeo_chat_report_' . date('Y-m-d', time() - 86400) . '_' . date('Y-m-d');
    $this->state()->set($stale, [
      'report_type' => 'llm',
      'generated' => time() - 8 * 86400,
      'data' => [],
    ]);
    $this->state()->set('aeo_chat_report_keys', [$stale]);

    $this->service()->generateBusinessReportForRange('2020-01-01', '2020-01-31');

    $this->assertNull($this->state()->get($stale));
    $this->assertSame(['aeo_chat_report_2020-01-01_2020-01-31'], array_values($this->state()->get('aeo_chat_report_keys')));
  }

  /**
   * N14: Ein Ersatzbericht wird nicht gecacht, auch kein alter.
   */
  public function testRangeFallbackIsNotCached(): void {
    $key = 'aeo_chat_report_2020-02-01_2020-02-28';
    $this->llmFails = TRUE;
    $report = $this->service()->generateBusinessReportForRange('2020-02-01', '2020-02-28');
    $this->assertSame('statistical_fallback', $report['report_type']);
    $this->assertNull($this->state()->get($key));

    // Vor S22 gespeicherter Ersatzbericht.
    $this->state()->set($key, $report);
    $this->llmFails = FALSE;
    $this->assertSame('llm', $this->service()->generateBusinessReportForRange('2020-02-01', '2020-02-28')['report_type']);
    $this->assertSame(2, $this->llmCalls);
  }

  /**
   * N14: Keine GET-Route mehr, das PDF kommt als Antwort auf den POST.
   */
  public function testPdfOnlyViaFormPost(): void {
    $this->container->get('router.builder')->rebuild();
    $routes = $this->container->get('router.route_provider');
    $this->assertCount(0, $routes->getRoutesByNames(['aeo_analytics.chat_report_pdf']));
    $this->assertCount(1, $routes->getRoutesByNames(['aeo_analytics.chat_report_pdf_form']));

    $this->container->get('current_user')->setAccount(new UserSession(['uid' => 5]));
    $request = Request::create('/', 'POST');
    $request->setSession(new Session(new MockArraySessionStorage()));
    $this->container->get('request_stack')->push($request);

    $form_state = (new FormState())->setValues(['from' => '2020-01-01', 'to' => '2020-01-31']);
    $form = [];
    $this->container->get('class_resolver')
      ->getInstanceFromDefinition(ChatReportPdfForm::class)
      ->submitForm($form, $form_state);

    $response = $form_state->getResponse();
    $this->assertNotNull($response);
    $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
    $this->assertStringStartsWith('%PDF', (string) $response->getContent());
  }

  /**
   * N15: Die Beispielantworten stammen nur aus dem gewaehlten Zeitraum.
   */
  public function testAnswerSamplesRespectRange(): void {
    $this->log('2020-03-10 12:00:00', 'im Zeitraum');
    $this->log('2020-03-01 00:00:00', 'erster Tag');
    $this->log('2020-03-31 23:59:59', 'letzter Tag');
    $this->log('2020-02-29 23:59:59', 'davor');
    $this->log('2020-04-01 00:00:00', 'danach');

    $this->service()->generateBusinessReportForRange('2020-03-01', '2020-03-31');

    $data = json_decode(explode("\n\n", $this->lastPrompt)[0], TRUE, 512, JSON_THROW_ON_ERROR);
    $this->assertSame(
      ['letzter Tag', 'im Zeitraum', 'erster Tag'],
      array_column($data['answer_samples'], 'answer_excerpt'),
    );
  }

  /**
   * N15: Auch der Tagesbericht nimmt nur Antworten der letzten 30 Tage.
   */
  public function testDailyAnswerSamplesRespectWindow(): void {
    $this->log(date('Y-m-d H:i:s', time() - 60), 'neu');
    $this->log(date('Y-m-d H:i:s', time() - 40 * 86400), 'alt');

    $this->service()->generateBusinessReport(30, TRUE);

    $data = json_decode(explode("\n\n", $this->lastPrompt)[0], TRUE, 512, JSON_THROW_ON_ERROR);
    $this->assertSame(['neu'], array_column($data['answer_samples'], 'answer_excerpt'));
  }

  /**
   * N16: Schluessel aus dem LLM-JSON werden escaped, nichts doppelt.
   */
  public function testPdfEscaping(): void {
    $controller = $this->container->get('class_resolver')
      ->getInstanceFromDefinition(ChatReportPdfController::class);
    $value = [['<img src=x>' => 'A & B']];
    $html = (new \ReflectionMethod($controller, 'buildPdfHtml'))->invoke($controller, [], [
      'report_type' => 'llm',
      'data' => ['sentiment' => $value, 'product_interest' => $value],
    ], '2020-01-01', '2020-01-31');

    $this->assertStringNotContainsString('<img', $html);
    $this->assertStringNotContainsString('&amp;amp;', $html);
    $this->assertStringNotContainsString('&amp;lt;', $html);
    // Zusammenfassung, Stimmung und Produktinteresse, je einmal escaped.
    $this->assertSame(3, substr_count($html, '&lt;img src=x&gt;: A &amp; B'));
  }

  /**
   * N17: Haelt ein anderer Request den Lock, wird nicht eingereiht.
   */
  public function testEnqueueRespectsForeignLock(): void {
    $database = $this->container->get('database');
    $this->container->set('lock', new DatabaseLockBackend($database));
    $other = new DatabaseLockBackend($database);
    $this->assertTrue($other->acquire('aeo_chat_report_enqueue'));

    $this->assertFalse($this->service()->enqueueReport());
    $this->assertSame(0, $this->queueLength());

    $other->release('aeo_chat_report_enqueue');
    $this->assertTrue($this->service()->enqueueReport());
    $this->assertSame(1, $this->queueLength());
    // Der Lock ist danach wieder frei.
    $this->assertTrue($other->acquire('aeo_chat_report_enqueue'));
  }

  /**
   * N17: Das Flag wird unter dem Lock frisch gelesen.
   */
  public function testEnqueueSeesFlagSetByParallelRequest(): void {
    $flag = 'aeo_chat_report_pending_' . date('Ymd');
    // Dieser Request hat das Flag bereits als fehlend gelesen.
    $this->assertNull($this->state()->get($flag));
    // Ein anderer Prozess schreibt am State-Cache dieses Requests vorbei.
    $this->container->get('keyvalue')->get('state')->set($flag, TRUE);

    $this->assertFalse($this->service()->enqueueReport());
    $this->assertSame(0, $this->queueLength());
  }

  /**
   * N17: Ein doppelter Queue-Eintrag loest keinen zweiten LLM-Aufruf aus.
   */
  public function testDuplicateItemDoesNotCallLlmAgain(): void {
    $worker = $this->container->get('plugin.manager.queue_worker')
      ->createInstance('aeo_analytics_chat_report');
    $worker->processItem(['date' => date('Ymd')]);
    $worker->processItem(['date' => date('Ymd')]);

    $this->assertSame(1, $this->llmCalls);
  }

  /**
   * N18: Die Antwort meldet, ob noch ein Bericht aussteht.
   */
  public function testBusinessReportResponseFlagsPendingReport(): void {
    $this->assertSame([FALSE, TRUE], $this->fetchFlags(), 'Erster Ersatzbericht.');

    $this->service()->generateBusinessReport(30, TRUE);
    $this->assertSame([FALSE, FALSE], $this->fetchFlags(), 'Fertiger Bericht.');
  }

  /**
   * Ruft den Bericht-Endpunkt auf und liefert is_stale und is_pending.
   *
   * @return array<int, bool>
   *   Die beiden Flags.
   */
  private function fetchFlags(): array {
    $request = Request::create('/aeo-api/business-report', 'POST');
    $request->setSession(new Session(new MockArraySessionStorage()));
    $this->container->get('request_stack')->push($request);
    $request->headers->set('X-CSRF-Token', $this->container->get('csrf_token')->get());

    $response = $this->container->get('class_resolver')
      ->getInstanceFromDefinition(DashboardController::class)
      ->businessReport($request);
    $json = json_decode((string) $response->getContent(), TRUE, 512, JSON_THROW_ON_ERROR);
    return [$json['is_stale'], $json['is_pending']];
  }

  /**
   * Schreibt eine beantwortete Frage ins Chat-Log.
   */
  private function log(string $date, string $answer): void {
    $this->container->get('database')->insert('aeo_chat_log')->fields([
      'timestamp' => strtotime($date),
      'question' => 'Frage',
      'question_stem' => 'frage',
      'answer' => $answer,
      'sources' => '[]',
      'answered_ok' => 1,
    ])->execute();
  }

  /**
   * Anzahl der Eintraege in der Report-Queue.
   */
  private function queueLength(): int {
    return (int) $this->container->get('queue')->get('aeo_analytics_chat_report')->numberOfItems();
  }

  /**
   * Liefert den zu testenden Service.
   */
  private function service(): ChatAnalyticsServiceInterface {
    return $this->container->get('aeo_analytics.chat_analytics');
  }

  /**
   * Liefert den State-Service.
   */
  private function state(): object {
    return $this->container->get('state');
  }

}
