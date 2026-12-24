<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Service;

use Drupal\aeo_hub\Service\JsonLdGeneratorInterface;
use Drupal\aeo_hub\Service\LlmTrackerInterface;
use Drupal\aeo_hub\Service\LlmsTxtGeneratorInterface;
use Drupal\aeo_hub\Service\SitemapGeneratorInterface;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\aeo_multihub\Service\HubResolverInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\node\NodeInterface;

/**
 * Service for building dashboard data with caching.
 *
 * @property \Drupal\Core\StringTranslation\TranslationManager $stringTranslation
 */
final class DashboardDataService implements DashboardDataServiceInterface {

  use StringTranslationTrait;

  /**
   * Cached sitemap content.
   *
   * @var string|null
   */
  private ?string $sitemapCache = NULL;

  /**
   * Cached llms.txt content.
   *
   * @var string|null
   */
  private ?string $llmsTxtCache = NULL;

  /**
   * Request-scoped cache.
   *
   * @var array
   */
  private array $requestCache = [];

  /**
   * Request-scoped JSON-LD check cache.
   *
   * @var array<bool>
   */
  private array $jsonLdCache = [];

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly EntityRepositoryInterface $entityRepository,
    private readonly DateFormatterInterface $dateFormatter,
    private readonly LlmTrackerInterface $llmTracker,
    private readonly JsonLdGeneratorInterface $jsonLdGenerator,
    private readonly LlmsTxtGeneratorInterface $llmsTxtGenerator,
    private readonly SitemapGeneratorInterface $sitemapGenerator,
    private readonly CacheBackendInterface $cacheBackend,
    private readonly ChatAnalyticsServiceInterface $chatAnalytics,
    private readonly Connection $database,
    private readonly LoggerChannelFactoryInterface $loggerFactory,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly HubResolverInterface $hubResolver,
  ) {}

  /**
   * Retrieves a value from request cache or computes and stores it.
   */
  private function cached(string $key, callable $fn): mixed {
    if (array_key_exists($key, $this->requestCache)) {
      return $this->requestCache[$key];
    }
    return $this->requestCache[$key] = $fn();
  }

  /**
   * Builds the full dashboard data array.
   */
  public function buildDashboardData(): array {
    return $this->cached(__METHOD__, fn() => [
      'stats' => $this->getStats(),
      'scoreDistribution' => $this->getScoreDistribution(),
      'latestNodes' => $this->getLatestNodes(),
      'contentTypes' => $this->getContentTypes(),
      'hubs' => $this->getHubs(),
      'crawlerStats' => $this->getCrawlerStats(),
      'llmStats' => $this->getLlmStats(),
      'llmRecords' => $this->getLlmRecords(),
      'chatAnalytics' => $this->getChatAnalytics(),
      'chatBusinessReport' => $this->getChatBusinessReport(),
    ]);
  }

  /**
   * Gets content statistics (total, published, needs_review, draft).
   */
  public function getStats(): array {
    return $this->cached(__METHOD__, function () {
      $db = $this->database;

      $query = $db->select('node_field_data', 'n');
      $query->leftJoin('content_moderation_state_field_data', 'cms',
        'cms.content_entity_id = n.nid AND cms.content_entity_type_id = :type AND cms.content_entity_revision_id = n.vid AND cms.langcode = n.langcode',
        [':type' => 'node']);
      $query->fields('n', ['type', 'status']);
      $query->addField('cms', 'moderation_state');
      $query->addExpression('COUNT(*)', 'cnt');
      $query->groupBy('n.type');
      $query->groupBy('n.status');
      $query->groupBy('cms.moderation_state');
      $query->addTag('node_access');
      $query->condition('n.default_langcode', 1);
      $rows = $query->execute()->fetchAll();

      $perContentType = [];
      $bundles = array_keys($this->entityTypeManager->getStorage('node_type')->loadMultiple());
      foreach ($bundles as $bundle) {
        $perContentType[$bundle] = [
          'total' => 0,
          'published' => 0,
          'offline_published' => 0,
          'needs_review' => 0,
          'draft' => 0,
        ];
      }

      $total = 0;
      $published = 0;
      $offlinePublished = 0;
      $needsReview = 0;
      $draft = 0;

      foreach ($rows as $row) {
        $type = $row->type;
        $state = $row->moderation_state;
        $status = (int) $row->status;
        $cnt = (int) $row->cnt;

        // Live heisst ERREICHBAR (status = 1). Der Moderationsstatus allein
        // reicht nicht: 'published' + status = 0 ist offline und wurde bisher
        // fälschlich als veröffentlicht gezählt (Audit 23.12.2026).
        if ($status === 1) {
          $bucket = 'published';
          $published += $cnt;
        }
        elseif ($state === 'published') {
          $bucket = 'offline_published';
          $offlinePublished += $cnt;
        }
        elseif ($state === 'needs_review') {
          $bucket = 'needs_review';
          $needsReview += $cnt;
        }
        else {
          $bucket = 'draft';
          $draft += $cnt;
        }

        $total += $cnt;

        if (isset($perContentType[$type])) {
          $perContentType[$type]['total'] += $cnt;
          $perContentType[$type][$bucket] += $cnt;
        }
      }

      return [
        'total' => $total,
        'published' => $published,
        'offline_published' => $offlinePublished,
        'needs_review' => $needsReview,
        'draft' => $draft,
        'perContentType' => $perContentType,
      ];
    });
  }

  /**
   * Gets AEO score distribution (green/yellow/red).
   */
  public function getScoreDistribution(): array {
    return $this->cached(__METHOD__, function () {
      $db = $this->database;
      $nodeStorage = $this->entityTypeManager->getStorage('node');
      $bundles = $this->entityTypeManager->getStorage('node_type')->loadMultiple();

      $scoredBundles = [];
      foreach ($bundles as $bundleId => $bundle) {
        $dummy = $nodeStorage->create(['type' => $bundleId]);
        if ($dummy->hasField('field_aeo_score')) {
          $scoredBundles[] = $bundleId;
        }
      }

      $green = 0;
      $yellow = 0;
      $red = 0;
      $scoreSum = 0;
      $scoreCount = 0;
      $noScoreCount = 0;

      if (!empty($scoredBundles)) {
        $config = $this->configFactory->get('aeo_hub.settings');
        $thresholdGreen = (int) ($config->get('score_threshold_green') ?: 70);
        $thresholdYellow = (int) ($config->get('score_threshold_yellow') ?: 40);

        $query = $db->select('node__field_aeo_score', 's');
        $query->join('node_field_data', 'n', 'n.nid = s.entity_id AND s.revision_id = n.vid AND s.deleted = 0');
        $query->condition('n.type', $scoredBundles, 'IN');
        $query->condition('n.status', 1);
        $query->addField('s', 'field_aeo_score_value', 'score');
        $query->addExpression('COUNT(*)', 'cnt');
        $query->groupBy('s.field_aeo_score_value');
        $query->addTag('node_access');
        $query->condition('n.default_langcode', 1);
        $rows = $query->execute()->fetchAll();

        foreach ($rows as $row) {
          $score = (int) $row->score;
          $cnt = (int) $row->cnt;
          $scoreSum += $score * $cnt;
          $scoreCount += $cnt;

          if ($score >= $thresholdGreen) {
            $green += $cnt;
          }
          elseif ($score >= $thresholdYellow) {
            $yellow += $cnt;
          }
          else {
            $red += $cnt;
          }
        }

        $noScoreQuery = $db->select('node_field_data', 'n');
        $noScoreQuery->leftJoin('node__field_aeo_score', 's', 's.entity_id = n.nid');
        $noScoreQuery->condition('n.type', $scoredBundles, 'IN');
        $noScoreQuery->condition('n.status', 1);
        $noScoreQuery->isNull('s.entity_id');
        $noScoreQuery->addExpression('COUNT(*)');
        $noScoreQuery->addTag('node_access');
        $noScoreQuery->condition('n.default_langcode', 1);
        $noScoreCount = (int) $noScoreQuery->execute()->fetchField();
      }

      return [
        'green' => $green,
        'yellow' => $yellow,
        'red' => $red,
        'average' => $scoreCount > 0 ? round($scoreSum / $scoreCount, 1) : 0.0,
        'scored' => $scoreCount,
        'unscored' => $noScoreCount,
      ];
    });
  }

  /**
   * Gets crawler LLM statistics.
   */
  public function getCrawlerStats(): array {
    return $this->cached(__METHOD__, fn() => $this->llmTracker->getCrawlerStats());
  }

  /**
   * Gets the latest content nodes.
   */
  public function getLatestNodes(int $limit = 10): array {
    $this->sitemapCache = $this->getSitemapCached();
    $this->llmsTxtCache = $this->getLlmsTxtCached();
    return $this->cached(__METHOD__ . ':' . $limit, function () use ($limit) {
      $nodeStorage = $this->entityTypeManager->getStorage('node');
      $nids = $nodeStorage->getQuery()
        ->accessCheck(TRUE)
        ->sort('changed', 'DESC')
        ->range(0, $limit)
        ->execute();

      $latest = [];
      if (!empty($nids)) {
        $nodes = $nodeStorage->loadMultiple($nids);
        foreach ($nodes as $node) {
          if (!$node instanceof NodeInterface) {
            continue;
          }
          $translated = $this->entityRepository->getTranslationFromContext($node);
          $owner = $translated->getOwner();
          $authorName = $owner ? $owner->getDisplayName() : $this->t('Unbekannt');
          $isBlogOrProduct = in_array($translated->bundle(), ['blog', 'product'], TRUE);
          $url = $translated->toUrl('canonical', ['absolute' => TRUE])->toString();

          $latest[] = [
            'nid' => $translated->id(),
            'title' => $translated->label(),
            'type' => $translated->bundle(),
            'status' => $translated->isPublished() ? $this->t('Veröffentlicht') : $this->t('Unveröffentlicht'),
            'score' => $this->scoreOf($translated),
            'changed' => $this->dateFormatter->format($translated->getChangedTime(), 'short'),
            'author' => $authorName,
            'editUrl' => $translated->toUrl('edit-form')->toString(),
            'moderationState' => $this->moderationStateOf($translated),
            'checkJsonLd' => $this->checkJsonLd($translated),
            'checkAnswer' => $translated->hasField('field_aeo_answer') && !$translated->get('field_aeo_answer')->isEmpty(),
            'checkLlmsTxt' => $isBlogOrProduct ? str_contains($this->llmsTxtCache, $url) : NULL,
            'checkSitemap' => $this->checkSitemapForNode($translated, $url),
          ];
        }
      }

      return $latest;
    });
  }

  /**
   * Gets content type breakdown with node counts.
   */
  public function getContentTypes(): array {
    return $this->cached(__METHOD__, function () {
      $db = $this->database;

      $query = $db->select('node_field_data', 'n');
      $query->fields('n', ['type']);
      $query->addExpression('COUNT(*)', 'cnt');
      $query->groupBy('n.type');
      $query->addTag('node_access');
      $counts = [];
      foreach ($query->execute()->fetchAll() as $row) {
        $counts[$row->type] = (int) $row->cnt;
      }

      $nodeTypeStorage = $this->entityTypeManager->getStorage('node_type');
      $types = $nodeTypeStorage->loadMultiple();

      $result = [];
      foreach ($types as $type) {
        $result[] = [
          'id' => $type->id(),
          'label' => (string) $type->label(),
          'nodeCount' => $counts[$type->id()] ?? 0,
        ];
      }

      return $result;
    });
  }

  /**
   * Gets hub content distribution.
   */
  public function getHubs(): array {
    return $this->cached(__METHOD__, function () {
      $db = $this->database;

      $query = $db->select('node__field_hub_reference', 'hr');
      $query->join('node_field_data', 'n', 'n.nid = hr.entity_id AND hr.revision_id = n.vid AND hr.deleted = 0');
      $query->fields('hr', ['field_hub_reference_target_id']);
      $query->addExpression('COUNT(*)', 'nodeCount');
      $query->addExpression('SUM(n.status)', 'publishedCount');
      $query->groupBy('hr.field_hub_reference_target_id');
      $query->addTag('node_access');
      $hubRows = $query->execute()->fetchAll();

      if (empty($hubRows)) {
        return [];
      }

      $hubData = [];
      $hubIds = [];
      foreach ($hubRows as $row) {
        $hubId = (string) $row->field_hub_reference_target_id;
        $hubIds[] = $hubId;
        $hubData[$hubId] = [
          'total' => (int) $row->nodeCount,
          'published' => (int) $row->publishedCount,
          'latest' => NULL,
          'latestChanged' => 0,
        ];
      }

      $nidQuery = $db->select('node__field_hub_reference', 'hr');
      $nidQuery->join('node_field_data', 'n', 'n.nid = hr.entity_id AND hr.revision_id = n.vid AND hr.deleted = 0');
      $nidQuery->condition('n.status', 1);
      $nidQuery->condition('hr.field_hub_reference_target_id', $hubIds, 'IN');
      $nidQuery->fields('hr', ['field_hub_reference_target_id']);
      $nidQuery->fields('n', ['nid', 'changed']);
      $nidQuery->orderBy('n.changed', 'DESC');
      $nidQuery->addTag('node_access');
      $allPublished = $nidQuery->execute()->fetchAll();

      $latestNids = [];
      foreach ($allPublished as $row) {
        $hubId = (string) $row->field_hub_reference_target_id;
        if (!isset($latestNids[$hubId])) {
          $latestNids[$hubId] = (int) $row->nid;
        }
      }

      $latestNodes = !empty($latestNids)
        ? $this->entityTypeManager->getStorage('node')->loadMultiple(array_values($latestNids))
        : [];

      $nidToHub = [];
      foreach ($latestNids as $hubId => $nid) {
        $nidToHub[$nid] = $hubId;
      }

      foreach ($latestNodes as $node) {
        if (!$node instanceof NodeInterface) {
          continue;
        }
        $nid = (int) $node->id();
        $hubId = $nidToHub[$nid] ?? NULL;
        if ($hubId === NULL) {
          continue;
        }
        $changed = (int) $node->getChangedTime();
        if ($changed > $hubData[$hubId]['latestChanged']) {
          $hubData[$hubId]['latestChanged'] = $changed;
          $hubData[$hubId]['latest'] = [
            'title' => $node->label(),
            'url' => $node->toUrl('canonical', ['absolute' => TRUE])->toString(),
          ];
        }
      }

      $hubStorage = $this->entityTypeManager->getStorage('aeo_hub');
      $hubs = $hubStorage->loadMultiple($hubIds);

      $result = [];
      foreach ($hubData as $hubId => $data) {
        $hub = $hubs[$hubId] ?? NULL;
        $label = $hub ? (string) $hub->label() : (string) $hubId;

        $result[] = [
          'hubId' => $hubId,
          'label' => $label,
          'nodeCount' => $data['total'],
          'publishedCount' => $data['published'],
          'latestNode' => $data['latest'],
        ];
      }

      return $result;
    });
  }

  /**
   * Checks sitemap membership, scoped to the active hub.
   *
   * Nodes of foreign hubs never appear in this domain's sitemap (see
   * SitemapGenerator::applyHubFilter). Returning NULL renders "—" (not
   * applicable) instead of a misleading fail mark.
   */
  private function checkSitemapForNode(NodeInterface $node, string $url): ?bool {
    $nodeHub = $node->hasField('field_hub_reference') && !$node->get('field_hub_reference')->isEmpty()
      ? (string) $node->get('field_hub_reference')->target_id
      : NULL;
    $activeHub = $this->hubResolver->getHubId();
    $inHub = $activeHub === 'default'
      ? ($nodeHub === NULL || $nodeHub === 'default')
      : $nodeHub === $activeHub;
    if (!$inHub) {
      return NULL;
    }
    return str_contains($this->getSitemapCached(), $url);
  }

  /**
   * Gets the cached sitemap content.
   */
  private function getSitemapCached(): string {
    if ($this->sitemapCache !== NULL) {
      return $this->sitemapCache;
    }

    $cid = 'aeo_dashboard:sitemap';
    $cached = $this->cacheBackend->get($cid);
    if ($cached !== FALSE) {
      $this->sitemapCache = $cached->data;
      return $this->sitemapCache;
    }

    $this->sitemapCache = $this->sitemapGenerator->generate();
    $this->cacheBackend->set($cid, $this->sitemapCache, 3600, ['node_list']);
    return $this->sitemapCache;
  }

  /**
   * Gets the cached llms.txt content.
   */
  private function getLlmsTxtCached(): string {
    if ($this->llmsTxtCache !== NULL) {
      return $this->llmsTxtCache;
    }

    $cid = 'aeo_dashboard:llms_txt';
    $cached = $this->cacheBackend->get($cid);
    if ($cached !== FALSE) {
      $this->llmsTxtCache = $cached->data;
      return $this->llmsTxtCache;
    }

    $this->llmsTxtCache = $this->llmsTxtGenerator->generate();
    $this->cacheBackend->set($cid, $this->llmsTxtCache, 3600, ['node_list']);
    return $this->llmsTxtCache;
  }

  /**
   * Checks if a node has valid JSON-LD output.
   */
  private function checkJsonLd(NodeInterface $node): bool {
    $nid = (int) $node->id();
    if (array_key_exists($nid, $this->jsonLdCache)) {
      return $this->jsonLdCache[$nid];
    }
    try {
      $json = $this->jsonLdGenerator->generateForNode($node);
      return $this->jsonLdCache[$nid] = ($json !== '' && json_decode($json) !== NULL);
    }
    catch (\Throwable $e) {
      $this->loggerFactory->get('aeo_analytics')->warning('JSON-LD check failed: @msg', ['@msg' => $e->getMessage()]);
      return $this->jsonLdCache[$nid] = FALSE;
    }
  }

  /**
   * Returns the moderation state of a node.
   */
  private function moderationStateOf(NodeInterface $node): string {
    if ($node->hasField('moderation_state') && !$node->get('moderation_state')->isEmpty()) {
      return (string) $node->get('moderation_state')->value;
    }
    return 'unmoderated';
  }

  /**
   * Returns the AEO score of a node.
   */
  private function scoreOf(NodeInterface $node): int {
    if (!$node->hasField('field_aeo_score') || $node->get('field_aeo_score')->isEmpty()) {
      return 0;
    }
    return (int) $node->get('field_aeo_score')->value;
  }

  /**
   * Gets chat analytics stats for the last 30 days.
   */
  private function getChatAnalytics(): array {
    return $this->cached(__METHOD__, function () {
      try {
        return $this->chatAnalytics->getStats(30);
      }
      catch (\Throwable $e) {
        $this->loggerFactory->get('aeo_analytics')->warning('Chat analytics stats failed: @msg', ['@msg' => $e->getMessage()]);
        return [];
      }
    });
  }

  /**
   * Gets the chat business report for the last 30 days.
   */
  private function getChatBusinessReport(): array {
    return $this->cached(__METHOD__, function () {
      try {
        return $this->chatAnalytics->generateBusinessReport(30);
      }
      catch (\Throwable $e) {
        $this->loggerFactory->get('aeo_analytics')->warning('Chat analytics stats failed: @msg', ['@msg' => $e->getMessage()]);
        return [];
      }
    });
  }

  /**
   * Gets LLM tracking statistics.
   */
  public function getLlmStats(): array {
    return $this->cached(__METHOD__, function () {
      try {
        return $this->llmTracker->getStats();
      }
      catch (\Throwable $e) {
        $this->loggerFactory->get('aeo_analytics')->warning('LLM tracker stats failed: @msg', ['@msg' => $e->getMessage()]);
        return ['total_calls' => 0, 'total_tokens' => 0, 'avg_duration' => 0.0];
      }
    });
  }

  /**
   * Gets recent LLM tracking records.
   *
   * @return list<array{model: string, endpoint: string, duration: float, tokens: int, created: int}>
   *   The LLM records.
   */
  public function getLlmRecords(int $limit = 10): array {
    return $this->cached(__METHOD__ . ':' . $limit, function () use ($limit) {
      try {
        return array_slice($this->llmTracker->getRecords(), 0, $limit);
      }
      catch (\Throwable $e) {
        $this->loggerFactory->get('aeo_analytics')->warning('Chat analytics stats failed: @msg', ['@msg' => $e->getMessage()]);
        return [];
      }
    });
  }

}
