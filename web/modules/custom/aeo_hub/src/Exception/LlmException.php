<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Exception;

/**
 *
 */
class LlmException extends \RuntimeException {

  public function __construct(
    string $message = '',
    public readonly int $statusCode = 500,
  ) {
    parent::__construct($message, $statusCode);
  }

}
