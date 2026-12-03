<?php

declare(strict_types=1);

namespace Drupal\aeo_deploy_log\Commands;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;

/**
 * Drush commands for recording deploy patches.
 */
final class AeoDeployLogCommands extends DrushCommands {

  /**
   * Constructs the deploy log commands.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {
    parent::__construct();
  }

  /**
   * Records a deploy patch entry.
   *
   * @param array<string, mixed> $options
   *   Command options.
   *
   * @return void
   *   Nothing.
   */
  #[CLI\Command(name: 'aeo-deploy-log:record', aliases: ['adl:record'])]
  #[CLI\Option(name: 'patch', description: 'Patch-Nummer im Format PATCH-YYYY-MM-DD-NNN. Ohne Angabe: Auto-Nummer des Tages.')]
  #[CLI\Option(name: 'date', description: 'Deploy-Datum (strtotime-kompatibel), Default jetzt.')]
  #[CLI\Option(name: 'files', description: 'Komma-Liste betroffener Dateien.')]
  #[CLI\Option(name: 'status', description: 'Status (deployed|rolled_back|failed), Default deployed.')]
  #[CLI\Option(name: 'note', description: 'Kurzbeschreibung/Changelog.')]
  #[CLI\Option(name: 'commit', description: 'Git-Commit-Hash.')]
  #[CLI\Option(name: 'by', description: 'Ausgeführt von.')]
  #[CLI\Option(name: 'skip-duplicate', description: 'Ueberspringt den Eintrag, wenn ein Patch mit gleichem git_commit + deployed_by existiert (Deploy-Kette).')]
  #[CLI\Usage(name: 'drush aeo-deploy-log:record --patch=PATCH-2026-12-03-001', description: 'Erfasst einen Deploy-Patch mit aktuellem Datum.')]
  #[CLI\Usage(name: 'drush adl:record --patch=PATCH-2026-12-03-001 --date=2026-12-03 --status=deployed --note="Bugfix" --commit=abc123 --by=philipp', description: 'Erfasst einen Deploy-Patch mit allen Metadaten.')]
  public function record(
    array $options = [
      'patch' => '',
      'date' => '',
      'files' => '',
      'status' => 'deployed',
      'note' => '',
      'commit' => '',
      'by' => '',
      'skip-duplicate' => '',
    ],
  ): void {
    try {
      $patchNumber = (string) ($options['patch'] ?? '');
      if ($patchNumber === '') {
        // Auto-Nummerierung PATCH-YYYY-MM-DD-NNN: naechste freie Nummer des
        // Tages ueber die hoechste vorhandene (nicht Count — Loecher durch
        // geloeschte Eintraege duerfen keine Nummer wiederverwenden).
        $today = date('Y-m-d');
        $storage = $this->entityTypeManager->getStorage('deploy_patch');
        $query = $storage->getQuery();
        $ids = $query->accessCheck(FALSE)
          ->condition('patch_number', 'PATCH-' . $today . '-', 'STARTS_WITH')
          ->sort('patch_number', 'DESC')
          ->range(0, 1)
          ->execute();
        $next = 1;
        if ($ids !== []) {
          /** @var \Drupal\Core\Entity\ContentEntityInterface $last */
          $last = $storage->load((int) reset($ids));
          if ($last !== NULL) {
            $next = (int) substr((string) $last->get('patch_number')->value, -3) + 1;
          }
        }
        $patchNumber = sprintf('PATCH-%s-%03d', $today, $next);
      }

      // Idempotenz fuer die Deploy-Kette: gleicher Commit + Ausfuehrender =
      // derselbe Deploy-Lauf (die Proben-Kette feuert doppelt, siehe Rezept).
      if (($options['skip-duplicate'] ?? '') !== '') {
        $dupStorage = $this->entityTypeManager->getStorage('deploy_patch');
        $existing = $dupStorage->getQuery()->accessCheck(FALSE)
          ->condition('git_commit', (string) ($options['commit'] ?? ''))
          ->condition('deployed_by', (string) ($options['by'] ?? ''))
          ->range(0, 1)
          ->execute();
        if ($existing !== []) {
          $this->output()->writeln(sprintf('Patch zu Commit %s bereits erfasst — uebersprungen.', (string) ($options['commit'] ?? '')));
          return;
        }
      }

      $ts = $options['date'] !== NULL ? strtotime((string) $options['date']) : FALSE;
      if ($ts === FALSE) {
        $ts = time();
      }
      $deployTimestamp = $ts;

      $entity = $this->entityTypeManager->getStorage('deploy_patch')->create([
        'patch_number' => $patchNumber,
        'deploy_date' => $deployTimestamp,
        'affected_files' => (string) ($options['files'] ?? ''),
        'status' => (string) ($options['status'] ?? 'deployed'),
        'changelog' => (string) ($options['note'] ?? ''),
        'git_commit' => (string) ($options['commit'] ?? ''),
        'deployed_by' => (string) ($options['by'] ?? ''),
      ]);
      $entity->save();

      $this->output()->writeln(sprintf('Patch %s gespeichert (id %s).', $patchNumber, $entity->id()));
    }
    catch (\Exception $e) {
      \Drupal::logger('aeo_deploy_log')->error('Patch-Erfassung fehlgeschlagen: @message', ['@message' => $e->getMessage()]);
      $this->output()->writeln(sprintf('Fehler: %s', $e->getMessage()));
      throw new \RuntimeException(sprintf('Patch-Erfassung fehlgeschlagen: %s', $e->getMessage()), 0, $e);
    }
  }

  /**
   * Shows the most recently recorded patch.
   *
   * @return void
   *   Nothing.
   */
  #[CLI\Command(name: 'aeo-deploy-log:latest')]
  #[CLI\Usage(name: 'drush aeo-deploy-log:latest', description: 'Zeigt die zuletzt gespeicherte Patch-Nummer und das Deploy-Datum.')]
  public function latest(): void {
    $storage = $this->entityTypeManager->getStorage('deploy_patch');
    $ids = $storage->getQuery()
      ->sort('deploy_date', 'DESC')
      ->range(0, 1)
      ->accessCheck(FALSE)
      ->execute();

    if ($ids === []) {
      $this->output()->writeln('Noch keine Patches erfasst.');
      return;
    }

    $entity = $storage->load(reset($ids));
    if ($entity === NULL) {
      $this->output()->writeln('Noch keine Patches erfasst.');
      return;
    }

    /** @var \Drupal\aeo_deploy_log\Entity\DeployPatch $entity */
    $patchNumber = (string) $entity->get('patch_number')->value;
    $deployDate = date('Y-m-d H:i:s', (int) $entity->get('deploy_date')->value);
    $this->output()->writeln(sprintf('Patch %s (%s)', $patchNumber, $deployDate));
  }

}
