<?php

declare(strict_types=1);

namespace Drupal\aeo_sov\Service;

use GuzzleHttp\Exception\ServerException;
use GuzzleHttp\Exception\ClientException;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use GuzzleHttp\Exception\GuzzleException;

/**
 * Client for Google Gemini API free tier.
 */
final class GeminiFreeClient {

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly object $httpClientFactory,
    private readonly CacheBackendInterface $cache,
    private readonly LoggerChannelFactoryInterface $loggerFactory,
  ) {}

  /**
   * Sends a chat prompt to Gemini and returns the response.
   */
  public function chat(string $prompt, array $options = []): array {
    $promptText = $prompt;
    $model = $options['model'] ?? '';
    $jsonMode = $options['json_mode'] ?? FALSE;

    $cid = 'aeo_sov:llm:' . md5(serialize([$model, $promptText, $jsonMode]));
    if ($cached = $this->cache->get($cid)) {
      return ['content' => $cached->data];
    }

    $apiKey = $this->getApiKey();
    $model = preg_replace('/^gemini:/', '', $model) ?: 'gemini-2.5-flash';
    $maxTokens = $options['max_tokens'] ?? 4096;
    $temperature = $options['temperature'] ?? 0.7;

    $body = [
      'contents' => [
        ['parts' => [['text' => $promptText]]],
      ],
      'generationConfig' => [
        'maxOutputTokens' => $maxTokens,
        'temperature' => $temperature,
      ],
    ];

    if ($jsonMode) {
      $body['generationConfig']['responseMimeType'] = 'application/json';
    }

    $webSearch = $options['web_search'] ?? TRUE;
    if ($webSearch && !$jsonMode) {
      $body['tools'] = [['google_search' => new \stdClass()]];
    }

    $url = sprintf(
      'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent',
      $model,
    );

    $result = $this->doRequest($url, $body, $apiKey);

    $this->cache->set($cid, $result['content'], time() + 604800);

    return $result;
  }

  /**
   * Executes an HTTP request with retry logic.
   */
  private function doRequest(string $url, array $body, string $apiKey, int $attempt = 0): array {
    /** @var \GuzzleHttp\ClientInterface $client */
    $client = $this->httpClientFactory->fromOptions([
      'timeout' => 120,
    ]);

    try {
      $response = $client->request('POST', $url, [
        'headers' => [
          'Content-Type' => 'application/json',
          'x-goog-api-key' => $apiKey,
        ],
        'body' => json_encode($body, JSON_THROW_ON_ERROR),
      ]);

      $data = json_decode((string) $response->getBody(), TRUE);

      if (!empty($data['candidates'][0]['content']['parts'])) {
        $text = '';
        foreach ($data['candidates'][0]['content']['parts'] as $part) {
          $text .= $part['text'] ?? '';
        }
        if ($text !== '') {
          return ['content' => $text];
        }
      }

      throw new \RuntimeException('Gemini: Kein Text in Antwort: ' . json_encode($data));
    }
    catch (GuzzleException $e) {
      $code = 0;
      if ($e instanceof ClientException || $e instanceof ServerException) {
        $code = $e->getResponse()->getStatusCode();
      }

      if (($code === 429 || $code >= 500) && $attempt < 2) {
        $sleep = 60;
        $this->loggerFactory->get('aeo_sov')->warning('Gemini Retry @attempt nach @code (sleep @sleep): @msg', [
          '@attempt' => $attempt + 1,
          '@code' => $code,
          '@sleep' => $sleep,
          '@msg' => $e->getMessage(),
        ]);
        sleep($sleep);
        return $this->doRequest($url, $body, $apiKey, $attempt + 1);
      }

      throw new \RuntimeException('Gemini API Fehler: ' . $e->getMessage(), 0, $e);
    }
  }

  /**
   * Resolves the Gemini API key from env or config.
   */
  private function getApiKey(): string {
    $key = getenv('GEMINI_API_KEY');
    if (!empty($key)) {
      return $key;
    }

    $key = $this->configFactory->get('aeo_sov.settings')->get('gemini_api_key');
    if (!empty($key)) {
      return $key;
    }

    throw new \RuntimeException('Kein Gemini API Key konfiguriert (aeo_sov.settings.gemini_api_key oder GEMINI_API_KEY).');
  }

}
