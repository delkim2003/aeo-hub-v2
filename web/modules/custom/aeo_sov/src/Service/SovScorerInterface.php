<?php

declare(strict_types=1);

namespace Drupal\aeo_sov\Service;

/**
 *
 */
interface SovScorerInterface {

  /**
   *
   */
  public function score(array $options = []): array;

}
