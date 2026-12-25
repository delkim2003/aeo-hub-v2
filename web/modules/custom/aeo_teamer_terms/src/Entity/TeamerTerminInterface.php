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
   * Formatiert ein Datumsfeld in der Zeitzone des Nutzers.
   *
   * Drupal speichert Datumsfelder in UTC. Diese Methode rechnet um, genau wie
   * das Eingabeformular und die Detailseite.
   *
   * @param string $field
   *   Das Feld: 'datum' oder 'ende'.
   * @param string $format
   *   Das PHP-Datumsformat.
   * @param string $empty
   *   Der Text fuer ein leeres Feld.
   */
  public function formatLocal(string $field, string $format, string $empty = ''): string;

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
