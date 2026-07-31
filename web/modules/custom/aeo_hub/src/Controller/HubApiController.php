<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Controller;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * API Controller — stubs for Phase 2.
 *
 * All endpoints throw 501 Not Implemented until Phase 5.
 */
final class HubApiController {

  /**
   * JSON-LD endpoint.
   */
  public function jsonld(): never {
    throw new HttpException(501, 'Not implemented');
  }

  /**
   * LLMs.txt endpoint.
   */
  public function llmsTxt(): never {
    throw new HttpException(501, 'Not implemented');
  }

  /**
   * Generic API v1 endpoint.
   */
  public function api(string $endpoint): never {
    throw new HttpException(501, 'Not implemented');
  }

}