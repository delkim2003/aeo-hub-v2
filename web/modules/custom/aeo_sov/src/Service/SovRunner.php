<?php

declare(strict_types=1);

namespace Drupal\aeo_sov\Service;

use Drupal\aeo_hub\Service\LlmClientInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;

/**
 * Provides the default implementation of SovRunnerInterface.
 */
final class SovRunner implements SovRunnerInterface {

  public function __construct(
    private readonly LlmClientInterface $llmClient,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly Connection $database,
    private readonly LoggerChannelFactoryInterface $loggerFactory,
    private readonly GeminiFreeClient $geminiClient,
  ) {}

  /**
   * Runs a Share-of-Voice measurement across engines and prompts.
   *
   * @param array $options
   *   Options: engines (string[]), prompts (string[]), n (int), dry_run (bool).
   *
   * @return array
   *   Keys: run_id, planned, saved, failed, dry_run.
   */
  public function run(array $options = []): array {
    $settings = $this->configFactory->get('aeo_sov.settings')->get();
    $set = $this->configFactory->get('aeo_sov.prompt_set')->get();

    $allEngines = $settings['engines'] ?? [];
    $allPrompts = $set['prompts'] ?? [];

    if (!empty($options['engines'])) {
      $allEngines = array_filter(
        $allEngines,
        static fn (string $id): bool => in_array($id, $options['engines'], TRUE),
        ARRAY_FILTER_USE_KEY,
      );
    }

    if (!empty($options['prompts'])) {
      $allPrompts = array_filter(
        $allPrompts,
        static fn (array $p): bool => in_array($p['id'], $options['prompts'], TRUE),
      );
    }

    $n = $options['n'] ?? ($settings['n_repetitions'] ?? 1);

    if (!empty($options['dry_run'])) {
      return [
        'run_id' => 0,
        'planned' => count($allEngines) * count($allPrompts) * $n,
        'saved' => 0,
        'failed' => 0,
        'dry_run' => TRUE,
      ];
    }

    if (count($allEngines) === 0 || count($allPrompts) === 0) {
      return [
        'run_id' => 0,
        'planned' => 0,
        'saved' => 0,
        'failed' => 0,
        'dry_run' => FALSE,
      ];
    }

    $this->database->update('aeo_sov_run')
      ->fields([
        'status' => 'failed',
        'completed' => time(),
        'notes' => 'aborted: stale running (>6h)',
      ])
      ->condition('status', 'running')
      ->condition('started', time() - 21600, '<')
      ->execute();

    $runId = $this->database->insert('aeo_sov_run')
      ->fields([
        'started' => time(),
        'status' => 'running',
        'prompt_set_version' => $set['version'] ?? '',
        'n_repetitions' => $n,
      ])
      ->execute();

    $saved = 0;
    $failed = 0;

    foreach ($allEngines as $engId => $eng) {
      foreach ($allPrompts as $p) {
        for ($i = 0; $i < $n; $i++) {
          try {
            $useGemini = ($eng['provider'] ?? '') === 'gemini_free' || $engId === 'gemini_free';
            $opts = [
              'model' => $eng['model'],
              'max_tokens' => $settings['max_answer_tokens'] ?? 4096,
              'temperature' => $settings['temperature'] ?? 0.7,
            ] + ($useGemini ? ['web_search' => TRUE] : []);
            $chat = fn(string $t): array => $useGemini
              ? $this->geminiClient->chat($t, $opts)
              : $this->llmClient->chat([['role' => 'user', 'content' => $t]], $opts);
            $res = $chat($p['text']);
            if ($useGemini) {
              sleep(10);
            }

            if (empty($res['content'])) {
              $res = $chat($p['text']);
            }
            if (empty($res['content'])) {
              $failed++;
              $this->loggerFactory->get('aeo_sov')->warning('Messung ohne Inhalt nach Retry (@engine / @prompt)', [
                '@engine' => $engId,
                '@prompt' => $p['id'],
              ]);
              continue;
            }

            $this->database->insert('aeo_sov_answer')
              ->fields([
                'run_id' => $runId,
                'timestamp' => time(),
                'engine' => $engId,
                'model_version' => $res['model'] ?? $eng['model'],
                'prompt_id' => $p['id'],
                'prompt_text' => $p['text'],
                'answer_text' => $res['content'],
                'mentions' => NULL,
                'citations' => NULL,
                'recommendation' => 0,
                'first_mention_position' => NULL,
                'sentiment' => NULL,
                'scorer_version' => NULL,
              ])
              ->execute();

            $saved++;
          }
          catch (\Throwable $e) {
            $failed++;
            $this->loggerFactory->get('aeo_sov')->error('Messung fehlgeschlagen (@engine / @prompt): @msg', [
              '@engine' => $engId,
              '@prompt' => $p['id'],
              '@msg' => $e->getMessage(),
            ]);
          }
        }
      }
    }

    $this->database->update('aeo_sov_run')
      ->fields([
        'completed' => time(),
        'status' => $failed > 0 ? ($saved > 0 ? 'partial' : 'failed') : 'completed',
        'notes' => 'saved:' . $saved . ' failed:' . $failed,
      ])
      ->condition('run_id', $runId)
      ->execute();

    return [
      'run_id' => $runId,
      'planned' => count($allEngines) * count($allPrompts) * $n,
      'saved' => $saved,
      'failed' => $failed,
      'dry_run' => FALSE,
    ];
  }

