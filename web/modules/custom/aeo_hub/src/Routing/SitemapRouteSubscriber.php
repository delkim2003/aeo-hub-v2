<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Routing;

use Drupal\Core\Routing\RouteSubscriberBase;
use Symfony\Component\Routing\RouteCollection;

/**
 * Nimmt simple_sitemap aus dem oeffentlichen Routing (SEO-Audit N7).
 *
 * /sitemap.xml gehoert aeo_hub.sitemap (hub-gefiltert). simple_sitemap kennt
 * keine Hubs. Seine Routen bleiben bestehen, weil das Modul daraus URLs baut
 * (Admin-Liste, Cron), sind aber verlegt und nur fuer Sitemap-Admins lesbar.
 */
final class SitemapRouteSubscriber extends RouteSubscriberBase {

  /**
   * {@inheritdoc}
   */
  protected function alterRoutes(RouteCollection $collection): void {
    $collection->get('simple_sitemap.sitemap_default')?->setPath('/admin/config/search/simplesitemap/default-xml');
    foreach (['simple_sitemap.sitemap_default', 'simple_sitemap.sitemap_variant'] as $name) {
      $collection->get($name)?->setRequirements(['_permission' => 'administer sitemap settings']);
    }
  }

}
