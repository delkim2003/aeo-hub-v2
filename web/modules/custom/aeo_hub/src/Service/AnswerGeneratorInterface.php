<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

use Drupal\node\NodeInterface;

/**
 *
 */
interface AnswerGeneratorInterface {

  /**
   *
   */
  public function generate(NodeInterface $node): string;

  /**
   *
   */
  public function generateWithoutSave(NodeInterface $node): string;

  /**
   *
   */
  public function generateFromData(string $title, string $body): string;

}
