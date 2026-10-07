<?php

declare(strict_types=1);

namespace Drupal\aeo_multihub\EventSubscriber;

use Drupal\aeo_multihub\Service\HubResolverInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Redirects the front page to the active hub's front page.
 *
 * When a non-default hub is active (via subdomain or ?hub= query param),
 * this subscriber checks if the hub has a configured front page node
 * and redirects to it. This allows each hub to have its own landing page
 * without changing Drupal's global front page config.
 */
class HubFrontPageSubscriber implements EventSubscriberInterface {

  public function __construct(
    private readonly HubResolverInterface $hubResolver,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // Run early, before the main page controller.
    return [KernelEvents::REQUEST => ['onKernelRequest', 100]];
  }

  /**
   * Redirects front page requests to the hub's own front page.
   */
  public function onKernelRequest(RequestEvent $event): void {
    if (!$event->isMainRequest()) {
      return;
    }

    $request = $event->getRequest();
    $path = $request->getPathInfo();

    // Only act on the front page path (with or without language prefix).
    // Match: /, /de, /en, /de/, /en/ etc.
    $isFrontPage = ($path === '/' || preg_match('#^/[a-z]{2}/?$#', $path));
    if (!$isFrontPage) {
      return;
    }

    // Don't redirect admin routes.
    // The path is already confirmed as front page — cannot be admin.
    // Guard kept for path-based safety.
    if (str_starts_with($path, '/admin')) {
      return;
    }

    try {
      $hubId = $this->hubResolver->getHubId();
    }
    catch (\Throwable) {
      return;
    }

    // Only redirect for non-default hubs.
    if ($hubId === 'default') {
      return;
    }

    // Load the hub entity and check for a configured front page.
    try {
      $hub = $this->entityTypeManager->getStorage('aeo_hub')->load($hubId);
      /** @var \Drupal\Core\Entity\ContentEntityInterface $hub */
      if (!$hub || !$hub->hasField('field_front_page')) {
        return;
      }

      $frontPageRef = $hub->get('field_front_page');
      if ($frontPageRef->isEmpty()) {
        return;
      }

      /** @var \Drupal\Core\Field\Plugin\Field\FieldType\EntityReferenceItem $item */
      $item = $frontPageRef->first();
      $nodeId = $item ? $item->get('target_id')->getValue() : NULL;
      if (!$nodeId) {
        return;
      }

      // Build the redirect URL, preserving the language prefix.
      $langPrefix = '';
      if (preg_match('#^/([a-z]{2})/#', $path . '/', $matches)) {
        $langPrefix = '/' . $matches[1];
      }

      $redirectUrl = $langPrefix . '/node/' . $nodeId;

      // Preserve query parameters (important for ?hub= dev override).
      $queryString = $request->getQueryString();
      if ($queryString) {
        $redirectUrl .= '?' . $queryString;
      }

      $event->setResponse(new RedirectResponse($redirectUrl, 302));
    }
    catch (\Throwable) {
      // Don't break the site if something goes wrong.
      return;
    }
  }

}
