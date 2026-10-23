<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

/**
 * Interface for proofreading/checking service (spelling, grammar).
 *
 * Implementations communicate with an external grammar-check API
 * such as LanguageTool or a self-hosted alternative.
 */
interface ProofreadingServiceInterface {

  /**
   * Checks the given text for spelling and grammar errors.
   *
   * @param string $text
   *   The text to check.
   *
   * @return array
   *   An associative array with:
   *   - 'matches': array of match arrays, each with:
   *     - 'message' (string): human-readable error message.
   *     - 'shortMessage' (string, optional): short label.
   *     - 'replacements' (array of string): suggested replacements (max 5).
   *     - 'offset' (int): character offset in the original text.
   *     - 'length' (int): length of the error span.
   *     - 'rule_id' (string): the rule that triggered the match.
   *   - 'error' (string, optional): if the service was unavailable.
   */
  public function check(string $text): array;

}
