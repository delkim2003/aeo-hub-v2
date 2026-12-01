<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Service;

use Drupal\Core\Database\Connection;

/**
 * Service for logging chat interactions with PII anonymization.
 */
final class ChatLoggerService implements ChatLoggerServiceInterface {

  private const RETENTION_SECONDS = 30 * 86400;

  public function __construct(
    private readonly Connection $database,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function log(string $question, string $answer, array $sources, bool $answeredOk, int $tokens, string $hub = 'default', bool $degraded = FALSE): void {
    $question = $this->anonymizePii($question);
    $answer = $this->anonymizePii($answer);

    $questionStem = $this->buildQuestionStem($question);

    $fields = [
      'timestamp' => \time(),
      'question' => $question,
      'question_stem' => $questionStem,
      'answer' => $answer,
      'sources' => json_encode($sources, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
      'answered_ok' => (int) $answeredOk,
      'degraded' => (int) $degraded,
      'tokens' => $tokens,
      'hub' => $hub,
    ];

    $this->database->insert('aeo_chat_log')
      ->fields($fields)
      ->execute();
  }

  /**
   * {@inheritdoc}
   */
  public function cleanupOldEntries(): void {
    $cutoff = \time() - self::RETENTION_SECONDS;
    $count = $this->database->delete('aeo_chat_log')
      ->condition('timestamp', $cutoff, '<')
      ->execute();
    if ($count > 0) {
      \Drupal::logger('aeo_analytics')->info('ChatLogger-Cleanup: @count alte Logs gelöscht (älter als 30 Tage).', ['@count' => $count]);
    }
  }

  /**
   * Anonymizes personally identifiable information in text.
   */
  private function anonymizePii(string $text): string {
    // Reihenfolge wichtig: E-Mail → IBAN → Kreditkarte → Telefon → lange Zahlen.
    $text = preg_replace('/[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}/i', '[email]', $text);
    // IBAN (DE/AT/CH/NL/BE/FR/ES/IT/LU + 20-22 Stellen, optional gruppiert).
    $text = preg_replace('/\b(?:DE|AT|CH|NL|BE|FR|ES|IT|LU)\d{2}(?: ?\d{4}){3,5}(?: ?\d{1,4})?\b/', '[iban]', $text);
    // Kreditkarten / lange Ziffernfolgen (13-19 Stellen, optional 4er-Gruppen).
    $text = preg_replace('/(?:\d[ -]?){13,19}/', '[card]', $text);
    // Telefon (optional +, 7-15 Ziffern mit Trennzeichen).
    $text = preg_replace('/(\+?\d[\d\-\s\.]{7,})/', '[tel]', $text);
    // Lange Zahlenfolgen (IDs, Bestellnummern ab 4 Ziffern).
    $text = preg_replace('/\b\d{4,}\b/', '[id]', $text);
    return $text;
  }

  /**
   * Builds a normalized question stem for deduplication.
   */
  private function buildQuestionStem(string $question): string {
    $stem = mb_strtolower($question);
    $stem = preg_replace('/[^a-zäöüß0-9\s]/u', ' ', $stem);
    $stem = trim(preg_replace('/\s+/u', ' ', $stem));
    return mb_substr($stem, 0, 100);
  }

}
