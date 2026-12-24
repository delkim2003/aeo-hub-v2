<?php

declare(strict_types=1);

namespace Drupal\aeo_multihub\Hook;

use Drupal\aeo_multihub\Service\HubResolverInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Hook\Order\Order;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\user\RoleInterface;
use Drupal\views\ViewEntityInterface;

/**
 * Robots-Regeln und Hub-Titel, die nach allen Metatag-Quellen greifen.
 *
 * Eigene Klasse statt aeo_multihub_metatags_alter(): metatag_views mischt die
 * View-Tags erst nach dem prozeduralen Hook ein und wuerde sie ueberschreiben.
 */
final class SeoMetatagHooks {

  /**
   * Oeffentliche Liste der Autoren.
   */
  private const string AUTHOR_LIST_ROUTE = 'view.autoren.page_1';

  public function __construct(
    private readonly RouteMatchInterface $routeMatch,
    private readonly HubResolverInterface $hubResolver,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Implements hook_metatags_alter().
   *
   * @param array<string, mixed> $metatags
   *   Die Metatags.
   * @param array<string, mixed> $context
   *   Kontext mit 'entity'.
   */
  #[Hook('metatags_alter', order: Order::Last)]
  public function metatagsAlter(array &$metatags, array &$context): void {
    if ($this->isNoindexRoute((string) $this->routeMatch->getRouteName())) {
      $metatags['robots'] = 'noindex, follow';
    }

    // Uebersichtsseiten heissen sonst auf allen Hubs gleich (SEO-Audit M11).
    if (($context['entity'] ?? NULL) instanceof ViewEntityInterface && $this->hubResolver->getHubId() !== 'default') {
      $brand = $this->hubResolver->getBrandName();
      foreach (['title', 'og_title', 'twitter_cards_title'] as $tag) {
        if (is_string($metatags[$tag] ?? NULL)) {
          $metatags[$tag] = preg_replace_callback(
            '/\| (?:\[site:name\]|Watercraft)$/',
            static fn (): string => '| ' . $brand,
            $metatags[$tag],
          );
        }
      }
    }
  }

  /**
   * Implements hook_page_attachments().
   *
   * @param array<string, mixed> $attachments
   *   Die Seiten-Attachments.
   */
  #[Hook('page_attachments')]
  public function pageAttachments(array &$attachments): void {
    // Gate-Oeffnung aendert die Gast-Rolle: noindex muss dann verschwinden.
    if ($this->routeMatch->getRouteName() === self::AUTHOR_LIST_ROUTE) {
      $attachments['#cache']['tags'][] = 'config:user.role.' . RoleInterface::ANONYMOUS_ID;
    }
  }

  /**
   * Prueft, ob eine Route nicht in den Index gehoert.
   */
  private function isNoindexRoute(string $route): bool {
    // Konto- und Suchseiten (SEO-Audit M2). Bewusst nicht per robots.txt
    // gesperrt: nur auf einer abrufbaren Seite sieht Google das noindex.
    if (preg_match('/^(?:user\.|entity\.user\.|search\.|aeo_hub\.search$)/', $route) === 1) {
      return TRUE;
    }
    // Solange das Beta-Gate zu ist, fuehren alle Links der Liste auf 403
    // (SEO-Audit M13). Mit 'access content' fuer Gaeste entfaellt das noindex.
    return $route === self::AUTHOR_LIST_ROUTE && !$this->isGateOpen();
  }

  /**
   * Prueft, ob Gaeste Inhalte sehen duerfen (Beta-Gate offen).
   */
  private function isGateOpen(): bool {
    $role = $this->entityTypeManager->getStorage('user_role')->load(RoleInterface::ANONYMOUS_ID);
    return $role instanceof RoleInterface && $role->hasPermission('access content');
  }

}
