<?php

declare(strict_types=1);

namespace Drupal\aeo_multihub\EventSubscriber;

use Drupal\Core\Routing\TrustedRedirectResponse;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Redirects legacy/alternative hub hosts to their canonical targets.
 *
 * - KernelEvents::REQUEST priority 300 → runs BEFORE HubResolverSubscriber
 *   (255) so redirects short-circuit hub resolution.
 *
 * Rules (production domain only):
 * - tackle.watercraft-fishing.com → schnuere.watercraft-fishing.com (301).
 * - Any non-HTTPS request → HTTPS equivalent (301).
 */
class HubRedirectSubscriber implements EventSubscriberInterface {

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      KernelEvents::REQUEST => ['onKernelRequest', 300],
    ];
  }

  /**
   * Applies host canonicalization and HTTPS redirects.
   */
  public function onKernelRequest(RequestEvent $event): void {
    if ($event->getRequestType() !== HttpKernelInterface::MAIN_REQUEST) {
      return;
    }

    $request = $event->getRequest();
    $host = $request->getHost();
    if (!\str_ends_with($host, 'watercraft-fishing.com')) {
      return;
    }

    // a) Legacy hub subdomain 'tackle' → canonical subdomain 'schnuere'.
    if ($host === 'tackle.watercraft-fishing.com') {
      $url = 'https://schnuere.watercraft-fishing.com' . $request->getRequestUri();
      $event->setResponse(new TrustedRedirectResponse($url, 301));
      return;
    }

    // b) Force HTTPS on the production domain.
    if (!$request->isSecure()) {
      $url = 'https://' . $host . $request->getRequestUri();
      $event->setResponse(new TrustedRedirectResponse($url, 301));
    }
  }

}
