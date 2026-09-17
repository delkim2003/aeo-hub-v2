<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Service;

use Drupal\node\NodeInterface;

/**
 *
 */
interface ScoreCalculatorInterface {

  /**
   * @return array{score: int, level: string, factors: array}
   */
  public function calculateNodeScore(NodeInterface $node): array;

}
