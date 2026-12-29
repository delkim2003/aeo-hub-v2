<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Service;

/**
 * Interface for chat analytics and business reporting.
 */
interface ChatAnalyticsServiceInterface {

  /**
   * Gets chat statistics for the given number of days.
   */
  public function getStats(int $days = 30): array;

  /**
   * Gets chat statistics for a date range.
   */
  public function getStatsForRange(string $from, string $to): array;

  /**
   * Generates a business report for the given number of days.
   */
  public function generateBusinessReport(int $days = 30, bool $force = FALSE): array;

  /**
   * Generates a business report for a date range.
   */
  public function generateBusinessReportForRange(string $from, string $to, bool $force = FALSE): array;

  /**
   * Liest den Stand des 30-Tage-Berichts aus dem State (ohne Generierung).
   *
   * @return array{fresh: bool, stale: bool, age_hours: int|null, generated: int|null, report_type: string|null}
   *   Heutiger Bericht (fresh) oder letzter guter Stand (stale).
   */
  public function getReportStatus(): array;

  /**
   * Liefert sofort einen Bericht, niemals per LLM-Aufruf.
   *
   * Reihenfolge: heutiger Cache, letzter guter Stand, statistischer Fallback
   * (gespeicherter Ersatzbericht des Tages, sonst ad hoc).
   * Fehlt der heutige Bericht, wird die Erzeugung eingereiht.
   *
   * @return array<string, mixed>
   *   Bericht mit report_type, generated, data, is_stale und age_hours.
   */
  public function getStaleOrQuick(): array;

  /**
   * Reiht die Erzeugung des heutigen Berichts ein.
   *
   * @param bool $force
   *   TRUE ignoriert das Pending-Flag (manueller Refresh).
   *
   * @return bool
   *   TRUE, wenn ein Queue-Item angelegt wurde. FALSE auch, wenn heute schon
   *   ein LLM-Bericht vorliegt oder die Versuche verbraucht sind.
   */
  public function enqueueReport(bool $force = FALSE): bool;

}
