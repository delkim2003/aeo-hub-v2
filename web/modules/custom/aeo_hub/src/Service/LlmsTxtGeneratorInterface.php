<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

/**
 * Defines the LLMs.txt generator interface.
 */
interface LlmsTxtGeneratorInterface {

  /**
   * Generates the LLMs.txt content.
   */
  public function generate(): string;

}
