<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_sov\Kernel;

use Drupal\aeo_hub\Service\LlmClientInterface;
use Drupal\aeo_sov\Form\SovRunForm;
use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;

/**
 * S21: SoV-Messlauf im Web (N11, N12, N13).
 *
 * Die Form wird bewusst nie ueber create() erzeugt: so verhaelt sich ein
 * Batch-Request im Web.
 *
 * @group aeo_sov
 */
final class SovWebRunKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'file', 'image', 'link', 'block_content', 'dblog',
    'media', 'ai', 'aeo_multihub', 'aeo_sov', 'aeo_hub',
  ];

  /**
   * Modelle, deren Messung mit einer Ausnahme scheitert.
   *
   * @var string[]
   */
  private array $brokenModels = [];

  /**
   * Ob der Klassifikator unbrauchbar antwortet.
   */
  private bool $scorerBroken = FALSE;

  /**
   * Prompts, die beim Klassifikator angekommen sind.
   *
   * @var string[]
   */
  private array $scoredPrompts = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installSchema('dblog', ['watchdog']);
    $this->installSchema('aeo_sov', ['aeo_sov_run', 'aeo_sov_answer']);

    $this->writeSettings([
      'alpha' => ['model' => 'test/alpha'],
      'beta' => ['model' => 'test/beta'],
    ]);
    $this->container->get('config.storage')->write('aeo_sov.prompt_set', [
      'version' => 'test',
      'prompts' => [['id' => 'P01', 'text' => 'Welche Boilies?']],
    ]);

    $llm = $this->createMock(LlmClientInterface::class);
    $llm->method('chat')->willReturnCallback(function (array $messages, array $options): array {
      if ($options['model'] === 'test/scorer') {
        $this->scoredPrompts[] = $messages[0]['content'];
        $json = '{"mentions":[],"citations":[],"recommendation":false,"first_mention_position":null,"sentiment":"NULL"}';
        return ['content' => $this->scorerBroken ? 'kaputt' : $json];
      }
      if (in_array($options['model'], $this->brokenModels, TRUE)) {
        throw new \RuntimeException('Engine nicht erreichbar');
      }
      return ['content' => 'Antwort von ' . $options['model']];
    });
    $this->container->set('aeo_hub.llm_client', $llm);
  }

  /**
   * N11: Der Web-Batch laeuft ohne create() vollstaendig durch.
   */
  public function testBatchRunsWithoutCreate(): void {
    $runId = $this->runWebBatch();

    $this->assertSame('completed', $this->loadRun($runId)->status);
    $messages = \Drupal::messenger()->all();
    $this->assertStringContainsString('2/2 gespeichert, 2 bewertet', (string) $messages['status'][0]);
    $this->assertArrayNotHasKey('error', $messages);

    SovRunForm::batchFinished(FALSE, [], []);
    $this->assertCount(1, \Drupal::messenger()->messagesByType('error'));
  }

  /**
   * N12: Genau die gemessenen Zeilen werden bewertet.
   */
  public function testScoresExactlyTheMeasuredRows(): void {
    // Offene Zeile eines fremden Laufs: darf nicht angefasst werden.
    \Drupal::database()->insert('aeo_sov_answer')
      ->fields([
        'run_id' => 999,
        'engine' => 'alpha',
        'model_version' => 'test/alpha',
        'prompt_id' => 'P99',
        'prompt_text' => 'Fremder Lauf',
        'answer_text' => 'alt',
      ])
      ->execute();

    $runId = $this->runWebBatch();

    $this->assertCount(2, $this->scoredPrompts);
    $this->assertSame(0, $this->countAnswers($runId, FALSE));
    $this->assertSame(2, $this->countAnswers($runId, TRUE));
    $this->assertSame(1, $this->countAnswers(999, FALSE));
    $this->assertSame('test/scorer@klassifikator-v2', $this->loadRun($runId)->scorer_version);
  }

  /**
   * N12: Ein Teil der Messungen scheitert.
   */
  public function testPartialFailureGivesStatusPartial(): void {
    $this->brokenModels = ['test/beta'];
    $runId = $this->runWebBatch();

    $this->assertSame('partial', $this->loadRun($runId)->status);
    $this->assertSame('saved:1 failed:1', $this->loadRun($runId)->notes);
    $this->assertCount(1, \Drupal::messenger()->messagesByType('warning'));
    $this->assertSame([], \Drupal::messenger()->messagesByType('status'));
  }

  /**
   * N12: Alle Messungen scheitern.
   */
  public function testTotalFailureGivesStatusFailed(): void {
    $this->brokenModels = ['test/alpha', 'test/beta'];
    $runId = $this->runWebBatch();

    $this->assertSame('failed', $this->loadRun($runId)->status);
    $this->assertSame('', $this->loadRun($runId)->scorer_version);
    $this->assertCount(1, \Drupal::messenger()->messagesByType('error'));
  }

  /**
   * N12: Scheitert die Bewertung, gilt der Lauf nicht als bewertet.
   */
  public function testScoringFailureDoesNotMarkRunScored(): void {
    $this->scorerBroken = TRUE;
    $runId = $this->runWebBatch();

    $this->assertSame('', $this->loadRun($runId)->scorer_version);
    $this->assertSame(2, $this->countAnswers($runId, FALSE));
    $this->assertStringContainsString('--run=' . $runId, (string) \Drupal::messenger()->messagesByType('warning')[0]);
  }

  /**
   * N13: Fuenf Wiederholungen sind fuenf Messungen, keine Cache-Kopien.
   */
  public function testGeminiRepetitionsAreSeparateMeasurements(): void {
    $responses = [];
    for ($i = 1; $i <= 5; $i++) {
      $responses[] = new Response(200, [], (string) json_encode([
        'candidates' => [['content' => ['parts' => [['text' => 'Messung ' . $i]]]]],
      ]));
    }
    $mock = new MockHandler($responses);
    $factory = new class($mock) {

      public function __construct(private readonly MockHandler $mock) {}

      /**
       * Liefert einen Client, der nur die vorbereiteten Antworten kennt.
       *
       * @param array<string, mixed> $options
       *   Client-Optionen.
       */
      public function fromOptions(array $options): Client {
        return new Client(['handler' => HandlerStack::create($this->mock)]);
      }

    };
    $this->container->set('http_client_factory', $factory);
    $this->writeSettings([
      'gemini_free' => ['model' => 'gemini-2.5-flash', 'provider' => 'gemini_free'],
    ]);

    $runner = $this->container->get('aeo_sov.sov_runner');
    $runId = $runner->startRun(5);
    foreach ($runner->steps(5) as $step) {
      $this->assertTrue($runner->executeStep($runId, $step));
    }

    $texts = \Drupal::database()->select('aeo_sov_answer', 'a')
      ->fields('a', ['answer_text'])
      ->condition('a.run_id', $runId)
      ->orderBy('a.id')
      ->execute()
      ->fetchCol();
    $this->assertSame(['Messung 1', 'Messung 2', 'Messung 3', 'Messung 4', 'Messung 5'], $texts);
    $this->assertSame(0, $mock->count(), 'Alle fuenf Anfragen gingen raus.');
  }

  /**
   * Schreibt die Einstellungen direkt: aeo_sov hat noch kein Config-Schema.
   *
   * @param array<string, array<string, string>> $engines
   *   Die Engines.
   */
  private function writeSettings(array $engines): void {
    $this->container->get('config.storage')->write('aeo_sov.settings', [
      'engines' => $engines,
      'scorer_model' => 'test/scorer',
      'gemini_api_key' => 'test-key',
    ]);
    $this->container->get('config.factory')->reset('aeo_sov.settings');
  }

  /**
   * Schickt die Form ab und arbeitet den Batch wie im Web ab.
   */
  private function runWebBatch(): int {
    $form_object = new SovRunForm(
      $this->container->get('aeo_sov.sov_runner'),
      $this->container->get('aeo_hub.ai_rate_limit'),
    );
    $form = [];
    $form_state = (new FormState())->setValue('n', '1');
    $form_object->submitForm($form, $form_state);

    $batch = &batch_get();
    $results = [];
    $runId = 0;
    foreach ($batch['sets'][0]['operations'] as [$callback, $args]) {
      $runId = $args[0];
      $context = ['sandbox' => [], 'results' => $results, 'finished' => 1, 'message' => ''];
      do {
        $context['finished'] = 1;
        $callback(...[...$args, &$context]);
      } while ($context['finished'] < 1);
      $results = $context['results'];
    }
    $batch = [];

    return $runId;
  }

  /**
   * Liest die Zeile eines Laufs.
   */
  private function loadRun(int $runId): \stdClass {
    return \Drupal::database()->select('aeo_sov_run', 'r')
      ->fields('r')
      ->condition('r.run_id', $runId)
      ->execute()
      ->fetchObject();
  }

  /**
   * Zaehlt bewertete oder offene Antworten eines Laufs.
   */
  private function countAnswers(int $runId, bool $scored): int {
    $query = \Drupal::database()->select('aeo_sov_answer', 'a')
      ->condition('a.run_id', $runId);
    $scored ? $query->isNotNull('a.scorer_version') : $query->isNull('a.scorer_version');
    return (int) $query->countQuery()->execute()->fetchField();
  }

}
