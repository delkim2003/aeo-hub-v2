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
      $apiKey = $this->configFactory->get('aeo_hub.settings')->get('deepseek_api_key');
      if (empty($apiKey)) {
        return ['error' => '503 Service Unavailable'];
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
              'content' => 'Analysiere Content SEO/GEO: Antwort in JSON {score:int, level:green|yellow|red, strengths:[...], improvements:[...]}',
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

      $body = (string) $response->getBody();
      $data = json_decode($body, TRUE);

      $content = $data['choices'][0]['message']['content'] ?? '';
      $result = json_decode($content, TRUE);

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

}
