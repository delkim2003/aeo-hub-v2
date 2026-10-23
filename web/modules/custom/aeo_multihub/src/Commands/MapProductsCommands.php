<?php

declare(strict_types=1);

namespace Drupal\aeo_multihub\Commands;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\aeo_multihub\Service\ProductHubMapperInterface;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;

/**
 * Drush commands for mapping products to hubs.
 */
final class MapProductsCommands extends DrushCommands {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ProductHubMapperInterface $productHubMapper,
  ) {}

  /**
   * Maps unassigned products to their matching hub.
   */
  #[CLI\Command(name: 'aeo:map-products')]
  #[CLI\Option(name: 'force', description: 'Überschreibt ALLE Zuordnungen.')]
  #[CLI\Option(name: 'dry-run', description: 'Zeigt Vorschau ohne zu speichern.')]
  #[CLI\Option(name: 'list-unmapped', description: 'Listet nur Produkte ohne field_hub_reference (Titel + NID), kein Mapping.')]
  #[CLI\Usage(name: 'drush aeo:map-products', description: 'Mappt alle noch nicht zugeordneten Produkte.')]
  #[CLI\Usage(name: 'drush aeo:map-products --dry-run', description: 'Vorschau der Mappings ohne Speichern.')]
  #[CLI\Usage(name: 'drush aeo:map-products --force', description: 'Überschreibt alle bestehenden Zuordnungen.')]
  #[CLI\Usage(name: 'drush aeo:map-products --list-unmapped', description: 'Listet nur Produkte ohne Hub-Zuordnung.')]
  public function mapProducts(
    array $options = [
      'force' => FALSE,
      'dry-run' => FALSE,
      'list-unmapped' => FALSE,
    ],
  ): void {
    $force = (bool) $options['force'];
    $dryRun = (bool) $options['dry-run'];
    $listUnmapped = (bool) $options['list-unmapped'];

    if ($force && !$dryRun) {
      $this->output()->writeln('WARNUNG: --force überschreibt ALLE bestehenden Hub-Zuordnungen!');
    }

    if ($listUnmapped) {
      $this->listUnmapped();
      return;
    }

    if ($dryRun) {
      $this->dryRun();
      return;
    }

    $mapped = 0;
    $skipped = 0;
    $noMatch = 0;

    $storage = $this->entityTypeManager->getStorage('node');
    $page = 0;

    do {
      $query = $storage->getQuery()
        ->condition('type', 'product')
        ->accessCheck(FALSE)
        ->range($page * 50, 50);
      $nids = $query->execute();

      if (empty($nids)) {
        break;
      }

      $products = $storage->loadMultiple($nids);

      /** @var \Drupal\node\NodeInterface $product */
      foreach ($products as $product) {
        $alreadyMapped = !$product->get('field_hub_reference')->isEmpty();

        if (!$force && $alreadyMapped) {
          $skipped++;
          continue;
        }

        $hubId = $this->productHubMapper->mapProduct($product, $force);
        if ($hubId !== NULL) {
          $mapped++;
        }
        else {
          $noMatch++;
        }
      }

      $page++;
    } while (count($nids) === 50);

    $this->output()->writeln("Mapped: {$mapped} | Skipped: {$skipped} | No-match: {$noMatch}");
  }

  /**
   * Lists products without a hub reference.
   */
  private function listUnmapped(): void {
    $storage = $this->entityTypeManager->getStorage('node');
    $page = 0;
    $total = 0;

    $this->output()->writeln(sprintf('%-8s %s', 'NID', 'Title'));
    $this->output()->writeln(str_repeat('-', 60));

    do {
      $query = $storage->getQuery()
        ->condition('type', 'product')
        ->accessCheck(FALSE)
        ->range($page * 50, 50);
      $nids = $query->execute();

      if (empty($nids)) {
        break;
      }

      $products = $storage->loadMultiple($nids);

      /** @var \Drupal\node\NodeInterface $product */
      foreach ($products as $product) {
        if (!$product->get('field_hub_reference')->isEmpty()) {
          continue;
        }
        $total++;
        $this->output()->writeln(sprintf('%-8d %s', $product->id(), $product->getTitle()));
      }

      $page++;
    } while (count($nids) === 50);

    $this->output()->writeln('');
    $this->output()->writeln("Total unmapped: {$total}");
  }

  /**
   * Dry-run preview of product-to-hub mappings.
   */
  private function dryRun(): void {
    $storage = $this->entityTypeManager->getStorage('node');
    $page = 0;
    $wouldMap = 0;
    $noMatch = 0;

    $this->output()->writeln(sprintf('%-8s %-40s %-20s %s', 'NID', 'Title', 'Hub', 'Chip'));
    $this->output()->writeln(str_repeat('-', 90));

    do {
      $query = $storage->getQuery()
        ->condition('type', 'product')
        ->accessCheck(FALSE)
        ->range($page * 50, 50);
      $nids = $query->execute();

      if (empty($nids)) {
        break;
      }

      $products = $storage->loadMultiple($nids);

      /** @var \Drupal\node\NodeInterface $product */
      foreach ($products as $product) {
        $hubId = $this->productHubMapper->resolveProduct($product);
        if ($hubId !== NULL) {
          $chip = $this->productHubMapper->getLastMatchedChip() ?? '';
          $this->output()->writeln(sprintf(
            '%-8d %-40s %-20s %s',
            $product->id(),
            mb_substr($product->getTitle() ?? '', 0, 40),
            $hubId,
            $chip,
          ));
          $wouldMap++;
        }
        else {
          $noMatch++;
        }
      }

      $page++;
    } while (count($nids) === 50);

    $this->output()->writeln('');
    $this->output()->writeln("Would map: {$wouldMap} | No match: {$noMatch}");
  }

}
