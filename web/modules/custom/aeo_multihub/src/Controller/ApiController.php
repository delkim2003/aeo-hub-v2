<?php

declare(strict_types=1);

namespace Drupal\aeo_multihub\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * API controller for P2.6.
 *
 * All endpoints return HTTP 501 (Not Implemented).
 */
final class ApiController {

  public function jsonld(Request $request): never {
    throw new HttpException(501, 'Not implemented');
  }

  public function llmsTxt(Request $request): never {
    throw new HttpException(501, 'Not implemented');
  }

  public function score(Request $request, int $nid): never {
    throw new HttpException(501, 'Not implemented');
  }

  public function analyze(Request $request): never {
    throw new HttpException(501, 'Not implemented');
  }

}