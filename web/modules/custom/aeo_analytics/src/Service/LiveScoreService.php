<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Service;

use Drupal\aeo_hub\Service\AiRateLimit;
use Drupal\aeo_hub\Service\LlmClientInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;

/**
 * Service for live SEO/GEO score analysis using the shared LLM client.
 */
final class LiveScoreService implements LiveScoreServiceInterface {

  private const DEFAULT_SYSTEM_PROMPT = 'Analysiere Content SEO/GEO: Antwort in JSON {score:int, level:green|yellow|red, strengths:[...], improvements:[...]}';

  public function __construct(
    private readonly LlmClientInterface $llmClient,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly LoggerChannelFactoryInterface $loggerFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function analyze(string $title, string $body, string $type): array {
    try {
      $config = $this->configFactory->get('aeo_hub.settings');

      $systemPrompt = $config->get('livescore_prompt');
      if (!is_string($systemPrompt) || $systemPrompt === '') {
        $systemPrompt = self::DEFAULT_SYSTEM_PROMPT;
      }

      $model = $config->get('chat_model');
      if (!is_string($model) || $model === '') {
        $model = 'z-ai/glm-5.3';
      }

      $title = mb_substr($title, 0, AiRateLimit::MAX_INPUT_LENGTH);
      $bodySummary = mb_substr(strip_tags($body), 0, AiRateLimit::MAX_INPUT_LENGTH);

      $response = $this->llmClient->chat(
        [
          [
            'role' => 'system',
            'content' => $systemPrompt,
          ],
          [
            'role' => 'user',
            'content' => "Titel: {$title}\nTyp: {$type}\nInhalt: {$bodySummary}",
          ],
        ],
        [
          'model' => $model,
          'json_mode' => TRUE,
          'max_tokens' => 6000,
          'temperature' => 0,
        ]
      );

      // GLM 5.3 liefert gelegentlich rohe Control-Chars in Strings — vor dem
      // Decoding bereinigen, sonst wirft json_decode() einen Control-Char-Fehler.
      $content = $this->sanitizeJsonStrings($response['content']);
      $result = json_decode($content, TRUE);

      // Robust fallback: if json_decode failed, extract first {...} block
      // (handles ```json fences and other LLM wrapping).
      if (!is_array($result)) {
        $result = $this->extractJsonBlock($content);
      }

      if (is_array($result) && isset($result['score'])) {
        return $result;
      }

      $this->loggerFactory->get('aeo_analytics')->warning('Live-Score: unexpected API response shape (no score key).');
      return ['error' => '503 Service Unavailable'];
    }
    catch (\Throwable $e) {
      $this->loggerFactory->get('aeo_analytics')->error('Live-Score API call failed: @msg', ['@msg' => $e->getMessage()]);
      return ['error' => '503 Service Unavailable'];
    }
  }

  /**
   * Replaces stray control characters inside JSON strings with spaces.
   *
   * @param string $json
   *   Raw JSON text from the LLM.
   *
   * @return string
   *   JSON text that json_decode() accepts.
   */
  private function sanitizeJsonStrings(string $json): string {
    $sanitized = preg_replace_callback('/"(?:[^"\\\\]|\\\\.)*"/', static function (array $matches): string {
      return preg_replace('/[\x00-\x1F]/', ' ', $matches[0]);
    }, $json);
    return is_string($sanitized) ? $sanitized : $json;
  }

  /**
   * Extracts the first balanced JSON object from a string.
   *
   * @return array<string, mixed>|null
   *   Decoded JSON array, or NULL if no valid object found.
   */
  private function extractJsonBlock(string $content): ?array {
    $start = strpos($content, '{');
    if ($start === FALSE) {
      return NULL;
    }

    $depth = 0;
    $end = $start;
    $len = strlen($content);
    while ($end < $len) {
      $ch = $content[$end];
      if ($ch === '{') {
        $depth++;
      }
      elseif ($ch === '}') {
        $depth--;
        if ($depth === 0) {
          break;
        }
      }
      $end++;
    }

    if ($depth !== 0) {
      return NULL;
    }

    $jsonBlock = substr($content, $start, $end - $start + 1);
    $parsed = json_decode($jsonBlock, TRUE);
    return is_array($parsed) ? $parsed : NULL;
  }

}
