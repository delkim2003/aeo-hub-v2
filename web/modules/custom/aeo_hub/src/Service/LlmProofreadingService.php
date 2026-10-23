<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

use Drupal\ai\AiProviderPluginManager;

/**
 * LLM-based proofreading service using Drupal AI provider system.
 *
 * Uses the configured AI provider (OpenRouter via OpenAI-compatible API)
 * with a targeted proofreading prompt and returns matches in the same
 * JSON format as the ProofreadingServiceInterface expects.
 *
 * The LanguageToolProofreadingService remains available as an
 * alternative backend if needed.
 */
final class LlmProofreadingService implements ProofreadingServiceInterface {

  /**
 * The full provider+model simple option string (provider__model). */
  const string PROVIDER_OPTION = 'openai__openai/gpt-4o-mini';

  /**
 * The model ID passed to the provider's chat method. */
  const string MODEL_ID = 'openai/gpt-4o-mini';

  /**
   * Proofreads AI-generated content via LLM.
   */
  public function __construct(
    private readonly AiProviderPluginManager $aiProviderManager,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public function check(string $text): array {
    if (trim($text) === '') {
      return ['matches' => []];
    }

    $prompt = 'Du bist ein deutscher Korrektor. Prüfe den folgenden Text auf Rechtschreib-, Grammatik-, Zeichensetzungs- und Satzstellungsfehler.

Gib NUR ein JSON-Objekt zurück mit einem "matches"-Array. Jeder Match hat:
- "message": Ausführliche Beschreibung des Fehlers auf Deutsch
- "shortMessage": Kurzlabel (max 30 Zeichen)
- "replacements": Array mit max 5 Korrekturvorschlägen (als Strings)
- "offset": Zeichenposition (0-basiert) im Originaltext
- "length": Länge des fehlerhaften Bereichs
- "rule_id": Einer dieser Werte: "spelling" (Rechtschreibung), "grammar" (Grammatik: Konjugation, Deklination, Kongruenz, Kasus, Artikel, Zeitform), "punctuation" (Zeichensetzung), "sentence_structure" (Satzstellung/Wortstellung/Satzbau)

Wichtig bei "sentence_structure": Markiere den gesamten betroffenen Satz(teil) als Span (offset/length), das replacement ist die umgestellte Fassung. Beispiel: "Heute gehe ich morgen einkaufen." → Match mit rule_id "sentence_structure", offset=0, length=31, replacements=["Morgen gehe ich einkaufen. Heute bin ich fertig."] (oder die korrekte Umstellung).

Erfinde NICHTS. Ändere den Stil nicht. Wenn der Text fehlerfrei ist oder du keinen Fehler sicher erkennen kannst, gib {"matches": []} zurück.

TEXT:
' . $text;

    try {
      $provider = $this->aiProviderManager->loadProviderFromSimpleOption(static::PROVIDER_OPTION);
      if ($provider === NULL) {
        throw new \RuntimeException('AI provider not available: ' . static::PROVIDER_OPTION);
      }

      // Enable JSON response format for this call.
      $provider->setConfiguration([
        'response_format' => [
          'type' => 'json_object',
        ],
      ]);

      $result = $provider->chat([
        ['role' => 'user', 'content' => $prompt],
      ], static::MODEL_ID, ['skip_moderation']);

      $content = (string) ($result->getNormalized()->getText() ?? '');
      if ($content === '') {
        return ['matches' => []];
      }

      // Extract JSON from the response (handle possible markdown code fences).
      $jsonStr = $content;
      if (preg_match('/```(?:json)?\s*([\s\S]*?)\s*```/', $content, $m)) {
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
