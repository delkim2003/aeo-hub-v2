<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\EventSubscriber;

use Drupal\aeo_multihub\Service\HubResolverInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Redirects Teamer users to their dashboard after login.
 *
 * Session keys are namespaced per hub to prevent session leaks
 * between hubs that share the same cookie domain.
 */
final class TeamerLoginRedirect implements EventSubscriberInterface {

  public function __construct(
    private readonly HubResolverInterface $hubResolver,
  ) {}

  /**
   * Redirects teamer users to their dashboard on kernel request.
   */
  public function onKernelRequest(RequestEvent $event): void {
    if (!$event->isMainRequest()) {
      return;
    }

    $session = $event->getRequest()->getSession();
    if (!$session) {
      return;
    }

    $sessionKey = $this->getSessionKey();
    if (!$session->has($sessionKey)) {
      return;
    }

    // Passwort-Formular nach einem Einmal-Link nie abfangen: Der Link gilt nur
    // einmal, danach kaeme der Teamer nicht mehr an das Formular.
    if ($event->getRequest()->query->has('pass-reset-token')) {
      $session->remove($sessionKey);
      return;
    }

    $path = $event->getRequest()->getPathInfo();
    if ($path === '/admin/teamer' || $path === '/admin/aeo/dashboard') {
      $session->remove($sessionKey);
      return;
    }

    $url = $session->get($sessionKey);
    $session->remove($sessionKey);
    $event->setResponse(new RedirectResponse($url));
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [KernelEvents::REQUEST => ['onKernelRequest', 100]];
  }

  /**
   * Returns the session key for the current hub.
   */
  private function getSessionKey(): string {
    return 'aeo_teamer_redirect:' . $this->hubResolver->getHubId();
  }

}