  /**
   * Creates a new run row and returns the run_id.
   *
   * @param int $n
   *   Number of repetitions per engine/prompt combination.
   *
   * @return int
   *   The new run_id.
   */
  public function startRun(int $n): int {
    $settings = $this->configFactory->get('aeo_sov.settings')->get();
    $set = $this->configFactory->get('aeo_sov.prompt_set')->get();

    $allEngines = $settings['engines'] ?? [];
    $allPrompts = $set['prompts'] ?? [];
    $planned = count($allEngines) * count($allPrompts) * $n;

    $this->database->update('aeo_sov_run')
      ->fields([
        'status' => 'failed',
        'completed' => time(),
        'notes' => 'aborted: stale running (>6h)',
      ])
      ->condition('status', 'running')
      ->condition('started', time() - 21600, '<')
      ->execute();

    return (int) $this->database->insert('aeo_sov_run')
      ->fields([
        'started' => time(),
        'status' => 'running',
        'prompt_set_version' => $set['version'] ?? '',
        'n_repetitions' => $n,
        'notes' => 'planned:' . $planned,
      ])
      ->execute();
  }

  /**
   * Returns a list of individual steps (engine x prompt) for manual execution.
   *
   * @param int $n
   *   Number of repetitions per engine/prompt combination.
   *
   * @return array
   *   List of ['engine_id', 'prompt_id', 'prompt_text'].
   */
  public function steps(int $n): array {
    $settings = $this->configFactory->get('aeo_sov.settings')->get();
    $set = $this->configFactory->get('aeo_sov.prompt_set')->get();

    $allEngines = $settings['engines'] ?? [];
    $allPrompts = $set['prompts'] ?? [];

    $steps = [];
    foreach ($allEngines as $engId => $eng) {
      foreach ($allPrompts as $p) {
        for ($i = 0; $i < $n; $i++) {
          $steps[] = [
            'engine_id' => $engId,
            'prompt_id' => $p['id'],
            'prompt_text' => $p['text'],
          ];
        }
      }
    }

    return $steps;
  }

