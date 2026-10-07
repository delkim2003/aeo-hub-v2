<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\aeo_hub\Service\ProofreadingServiceInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * AJAX controller for proofreading (spelling & grammar check).
 *
 * Route: aeo_hub.recheck_text — POST, no CSRF token required
 * (uses _permission guard instead).
 */
final class RecheckController extends ControllerBase {

  public function __construct(
    private readonly ProofreadingServiceInterface $proofreadingService,
  ) {
  }

  /**
   *
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('aeo_hub.proofreading'),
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

    $content = json_decode($request->getContent(), TRUE);
    $text = (string) ($content['text'] ?? '');

    $result = $this->proofreadingService->check($text);
    return new JsonResponse($result);
  }

}