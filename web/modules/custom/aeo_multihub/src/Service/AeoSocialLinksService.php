<?php

declare(strict_types=1);

namespace Drupal\aeo_multihub\Service;

use Drupal\aeo_multihub\Entity\Hub;
use Drupal\Component\Utility\UrlHelper;

/**
 * Provides social profile links from hub configuration.
 */
final class AeoSocialLinksService implements AeoSocialLinksServiceInterface {

  private const PLATFORM_ORDER = [
    'linkedin', 'facebook', 'instagram', 'youtube', 'tiktok', 'twitter',
  ];

  private const PLATFORM_FIELDS = [
    'facebook' => 'social_facebook',
    'instagram' => 'social_instagram',
    'youtube' => 'social_youtube',
    'linkedin' => 'social_linkedin',
    'tiktok' => 'social_tiktok',
    'twitter' => 'social_twitter',
  ];

  private const ICONS = [
    'facebook' => '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M13.5 21v-7h2.5l.5-3h-3V9c0-.9.3-1.5 1.6-1.5H16.6V4.8c-.3 0-1.3-.1-2.4-.1-2.4 0-4 1.4-4 4.1v2.2H7.5v3h2.7v7h3.3z"/></svg>',
    'instagram' => '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1" fill="currentColor" stroke="none"/></svg>',
    'youtube' => '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M21.6 7.2c-.2-.8-.8-1.4-1.6-1.6C18.4 5.2 12 5.2 12 5.2s-6.4 0-8 .4c-.8.2-1.4.8-1.6 1.6C2 8.8 2 12 2 12s0 3.2.4 4.8c.2.8.8 1.4 1.6 1.6 1.6.4 8 .4 8 .4s6.4 0 8-.4c.8-.2 1.4-.8 1.6-1.6.4-1.6.4-4.8.4-4.8s0-3.2-.4-4.8zM10 15.2V8.8l5.2 3.2L10 15.2z"/></svg>',
    'linkedin' => '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M6.5 8.8v10.7H3.2V8.8h3.3zM4.9 3.2c1 0 1.9.8 1.9 1.9s-.8 1.9-1.9 1.9-1.9-.8-1.9-1.9.8-1.9 1.9-1.9zM20.8 19.5h-3.3v-5.2c0-1.2 0-2.9-1.7-2.9s-2 1.4-2 2.8v5.3h-3.3V8.8h3.2v1.5c.4-.8 1.5-1.7 3-1.7 3.3 0 3.9 2.1 3.9 4.9v6z"/></svg>',
    'tiktok' => '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M16.6 3c.3 1.8 1.4 3.1 3.4 3.3v3c-1.3 0-2.5-.4-3.4-1v5.6c0 3.6-2.6 5.9-5.8 5.9-3.1 0-5.8-2.3-5.8-5.5 0-3.1 2.6-5.6 5.9-5.6.3 0 .7 0 1 .1v3.1c-.3-.1-.7-.2-1-.2-1.6 0-2.8 1.2-2.8 2.8s1.2 2.9 2.9 2.9c1.7 0 3-1.2 3-3.2V3h2.6z"/></svg>',
    'twitter' => '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M18.9 3h3.1l-6.8 7.8L23 21h-6.3l-4.9-6.4L6.2 21H3.1l7.3-8.3L2.5 3h6.4l4.4 5.9L18.9 3zm-1.1 16.1h1.7L7.9 4.7H6.1l11.7 14.4z"/></svg>',
  ];

  /**
   * Returns filled social links for a hub in display order.
   */
  public function getSocialLinks(Hub $hub): array {
    $links = [];
    foreach (self::PLATFORM_ORDER as $platform) {
      $fieldName = self::PLATFORM_FIELDS[$platform];
      if (!$hub->hasField($fieldName)) {
        continue;
      }
      $url = trim((string) $hub->get($fieldName)->value);
      if ($url === '') {
        continue;
      }
      if (!UrlHelper::isValid($url, TRUE)) {
        continue;
      }
      $url = UrlHelper::stripDangerousProtocols($url);

      $links[] = [
        'platform' => $platform,
        'label' => ucfirst($platform === 'twitter' ? 'X' : $platform),
        'url' => $url,
        'icon' => self::ICONS[$platform],
      ];
    }
    return $links;
  }

  /**
   * Returns the number of active (filled) social links for a hub.
   */
  public function getActiveSocialCount(Hub $hub): int {
    return count($this->getSocialLinks($hub));
  }

}
