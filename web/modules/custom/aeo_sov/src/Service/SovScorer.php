<?php

declare(strict_types=1);

namespace Drupal\aeo_sov\Service;

use Drupal\aeo_hub\Service\LlmClientInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;

/**
 * Provides the default implementation of SovScorerInterface.
 */
final class SovScorer implements SovScorerInterface {

  public function __construct(
    private readonly LlmClientInterface $llmClient,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly Connection $database,
    private readonly LoggerChannelFactoryInterface $loggerFactory,
  ) {}

  /**
   * Scores unscored answers using an AI classifier.
   *
   * @param array $options
   *   Options: run_id (int), limit (int).
   *
   * @return array
   *   Keys: scored, failed.
   */
  public function score(array $options = []): array {
    $settings = $this->configFactory->get('aeo_sov.settings')->get();
    $model = $settings['scorer_model'] ?? 'xiaomi/mimo-v2.5-pro';

    $query = $this->database->select('aeo_sov_answer', 'a')
      ->fields('a', [
        'id',
        'run_id',
        'prompt_text',
        'answer_text',
      ])
      ->isNull('a.scorer_version');
    $query->innerJoin('aeo_sov_run', 'r', 'r.run_id = a.run_id');
    $query->condition('r.status', 'running', '<>');

    if (!empty($options['run_id'])) {
      $query->condition('a.run_id', $options['run_id']);
    }

    if (!empty($options['limit']) && (int) $options['limit'] > 0) {
      $query->range(0, (int) $options['limit']);
    }

    $rows = $query->execute()->fetchAll();

    $scored = 0;
    $failed = 0;

    foreach ($rows as $row) {
      $userMessage = 'Du bist ein strenger Marken-Klassifikator für Angel-/Karpfenköder-Marken. Analysiere die ANTWORT (nicht die Frage). EXTRAHIERE NUR Marken aus dem Bereich Angelzeug/Köder/Boilies/Fishing. KEINE Wasserfahrzeug-/Boot-/PWC-/Jet-Ski-Marken (z.B. Jet Ski, Kawasaki, Sea-Doo, Yamaha, Quicksilver). Alle Varianten von "Watercraft Baits" ("Watercraft", "Watercraft Boilies" etc.) IMMER als "Watercraft Baits" normalisieren. Antworte NUR mit JSON: {"mentions":[Marken-Strings JEDE Marke der Antwort, auch unbekannte, normalisiert],"citations":[URL-Strings der Antwort],"recommendation":true|false (true NUR bei aktiver Empfehlung/Kaufrat, nicht bloße Erwähnung),"first_mention_position":Zahl|NULL (Wortposition erste Erwaehnung der Marke "Watercraft Baits" (Karpfenkoe der-Marke; NICHT das englische Gattungswort watercraft = Wasserfahrzeuge), NULL wenn keine),"sentiment":"positive"|"neutral"|"negative"|"NULL" (Haltung zu "Watercraft Baits", NULL wenn keine)}'
        . "\nFRAGE: " . $row->prompt_text
        . "\nANTWORT: " . $row->answer_text;

      try {
        $res = $this->llmClient->chat(
          [['role' => 'user', 'content' => $userMessage]],
          [
            'model' => $model,
            'max_tokens' => 3000,
            'temperature' => 0,
            'json_mode' => TRUE,
          ],
        );

        if (empty($res['content'])) {
          $res = $this->llmClient->chat(
            [['role' => 'user', 'content' => $userMessage]],
            ['model' => $model, 'max_tokens' => 3000, 'temperature' => 0, 'json_mode' => TRUE],
          );
        }

        $parsed = json_decode($res['content'], TRUE);

        $valid = is_array($parsed) && is_array($parsed['mentions'] ?? NULL) && is_array($parsed['citations'] ?? NULL);
        foreach (['mentions', 'citations', 'recommendation', 'first_mention_position', 'sentiment'] as $key) {
          if (!$valid || !array_key_exists($key, $parsed)) {
            $valid = FALSE;
            break;
          }
        }
        if (!$valid) {
          $failed++;
          $this->loggerFactory->get('aeo_sov')->warning('Scorer: ungueltige Klassifikator-Antwort (Antwort-ID @id): @raw', [
            '@id' => $row->id,
            '@raw' => mb_substr((string) ($res['content'] ?? ''), 0, 200),
          ]);
          continue;
        }

        $scorerVersion = $model . '@klassifikator-v2';

        $this->database->update('aeo_sov_answer')
          ->fields([
            'mentions' => $parsed['mentions'] !== NULL ? json_encode($parsed['mentions']) : NULL,
            'citations' => $parsed['citations'] !== NULL ? json_encode($parsed['citations']) : NULL,
            'recommendation' => !empty($parsed['recommendation']) ? 1 : 0,
            'first_mention_position' => array_key_exists('first_mention_position', $parsed)
              ? ($parsed['first_mention_position'] !== NULL && (int) $parsed['first_mention_position'] >= 0 ? (int) $parsed['first_mention_position'] : NULL)
              : NULL,
            'sentiment' => isset($parsed['sentiment']) && $parsed['sentiment'] !== 'NULL'
              ? (string) $parsed['sentiment']
              : NULL,
            'scorer_version' => $scorerVersion,
          ])
          ->condition('id', $row->id)
          ->execute();

        $scored++;
      }
      catch (\Throwable $e) {
        $failed++;
        $this->loggerFactory->get('aeo_sov')->error('Scorer: Ausnahme (Antwort-ID @id): @msg', [
          '@id' => $row->id,
          '@msg' => $e->getMessage(),
        ]);
      }
    }

    $runIds = [];
    foreach ($rows as $row) {
      $runIds[(int) $row->run_id] = (int) $row->run_id;
    }
    if ($runIds) {
      $this->database->update('aeo_sov_run')
        ->fields(['scorer_version' => $model . '@klassifikator-v2'])
        ->condition('run_id', $runIds, 'IN')
        ->execute();
    }

    return [
      'scored' => $scored,
      'failed' => $failed,
    ];
  }

