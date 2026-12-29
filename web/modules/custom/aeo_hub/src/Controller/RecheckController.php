<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Controller;

use Drupal\Core\Access\CsrfTokenGenerator;
use Drupal\Core\Controller\ControllerBase;
use Drupal\aeo_hub\Service\AiRateLimit;
use Drupal\aeo_hub\Service\ProofreadingServiceInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * AJAX controller for proofreading (spelling & grammar check).
 *
 * Route: aeo_hub.recheck_text — POST with CSRF token validation.
 * Token is sent via X-CSRF-Token header from recheck.js.
 */
final class RecheckController extends ControllerBase {

  public function __construct(
    private readonly ProofreadingServiceInterface $proofreadingService,
    private readonly CsrfTokenGenerator $csrfToken,
    private readonly AiRateLimit $rateLimit,
  ) {
  }

  /**
   * Rechecks structured data for a node.
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('aeo_hub.proofreading'),
      $container->get('csrf_token'),
      $container->get('aeo_hub.ai_rate_limit'),
    );
  }

  /**
   * Checks the submitted text and returns matches.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request with JSON body {text: string}.
   *
   * @return \Symfony\Component\HttpFoundation\JsonResponse
   *   JSON with matches array or error.
   */
  public function check(Request $request): JsonResponse {
    if (!$request->isMethod('POST')) {
      return new JsonResponse(['error' => 'Method not allowed'], 405);
    }

    $token = $request->headers->get('X-CSRF-Token', '');
    if (!$this->csrfToken->validate($token, 'aeo_recheck')) {
      return new JsonResponse(['error' => 'Invalid CSRF token'], 403);
    }

    if (!$this->rateLimit->acquire(AiRateLimit::EVENT_RECHECK)) {
      return new JsonResponse(['error' => (string) AiRateLimit::message()], 429);
    }

    $content = json_decode($request->getContent(), TRUE);
    $text = (string) ($content['text'] ?? '');

    $truncated = mb_strlen($text) > AiRateLimit::MAX_PROOFREAD_LENGTH;
    if ($truncated) {
      $text = mb_substr($text, 0, AiRateLimit::MAX_PROOFREAD_LENGTH);
    }

    $result = $this->proofreadingService->check($text);
    if ($truncated) {
      $result['truncated'] = TRUE;
    }
    return new JsonResponse($result);
  }

}
