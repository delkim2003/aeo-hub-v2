<?php

declare(strict_types=1);

namespace Drupal\aeo_multihub\Service;

use Drupal\aeo_multihub\Entity\Hub;

/**
 * Interface for the merged HubResolver service (v2).
 *
 * Replaces v1's HubContext + HubThemeManager with a single service where
 * the Hub entity is the single source of truth for all hub data.
 */
interface HubResolverInterface {

  /**
   * Resolves the active hub from the current request hostname.
   *
   * Called once per request by HubResolverSubscriber on KernelEvents::REQUEST.
   * Results are static-cached; subsequent calls are no-ops.
   */
  public function resolve(): void;

  /**
   * Returns the active hub ID.
   *
   * Falls back to 'default' if no hub could be resolved.
   */
  public function getHubId(): string;

  /**
   * Returns the full Hub entity for the active hub, or NULL.
   */
  public function getHubEntity(): ?Hub;

  /**
   * Returns the cache tag for the active hub.
   *
   * Format: 'hub:{hub_id}'
   */
  public function getCacheTag(): string;

  /**
   * Returns the full theme array for the active hub.
   *
   * Hub entity IS the single source of truth in v2 — no base theme merging.
   */
  public function getTheme(): array;

  /**
   * Returns the human-readable hub name from the active hub entity.
   */
  public function getHubName(): string;

  /**
   * Returns the brand name of the active hub for titles and headings.
   *
   * 'Watercraft' on the main hub, 'Watercraft {hub name}' on subdomains.
   */
  public function getBrandName(): string;

  /**
   * Returns all hub override arrays, indexed by hub_id.
   */
  public function getAllHubs(): array;

  /**
   * Returns a CSS :root custom-property block string for the active hub.
   *
   * Maps design-relevant theme fields (accent_color, headline_font,
   * body_font, mono_font) to `--hub-*` CSS custom properties.
   *
   * Returns an empty string when the default hub is active or when
   * the theme array contains no design fields.
   *
   * @return string
   *   CSS :root block, e.g. ":root { ... }", or "".
   */
  public function getCssCustomProperties(): string;

}