  /**
   * Executes exactly one LLM step and persists the answer.
   *
   * @param int $runId
   *   The run_id to associate the answer with.
   * @param array $step
   *   Step with keys engine_id, prompt_id, prompt_text.
   *
   * @return bool
   *   TRUE on success, FALSE on failure.
   */
  public function executeStep(int $runId, array $step): bool {
    try {
      $settings = $this->configFactory->get('aeo_sov.settings')->get();
      $allEngines = $settings['engines'] ?? [];

      $engId = $step['engine_id'];
      $eng = $allEngines[$engId] ?? NULL;
      if ($eng === NULL) {
        $this->loggerFactory->get('aeo_sov')->warning('executeStep: Unbekannte Engine @engine', [
          '@engine' => $engId,
        ]);
        return FALSE;
      }

      $provider = $eng['provider'] ?? 'openrouter';

      if ($provider === 'gemini_free' || $engId === 'gemini_free') {
        $res = $this->geminiClient->chat(
          $step['prompt_text'],
          [
            'model' => $eng['model'],
            'max_tokens' => $settings['max_answer_tokens'] ?? 4096,
            'temperature' => $settings['temperature'] ?? 0.7,
            'web_search' => TRUE,
          ],
        );
      }
      else {
        $res = $this->llmClient->chat(
          [['role' => 'user', 'content' => $step['prompt_text']]],
          [
            'model' => $eng['model'],
            'max_tokens' => $settings['max_answer_tokens'] ?? 4096,
            'temperature' => $settings['temperature'] ?? 0.7,
          ],
        );

        if (empty($res['content'])) {
          $res = $this->llmClient->chat(
            [['role' => 'user', 'content' => $step['prompt_text']]],
            [
              'model' => $eng['model'],
              'max_tokens' => $settings['max_answer_tokens'] ?? 4096,
              'temperature' => $settings['temperature'] ?? 0.7,
            ],
          );
        }
      }

      if (empty($res['content'])) {
        $this->loggerFactory->get('aeo_sov')->warning('executeStep: Kein Inhalt nach Retry (@engine / @prompt)', [
          '@engine' => $engId,
          '@prompt' => $step['prompt_id'],
        ]);
        return FALSE;
      }

      $this->database->insert('aeo_sov_answer')
        ->fields([
          'run_id' => $runId,
          'timestamp' => time(),
          'engine' => $engId,
          'model_version' => $res['model'] ?? $eng['model'],
          'prompt_id' => $step['prompt_id'],
          'prompt_text' => $step['prompt_text'],
          'answer_text' => $res['content'],
          'mentions' => NULL,
          'citations' => NULL,
          'recommendation' => 0,
          'first_mention_position' => NULL,
          'sentiment' => NULL,
          'scorer_version' => NULL,
        ])
        ->execute();

      return TRUE;
    }
    catch (\Throwable $e) {
      $this->loggerFactory->get('aeo_sov')->warning('executeStep fehlgeschlagen (@engine / @prompt): @msg', [
        '@engine' => $step['engine_id'] ?? '?',
        '@prompt' => $step['prompt_id'] ?? '?',
        '@msg' => $e->getMessage(),
      ]);
      return FALSE;
    }
  }

  /**
   * Closes a run and derives its status from the failures, like run().
   *
   * @param int $runId
   *   The run_id to complete.
   * @param int $failed
   *   Number of failed measurement steps.
   *
   * @return string
   *   The stored status: completed, partial or failed.
   */
  public function completeRun(int $runId, int $failed): string {
    $saved = (int) $this->database->select('aeo_sov_answer', 'a')
      ->condition('a.run_id', $runId)
      ->countQuery()
      ->execute()
      ->fetchField();

    // Ohne eine einzige Antwort ist ein Lauf nie erfolgreich.
    $status = 'completed';
    if ($failed > 0 || $saved === 0) {
      $status = $saved > 0 ? 'partial' : 'failed';
    }

    $this->database->update('aeo_sov_run')
      ->fields([
        'status' => $status,
        'completed' => time(),
        'notes' => 'saved:' . $saved . ' failed:' . $failed,
      ])
      ->condition('run_id', $runId)
      ->execute();

    return $status;
  }

}
