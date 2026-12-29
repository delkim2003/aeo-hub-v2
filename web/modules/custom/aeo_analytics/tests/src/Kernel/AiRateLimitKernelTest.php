<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_analytics\Kernel;

use Drupal\aeo_analytics\Controller\ChatReportPdfController;
use Drupal\aeo_analytics\Controller\DashboardController;
use Drupal\aeo_analytics\Controller\LiveScoreController;
use Drupal\aeo_analytics\Service\ChatAnalyticsServiceInterface;
use Drupal\aeo_hub\Controller\AnswerController;
use Drupal\aeo_hub\Controller\RecheckController;
use Drupal\aeo_hub\Form\ChatSettingsForm;
use Drupal\aeo_hub\Service\AiRateLimit;
use Drupal\aeo_hub\Service\LlmClientInterface;
use Drupal\aeo_hub\Service\ProofreadingServiceInterface;
use Drupal\aeo_sov\Form\SovRunForm;
use Drupal\Core\Form\FormState;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\Core\Session\UserSession;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\NodeType;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * S9/R9: Flood-Limit und Laengenlimit der KI-Endpunkte.
 *
 * @group aeo_analytics
 */
final class AiRateLimitKernelTest extends KernelTestBase {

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
   * Anzahl der Aufrufe, die beim LLM angekommen sind.
   */
  private int $llmCalls = 0;

  /**
   * Zuletzt an das LLM uebergebene Nachrichten.
   *
   * @var array<int, array<string, string>>
   */
  private array $messages = [];

  /**
   * Laenge des zuletzt an den Korrektor uebergebenen Textes.
   */
  private int $proofreadLength = 0;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installSchema('dblog', ['watchdog']);
    foreach (['user', 'node', 'aeo_hub'] as $entity_type) {
      $this->installEntitySchema($entity_type);
    }
    $this->installConfig(['system']);
    NodeType::create(['type' => 'blog', 'name' => 'Blog'])->save();

    $llm = $this->createMock(LlmClientInterface::class);
    $llm->method('chat')->willReturnCallback(function (array $messages): array {
      $this->llmCalls++;
      $this->messages = $messages;
      return ['content' => '{"score": 50}', 'finish_reason' => 'stop'];
    });
    $this->container->set('aeo_hub.llm_client', $llm);

    $proofreading = $this->createMock(ProofreadingServiceInterface::class);
    $proofreading->method('check')->willReturnCallback(function (string $text): array {
      $this->llmCalls++;
      $this->proofreadLength = mb_strlen($text);
      return ['matches' => []];
    });
    $this->container->set('aeo_hub.proofreading', $proofreading);

    $analytics = $this->createMock(ChatAnalyticsServiceInterface::class);
    $analytics->method('getStaleOrQuick')->willReturnCallback(function (): array {
      $this->llmCalls++;
      return [
        'data' => [],
        'generated' => time(),
        'report_type' => 'llm',
        'is_stale' => FALSE,
        'age_hours' => 0,
      ];
    });
    $analytics->method('getReportStatus')->willReturn(['fresh' => TRUE]);
    $analytics->method('getStatsForRange')->willReturn([]);
    $analytics->method('generateBusinessReportForRange')->willReturnCallback(function (): array {
      $this->llmCalls++;
      return ['data' => [], 'report_type' => 'llm'];
    });
    $this->container->set('aeo_analytics.chat_analytics', $analytics);

