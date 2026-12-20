<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\EventSubscriber;

use Drupal\Core\Routing\RouteSubscriberBase;
use Symfony\Component\Routing\RouteCollection;

/**
 * Markiert alle /teamer/*-Routen als Admin-Routen (Claro-Theme).
 *
 * Entscheidung Philipp 20.12.: das gesamte Teamer-Area wird in Claro
 * eingebettet (Dashboard /admin/teamer rendert bereits in Claro). Der
 * Subscriber faengt auch kuenftige /teamer-Routen automatisch ab.
 */
final class AdminThemeRouteSubscriber extends RouteSubscriberBase {

  /**
   * Setzt die Admin-Route-Option fuer alle /teamer-Pfade.
   *
   * @param \Symfony\Component\Routing\RouteCollection $collection
   *   Die Route-Sammlung.
   */
  protected function alterRoutes(RouteCollection $collection): void {
    foreach ($collection->all() as $route) {
      if (str_starts_with($route->getPath(), '/teamer')) {
        $route->setOption('_admin_route', TRUE);
      }
    }
  }

}
