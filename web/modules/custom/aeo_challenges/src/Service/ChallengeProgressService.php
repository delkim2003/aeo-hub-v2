<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Service;

use Drupal\Core\Database\Query\SelectInterface;
use Drupal\aeo_analytics\Service\ScoreCalculatorInterface;
use Drupal\aeo_challenges\Entity\TeamChallenge;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;

/**
 * Service for tracking challenge progress based on metrics.
 */
final class ChallengeProgressService implements ChallengeProgressServiceInterface {

  /**
   * Constructs a ChallengeProgressService.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly Connection $database,
    private readonly ScoreCalculatorInterface $scoreCalculator,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getGlobalProgress(int $challengeId): array {
    $challenge = $this->entityTypeManager->getStorage('team_challenge')->load($challengeId);
    if (!$challenge instanceof TeamChallenge) {
      return ['current' => 0, 'target' => 0, 'percentage' => 0.0, 'remaining' => 0];
    }
    // Zaehler in EINHEITEN: COUNT(contributions) vs. target (Plan §5). NICHT
    // die persoenliche Metrik des alten Systems – die Anzeige muss dem
    // entsprechen, worueber der Freeze entscheidet (P2).
    $count_query = $this->entityTypeManager->getStorage('team_contribution')
      ->getQuery()
      ->accessCheck(FALSE)
      ->condition('challenge_id', $challengeId);
    $current = (int) $count_query->count()->execute();
    $target_units_value = (int) $challenge->get('target_units')->value;
    $target = $target_units_value > 0 ? $target_units_value : (int) $challenge->get('target')->value;
    $percentage = $target > 0 ? min(100.0, $current / $target * 100) : 0.0;

    return [
      'current' => $current,
      'target' => $target,
      'percentage' => $percentage,
      'remaining' => max(0, $target - $current),
    ];
  }

  /**
   * Returns the metric definitions for team challenges.
   *
   * @return array<string, array{label: string, description: string}>
   *   The metric definitions keyed by machine name.
   */
  public static function getMetricDefinitions(): array {
    return [
      'nodes_published' => [
        'label' => 'Veröffentlichte Beiträge',
        'description' => 'Anzahl aller veröffentlichten Inhalte des Users.',
      ],
      'blog_posts' => [
        'label' => 'Blog-Posts',
        'description' => 'Anzahl veröffentlichter Blog-Artikel.',
      ],
      'products' => [
        'label' => 'Produkte',
        'description' => 'Anzahl veröffentlichter Produkt-Inhalte.',
      ],
      'promotions' => [
        'label' => 'Aktionen',
        'description' => 'Anzahl aktiver Aktions-Inhalte.',
      ],
      'high_score_nodes' => [
        'label' => 'High-Score-Beiträge',
        'description' => 'Anzahl Beiträge mit AEO-Score ≥ 70.',
      ],
      'total_score' => [
        'label' => 'Gesamtscore',
        'description' => 'Summe aller AEO-Scores der Beiträge.',
      ],
      'social_submissions' => [
        'label' => 'Social-Einreichungen',
        'description' => 'Anzahl freigegebener Social-Einreichungen.',
      ],
      'video_submissions' => [
        'label' => 'Video-Einreichungen',
        'description' => 'Anzahl freigegebener Video-Einreichungen.',
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getProgress(int $userId, int $challengeId): array {
    $storage = $this->entityTypeManager->getStorage('team_challenge');
    /** @var \Drupal\aeo_challenges\Entity\TeamChallenge $challenge */
    $challenge = $storage->load($challengeId);
    if (!$challenge) {
      return ['current' => 0, 'target' => 0, 'percentage' => 0.0];
    }

    $metric = $challenge->get('metric')->value ?? '';
    $target = (int) $challenge->get('target')->value;
    $month = $challenge->get('month')->value ?: NULL;

    $current = $this->getCurrentValue($userId, $metric, $month);
    $percentage = $target > 0 ? min(100.0, ($current / $target) * 100.0) : 0.0;

    return [
      'current' => $current,
      'target' => $target,
      'percentage' => $percentage,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getCurrentValue(int $userId, string $metric, ?string $month = NULL): int {
    return match ($metric) {
      'nodes_published' => $this->getNodesPublishedCount($userId, $month),
      'blog_posts' => $this->getContentTypeCount($userId, 'blog', $month),
      'products' => $this->getContentTypeCount($userId, 'product', $month),
      'promotions' => $this->getContentTypeCount($userId, 'promotion', $month),
      'high_score_nodes' => $this->getHighScoreNodesCount($userId),
      'total_score' => $this->getTotalScore($userId),
      'social_submissions' => $this->getSubmissionCount($userId, 'social', $month),
      'video_submissions' => $this->getSubmissionCount($userId, 'video', $month),
      default => 0,
    };
  }

  /**
   * Counts published nodes created by the user.
   */
  private function getNodesPublishedCount(int $userId, ?string $month = NULL): int {
    $query = $this->database->select('node_field_data', 'n')
      ->condition('n.uid', $userId)
      ->condition('n.status', 1);

    $this->applyMonthFilter($query, $month, 'n');

    $query->addExpression('COUNT(n.nid)');
    return (int) $query->execute()->fetchField();
  }

  /**
   * Counts published nodes of a specific type created by the user.
   */
  private function getContentTypeCount(int $userId, string $contentType, ?string $month = NULL): int {
    $query = $this->database->select('node_field_data', 'n')
      ->condition('n.uid', $userId)
      ->condition('n.type', $contentType)
      ->condition('n.status', 1);

    $this->applyMonthFilter($query, $month, 'n');

    $query->addExpression('COUNT(n.nid)');
    return (int) $query->execute()->fetchField();
  }

  /**
   * Counts nodes by the user that have a high AEO score.
   */
  private function getHighScoreNodesCount(int $userId): int {
    $nodeStorage = $this->entityTypeManager->getStorage('node');
    $query = $nodeStorage->getQuery()
      ->accessCheck(FALSE)
      ->condition('uid', $userId)
      ->condition('status', 1);
    $ids = $query->execute();

    if (empty($ids)) {
      return 0;
    }

    $count = 0;
    $nodes = $nodeStorage->loadMultiple($ids);
    foreach ($nodes as $node) {
      /** @var \Drupal\node\NodeInterface $node */
      $result = $this->scoreCalculator->calculateNodeScore($node);
      if ($result['score'] >= 70) {
        $count++;
      }
    }

    return $count;
  }

  /**
   * Calculates total AEO score across all user nodes.
   */
  private function getTotalScore(int $userId): int {
    $nodeStorage = $this->entityTypeManager->getStorage('node');
    $query = $nodeStorage->getQuery()
      ->accessCheck(FALSE)
      ->condition('uid', $userId)
      ->condition('status', 1);
    $ids = $query->execute();

    if (empty($ids)) {
      return 0;
    }

    $total = 0;
    $nodes = $nodeStorage->loadMultiple($ids);
    foreach ($nodes as $node) {
      /** @var \Drupal\node\NodeInterface $node */
      $result = $this->scoreCalculator->calculateNodeScore($node);
      $total += $result['score'];
    }

    return $total;
  }

  /**
   * Counts approved social or video submissions by the user.
   *
   * Social = video column IS NULL (no video file attached).
   * Video  = video column IS NOT NULL (has a video file).
   */
  private function getSubmissionCount(int $userId, string $type, ?string $month = NULL): int {
    $query = $this->database->select('team_social_submission', 's')
      ->condition('s.user_id', $userId)
      ->condition('s.status', 'approved');

    // Social: no video attached; Video: has a video file.
    if ($type === 'social') {
      $query->isNull('s.video');
    }
    else {
      $query->isNotNull('s.video');
    }

    $this->applyMonthFilter($query, $month, 's');

    $query->addExpression('COUNT(s.id)');
    return (int) $query->execute()->fetchField();
  }

  /**
   * Applies a month filter to a database query.
   */
  private function applyMonthFilter(SelectInterface $query, ?string $month, string $alias): void {
    if ($month === NULL || $month === '') {
      return;
    }

    $parts = explode('-', $month);
    if (count($parts) !== 2) {
      return;
    }

    $year = (int) $parts[0];
    $monthNum = (int) $parts[1];

    $startTimestamp = gmmktime(0, 0, 0, $monthNum, 1, $year);
    if ($monthNum === 12) {
      $endTimestamp = gmmktime(0, 0, 0, 1, 1, $year + 1);
    }
    else {
      $endTimestamp = gmmktime(0, 0, 0, $monthNum + 1, 1, $year);
    }

    $query->condition($alias . '.created', $startTimestamp, '>=');
    $query->condition($alias . '.created', $endTimestamp, '<');
  }

}