    $this->logIn(5);
  }

  /**
   * Alle Endpunkte mit HTTP-Antwort.
   *
   * @return array<string, array{string, string}>
   *   Endpunkt und zugehoeriges Flood-Event.
   */
  public static function endpointProvider(): array {
    return [
      'Recheck' => ['recheck', AiRateLimit::EVENT_RECHECK],
      'Antwort aus Formular' => ['answer', AiRateLimit::EVENT_ANSWER],
      'Live-Score-Analyse' => ['liveScore', AiRateLimit::EVENT_LIVE_SCORE],
      'Business-Bericht' => ['businessReport', AiRateLimit::EVENT_BUSINESS_REPORT],
      'Bericht-PDF' => ['pdf', AiRateLimit::EVENT_REPORT_PDF],
    ];
  }

  /**
   * Zehn Anfragen gehen durch, die elfte endet mit 429.
   */
  #[DataProvider('endpointProvider')]
  public function testLimit(string $endpoint, string $event): void {
    for ($i = 1; $i <= 10; $i++) {
      $this->assertSame(200, $this->call($endpoint)->getStatusCode(), "Anfrage $i");
    }
    $this->assertSame(10, $this->llmCalls);

    $blocked = $this->call($endpoint);
    $this->assertSame(429, $blocked->getStatusCode());
    $this->assertSame(10, $this->llmCalls, 'Die elfte Anfrage erreicht das LLM nicht.');
    $content = (string) $blocked->getContent();
    $data = json_decode($content, TRUE);
    $this->assertStringContainsString('Zu viele KI-Anfragen', $data['error'] ?? $content);

    // Ein anderes Konto hat ein eigenes Kontingent.
    $this->logIn(6);
    $this->assertSame(200, $this->call($endpoint)->getStatusCode());

    $this->logIn(5);
    $this->container->get('flood')->clear($event, 'uid:5');
    $this->assertSame(200, $this->call($endpoint)->getStatusCode());
  }

  /**
   * Der reine Live-Score ohne KI-Analyse verbraucht kein KI-Kontingent.
   */
  public function testScoreWithoutAnalysisIsNotLimited(): void {
    for ($i = 1; $i <= 11; $i++) {
      $this->assertSame(200, $this->call('liveScore', ['analysis' => FALSE])->getStatusCode());
    }
    $this->assertSame(0, $this->llmCalls);
  }

  /**
   * Anonyme Anfragen werden je IP-Adresse gezaehlt.
   */
  public function testAnonymousIsLimitedPerIp(): void {
    $this->container->get('current_user')->setAccount(new AnonymousUserSession());
    $limit = $this->container->get('aeo_hub.ai_rate_limit');

    $this->pushRequest('', '203.0.113.1');
    for ($i = 1; $i <= 10; $i++) {
      $this->assertTrue($limit->acquire(AiRateLimit::EVENT_RECHECK));
    }
    $this->assertFalse($limit->acquire(AiRateLimit::EVENT_RECHECK));

    $this->pushRequest('', '203.0.113.2');
    $this->assertTrue($limit->acquire(AiRateLimit::EVENT_RECHECK));
  }

  /**
   * Ueberlange Texte werden vor dem LLM-Aufruf abgeschnitten.
   */
  public function testInputIsTruncated(): void {
    $response = $this->call('recheck', ['text' => str_repeat('ä', 25000)]);
    $this->assertSame(20000, $this->proofreadLength);
    $this->assertTrue(json_decode((string) $response->getContent(), TRUE)['truncated']);

    $long = ['title' => str_repeat('Ü', 5000), 'body' => str_repeat('ö', 5000)];
    foreach (['answer', 'liveScore'] as $endpoint) {
      $this->messages = [];
      $this->assertSame(200, $this->call($endpoint, $long)->getStatusCode());
      $prompt = $this->messages[1]['content'];
      $this->assertSame(2000, mb_substr_count($prompt, 'Ü'), "$endpoint: Titel");
      $this->assertSame(2000, mb_substr_count($prompt, 'ö'), "$endpoint: Text");
    }
  }

  /**
   * Kurze Texte bleiben unveraendert.
   */
  public function testNormalUseIsUntouched(): void {
    $response = $this->call('recheck', ['text' => 'Ein kurzer Satz.']);
    $this->assertSame(200, $response->getStatusCode());
    $this->assertSame(16, $this->proofreadLength);
    $this->assertArrayNotHasKey('truncated', json_decode((string) $response->getContent(), TRUE));
  }

  /**
   * Der Verbindungstest im Backend endet nach zehn Aufrufen.
   */
  public function testChatConnectionTestIsLimited(): void {
    $form_object = $this->container->get('class_resolver')->getInstanceFromDefinition(ChatSettingsForm::class);
    $form = [];
    for ($i = 1; $i <= 11; $i++) {
      $form_object->testConnection($form, new FormState());
    }
    $this->assertSame(10, $this->llmCalls);
    $errors = array_map('strval', $this->container->get('messenger')->messagesByType('error'));
    $this->assertCount(1, $errors);
    $this->assertStringContainsString('Zu viele KI-Anfragen', reset($errors));
  }

  /**
   * Der elfte Messlauf wird schon bei der Pruefung abgelehnt.
   */
  public function testSovRunIsLimited(): void {
    $form_object = $this->container->get('class_resolver')->getInstanceFromDefinition(SovRunForm::class);
    $form = [];
    for ($i = 1; $i <= 10; $i++) {
      $state = new FormState();
      $form_object->validateForm($form, $state);
      $this->assertSame([], $state->getErrors(), "Lauf $i");
      $state->clearErrors();
    }
    $state = new FormState();
    $form_object->validateForm($form, $state);
    $this->assertArrayHasKey('n', $state->getErrors());
    $state->clearErrors();
  }

  /**
   * Meldet ein Konto mit der angegebenen ID an.
   */
  private function logIn(int $uid): void {
    $this->container->get('current_user')->setAccount(new UserSession(['uid' => $uid]));
  }

  /**
   * Legt eine POST-Anfrage mit Session auf den Stapel.
   */
  private function pushRequest(string $body, string $ip = '203.0.113.10', array $query = []): Request {
    $request = Request::create('/', 'POST', [], [], [], ['REMOTE_ADDR' => $ip], $body);
    $request->query->replace($query);
    $request->setSession(new Session(new MockArraySessionStorage()));
    $this->container->get('request_stack')->push($request);
    return $request;
  }

  /**
   * Ruft einen Endpunkt mit gueltigem CSRF-Token auf.
   *
   * @param string $endpoint
   *   Kurzname des Endpunkts.
   * @param array<string, mixed> $data
   *   Abweichende Werte fuer den JSON-Body.
   *
   * @return \Symfony\Component\HttpFoundation\Response
   *   Die Antwort.
   */
  private function call(string $endpoint, array $data = []) {
    $data += [
      'text' => 'Kurzer Text.',
      'title' => 'Boilies',
      'body' => 'Kurzer Text.',
      'type' => 'blog',
      'analysis' => TRUE,
    ];
    $request = $this->pushRequest(
      (string) json_encode($data),
      query: ['from' => '2026-12-01', 'to' => '2026-12-28'],
    );
    $token = $this->container->get('csrf_token');
    $request->headers->set('X-CSRF-Token', $token->get($endpoint === 'recheck' ? 'aeo_recheck' : ''));

    $resolver = $this->container->get('class_resolver');
    return match ($endpoint) {
      'recheck' => $resolver->getInstanceFromDefinition(RecheckController::class)->check($request),
      'answer' => $resolver->getInstanceFromDefinition(AnswerController::class)->generateFromForm($request),
      'liveScore' => $resolver->getInstanceFromDefinition(LiveScoreController::class)->analyze($request),
      'businessReport' => $resolver->getInstanceFromDefinition(DashboardController::class)->businessReport($request),
      'pdf' => $resolver->getInstanceFromDefinition(ChatReportPdfController::class)->generate($request),
    };
  }

}
