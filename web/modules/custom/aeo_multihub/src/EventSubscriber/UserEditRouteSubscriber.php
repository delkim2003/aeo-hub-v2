<?php

namespace Drupal\aeo_multihub\EventSubscriber;

use Drupal\Core\Routing\RouteSubscriberBase;
use Symfony\Component\Routing\RouteCollection;

/**
 * Rendert das User-Edit-Formular im Frontend-Theme statt im Admin-Theme.
 *
 * Core markiert entity.user.edit_form als _admin_route (TRUE), wodurch
 * user/{user}/edit im Admin-Theme (Claro) rendert — abgekoppelt vom Rest
 * der Seite. Dokumentierte Loesung (Drupal 8/9/10): Option per Route-
 * Subscriber auf FALSE setzen.
 */
final class UserEditRouteSubscriber extends RouteSubscriberBase {

  /**
   * {@inheritdoc}
   */
  protected function alterRoutes(RouteCollection $collection) {
    if ($route = $collection->get('entity.user.edit_form')) {
      $route->setOption('_admin_route', FALSE);
    }
  }

}
