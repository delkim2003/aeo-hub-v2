<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Service;

use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\node\NodeInterface;

final class DashboardDataService implements DashboardDataServiceInterface {

  use StringTranslationTrait;

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly EntityRepositoryInterface $entityRepository,
    private readonly DateFormatterInterface $dateFormatter,
  ) {}

  public function buildDashboardData(): array {
    return [
      'stats' => $this->getStats(),
      'scoreDistribution' => $this->getScoreDistribution(),
      'latestNodes' => $this->getLatestNodes(),
      'contentTypes' => $this->getContentTypes(),
      'hubs' => $this->getHubs(),
    ];
  }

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
          $nid = (int) $cms->get('content_entity_id')->value;
          $cmsMap[$nid] = $cms->get('moderation_state')->value;
        }
      }
    }

    $perContentType = [];
    $bundles = array_keys($this->entityTypeManager->getStorage('node_type')->loadMultiple());
    foreach ($bundles as $bundle) {
      $bundleNids = $nodeStorage->getQuery()
        ->accessCheck(TRUE)
        ->condition('type', $bundle)
        ->execute();

      $perContentType[$bundle] = [
        'total' => count($bundleNids),
        'published' => 0,
        'needs_review' => 0,
        'draft' => 0,
      ];

      foreach ($bundleNids as $nid) {
        $state = $cmsMap[(int) $nid] ?? 'draft';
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

  public function getScoreDistribution(): array {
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

  public function getLatestNodes(int $limit = 10): array {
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
        ];
      }
    }

    return $latest;
  }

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

  public function getHubs(): array {
    $nodeStorage = $this->entityTypeManager->getStorage('node');
    $nids = $nodeStorage->getQuery()
      ->accessCheck(TRUE)
      ->condition('field_hub_reference', NULL, 'IS NOT NULL')
      ->execute();

    $hubCounts = [];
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
          $hubCounts[$hubId] = ($hubCounts[$hubId] ?? 0) + 1;
        }
      }
    }

    $hubStorage = $this->entityTypeManager->getStorage('aeo_hub');

    $result = [];
    foreach ($hubCounts as $hubId => $count) {
      $hub = $hubStorage->load($hubId);
      $label = $hub ? (string) $hub->label() : (string) $hubId;

      $result[] = [
        'hubId' => $hubId,
        'label' => $label,
        'nodeCount' => $count,
      ];
    }

    return $result;
  }

  private function moderationStateOf(NodeInterface $node): string {
    if ($node->hasField('moderation_state') && !$node->get('moderation_state')->isEmpty()) {
      return (string) $node->get('moderation_state')->value;
    }
    return $node->isPublished() ? 'published' : 'draft';
  }

  private function scoreOf(NodeInterface $node): int {
    if (!$node->hasField('field_aeo_score') || $node->get('field_aeo_score')->isEmpty()) {
      return 0;
    }
    return (int) $node->get('field_aeo_score')->value;
  }

}
