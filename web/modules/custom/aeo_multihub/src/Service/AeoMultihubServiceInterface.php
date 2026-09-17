<?php

declare(strict_types=1);

namespace Drupal\aeo_multihub\Service;

/**
 * Interface for the AEO MultiHub service.
 *
 * Manages federation between multiple AEO Hub instances
 * including discovery, synchronization, and routing.
 */
interface AeoMultihubServiceInterface {

  /**
   * Registers a remote hub for federation.
   *
   * @param string $hubId
   *   The hub identifier.
   * @param array $config
   *   Configuration for the remote hub connection.
   *
   * @return bool
   *   TRUE if registration succeeded.
   */
  public function registerHub(string $hubId, array $config): bool;

  /**
   * Lists all registered federated hubs.
   *
   * @return array
   *   An array of hub configurations keyed by hub ID.
   */
  public function listHubs(): array;

  /**
   * Synchronizes data with a remote hub.
   *
   * @param string $hubId
   *   The hub identifier.
   * @param array $data
   *   The data to synchronize.
   *
   * @return array
   *   The synchronization result.
   */
  public function sync(string $hubId, array $data): array;

}
