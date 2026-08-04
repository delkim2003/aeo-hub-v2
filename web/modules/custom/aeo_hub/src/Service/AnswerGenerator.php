<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

use Drupal\aeo_hub\Exception\LlmException;
use Drupal\node\NodeInterface;

final class AnswerGenerator implements AnswerGeneratorInterface {

  public function __construct(
    private readonly LlmClientInterface $llmClient,
  ) {}

  public function generate(NodeInterface $node): string {
    try {
      $title = $node->getTitle();

      $bodySummary = '';
      if ($node->hasField('body') && !$node->get('body')->isEmpty()) {
        $bodyValue = $node->get('body')->getValue();
        $bodySummary = mb_substr(strip_tags($bodyValue[0]['value'] ?? ''), 0, 2000);
      }

      $result = $this->llmClient->chat([
        [
          'role' => 'system',
          'content' => 'Schreibe AEO-Kurzantwort (max 300 Zeichen) für: ' . $title . '. Inhalt: ' . $bodySummary,
        ],
        [
          'role' => 'user',
          'content' => 'Generiere nur die Kurzantwort, kein JSON, kein Markup.',
        ],
      ], [
        'model' => 'deepseek-chat',
        'temperature' => 0.5,
        'max_tokens' => 150,
      ]);

      $answer = trim($result['content']);

      if ($answer !== '' && $node->hasField('field_aeo_answer')) {
        $node->set('field_aeo_answer', $answer);
        $node->save();
      }

      return $answer;
    }
    catch (LlmException | \Throwable) {
      return '';
    }
  }

  public function generateWithoutSave(NodeInterface $node): string {
    try {
      $title = $node->getTitle();

      $bodySummary = '';
      if ($node->hasField('body') && !$node->get('body')->isEmpty()) {
        $bodyValue = $node->get('body')->getValue();
        $bodySummary = mb_substr(strip_tags($bodyValue[0]['value'] ?? ''), 0, 2000);
      }

      $result = $this->llmClient->chat([
        [
          'role' => 'system',
          'content' => 'Schreibe AEO-Kurzantwort (max 300 Zeichen) für: ' . $title . '. Inhalt: ' . $bodySummary,
        ],
        [
          'role' => 'user',
          'content' => 'Generiere nur die Kurzantwort, kein JSON, kein Markup.',
        ],
      ], [
        'model' => 'deepseek-chat',
        'temperature' => 0.5,
        'max_tokens' => 150,
      ]);

      return trim($result['content']);
    }
    catch (LlmException | \Throwable) {
      return '';
    }
  }

  public function generateFromData(string $title, string $body): string {
    try {
      $title = trim($title);
      $bodySummary = mb_substr(strip_tags($body), 0, 2000);

      $result = $this->llmClient->chat([
        [
          'role' => 'system',
          'content' => 'Schreibe AEO-Kurzantwort (max 300 Zeichen) für: ' . $title . '. Inhalt: ' . $bodySummary,
        ],
        [
          'role' => 'user',
          'content' => 'Generiere nur die Kurzantwort, kein JSON, kein Markup.',
        ],
      ], [
        'model' => 'deepseek-chat',
        'temperature' => 0.5,
        'max_tokens' => 150,
      ]);

      return trim($result['content']);
    }
    catch (LlmException | \Throwable) {
      return '';
    }
  }

}