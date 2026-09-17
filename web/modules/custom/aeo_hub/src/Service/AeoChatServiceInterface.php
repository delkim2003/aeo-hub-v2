<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

/**
 *
 */
interface AeoChatServiceInterface {

  /**
   * @param string $query
   * @param int $limit
   *
   * @return list<array{id: string, title: string, url: string, excerpt: string, score: int}>
   */
  public function retrieve(string $query, int $limit = 5): array;

  /**
   * @param string $question
   * @param list<array{id: string, title: string, url: string, excerpt: string, score: int}> $contexts
   * @param list<array{role: string, content: string}> $history
   *
   * @return array{answer: string, sources: list<array{title: string, url: string}>}
   */
  public function generateAnswer(string $question, array $contexts, array $history): array;

  /**
   *
   */
  public function isGreeting(string $question): bool;

  /**
   *
   */
  public function isCapabilityQuestion(string $question): bool;

}
