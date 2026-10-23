<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

use Drupal\node\NodeInterface;

/**
 * Defines the answer generator interface.
 */
interface AnswerGeneratorInterface {

  /**
   * Generates an answer for a node.
   */
  public function generate(NodeInterface $node): string;

  /**
   * Generates an answer without saving.
   */
  public function generateWithoutSave(NodeInterface $node): string;

  /**
   * Generates an answer from raw data.
   */
  public function generateFromData(string $title, string $body): string;

}
