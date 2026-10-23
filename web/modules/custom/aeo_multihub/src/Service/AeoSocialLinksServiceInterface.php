<?php

declare(strict_types=1);

namespace Drupal\aeo_multihub\Service;

use Drupal\aeo_multihub\Entity\Hub;

/**
 * Provides social profile links configured per hub.
 */
interface AeoSocialLinksServiceInterface {

  /**
   * Returns the filled social links for a hub, in display order.
   *
   * @return list<array{platform: string, label: string, url: string, icon: string}>
   *   Social links in display order with platform, label, URL, and icon.
   */
  public function getSocialLinks(Hub $hub): array;

  /**
   * Number of active (filled) social links.
   */
  public function getActiveSocialCount(Hub $hub): int;

}
