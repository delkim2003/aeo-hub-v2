<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\EventSubscriber;

use Drupal\aeo_hub\StackMiddleware\CrawlerTrackingMiddleware;
use Drupal\aeo_multihub\Service\HubResolverInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\node\NodeInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Markiert Inhaltsseiten fuer die Crawler-Zaehlung (Audit F7).
 *
 * Der interne Header wird im Page-Cache mitgespeichert. So kennt
 * CrawlerTrackingMiddleware Seite und Hub auch bei Treffern aus dem Cache, wo
 * weder Route noch Node geladen sind. Nach aussen geht er nie.
 */
final class ContentPageMarkerSubscriber implements EventSubscriberInterface {

  public function __construct(
    private readonly RouteMatchInterface $routeMatch,
    private readonly HubResolverInterface $hubResolver,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [KernelEvents::RESPONSE => 'onResponse'];
  }

  /**
   * Setzt den Header auf erfolgreich ausgelieferten Node-Seiten.
   */
  public function onResponse(ResponseEvent $event): void {
    if (!$event->isMainRequest() || $event->getResponse()->getStatusCode() !== 200
      || $this->routeMatch->getRouteName() !== 'entity.node.canonical') {
      return;
    }
    $node = $this->routeMatch->getParameter('node');
    if ($node instanceof NodeInterface) {
      $event->getResponse()->headers->set(
        CrawlerTrackingMiddleware::HEADER,
        implode(';', [$node->id(), $node->bundle(), $this->hubResolver->getHubId()]),
      );
    }
  }

}
