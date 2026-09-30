<?php

declare(strict_types=1);

namespace Drupal\aeo_sov\Commands;

use Drupal\aeo_sov\Service\SovScorerInterface;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;

/**
 *
 */
final class SovScoreCommand extends DrushCommands {

  public function __construct(
    private readonly SovScorerInterface $sovScorer,
  ) {}

  /**
 *
 */
  #[CLI\Command(name: 'aeo:sov-score', description: 'Wertet archivierte Antworten mit dem KI-Klassifikator aus.')]
  #[CLI\Option(name: 'run', description: 'Run-ID.')]
  #[CLI\Option(name: 'limit', description: 'Maximale Anzahl Antworten.')]
  public function sovScore(
    array $options = [
      'run' => NULL,
      'limit' => NULL,
    ],
  ): void {
    $opts = [];
    if ($options['run'] !== NULL) {
      $opts['run_id'] = (int) $options['run'];
    }
    if ($options['limit'] !== NULL) {
      $opts['limit'] = (int) $options['limit'];
    }

    $result = $this->sovScorer->score($opts);

    $this->output()->writeln("SCORED {$result['scored']} Antworten, {$result['failed']} Fehler");
  }

}
