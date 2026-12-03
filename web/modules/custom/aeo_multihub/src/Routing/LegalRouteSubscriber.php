<?php

declare(strict_types=1);

namespace Drupal\aeo_multihub\Routing;

use Drupal\Core\Routing\RouteSubscriberBase;
use Symfony\Component\Routing\RouteCollection;

/**
 * Ersetzt _entity_access der Node-Canonical-Route fuer die DSGVO-Pflichtseiten.
 *
 * NodeAccessControlHandler::access() wirft ohne Permission 'access content'
 * einen Short-Circuit, bevor hook_node_access greift — deshalb tauscht dieser
 * Subscriber die Route-Anforderung gegen LegalPageAccessCheck::access.
 */
final class LegalRouteSubscriber extends RouteSubscriberBase {

  /**
   * {@inheritdoc}
   */
  protected function alterRoutes(RouteCollection $collection): void {
    $route = $collection->get('entity.node.canonical');
    if ($route === NULL) {
      return;
    }
    $requirements = $route->getRequirements();
    unset($requirements['_entity_access']);
    $requirements['_custom_access'] = 'Drupal\aeo_multihub\Access\LegalPageAccessCheck::access';
    $route->setRequirements($requirements);
  }

}
