<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use Drupal\node\NodeInterface;

final class AnswerGenerator implements AnswerGeneratorInterface {

  private const DEEPSEEK_API_URL = 'https://api.deepseek.com/v1/chat/completions';

  public function __construct(
    private readonly ClientInterface $httpClient,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  public function generate(NodeInterface $node): string {
    try {
      $apiKey = $this->configFactory->get('aeo_hub.settings')->get('deepseek_api_key');
      if (empty($apiKey)) {
        return '';
      }

      $title = $node->getTitle();

      $bodySummary = '';
      if ($node->hasField('body') && !$node->get('body')->isEmpty()) {
        $bodyValue = $node->get('body')->getValue();
        $bodySummary = mb_substr(strip_tags($bodyValue[0]['value'] ?? ''), 0, 2000);
      }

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
              'content' => 'Schreibe AEO-Kurzantwort (max 300 Zeichen) für: ' . $title . '. Inhalt: ' . $bodySummary,
            ],
            [
              'role' => 'user',
              'content' => 'Generiere nur die Kurzantwort, kein JSON, kein Markup.',
            ],
          ],
          'temperature' => 0.5,
          'max_tokens' => 150,
        ],
        'timeout' => 30,
      ]);

      $body = (string) $response->getBody();
      $data = json_decode($body, TRUE);

      $answer = $data['choices'][0]['message']['content'] ?? '';
      $answer = trim($answer);

      if ($answer !== '' && $node->hasField('field_aeo_answer')) {
        $node->set('field_aeo_answer', $answer);
        $node->save();
      }

      return $answer;
    }
    catch (GuzzleException | \Throwable) {
      return '';
    }
  }

  public function generateWithoutSave(NodeInterface $node): string {
    try {
      $apiKey = $this->configFactory->get('aeo_hub.settings')->get('deepseek_api_key');
      if (empty($apiKey)) {
        return '';
      }

      $title = $node->getTitle();

      $bodySummary = '';
      if ($node->hasField('body') && !$node->get('body')->isEmpty()) {
        $bodyValue = $node->get('body')->getValue();
        $bodySummary = mb_substr(strip_tags($bodyValue[0]['value'] ?? ''), 0, 2000);
      }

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
              'content' => 'Schreibe AEO-Kurzantwort (max 300 Zeichen) für: ' . $title . '. Inhalt: ' . $bodySummary,
            ],
            [
              'role' => 'user',
              'content' => 'Generiere nur die Kurzantwort, kein JSON, kein Markup.',
            ],
          ],
          'temperature' => 0.5,
          'max_tokens' => 150,
        ],
        'timeout' => 30,
      ]);

      $body = (string) $response->getBody();
      $data = json_decode($body, TRUE);

      $answer = $data['choices'][0]['message']['content'] ?? '';
      return trim($answer);
    }
    catch (GuzzleException | \Throwable) {
      return '';
    }
  }

  public function generateFromData(string $title, string $body): string {
    try {
      $apiKey = $this->configFactory->get('aeo_hub.settings')->get('deepseek_api_key');
      if (empty($apiKey)) {
        return '';
      }

      $title = trim($title);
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
              'content' => 'Schreibe AEO-Kurzantwort (max 300 Zeichen) für: ' . $title . '. Inhalt: ' . $bodySummary,
            ],
            [
              'role' => 'user',
              'content' => 'Generiere nur die Kurzantwort, kein JSON, kein Markup.',
            ],
          ],
          'temperature' => 0.5,
          'max_tokens' => 150,
        ],
        'timeout' => 30,
      ]);

      $responseBody = (string) $response->getBody();
      $data = json_decode($responseBody, TRUE);

      $answer = $data['choices'][0]['message']['content'] ?? '';
      return trim($answer);
    }
    catch (GuzzleException | \Throwable) {
      return '';
    }
  }

}