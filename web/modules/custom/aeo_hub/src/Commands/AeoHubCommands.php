<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Commands;

use Drupal\aeo_analytics\Service\ScoreCalculatorInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Queue\QueueFactory;
use Drupal\Core\State\StateInterface;
use Drupal\content_moderation\ContentModerationState;
use Drupal\content_moderation\ModerationInformationInterface;
use Drupal\node\NodeInterface;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides Drush commands for AEO Hub.
 */
final class AeoHubCommands extends DrushCommands {

  /**
   * The state service.
   *
   * @var \Drupal\Core\State\StateInterface
   */
  private readonly StateInterface $state;

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  private readonly EntityTypeManagerInterface $entityTypeManager;

  /**
   * The queue factory.
   *
   * @var \Drupal\Core\Queue\QueueFactory
   */
  private readonly QueueFactory $queueFactory;

  /**
   * The score calculator.
   *
   * @var \Drupal\aeo_analytics\Service\ScoreCalculatorInterface
   */
  private readonly ScoreCalculatorInterface $scoreCalculator;

  /**
   * The moderation information service, NULL without content_moderation.
   *
   * @var \Drupal\content_moderation\ModerationInformationInterface|null
   */
  private readonly ?ModerationInformationInterface $moderationInformation;

  /**
   * Constructs an AeoHubCommands.
   */
  public function __construct(
    StateInterface $state,
    EntityTypeManagerInterface $entityTypeManager,
    QueueFactory $queueFactory,
    ScoreCalculatorInterface $scoreCalculator,
    ?ModerationInformationInterface $moderationInformation,
  ) {
    parent::__construct();
    $this->state = $state;
    $this->entityTypeManager = $entityTypeManager;
    $this->queueFactory = $queueFactory;
    $this->scoreCalculator = $scoreCalculator;
    $this->moderationInformation = $moderationInformation;
  }

  /**
   * Creates a new AeoHubCommands from the container.
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The service container.
   *
   * @return self
   *   The command instance.
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('state'),
      $container->get('entity_type.manager'),
      $container->get('queue'),
      $container->get('aeo_analytics.score_calculator'),
      $container->get('content_moderation.moderation_information', ContainerInterface::NULL_ON_INVALID_REFERENCE),
    );
  }

  /**
   * Syncs products from Shopify.
   */
  #[CLI\Command(name: 'aeo:sync')]
  #[CLI\Argument(name: 'batchSize', description: 'Maximum products to queue per hub.')]
  #[CLI\Option(name: 'batch-size', description: 'Maximum products to queue per hub.')]
  #[CLI\Usage(name: 'drush aeo:sync', description: 'Run full sync.')]
  #[CLI\Usage(name: 'drush aeo:sync --batch-size=25', description: 'Run sync with a batch size of 25 per hub.')]
  public function sync(int $batchSize = 50): void {
    $lastSync = $this->state->get('aeo_hub.last_sync', 0);

    $this->logger()->info('Starting aeo:sync. Last sync: @last', [
      '@last' => $lastSync ? date('c', (int) $lastSync) : 'never',
    ]);

    $hubs = $this->entityTypeManager->getStorage('aeo_hub')->loadMultiple();
    if (empty($hubs)) {
      $this->logger()->warning('No aeo_hub entities found.');
      $this->output()->writeln('No hub entities to sync.');
      return;
    }

    $totalQueued = 0;

    foreach ($hubs as $hub) {
      $this->logger()->info('Checking hub @id', ['@id' => $hub->id()]);

      $products = $this->simulateSync($hub, $lastSync);

      if (empty($products)) {
        $this->logger()->info('No products to queue for hub @id', ['@id' => $hub->id()]);
        continue;
      }

      $queue = $this->queueFactory->get('aeo_hub_shopify_import');
      $count = 0;

      foreach ($products as $product) {
        if ($count >= $batchSize) {
          break;
        }
        $queue->createItem([
          'product' => $product,
          'hub_id' => $hub->id(),
        ]);
        $count++;
      }

      $totalQueued += $count;
      $this->logger()->info('Queued @count products for hub @id', [
        '@count' => $count,
        '@id' => $hub->id(),
      ]);
    }

    $this->state->set('aeo_hub.last_sync', time());

    $this->logger()->info('Sync complete. Total products queued: @total', [
      '@total' => $totalQueued,
    ]);
    $this->output()->writeln("Sync complete. Queued {$totalQueued} products.");
  }

