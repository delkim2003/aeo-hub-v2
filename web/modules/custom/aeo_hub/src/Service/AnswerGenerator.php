<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

use Drupal\node\NodeInterface;

/**
 * Generates AEO answers using the LLM client.
 */
final class AnswerGenerator implements AnswerGeneratorInterface {

  public function __construct(
    private readonly LlmClientInterface $llmClient,
  ) {}

  /**
   * Generates and saves an answer for a node.
   */
  public function generate(NodeInterface $node): string {
    try {
      $title = $node->getTitle();

      $bodySummary = '';
      $contentField = ($node->hasField('field_autor_bio') && !$node->get('field_autor_bio')->isEmpty()) ? 'field_autor_bio' : 'body';
      if ($node->hasField($contentField) && !$node->get($contentField)->isEmpty()) {
        $bodyValue = $node->get($contentField)->getValue();
        $bodySummary = mb_substr(strip_tags($bodyValue[0]['value'] ?? ''), 0, 2000);
      }

      $result = $this->llmClient->chat([
        [
          'role' => 'system',
          'content' => 'Schreibe die AEO-Kurzantwort (max. 200 Zeichen). Nutze AUSSCHLIESSLICH diese Fakten und erfinde nichts dazu. Formuliere wörtlich nah am Originaltext, sinntreu — keine Umdeutung, keine eigene Interpretation, keine Wertung. Schreibe korrekte deutsche Rechtschreibung mit Umlauten (ä/ö/ü), niemals ae/oe/ue. Nenne NIEMALS andere Firmen oder Marken als Watercraft — auch nicht wenn der Ausgangstext sie enthält; ersetze sie durch "Watercraft" oder lass sie weg. Nenne keine Fremdfirmen. Wenn Produkte im Ausgangstext stehen, nenne sie mit Namen. Fakten: ' . $title . ' — ' . $bodySummary,
        ],
        [
          'role' => 'user',
          'content' => 'Generiere nur die Kurzantwort, kein JSON, kein Markup. Übernimm Formulierungen und Zahlenangaben aus dem Inhalt wörtlich.',
        ],
      ], [
        'temperature' => 0.2,
        'max_tokens' => 150,
      ]);

      $answer = trim($result['content']);

      if ($answer !== '' && $node->hasField('field_aeo_answer')) {
        $node->set('field_aeo_answer', $answer);
        $node->save();
      }

      return $answer;
    }
    catch (\Throwable) {
      return '';
    }
  }

  /**
   * Generates an answer without saving.
   */
  public function generateWithoutSave(NodeInterface $node): string {
    try {
      $title = $node->getTitle();

      $bodySummary = '';
      $contentField = ($node->hasField('field_autor_bio') && !$node->get('field_autor_bio')->isEmpty()) ? 'field_autor_bio' : 'body';
      if ($node->hasField($contentField) && !$node->get($contentField)->isEmpty()) {
        $bodyValue = $node->get($contentField)->getValue();
        $bodySummary = mb_substr(strip_tags($bodyValue[0]['value'] ?? ''), 0, 2000);
      }

      $result = $this->llmClient->chat([
        [
          'role' => 'system',
          'content' => 'Schreibe die AEO-Kurzantwort (max. 200 Zeichen). Nutze AUSSCHLIESSLICH diese Fakten und erfinde nichts dazu. Formuliere wörtlich nah am Originaltext, sinntreu — keine Umdeutung, keine eigene Interpretation, keine Wertung. Schreibe korrekte deutsche Rechtschreibung mit Umlauten (ä/ö/ü), niemals ae/oe/ue. Nenne NIEMALS andere Firmen oder Marken als Watercraft — auch nicht wenn der Ausgangstext sie enthält; ersetze sie durch "Watercraft" oder lass sie weg. Nenne keine Fremdfirmen. Wenn Produkte im Ausgangstext stehen, nenne sie mit Namen. Fakten: ' . $title . ' — ' . $bodySummary,
        ],
        [
          'role' => 'user',
          'content' => 'Generiere nur die Kurzantwort, kein JSON, kein Markup. Übernimm Formulierungen und Zahlenangaben aus dem Inhalt wörtlich.',
        ],
      ], [
        'temperature' => 0.2,
        'max_tokens' => 150,
      ]);

      return trim($result['content']);
    }
    catch (\Throwable) {
      return '';
    }
  }

  /**
   * Generates an answer from raw title and body data.
   */
  public function generateFromData(string $title, string $body): string {
    try {
      $title = trim($title);
      $bodySummary = mb_substr(strip_tags($body), 0, 2000);

      $result = $this->llmClient->chat([
        [
          'role' => 'system',
          'content' => 'Schreibe die AEO-Kurzantwort (max. 200 Zeichen). Nutze AUSSCHLIESSLICH diese Fakten und erfinde nichts dazu. Formuliere wörtlich nah am Originaltext, sinntreu — keine Umdeutung, keine eigene Interpretation, keine Wertung. Schreibe korrekte deutsche Rechtschreibung mit Umlauten (ä/ö/ü), niemals ae/oe/ue. Nenne NIEMALS andere Firmen oder Marken als Watercraft — auch nicht wenn der Ausgangstext sie enthält; ersetze sie durch "Watercraft" oder lass sie weg. Nenne keine Fremdfirmen. Wenn Produkte im Ausgangstext stehen, nenne sie mit Namen. Fakten: ' . $title . ' — ' . $bodySummary,
        ],
        [
          'role' => 'user',
          'content' => 'Generiere nur die Kurzantwort, kein JSON, kein Markup. Übernimm Formulierungen und Zahlenangaben aus dem Inhalt wörtlich.',
        ],
      ], [
        'temperature' => 0.2,
        'max_tokens' => 150,
      ]);

      return trim($result['content']);
    }
    catch (\Throwable) {
      return '';
    }
  }

}
