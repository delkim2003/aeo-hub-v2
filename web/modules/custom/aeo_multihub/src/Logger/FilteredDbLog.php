<?php

namespace Drupal\aeo_multihub\Logger;

use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;

/**
 * Unterdrückt Watchdog-Einträge der Beta-Sperre.
 *
 * Die Beta-Sperre (403 für anonyme Nutzer = by Design) erzeugt bei jedem
 * Bot-/Crawler-Treffer einen Watchdog-Eintrag über den Kanal 'access denied'
 * mit der Meldung "The 'access content' permission is required.".
 * Diese Einträge sind reines Rauschen und werden hier verworfen.
 *
 * Alle anderen access-denied-Gründe (z. B. fehlende Admin-Permissions)
 * sowie sämtliche andere Kanäle bleiben unangetastet erhalten.
 */
final class FilteredDbLog extends AbstractLogger {

  /**
   * Der umschlossene Logger (der eigentliche dblog-Logger).
   *
   * @var \Psr\Log\LoggerInterface
   */
  protected LoggerInterface $inner;

  public function __construct(LoggerInterface $inner) {
    $this->inner = $inner;
  }

  /**
   * {@inheritdoc}
   */
  public function log($level, string|\Stringable $message, array $context = []): void {
    if (
          ($context['channel'] ?? '') === 'access denied'
          && ($context['@message'] ?? NULL) === "The 'access content' permission is required."
      ) {
      return;
    }

    $this->inner->log($level, $message, $context);
  }

}
