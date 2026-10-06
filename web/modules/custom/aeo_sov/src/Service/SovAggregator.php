<?php

declare(strict_types=1);

namespace Drupal\aeo_sov\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;

/**
 * Provides the default implementation of SovAggregatorInterface.
 */
final class SovAggregator implements SovAggregatorInterface {

  /**
   * Cluster limits for top-N brand lists.
   */
  private const CLUSTER_LIMITS = ['A' => 15, 'B' => 10, 'C' => 8];

  /**
   * Constructs a SovAggregator object.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\Core\Database\Connection $database
   *   The database connection.
   */
  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly Connection $database,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function aggregate(array $options = []): array {
    $promptSet = $this->configFactory->get('aeo_sov.prompt_set')->get();
    $promptToCluster = [];
    foreach (($promptSet['prompts'] ?? []) as $p) {
      $promptToCluster[$p['id']] = $p['cluster'];
    }

    $query = $this->database->select('aeo_sov_answer', 'a');
    $query->innerJoin('aeo_sov_run', 'r', 'r.run_id = a.run_id');
    $query->condition('r.status', 'running', '<>');
    $query->fields('a', [
      'run_id',
      'timestamp',
      'engine',
      'model_version',
      'prompt_id',
      'mentions',
      'citations',
      'recommendation',
      'first_mention_position',
      'sentiment',
      'scorer_version',
    ]);

    if (!empty($options['run_id'])) {
      $query->condition('a.run_id', $options['run_id']);
    }

    if (!empty($options['weeks']) && (int) $options['weeks'] > 0) {
      $weeks = (int) $options['weeks'];
      $cutoff = strtotime("-{$weeks} weeks monday 00:00:00");
      $query->condition('a.timestamp', $cutoff, '>=');
    }

    $rows = $query->execute()->fetchAll();

    $data = [];
    $allRunIds = [];
    foreach ($rows as $row) {
      $allRunIds[(int) $row->run_id] = (int) $row->run_id;
      $cluster = $promptToCluster[$row->prompt_id] ?? 'unknown';
      $eng = (string) $row->engine;
      $key = $eng . '|' . $cluster;
      $data[$key][] = $row;
    }

    $engines = [];
    foreach ($data as $key => $items) {
      [$eng, $cluster] = explode('|', $key, 2);

      if (!isset($engines[$eng])) {
        $engines[$eng] = ['clusters' => []];
      }

      $mentionHits = 0;
      $mentionTotal = 0;
      $citationHits = 0;
      $citationTotal = 0;
      $recHits = 0;
      $recTotal = 0;
      $wcMentions = 0;
      $allMentions = 0;
      $positions = [];
      $sentiments = ['positive' => 0, 'neutral' => 0, 'negative' => 0];
      $weeklyRaw = [];
      $brandFreq = [];

      foreach ($items as $row) {
        $mentionTotal++;
        $mentionList = $row->mentions !== NULL ? json_decode($row->mentions, TRUE) : [];
        if (!is_array($mentionList)) {
          $mentionList = [];
        }

        $hasMention = FALSE;
        foreach ($mentionList as $m) {
          $mTrimmed = ucfirst(trim((string) $m));
          if ($mTrimmed !== '') {
            $allMentions++;
            $brandFreq[$mTrimmed] = ($brandFreq[$mTrimmed] ?? 0) + 1;
            if (preg_match('/^watercraft(\s|$)/i', $mTrimmed) === 1) {
              $wcMentions++;
              $hasMention = TRUE;
            }
          }
        }
        if ($hasMention) {
          $mentionHits++;
        }

        $citationTotal++;
        $citations = $row->citations !== NULL ? json_decode($row->citations, TRUE) : [];
        if (is_array($citations) && count($citations) > 0) {
          $citationHits++;
        }

        $recTotal++;
        if ((int) $row->recommendation === 1) {
          $recHits++;
        }

        if ($hasMention && $row->first_mention_position !== NULL) {
          $positions[] = (int) $row->first_mention_position;
        }

        if ($row->sentiment !== NULL && array_key_exists($row->sentiment, $sentiments)) {
          $sentiments[(string) $row->sentiment]++;
        }

        $weekKey = date('o-\WW', (int) $row->timestamp);
        $weeklyRaw[$weekKey] = ($weeklyRaw[$weekKey] ?? 0) + 1;
        if (!isset($weeklyRaw[$weekKey . '_hits'])) {
          $weeklyRaw[$weekKey . '_hits'] = 0;
        }
        if ($hasMention) {
          $weeklyRaw[$weekKey . '_hits']++;
        }
      }

      $sentimentTotal = $sentiments['positive'] + $sentiments['neutral'] + $sentiments['negative'];

      $weekly = [];
      $weekKeys = array_values(array_unique(array_filter(array_keys($weeklyRaw), static fn (string $k): bool => !str_ends_with($k, '_hits'))));
      sort($weekKeys);
      foreach ($weekKeys as $wk) {
        $weekly[] = [
          'week' => $wk,
          'hits' => $weeklyRaw[$wk . '_hits'] ?? 0,
          'total' => $weeklyRaw[$wk],
        ];
      }

      $noiseBand = NULL;
      $baselineMissing = 0;
      $mentionRates = [];
      foreach ($weekly as $w) {
        $mentionRates[] = $w['total'] > 0 ? $w['hits'] / $w['total'] : 0.0;
      }
      $rateCount = count($mentionRates);
      if ($rateCount >= 5) {
        $prior = array_slice($mentionRates, 0, $rateCount - 1);
        $lastFour = array_slice($prior, -4);
        $noiseBand = [
          'min' => min($lastFour),
          'max' => max($lastFour),
        ];
      }
      else {
        $baselineMissing = max(0, 4 - max(0, $rateCount - 1));
        $noiseBand = [
          'min' => NULL,
          'max' => NULL,
          'baseline_missing' => $baselineMissing,
        ];
      }

      $topn = $this->buildTopN($brandFreq, $cluster);

      $engines[$eng]['clusters'][$cluster] = [
        'mention_rate' => [
          'hits' => $mentionHits,
          'total' => $mentionTotal,
        ],
        'citation_rate' => [
          'hits' => $citationHits,
          'total' => $citationTotal,
        ],
        'recommendation_rate' => [
          'hits' => $recHits,
          'total' => $recTotal,
        ],
        'sov' => [
          'wc_mentions' => $wcMentions,
          'all_mentions' => $allMentions,
        ],
        'avg_position' => count($positions) > 0 ? round(array_sum($positions) / count($positions), 2) : NULL,
        'sentiment' => [
          'positive' => $sentimentTotal > 0 ? round($sentiments['positive'] / $sentimentTotal, 4) : 0.0,
          'neutral' => $sentimentTotal > 0 ? round($sentiments['neutral'] / $sentimentTotal, 4) : 0.0,
          'negative' => $sentimentTotal > 0 ? round($sentiments['negative'] / $sentimentTotal, 4) : 0.0,
        ],
        'weekly' => $weekly,
        'noise_band' => $noiseBand,
        'topn' => $topn,
      ];
    }

    $topnByCluster = [];
    foreach (['A', 'B', 'C'] as $c) {
      $merged = [];
      foreach ($engines as $eng => $engData) {
        if (isset($engData['clusters'][$c]['topn'])) {
          foreach ($engData['clusters'][$c]['topn'] as $entry) {
            $name = $entry['brand'];
            $merged[$name] = ($merged[$name] ?? 0) + $entry['count'];
          }
        }
      }
      $topnByCluster[$c] = $this->buildTopN($merged, $c);
    }

    $modelVersions = [];
    $scorerVersions = [];
    foreach ($rows as $row) {
      $eng = (string) $row->engine;
      if (!isset($modelVersions[$eng])) {
        $modelVersions[$eng] = (string) $row->model_version;
      }
      if ($row->scorer_version !== NULL) {
        $scorerVersions[(string) $row->scorer_version] = (string) $row->scorer_version;
      }
    }

    $weekLabel = '';
    if (!empty($rows)) {
      $timestamps = array_map(static fn ($r): int => (int) $r->timestamp, $rows);
      $weekLabel = gmdate('o-\WW', min($timestamps));
    }

    return [
      'engines' => $engines,
      'topn' => $topnByCluster,
      'meta' => [
        'prompt_set_version' => (string) ($promptSet['version'] ?? ''),
        'prompts' => $promptSet['prompts'] ?? [],
        'model_versions' => $modelVersions,
        'scorer_versions' => array_values($scorerVersions),
        'week_label' => $weekLabel,
      ],
    ];
  }

  /**
   * Builds the top-N brand list for a cluster.
   *
   * @param array $brandFreq
   *   Associative array of brand => count.
   * @param string $cluster
   *   Cluster identifier (A, B, or C).
   *
   * @return array
   *   List of ['brand' => string, 'count' => int].
   */
  private function buildTopN(array $brandFreq, string $cluster): array {
    arsort($brandFreq);
    $limit = self::CLUSTER_LIMITS[$cluster] ?? 8;
    $top = [];
    $otherCount = 0;
    $i = 0;
    foreach ($brandFreq as $brand => $count) {
      $i++;
      if ($i <= $limit) {
        $top[] = ['brand' => $brand, 'count' => $count];
      }
      else {
        $otherCount += $count;
      }
    }
    if ($otherCount > 0) {
      $top[] = ['brand' => 'Sonstige', 'count' => $otherCount];
    }
    return $top;
  }

}
