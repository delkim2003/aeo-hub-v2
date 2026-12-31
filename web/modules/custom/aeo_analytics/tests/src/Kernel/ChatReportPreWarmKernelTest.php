<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_analytics\Kernel;

use Drupal\aeo_analytics\Controller\DashboardController;
use Drupal\aeo_analytics\Service\ChatAnalyticsServiceInterface;
use Drupal\aeo_hub\Exception\LlmException;
use Drupal\aeo_hub\Service\LlmClientInterface;
use Drupal\aeo_hub\Service\SitemapGeneratorInterface;
use Drupal\Core\Database\DatabaseExceptionWrapper;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Fix-Paket D: Der Chat-Bericht blockiert keinen Seitenaufruf mehr.
 *
 * @group aeo_analytics
 */
final class ChatReportPreWarmKernelTest extends KernelTestBase {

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
   * Anzahl der LLM-Aufrufe im aktuellen Test.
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
      $database->getClientConnection()->sqliteCreateFunction(
        'FROM_UNIXTIME',
        static fn ($ts, string $format): string => date(strtr($format, ['%' => '']), (int) $ts),
        2,
      );
    }
    $database->insert('aeo_chat_log')->fields([
      'timestamp' => time() - 60,
      'question' => 'Welche Boilies im Winter?',
      'question_stem' => 'boilie winter',
      'answer' => 'Kleine.',
      'sources' => '[]',
      'answered_ok' => 1,
    ])->execute();

    $llm = $this->createMock(LlmClientInterface::class);
    $llm->method('chat')->willReturnCallback(function (array $messages, array $options = []): array {
      $this->llmCalls++;
      $this->lastPrompt = $messages[1]['content'];
      if ($this->llmFails) {
        throw new LlmException('nicht erreichbar');
      }
      $this->assertSame(8000, $options['max_tokens']);
      return ['content' => '{"sentiment":"gut"}', 'finish_reason' => 'stop'];
    });
    $this->container->set('aeo_hub.llm_client', $llm);
  }

  /**
   * Der Worker erzeugt den heutigen Bericht und loescht das Pending-Flag.
   */
  public function testWorkerGeneratesTodaysReportAndClearsFlag(): void {
    $this->assertTrue($this->service()->enqueueReport());
    $queue = $this->queue();
    $item = $queue->claimItem();
    $this->assertNotFalse($item);

    $this->container->get('plugin.manager.queue_worker')
      ->createInstance('aeo_analytics_chat_report')
      ->processItem($item->data);

    $report = $this->state()->get($this->todayKey());
    $this->assertSame('llm', $report['report_type']);
    $this->assertSame($report, $this->state()->get('aeo_chat_report_last_good'));
    $this->assertNull($this->state()->get($this->flagKey()));
    $this->assertSame(1, $this->llmCalls);
    $this->assertTrue($this->service()->getReportStatus()['fresh']);
  }

  /**
   * Ohne heutigen Bericht kommt der letzte gute Stand, ohne LLM-Aufruf.
   */
  public function testStaleReportIsServedWithoutLlm(): void {
    $this->state()->set('aeo_chat_report_last_good', $this->oldReport(50));

    $status = $this->service()->getReportStatus();
    $this->assertSame([FALSE, TRUE, 50], [$status['fresh'], $status['stale'], $status['age_hours']]);
    $this->assertSame(0, $this->queue()->numberOfItems(), 'Status liest nur.');

    $report = $this->service()->getStaleOrQuick();
    $this->assertTrue($report['is_stale']);
    $this->assertSame(50, $report['age_hours']);
    $this->assertSame('alt', $report['data']['sentiment']);
    $this->assertSame(1, $this->queue()->numberOfItems());
    $this->assertSame(0, $this->llmCalls);
  }

  /**
   * Ohne jeden Stand kommt der statistische Fallback, ohne LLM-Aufruf.
   */
  public function testQuickFallbackWithoutAnyReport(): void {
    $report = $this->service()->getStaleOrQuick();

    $this->assertSame('statistical_fallback', $report['report_type']);
    $this->assertFalse($report['is_stale']);
    $this->assertNotEmpty($report['data']['top_themes']);
    $this->assertNull($this->state()->get($this->todayKey()), 'Fallback darf den Pre-Warm nicht verdraengen.');
    $this->assertSame(1, $this->queue()->numberOfItems());
    $this->assertSame(0, $this->llmCalls);
  }

  /**
   * Das Pending-Flag verhindert doppelte Queue-Items.
   */
  public function testPendingFlagPreventsStampede(): void {
    $this->service()->getStaleOrQuick();
    $this->service()->getStaleOrQuick();
    aeo_analytics_cron();
    $this->assertSame(1, $this->queue()->numberOfItems());

    // Der manuelle Refresh (force) geht am Flag vorbei.
    $this->assertTrue($this->service()->enqueueReport(TRUE));
    $this->assertSame(2, $this->queue()->numberOfItems());
  }

  /**
   * Cron waermt nur vor, wenn der heutige Bericht fehlt.
   */
  public function testCronEnqueuesOnlyWhenReportIsMissing(): void {
    $this->state()->set($this->todayKey(), $this->oldReport(0));
    aeo_analytics_cron();
    $this->assertSame(0, $this->queue()->numberOfItems());

    $this->state()->delete($this->todayKey());
    aeo_analytics_cron();
    $this->assertSame(1, $this->queue()->numberOfItems());
    $this->assertSame(0, $this->llmCalls);
  }

  /**
   * Fehlschlag und Zeitraum-Export ueberschreiben last_good nicht.
   */
  public function testLastGoodOnlyFromSuccessfulDailyReport(): void {
    $old = $this->oldReport(30);
    $this->state()->set('aeo_chat_report_last_good', $old);

    $this->service()->generateBusinessReportForRange(date('Y-m-d'), date('Y-m-d'));
    $this->assertSame($old, $this->state()->get('aeo_chat_report_last_good'));

    $this->llmFails = TRUE;
    $this->service()->generateBusinessReport(30, TRUE);
    $this->assertSame($old, $this->state()->get('aeo_chat_report_last_good'));
  }

  /**
   * Weder Datensammlung noch Seitenaufbau rufen das LLM auf.
   */
  public function testDashboardNeverCallsLlm(): void {
    // Die Hub-Statistik fragt die Tabelle dieses Feldes direkt ab.
    FieldStorageConfig::create([
      'entity_type' => 'node',
      'field_name' => 'field_hub_reference',
      'type' => 'entity_reference',
      'settings' => ['target_type' => 'aeo_hub'],
    ])->save();
    // Der Sitemap-Generator braucht Felder, die hier nicht installiert sind.
    $this->container->set('aeo_hub.sitemap_generator', $this->createStub(SitemapGeneratorInterface::class));
    $data = $this->container->get('aeo_analytics.dashboard_data')->buildDashboardData();
    $this->assertArrayNotHasKey('chatBusinessReport', $data);

    $this->state()->set('aeo_chat_report_last_good', $this->oldReport(50));
    $controller = $this->controller();
    $method = new \ReflectionMethod($controller, 'buildChatAnalyticsSection');
    $section = $method->invoke($controller, ['total_questions' => 1]);

    $details = $section['business_report'];
    $this->assertFalse($details['#open']);
    $this->assertSame(
      '/aeo-api/business-report',
      $details['content']['#attributes']['data-endpoint'],
    );
    $this->assertSame(['aeo_analytics/chat_business_report'], $details['#attached']['library']);
    $title = (string) $details['#title'];
    $this->assertStringContainsString('<span class="aeo-chat-report-badge aeo-chat-report-badge--llm">', $title);
    $this->assertStringContainsString('älter als 48 Stunden', $title);
    $this->assertSame(0, $this->llmCalls);
    $this->assertSame(0, $this->queue()->numberOfItems());
  }

  /**
   * Der Endpoint prueft das CSRF-Token und liefert den Stand ohne LLM.
   */
  public function testEndpointReturnsStaleReport(): void {
    $this->state()->set('aeo_chat_report_last_good', $this->oldReport(50));
    $controller = $this->controller();
    $request = Request::create('/aeo-api/business-report', 'POST');
    $this->assertSame(403, $controller->businessReport($request)->getStatusCode());

    $request->headers->set('X-CSRF-Token', $this->container->get('csrf_token')->get());
    $response = $controller->businessReport($request);
    $this->assertSame(200, $response->getStatusCode());
    $json = json_decode((string) $response->getContent(), TRUE);
    $this->assertTrue($json['is_stale']);
    $this->assertSame(50, $json['age_hours']);
    $this->assertStringContainsString('alt', $json['html']);
    $this->assertStringContainsString('älter als 48 Stunden', $json['html']);
    $this->assertSame(0, $this->llmCalls);
  }

  /**
   * Ersatzbericht liegt nie unter dem Tagesschluessel, Retry folgt.
   */
  public function testFailedReportIsStoredSeparatelyAndRetried(): void {
    $this->llmFails = TRUE;
    $this->runCronAndWorker();

    $this->assertNull($this->state()->get($this->todayKey()));
    $this->assertSame('statistical_fallback', $this->state()->get($this->variantKey('fallback'))['report_type']);
    $this->assertSame(1, $this->state()->get($this->variantKey('retries')));
    $this->assertFalse($this->service()->getReportStatus()['fresh']);

    $this->runCronAndWorker();
    $this->assertSame(2, $this->llmCalls);
    $this->assertSame(2, $this->state()->get($this->variantKey('retries')));

    // Erholt sich das LLM, gewinnt der echte Bericht.
    $this->llmFails = FALSE;
    $this->runCronAndWorker();
    $this->assertSame('llm', $this->service()->getStaleOrQuick()['report_type']);
  }

  /**
   * Nach drei Fehlversuchen ruht das LLM bis zum naechsten Tag.
   */
  public function testNoFurtherAttemptAfterThreeFailures(): void {
    $this->llmFails = TRUE;
    for ($i = 0; $i < 5; $i++) {
      $this->runCronAndWorker();
    }
    $this->assertSame(3, $this->llmCalls);
    $this->assertFalse($this->service()->enqueueReport(TRUE));
    $this->assertSame(0, $this->queue()->numberOfItems());

    // Auch ein bereits eingereihtes Item ruft das LLM nicht mehr auf.
    $report = $this->service()->generateBusinessReport(30, TRUE);
    $this->assertSame('statistical_fallback', $report['report_type']);
    $this->assertSame(3, $this->llmCalls);
    $this->assertSame(3, $this->state()->get($this->variantKey('retries')));
  }

  /**
   * Force ueberschreibt keinen LLM-Bericht.
   */
  public function testForceKeepsLlmReport(): void {
    $old = $this->oldReport(1);
    $this->state()->set($this->todayKey(), $old);
    $this->llmFails = TRUE;

    $this->assertSame($old, $this->service()->generateBusinessReport(30, TRUE));
    $this->assertSame($old, $this->state()->get($this->todayKey()));
    $this->assertFalse($this->service()->enqueueReport(TRUE));
    $this->assertSame(0, $this->llmCalls);
  }

  /**
   * Force ersetzt einen Ersatzbericht unter dem Tagesschluessel (Altbestand).
   */
  public function testForceReplacesStatisticalFallback(): void {
    $this->state()->set($this->todayKey(), ['report_type' => 'statistical_fallback'] + $this->oldReport(1));

    $this->service()->generateBusinessReport(30, TRUE);

    $this->assertSame('llm', $this->state()->get($this->todayKey())['report_type']);
  }

  /**
   * Ohne guten Stand wird der gespeicherte Ersatzbericht angezeigt.
   */
  public function testStoredFallbackIsShown(): void {
    $fallback = ['report_type' => 'statistical_fallback'] + $this->oldReport(2);
    $this->state()->set($this->variantKey('fallback'), $fallback);

    $status = $this->service()->getReportStatus();
    $this->assertFalse($status['fresh']);
    $this->assertFalse($status['stale']);
    $this->assertSame('statistical_fallback', $status['report_type']);
    $report = $this->service()->getStaleOrQuick();
    $this->assertSame('statistical_fallback', $report['report_type']);
    $this->assertSame($fallback['generated'], $report['generated']);
    $this->assertFalse($report['is_stale']);
    $this->assertSame(1, $this->queue()->numberOfItems());
  }

  /**
   * Nach einem Fehlschlag bleibt der letzte gute Stand sichtbar.
   */
  public function testLastGoodWinsOverStoredFallback(): void {
    $this->state()->set('aeo_chat_report_last_good', $this->oldReport(30));
    $this->llmFails = TRUE;
    $this->service()->generateBusinessReport(30, TRUE);

    $report = $this->service()->getStaleOrQuick();
    $this->assertSame('llm', $report['report_type']);
    $this->assertTrue($report['is_stale']);
  }

  /**
   * Alte Ersatz- und Zaehler-Schluessel werden aufgeraeumt.
   */
  public function testCleanupRemovesOldVariantKeys(): void {
    $old = ['aeo_chat_report_fallback_20200101_30d', 'aeo_chat_report_retries_20200101_30d'];
    foreach ($old as $key) {
      $this->state()->set($key, 1);
    }
    $this->state()->set('aeo_chat_report_keys', $old);

    $this->service()->generateBusinessReport(30, TRUE);

    foreach ($old as $key) {
      $this->assertNull($this->state()->get($key));
    }
  }

  /**
   * Cron-Lauf samt Abarbeitung der Queue.
   */
  private function runCronAndWorker(): void {
    aeo_analytics_cron();
    $worker = $this->container->get('plugin.manager.queue_worker')
      ->createInstance('aeo_analytics_chat_report');
    while ($item = $this->queue()->claimItem()) {
      $worker->processItem($item->data);
      $this->queue()->deleteItem($item);
    }
  }

  /**
   * State-Key eines Nebenschluessels von heute.
   */
  private function variantKey(string $variant): string {
    return 'aeo_chat_report_' . $variant . '_' . date('Ymd') . '_30d';
  }

  /**
   * Umlaut auf Byte 300/301: der Prompt enthaelt weiterhin die Daten.
   *
   * @dataProvider providerUmlautAtCutPosition
   */
  public function testUmlautAtCutPositionKeepsPromptData(string $answer, string $excerpt): void {
    $this->setAnswer($answer);

    $report = $this->service()->generateBusinessReport(30, TRUE);

    $this->assertSame('llm', $report['report_type']);
    $this->assertSame(1, $this->llmCalls);
    // Vor der Anweisung steht das JSON mit den Daten.
    $data = json_decode(explode("\n\n", $this->lastPrompt)[0], TRUE, 512, JSON_THROW_ON_ERROR);
    $this->assertSame(1, $data['total_questions']);
    $this->assertSame($excerpt, $data['answer_samples'][0]['answer_excerpt']);
  }

  /**
   * Antworten an der Kuerzungsgrenze.
   */
  public static function providerUmlautAtCutPosition(): array {
    $head = str_repeat('a', 299) . "\u{00E4}";
    return [
      '300 Zeichen bleiben ganz' => [$head, $head],
      '301 Zeichen werden gekuerzt' => [$head . 'b', $head . '...'],
    ];
  }

  /**
   * Kaputtes UTF-8 endet im statistischen Fallback, ohne LLM-Aufruf.
   */
  public function testBrokenUtf8FallsBackToStatistics(): void {
    $old = $this->oldReport(30);
    $this->state()->set('aeo_chat_report_last_good', $old);
    $broken = "Kaputt \xC3 hier";
    $database = $this->container->get('database');
    if ($database->databaseType() !== 'sqlite') {
      // MariaDB (Strict Mode) lehnt die Bytes in der Textspalte ab.
      try {
        $this->setAnswer($broken);
        $this->fail('Kaputtes UTF-8 darf nicht gespeichert werden.');
      }
      catch (DatabaseExceptionWrapper $e) {
        $this->assertStringContainsString('Incorrect string value', $e->getMessage());
      }
      // Den Fallback-Pfad des Service trotzdem pruefen: Spalte binaer machen.
      $database->schema()->changeField('aeo_chat_log', 'answer', 'answer', [
        'type' => 'blob',
        'size' => 'big',
      ]);
    }
    $this->setAnswer($broken);

    $report = $this->service()->generateBusinessReport(30, TRUE);

    $this->assertSame('statistical_fallback', $report['report_type']);
    $this->assertSame(0, $this->llmCalls);
    $this->assertSame($old, $this->state()->get('aeo_chat_report_last_good'));
  }

  /**
   * Ersetzt die Antwort der Log-Zeile aus setUp().
   */
  private function setAnswer(string $answer): void {
    $this->container->get('database')->update('aeo_chat_log')
      ->fields(['answer' => $answer])
      ->execute();
  }

  /**
   * Liefert einen LLM-Bericht mit dem angegebenen Alter.
   */
  private function oldReport(int $hours): array {
    return [
      'report_type' => 'llm',
      'generated' => time() - $hours * 3600,
      'data' => ['sentiment' => 'alt'],
    ];
  }

  /**
   * Liefert den Controller mit Container-Abhaengigkeiten.
   */
  private function controller(): DashboardController {
    return $this->container->get('class_resolver')
      ->getInstanceFromDefinition(DashboardController::class);
  }

  /**
   * Liefert den zu testenden Service.
   */
  private function service(): ChatAnalyticsServiceInterface {
    return $this->container->get('aeo_analytics.chat_analytics');
  }

  /**
   * Liefert die Report-Queue.
   */
  private function queue(): object {
    return $this->container->get('queue')->get('aeo_analytics_chat_report');
  }

  /**
   * Liefert den State-Service.
   */
  private function state(): object {
    return $this->container->get('state');
  }

  /**
   * State-Key des heutigen Berichts.
   */
  private function todayKey(): string {
    return 'aeo_chat_report_' . date('Ymd') . '_30d';
  }

  /**
   * State-Key des Pending-Flags.
   */
  private function flagKey(): string {
    return 'aeo_chat_report_pending_' . date('Ymd');
  }

}
