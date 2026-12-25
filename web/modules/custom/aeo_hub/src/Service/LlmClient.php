<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

use Drupal\aeo_hub\Exception\LlmException;
use Drupal\Core\Config\ConfigFactoryInterface;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use Psr\Log\LoggerInterface;

/**
 * Provides an LLM client service.
 */
final class LlmClient implements LlmClientInterface {

  public function __construct(
    private readonly ClientInterface $httpClient,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly LlmTrackerInterface $tracker,
    private readonly LoggerInterface $logger,
    private readonly LlmCredentials $credentials,
  ) {}

  /**
   * Sends a chat request to the LLM.
   */
  public function chat(array $messages, array $options = []): array {
    $config = $this->configFactory->get('aeo_hub.settings');
    $baseUrl = $this->credentials->getBaseUrl();
    $apiKey = !empty($options['api_key']) ? $options['api_key'] : $this->credentials->resolve()['key'];
    if (empty($apiKey)) {
      throw new LlmException('No API key configured for LLM service.', 503);
    }

    $model = $options['model'] ?? $config->get('chat_model') ?: 'mistralai/mistral-small-3.2-24b-instruct';

    $body = [
      'model' => $model,
      'messages' => $messages,
      'temperature' => $options['temperature'] ?? 0.3,
      'max_tokens' => $options['max_tokens'] ?? 800,
    ];

    if (!empty($options['json_mode'])) {
      $body['response_format'] = ['type' => 'json_object'];
    }

    try {
      $start = microtime(TRUE);
      $response = $this->httpClient->request('POST', $baseUrl . '/chat/completions', [
        'headers' => [
          'Authorization' => 'Bearer ' . $apiKey,
          'Content-Type' => 'application/json',
          'HTTP-Referer' => 'https://watercraft-fishing.com',
          'X-Title' => 'AEO Hub',
        ],
        'json' => $body,
        'timeout' => $options['timeout'] ?? 45,
      ]);
      $duration = microtime(TRUE) - $start;

      $responseBody = (string) $response->getBody();
      $data = json_decode($responseBody, TRUE);

      $content = $data['choices'][0]['message']['content'] ?? '';
      $tokensUsed = (int) ($data['usage']['total_tokens'] ?? 0);
      $usedModel = $data['model'] ?? $model;

      // LLM-Analytics: jeden erfolgreichen Aufruf tracken (Dashboard-Sektion
      // "LLM Analytics"). Tracking darf den Call nie brechen.
      try {
        $this->tracker->track($usedModel, '/chat/completions', $duration, $tokensUsed);
      }
      catch (\Throwable $t) {
        $this->logger->error('LLM tracking failed: @msg', ['@msg' => $t->getMessage()]);
      }

      return [
        'content' => $content,
        'tokens_used' => $tokensUsed,
        'model' => $usedModel,
        'finish_reason' => (string) ($data['choices'][0]['finish_reason'] ?? ''),
      ];
    }
    catch (RequestException $e) {
      if ($e->hasResponse()) {
        $statusCode = $e->getResponse()->getStatusCode();
        if ($statusCode === 429) {
          throw new LlmException('LLM service rate limited.', 429);
        }
      }
      throw new LlmException('LLM service unavailable.', 503);
    }
    catch (GuzzleException) {
      throw new LlmException('LLM service unavailable.', 503);
    }
    catch (\Throwable) {
      throw new LlmException('LLM request failed.', 500);
    }
  }

}
