<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Service;

/**
 *
 */
interface ChatLoggerServiceInterface {

  /**
   *
   */
  public function log(string $question, string $answer, array $sources, bool $answeredOk, int $tokens, string $hub = 'default', bool $degraded = FALSE): void;

}
