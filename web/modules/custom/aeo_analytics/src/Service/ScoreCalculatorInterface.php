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
   * @return array{score: int, level: string, factors: array}
   *   The score result.
   */
  public function calculateNodeScore(NodeInterface $node): array;

}
