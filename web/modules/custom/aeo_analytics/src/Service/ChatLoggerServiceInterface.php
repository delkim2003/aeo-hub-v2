<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Service;

/**
 * Interface for chat interaction logging.
 */
interface ChatLoggerServiceInterface {

  /**
   * Logs a chat interaction.
   */
  public function log(string $question, string $answer, array $sources, bool $answeredOk, int $tokens, string $hub = 'default', bool $degraded = FALSE): void;

  /**
   * Löscht Chat-Log-Einträge älter als 30 Tage.
   *
   * Wird via hook_cron aufgerufen, nicht mehr inline in log().
   */
  public function cleanupOldEntries(): void;

}
