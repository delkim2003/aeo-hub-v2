<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Service;

use Drupal\node\NodeInterface;

/**
 * Interface for node score calculation.
 */
interface ScoreCalculatorInterface {

  /**
   * Calculates a score for a given node.
   *
   * @return array{score: int, level: string, factors: array, scale?: string}
   *   The score result; scale is 'faq' for nodes rated on the FAQ scale.
   */
  public function calculateNodeScore(NodeInterface $node): array;

}
