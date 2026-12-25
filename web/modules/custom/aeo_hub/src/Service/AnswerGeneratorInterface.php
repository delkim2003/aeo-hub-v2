<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

use Drupal\node\NodeInterface;

/**
 * Defines the answer generator interface.
 */
interface AnswerGeneratorInterface {

  /**
   * Generates and saves an answer for a node.
   *
   * Bei einem Fehler bleibt der Node unveraendert.
   *
   * @throws \Drupal\aeo_hub\Exception\LlmException
   *   Bei Fehlern des Anbieters und bei leerer oder abgeschnittener Antwort.
   */
  public function generate(NodeInterface $node): string;

  /**
   * Generates an answer without saving.
   *
   * @throws \Drupal\aeo_hub\Exception\LlmException
   *   Bei Fehlern des Anbieters und bei leerer oder abgeschnittener Antwort.
   */
  public function generateWithoutSave(NodeInterface $node): string;

  /**
   * Generates an answer from raw data.
   *
   * @throws \Drupal\aeo_hub\Exception\LlmException
   *   Bei Fehlern des Anbieters und bei leerer oder abgeschnittener Antwort.
   */
  public function generateFromData(string $title, string $body): string;

}