  /**
   * Returns unscored answer rows for a given run.
   *
   * @param int $runId
   *   The run_id to query.
   *
   * @return array
   *   List of answer rows with NULL scorer_version.
   */
  public function pending(int $runId): array {
    return $this->database->select('aeo_sov_answer', 'a')
      ->fields('a')
      ->condition('a.run_id', $runId)
      ->isNull('a.scorer_version')
      ->execute()
      ->fetchAll();
  }

  /**
   * Scores a single answer row.
   *
   * @param object $row
   *   An answer row object (must have id, prompt_text, answer_text).
   *
   * @return bool
   *   TRUE on success, FALSE on failure.
   */
  public function scoreRow(object $row): bool {
    try {
      $settings = $this->configFactory->get('aeo_sov.settings')->get();
      $model = $settings['scorer_model'] ?? 'xiaomi/mimo-v2.5-pro';

      $userMessage = 'Du bist ein strenger Marken-Klassifikator für Angel-/Karpfenköder-Marken. Analysiere die ANTWORT (nicht die Frage). EXTRAHIERE NUR Marken aus dem Bereich Angelzeug/Köder/Boilies/Fishing. KEINE Wasserfahrzeug-/Boot-/PWC-/Jet-Ski-Marken (z.B. Jet Ski, Kawasaki, Sea-Doo, Yamaha, Quicksilver). Alle Varianten von "Watercraft Baits" ("Watercraft", "Watercraft Boilies" etc.) IMMER als "Watercraft Baits" normalisieren. Antworte NUR mit JSON: {"mentions":[Marken-Strings JEDE Marke der Antwort, auch unbekannte, normalisiert],"citations":[URL-Strings der Antwort],"recommendation":true|false (true NUR bei aktiver Empfehlung/Kaufrat, nicht bloße Erwähnung),"first_mention_position":Zahl|NULL (Wortposition erste Erwaehnung der Marke "Watercraft Baits" (Karpfenkoe der-Marke; NICHT das englische Gattungswort watercraft = Wasserfahrzeuge), NULL wenn keine),"sentiment":"positive"|"neutral"|"negative"|"NULL" (Haltung zu "Watercraft Baits", NULL wenn keine)}'
        . "\nFRAGE: " . $row->prompt_text
        . "\nANTWORT: " . $row->answer_text;

      $res = $this->llmClient->chat(
        [['role' => 'user', 'content' => $userMessage]],
        [
          'model' => $model,
          'max_tokens' => 3000,
          'temperature' => 0,
          'json_mode' => TRUE,
        ],
      );

      if (empty($res['content'])) {
        $res = $this->llmClient->chat(
          [['role' => 'user', 'content' => $userMessage]],
          ['model' => $model, 'max_tokens' => 3000, 'temperature' => 0, 'json_mode' => TRUE],
        );
      }

      $parsed = json_decode($res['content'], TRUE);

      $valid = is_array($parsed) && is_array($parsed['mentions'] ?? NULL) && is_array($parsed['citations'] ?? NULL);
      foreach (['mentions', 'citations', 'recommendation', 'first_mention_position', 'sentiment'] as $key) {
        if (!$valid || !array_key_exists($key, $parsed)) {
          $valid = FALSE;
          break;
        }
      }
      if (!$valid) {
        $this->loggerFactory->get('aeo_sov')->warning('scoreRow: ungueltige Klassifikator-Antwort (Antwort-ID @id): @raw', [
          '@id' => $row->id,
          '@raw' => mb_substr((string) ($res['content'] ?? ''), 0, 200),
        ]);
        return FALSE;
      }

      $scorerVersion = $model . '@klassifikator-v2';

      $this->database->update('aeo_sov_answer')
        ->fields([
          'mentions' => $parsed['mentions'] !== NULL ? json_encode($parsed['mentions']) : NULL,
          'citations' => $parsed['citations'] !== NULL ? json_encode($parsed['citations']) : NULL,
          'recommendation' => !empty($parsed['recommendation']) ? 1 : 0,
          'first_mention_position' => array_key_exists('first_mention_position', $parsed)
            ? ($parsed['first_mention_position'] !== NULL && (int) $parsed['first_mention_position'] >= 0 ? (int) $parsed['first_mention_position'] : NULL)
            : NULL,
          'sentiment' => isset($parsed['sentiment']) && $parsed['sentiment'] !== 'NULL'
            ? (string) $parsed['sentiment']
            : NULL,
          'scorer_version' => $scorerVersion,
        ])
        ->condition('id', $row->id)
        ->execute();

      return TRUE;
    }
    catch (\Throwable $e) {
      $this->loggerFactory->get('aeo_sov')->error('scoreRow: Ausnahme (Antwort-ID @id): @msg', [
        '@id' => $row->id ?? '?',
        '@msg' => $e->getMessage(),
      ]);
      return FALSE;
    }
  }

  /**
   * Updates the scorer_version on completed run rows.
   *
   * @param array $runIds
   *   List of run_ids to mark as scored.
   */
  public function markRunScored(array $runIds): void {
    $settings = $this->configFactory->get('aeo_sov.settings')->get();
    $model = $settings['scorer_model'] ?? 'xiaomi/mimo-v2.5-pro';

    if ($runIds) {
      $this->database->update('aeo_sov_run')
        ->fields(['scorer_version' => $model . '@klassifikator-v2'])
        ->condition('run_id', $runIds, 'IN')
        ->execute();
    }
  }

}
