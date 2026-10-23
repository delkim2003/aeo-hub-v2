<?php

declare(strict_types=1);

namespace Drupal\aeo_teamer_terms\Entity;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\user\EntityOwnerInterface;

/**
 * Provides an interface defining a TeamerTermin entity.
 */
interface TeamerTerminInterface extends ContentEntityInterface, EntityOwnerInterface {

  /**
   * Gets the list_string typ value (meeting|event|deadline).
   */
  public function getTyp(): ?string;

  /**
   * Whether the given user ID is among the teilnehmer references.
   */
  public function hasTeilnehmer(int $uid): bool;

  /**
   * Adds a user ID to the teilnehmer field (no-op if already present).
   */
  public function addTeilnehmer(int $uid): static;

  /**
   * Removes a user ID from the teilnehmer field (no-op if absent).
   */
  public function removeTeilnehmer(int $uid): static;

  /**
   * Returns the count of teilnehmer references.
   */
  public function teilnehmerCount(): int;

}
