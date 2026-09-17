<?php

declare(strict_types=1);

namespace Drupal\aeo_multihub\EventSubscriber;

use Drupal\aeo_multihub\Service\HubResolverInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Event subscriber that triggers hub resolution and attaches cache tags.
 *
 * Replaces v1's HubContextSubscriber.
 *
 * - KernelEvents::REQUEST priority 255 → resolves the active hub before
 *   Drupal's internal cache logic runs.
 * - KernelEvents::RESPONSE priority 200 → attaches the 'hub:{hub_id}'
 *   cache tag so reverse proxies and Internal Page Cache can invalidate
 *   per hub.
 */
final class HubResolverSubscriber implements EventSubscriberInterface {

  public function __construct(
    private readonly HubResolverInterface $hubResolver,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      KernelEvents::REQUEST => ['onRequest', 255],
      KernelEvents::RESPONSE => ['onResponse', 200],
    ];
  }

  /**
   * Resolves the active hub from the current request hostname.
   */
  public function onRequest(RequestEvent $event): void {
    $this->hubResolver->resolve();
  }

  /**
   * Attaches the hub cache tag to the response.
   */
  public function onResponse(ResponseEvent $event): void {
    if (!$event->isMainRequest()) {
      return;
    }

    $tag = $this->hubResolver->getCacheTag();
    $response = $event->getResponse();
    $existing = $response->headers->get('X-Drupal-Cache-Tags', '');
    $response->headers->set(
      'X-Drupal-Cache-Tags',
      $existing ? "$existing $tag" : $tag,
    );

    $contentType = $response->headers->get('Content-Type', '');
    if (\str_contains($contentType, 'text/html')) {
      $css = $this->hubResolver->getCssCustomProperties();
      if ($css !== '') {
        $styleTag = "<style id=\"hub-custom-properties\">\n{$css}\n</style>\n</head>";
        $content = $response->getContent();
        if ($content !== FALSE) {
          $content = \str_replace('</head>', $styleTag, (string) $content);
          $response->setContent($content);
        }
      }

      // Canonical tag: inject for subdomain-based hubs.
      $hubId = $this->hubResolver->getHubId();
      if ($hubId !== 'default') {
        $theme = $this->hubResolver->getTheme();
        $subdomain = $theme['subdomain'] ?? NULL;
        if (!empty($subdomain)) {
          $request = $event->getRequest();
          $host = $request->getHost();
          $scheme = $request->getScheme();
          $path = $request->getRequestUri();

          $parts = \explode('.', $host);
          $baseDomain = \count($parts) >= 3
            ? \implode('.', \array_slice($parts, -2))
            : $host;
          $canonicalUrl = $scheme . '://' . $subdomain . '.' . $baseDomain . $path;
          $linkTag = '<link rel="canonical" href="' . \htmlspecialchars($canonicalUrl, ENT_QUOTES, 'UTF-8') . "\">\n</head>";

          $content = $response->getContent();
          if ($content !== FALSE) {
            $content = \str_replace('</head>', $linkTag, (string) $content);
            $response->setContent($content);
          }
        }
      }
    }
  }

}
