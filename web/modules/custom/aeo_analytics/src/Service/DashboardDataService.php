<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Service;

use Drupal\aeo_hub\Service\JsonLdGeneratorInterface;
use Drupal\aeo_hub\Service\LlmTrackerInterface;
use Drupal\aeo_hub\Service\LlmsTxtGeneratorInterface;
use Drupal\aeo_hub\Service\SitemapGeneratorInterface;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\node\NodeInterface;

/**
 *
 */
final class DashboardDataService implements DashboardDataServiceInterface {

  use StringTranslationTrait;

  private ?string $sitemapCache = NULL;
  private ?string $llmsTxtCache = NULL;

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
  ) {}

  /**
   *
   */
  public function buildDashboardData(): array {
    return [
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
    ];
  }

  /**
   *
   */
  public function getStats(): array {
    $nodeStorage = $this->entityTypeManager->getStorage('node');
    $cmsStorage = $this->entityTypeManager->getStorage('content_moderation_state');

    $total = $nodeStorage->getQuery()
      ->accessCheck(TRUE)
      ->count()
      ->execute();

    $cmsQuery = fn(string $state): int => $cmsStorage->getQuery()
      ->accessCheck(TRUE)
      ->condition('content_entity_type_id', 'node')
      ->condition('moderation_state', $state)
      ->count()
      ->execute();

    $published = $cmsQuery('published');
    $needsReview = $cmsQuery('needs_review');
    $draftFromCms = $cmsQuery('draft');
    $moderated = $published + $needsReview + $draftFromCms;
    $draft = $draftFromCms + max(0, $total - $moderated);

    $allNids = $nodeStorage->getQuery()
      ->accessCheck(TRUE)
      ->execute();

    $cmsMap = [];
    if (!empty($allNids)) {
      $cmsEntries = $cmsStorage->getQuery()
        ->accessCheck(TRUE)
        ->condition('content_entity_type_id', 'node')
        ->execute();
      if (!empty($cmsEntries)) {
        foreach ($cmsStorage->loadMultiple($cmsEntries) as $cms) {
          /** @var \Drupal\Core\Entity\ContentEntityInterface $cms */
          $nid = (int) $cms->get('content_entity_id')->value;
          $cmsMap[$nid] = $cms->get('moderation_state')->value;
        }
      }
    }

    $perContentType = [];
    $bundles = array_keys($this->entityTypeManager->getStorage('node_type')->loadMultiple());
    foreach ($bundles as $bundle) {
      $perContentType[$bundle] = [
        'total' => 0,
        'published' => 0,
        'needs_review' => 0,
        'draft' => 0,
      ];
    }

    $allNidsByType = $nodeStorage->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', $bundles, 'IN')
      ->execute();

    if (!empty($allNidsByType)) {
      $allNodes = $nodeStorage->loadMultiple($allNidsByType);
      foreach ($allNodes as $node) {
        if (!$node instanceof NodeInterface) {
          continue;
        }
        $bundle = $node->bundle();
        $nid = (int) $node->id();
        $perContentType[$bundle]['total']++;
        $state = $cmsMap[(int) $nid] ?? 'unmoderated';
        if ($state === 'published') {
          $perContentType[$bundle]['published']++;
        }
        elseif ($state === 'needs_review') {
          $perContentType[$bundle]['needs_review']++;
        }
        else {
          $perContentType[$bundle]['draft']++;
        }
      }
    }

    return [
      'total' => $total,
      'published' => $published,
      'needs_review' => $needsReview,
      'draft' => $draft,
      'perContentType' => $perContentType,
    ];
  }

  /**
   *
   */
  public function getScoreDistribution(): array {
    $nodeStorage = $this->entityTypeManager->getStorage('node');
    $bundles = $this->entityTypeManager->getStorage('node_type')->loadMultiple();

    $scoredBundles = [];
    foreach ($bundles as $bundleId => $bundle) {
      /** @var \Drupal\node\NodeInterface $dummy */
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

    if (!empty($scoredBundles)) {
      $nids = $nodeStorage->getQuery()
        ->accessCheck(TRUE)
        ->condition('type', $scoredBundles, 'IN')
        ->condition('field_aeo_score', NULL, 'IS NOT NULL')
        ->execute();

      if (!empty($nids)) {
        $nodes = $nodeStorage->loadMultiple($nids);
        foreach ($nodes as $node) {
          if (!$node instanceof NodeInterface) {
            continue;
          }
          $score = (int) $node->get('field_aeo_score')->value;
          $scoreSum += $score;
          $scoreCount++;

          if ($score >= 70) {
            $green++;
          }
          elseif ($score >= 40) {
            $yellow++;
          }
          else {
            $red++;
          }
        }
      }

      $noScoreCount = $nodeStorage->getQuery()
        ->accessCheck(TRUE)
        ->condition('type', $scoredBundles, 'IN')
        ->notExists('field_aeo_score')
        ->count()
        ->execute();
      $red += $noScoreCount;
    }

    return [
      'green' => $green,
      'yellow' => $yellow,
      'red' => $red,
      'average' => $scoreCount > 0 ? round($scoreSum / $scoreCount, 1) : 0.0,
    ];
  }

  /**
   *
   */
  public function getCrawlerStats(): array {
    return $this->llmTracker->getCrawlerStats();
  }

  /**
   *
   */
  public function getLatestNodes(int $limit = 10): array {
    $nodeStorage = $this->entityTypeManager->getStorage('node');
    $nids = $nodeStorage->getQuery()
      ->accessCheck(TRUE)
      ->sort('changed', 'DESC')
      ->range(0, $limit)
      ->execute();

    $this->sitemapCache = $this->getSitemapCached();
    $this->llmsTxtCache = $this->getLlmsTxtCached();

    $latest = [];
    if (!empty($nids)) {
      $nodes = $nodeStorage->loadMultiple($nids);
      foreach ($nodes as $node) {
        if (!$node instanceof NodeInterface) {
          continue;
        }
        $translated = $this->entityRepository->getTranslationFromContext($node);
        /** @var \Drupal\node\NodeInterface $translated */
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
          'checkSitemap' => str_contains($this->sitemapCache, $url),
        ];
      }
    }

    return $latest;
  }

  /**
   *
   */
  public function getContentTypes(): array {
    $nodeTypeStorage = $this->entityTypeManager->getStorage('node_type');
    $nodeStorage = $this->entityTypeManager->getStorage('node');
    $types = $nodeTypeStorage->loadMultiple();

    $result = [];
    foreach ($types as $type) {
      $count = $nodeStorage->getQuery()
        ->accessCheck(TRUE)
        ->condition('type', $type->id())
        ->count()
        ->execute();

      $result[] = [
        'id' => $type->id(),
        'label' => (string) $type->label(),
        'nodeCount' => $count,
      ];
    }

    return $result;
  }

  /**
   *
   */
  public function getHubs(): array {
    $nodeStorage = $this->entityTypeManager->getStorage('node');
    $nids = $nodeStorage->getQuery()
      ->accessCheck(TRUE)
      ->condition('field_hub_reference', NULL, 'IS NOT NULL')
      ->execute();

    $hubData = [];
    if (!empty($nids)) {
      $nodes = $nodeStorage->loadMultiple($nids);
      foreach ($nodes as $node) {
        if (!$node instanceof NodeInterface || !$node->hasField('field_hub_reference')) {
          continue;
        }
        foreach ($node->get('field_hub_reference')->getValue() as $item) {
          $hubId = $item['target_id'] ?? NULL;
          if ($hubId === NULL) {
            continue;
          }
          if (!isset($hubData[$hubId])) {
            $hubData[$hubId] = ['total' => 0, 'published' => 0, 'latest' => NULL, 'latestChanged' => 0];
          }
          $hubData[$hubId]['total']++;
          if ($node->isPublished()) {
            $hubData[$hubId]['published']++;
            $changed = (int) $node->getChangedTime();
            if ($changed > $hubData[$hubId]['latestChanged']) {
              $hubData[$hubId]['latestChanged'] = $changed;
              $hubData[$hubId]['latest'] = [
                'title' => $node->label(),
                'url' => $node->toUrl('canonical', ['absolute' => TRUE])->toString(),
              ];
            }
          }
        }
      }
    }

    $hubStorage = $this->entityTypeManager->getStorage('aeo_hub');
    $hubs = !empty($hubData) ? $hubStorage->loadMultiple(array_keys($hubData)) : [];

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
  }

  /**
   *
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
    $this->cacheBackend->set($cid, $this->sitemapCache, Cache::PERMANENT, ['node_list']);
    return $this->sitemapCache;
  }

  /**
   *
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
    $this->cacheBackend->set($cid, $this->llmsTxtCache, Cache::PERMANENT, ['node_list']);
    return $this->llmsTxtCache;
  }

  /**
   *
   */
  private function checkJsonLd(NodeInterface $node): bool {
    try {
      $json = $this->jsonLdGenerator->generateForNode($node);
      return $json !== '' && json_decode($json) !== NULL;
    }
    catch (\Throwable) {
      return FALSE;
    }
  }

  /**
   *
   */
  private function moderationStateOf(NodeInterface $node): string {
    if ($node->hasField('moderation_state') && !$node->get('moderation_state')->isEmpty()) {
      return (string) $node->get('moderation_state')->value;
    }
    // Not part of the editorial workflow (e.g. product/page CTs).
    return 'unmoderated';
  }

  /**
   *
   */
  private function scoreOf(NodeInterface $node): int {
    if (!$node->hasField('field_aeo_score') || $node->get('field_aeo_score')->isEmpty()) {
      return 0;
    }
    return (int) $node->get('field_aeo_score')->value;
  }

  /**
   *
   */
  private function getChatAnalytics(): array {
    try {
      return $this->chatAnalytics->getStats(30);
    }
    catch (\Throwable) {
      return [];
    }
  }

  /**
   *
   */
  private function getChatBusinessReport(): array {
    try {
      return $this->chatAnalytics->generateBusinessReport(30);
    }
    catch (\Throwable) {
      return [];
    }
  }

  /**
   *
   */
  public function getLlmStats(): array {
    try {
      return $this->llmTracker->getStats();
    }
    catch (\Throwable) {
      return ['total_calls' => 0, 'total_tokens' => 0, 'avg_duration' => 0.0];
    }
  }

  /**
   * @return list<array{model: string, endpoint: string, duration: float, tokens: int, created: int}>
   */
  public function getLlmRecords(int $limit = 10): array {
    try {
      return array_slice($this->llmTracker->getRecords(), 0, $limit);
    }
    catch (\Throwable) {
      return [];
    }
  }

}
