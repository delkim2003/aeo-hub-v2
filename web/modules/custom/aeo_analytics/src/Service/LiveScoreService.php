<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use GuzzleHttp\ClientInterface;

/**
 * Service for live SEO/GEO score analysis using DeepSeek API.
 */
final class LiveScoreService implements LiveScoreServiceInterface {

  private const DEEPSEEK_API_URL = 'https://api.deepseek.com/v1/chat/completions';

  private const DEFAULT_SYSTEM_PROMPT = 'Analysiere Content SEO/GEO: Antwort in JSON {score:int, level:green|yellow|red, strengths:[...], improvements:[...]}';

  public function __construct(
    private readonly ClientInterface $httpClient,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly LoggerChannelFactoryInterface $loggerFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function analyze(string $title, string $body, string $type): array {
    try {
      $config = $this->configFactory->get('aeo_hub.settings');
      $apiKey = $config->get('deepseek_api_key');
      if (empty($apiKey)) {
        return ['error' => '503 Service Unavailable'];
      }

      $systemPrompt = $config->get('livescore_prompt');
      if (empty($systemPrompt) || !is_string($systemPrompt)) {
        $systemPrompt = self::DEFAULT_SYSTEM_PROMPT;
      }

      $bodySummary = mb_substr(strip_tags($body), 0, 2000);

      $response = $this->httpClient->request('POST', self::DEEPSEEK_API_URL, [
        'headers' => [
          'Authorization' => 'Bearer ' . $apiKey,
          'Content-Type' => 'application/json',
        ],
        'json' => [
          'model' => 'deepseek-chat',
          'messages' => [
            [
              'role' => 'system',
              'content' => $systemPrompt,
            ],
            [
              'role' => 'user',
              'content' => "Titel: {$title}\nTyp: {$type}\nInhalt: {$bodySummary}",
            ],
          ],
          'temperature' => 0.3,
          'max_tokens' => 500,
        ],
        'timeout' => 30,
      ]);

      $bodyRaw = (string) $response->getBody();
      $data = json_decode($bodyRaw, TRUE);

      $content = $data['choices'][0]['message']['content'] ?? '';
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
