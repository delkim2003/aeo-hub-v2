<?php

declare(strict_types=1);

namespace Drupal\aeo_sov\Commands;

use Drupal\aeo_sov\Service\SovRunnerInterface;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;

/**
 * Provides the aeo:sov-run Drush command.
 */
final class SovRunCommand extends DrushCommands {

  public function __construct(
    private readonly SovRunnerInterface $runner,
  ) {}

  /**
   * Runs a Share-of-Voice measurement.
   *
   * @param array $options
   *   Command options: engines, prompts, n, dry-run.
   */
  #[CLI\Command(name: 'aeo:sov-run')]
  #[CLI\Option(name: 'engines', description: 'Kommagetrennte Engine-IDs.')]
  #[CLI\Option(name: 'prompts', description: 'Kommagetrennte Prompt-IDs.')]
  #[CLI\Option(name: 'n', description: 'Anzahl Wiederholungen pro Prompt.')]
  #[CLI\Option(name: 'dry-run', description: 'Nur Planung, keine Ausfuehrung.')]
  #[CLI\Usage(name: 'drush aeo:sov-run', description: 'Fuehrt einen kompletten SoV-Messlauf aus.')]
  #[CLI\Usage(name: 'drush aeo:sov-run --dry-run', description: 'Zeigt geplante Antworten ohne Ausfuehrung.')]
  #[CLI\Usage(name: 'drush aeo:sov-run --engines=gemini,perplexity --n=3', description: 'Nur bestimmte Engines mit 3 Wiederholungen.')]
  public function run(
    array $options = [
      'engines' => '',
      'prompts' => '',
      'n' => 0,
      'dry-run' => FALSE,
    ],
  ): void {
    $opts = [];

    if ($options['engines'] !== '') {
      $opts['engines'] = array_map('trim', explode(',', $options['engines']));
    }

    if ($options['prompts'] !== '') {
      $opts['prompts'] = array_map('trim', explode(',', $options['prompts']));
    }

    if ((int) $options['n'] > 0) {
      $opts['n'] = (int) $options['n'];
    }

    $dryRun = (bool) $options['dry-run'];
    if ($dryRun) {
      $opts['dry_run'] = TRUE;
    }

    $result = $this->runner->run($opts);

    if ($result['dry_run']) {
      $this->output()->writeln(sprintf('PLAN: %d Antworten (dry-run)', $result['planned']));
      return;
    }

    $this->output()->writeln(sprintf(
      'RUN %s: %d/%d gespeichert, %d Fehler',
      $result['run_id'],
      $result['saved'],
      $result['planned'],
      $result['failed'],
    ));
  }

}
