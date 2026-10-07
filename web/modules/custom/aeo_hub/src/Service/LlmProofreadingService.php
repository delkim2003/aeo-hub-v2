<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

use Drupal\aeo_sov\Service\GeminiFreeClient;

/**
 * LLM-based proofreading service using GeminiFreeClient.
 *
 * Calls the existing GeminiFreeClient with a targeted proofreading
 * prompt and returns matches in the same JSON format as the
 * ProofreadingServiceInterface expects.
 *
 * The LanguageToolProofreadingService remains available as an
 * alternative backend if needed.
 */
final class LlmProofreadingService implements ProofreadingServiceInterface {

  /**
   *
   */
  public function __construct(
    private readonly GeminiFreeClient $geminiClient,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public function check(string $text): array {
    if (trim($text) === '') {
      return ['matches' => []];
    }

    $prompt = 'Du bist ein deutscher Korrektor. Prüfe den folgenden Text auf Rechtschreib-, Grammatik- und Zeichensetzungsfehler.
Gib NUR ein JSON-Objekt zurück mit einem "matches"-Array. Jeder Match hat:
- "message": Beschreibung des Fehlers auf Deutsch
- "shortMessage": Kurzlabel (max 30 Zeichen)
- "replacements": Array mit max 5 Korrekturvorschlägen
- "offset": Zeichenposition (0-basiert) im Originaltext
- "length": Länge des fehlerhaften Bereichs
- "rule_id": String "spelling", "grammar", oder "punctuation"

Erfinde NICHTS. Ändere den Stil nicht. Wenn der Text fehlerfrei ist, gib {"matches": []} zurück.

TEXT:
' . $text;

    try {
      $result = $this->geminiClient->chat($prompt, [
        'model' => 'gemini:gemini-2.0-flash',
        'json_mode' => TRUE,
        'temperature' => 0.1,
        'max_tokens' => 4096,
      ]);

      $content = (string) ($result['content'] ?? '');
      if ($content === '') {
        return ['matches' => []];
      }

      // Extract JSON from the response (handle possible markdown code fences).
      $jsonStr = $content;
      if (preg_match('/```(?:json)?\\s*([\\s\\S]*?)\\s*```/', $content, $m)) {
        $jsonStr = $m[1];
      }

      $data = json_decode($jsonStr, TRUE);
      $rawMatches = $data['matches'] ?? [];

      $matches = [];
      foreach ($rawMatches as $raw) {
        $replacements = $raw['replacements'] ?? [];
        $suggestions = [];
        $count = 0;
        foreach ($replacements as $rep) {
          if ($count >= 5) {
            break;
          }
          $suggestions[] = (string) (is_string($rep) ? $rep : ($rep['value'] ?? ''));
          $count++;
        }

        $matches[] = [
          'message' => (string) ($raw['message'] ?? ''),
          'shortMessage' => (string) ($raw['shortMessage'] ?? ''),
          'replacements' => $suggestions,
          'offset' => (int) ($raw['offset'] ?? 0),
          'length' => (int) ($raw['length'] ?? 0),
          'rule_id' => (string) ($raw['rule_id'] ?? 'spelling'),
        ];
      }

      return ['matches' => $matches];
    }
    catch (\Throwable $e) {
      return [
        'matches' => [],
        'error' => 'Prüfung derzeit nicht verfügbar',
      ];
    }
  }

}