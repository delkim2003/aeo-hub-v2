<?php

declare(strict_types=1);

namespace Drupal\aeo_multihub\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Converts HTML 403 responses to JSON for /aeo-api/* routes.
 *
 * Drupal's access system throws AccessDeniedHttpException which renders as
 * HTML by default. API clients (recheck-text, generate-answer, live-score,
 * chat) expect JSON error responses so they can handle errors gracefully
 * instead of trying to parse HTML.
 *
 * Priority 250 — runs BEFORE Drupal's core exception subscriber (200).
 */
final class ApiAccessSubscriber implements EventSubscriberInterface {

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      KernelEvents::EXCEPTION => ['onException', 250],
    ];
  }

  /**
   * Converts 403 for /aeo-api/* routes into a JSON response.
   */
  public function onException(ExceptionEvent $event): void {
    $exception = $event->getThrowable();

    if (!$exception instanceof AccessDeniedHttpException) {
      return;
    }

    $request = $event->getRequest();
    $path = $request->getPathInfo();

    // Only intercept /aeo-api/* routes.
    if (strpos($path, '/aeo-api/') !== 0) {
      return;
    }

    $event->setResponse(new JsonResponse([
      'error' => 'Access denied',
    ], 403));
  }

}
