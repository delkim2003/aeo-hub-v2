<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

/**
 * Interface for the AEO Hub core service.
 *
 * Provides the shared hub infrastructure for managing
 * AI-driven content operations across the platform.
 */
interface AeoHubServiceInterface {

  /**
   * Returns the hub identifier.
   *
   * @return string
   *   The unique hub ID.
   */
  public function getHubId(): string;

  /**
   * Processes a request through the hub pipeline.
   *
   * @param array $context
   *   An associative array of request context.
   *
   * @return array
   *   The processed result.
   */
  public function process(array $context): array;

}
