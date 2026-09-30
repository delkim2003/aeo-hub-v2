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
            $res = $this->llmClient->chat(
              [['role' => 'user', 'content' => $p['text']]],
              [
                'model' => $eng['model'],
                'max_tokens' => $settings['max_answer_tokens'] ?? 4096,
                'temperature' => $settings['temperature'] ?? 0.7,
              ],
            );

            if (empty($res['content'])) {
              $res = $this->llmClient->chat(
                [['role' => 'user', 'content' => $p['text']]],
                [
                  'model' => $eng['model'],
                  'max_tokens' => $settings['max_answer_tokens'] ?? 4096,
                  'temperature' => $settings['temperature'] ?? 0.7,
                ],
              );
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

}