  /**
   * Simulates syncing products for a hub.
   */
  private function simulateSync(object $hub, int $lastSync): array {
    $this->logger()->info(
      'Stub: Shopify credentials for hub @id not yet configured — skipping real API call.',
      ['@id' => $hub->id()]
    );
    return [];
  }

  /**
   * Calculates scores for all nodes.
   *
   * @param array<string, mixed> $options
   *   Drush options. 'save' persists the score per node; the changed
   *   timestamp is preserved so re-scoring does not fake freshness.
   */
  #[CLI\Command(name: 'aeo:score-bulk')]
  #[CLI\Usage(name: 'drush aeo:score-bulk --save', description: 'Calculate scores for all nodes; --save persists them (staleness fix).')]
  public function scoreBulk(array $options = ['save' => FALSE]): void {
    $calculator = $this->scoreCalculator;
    $nodes = $this->entityTypeManager->getStorage('node')->loadMultiple();
    $save = (bool) ($options['save'] ?? FALSE);

    if (empty($nodes)) {
      $this->output()->writeln('No nodes found.');
      return;
    }

    $rows = [];
    $saved = 0;
    $skippedMismatch = 0;
    foreach ($nodes as $node) {
      /** @var \Drupal\node\NodeInterface $node */
      $result = $calculator->calculateNodeScore($node);
      if ($save && $node->hasField('field_aeo_score')) {
        $scoreField = $node->get('field_aeo_score');
        $isUnchanged = !$scoreField->isEmpty() && (int) $scoreField->value === (int) $result['score'];
        // Weicht status von moderation_state ab, gleicht content_moderation
        // den status beim save() an (auch bei setSyncing): status=0+published
        // ginge online, status=1+draft offline. Daher beide Faelle skippen.
        if ($this->hasStatusMismatch($node)) {
          $skippedMismatch++;
        }
        elseif (!$isUnchanged) {
          // Re-Audit 24.12.2026: setSyncing() verhindert, dass ChangedItem
          // den changed-Wert auf 'jetzt' setzt (Freshness-Signal) und dass
          // content_moderation eine neue Revision erzwingt.
          $node->set('field_aeo_score', $result['score']);
          $node->setSyncing(TRUE);
          $node->save();
          $saved++;
        }
      }
      $rows[] = [
        $node->id(),
        $node->getTitle(),
        $result['score'],
        $result['level'],
      ];
    }

    $this->output()->writeln(sprintf('%-6s %-40s %-6s %-6s', 'NID', 'Title', 'Score', 'Level'));
    $this->output()->writeln(str_repeat('-', 60));

    foreach ($rows as $row) {
      $this->output()->writeln(sprintf('%-6d %-40s %-6d %-6s', $row[0], mb_substr($row[1], 0, 40), $row[2], $row[3]));
    }

    $this->output()->writeln(sprintf('Total: %d nodes scored.', count($rows)));
    if ($save) {
      $this->output()->writeln(sprintf('Persisted: %d scores saved (changed time preserved), %d nodes skipped (status does not match moderation state).', $saved, $skippedMismatch));
    }
    else {
      $this->output()->writeln('Dry run — pass --save to persist scores.');
    }
  }

  /**
   * Prueft, ob der status eines Nodes seinem moderation_state widerspricht.
   *
   * Ob ein Zustand veroeffentlicht ist, sagt der Workflow, nicht der Name.
   *
   * @param \Drupal\node\NodeInterface $node
   *   Der zu pruefende Node.
   *
   * @return bool
   *   TRUE bei Abweichung oder unbekanntem Zustand. FALSE bei unmoderierten
   *   Bundles.
   */
  private function hasStatusMismatch(NodeInterface $node): bool {
    $workflow = $this->moderationInformation?->getWorkflowForEntity($node);
    $stateId = $workflow === NULL ? NULL : $node->get('moderation_state')->value;
    if ($workflow === NULL || $stateId === NULL) {
      return FALSE;
    }
    $type = $workflow->getTypePlugin();
    $state = $type->hasState($stateId) ? $type->getState($stateId) : NULL;
    return !$state instanceof ContentModerationState || $state->isPublishedState() !== $node->isPublished();
  }

}
