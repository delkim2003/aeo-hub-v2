<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

/**
 * Defines the AEO chat service interface.
 */
interface AeoChatServiceInterface {

  /**
   * Retrieves relevant content for a query.
   *
   * @param string $query
   *   The search query.
   * @param int $limit
   *   The maximum number of results.
   *
   * @return list<array{id: string, title: string, url: string, excerpt: string, score: int}>
   *   The retrieved content items.
   */
  public function retrieve(string $query, int $limit = 5): array;

  /**
   * Generates an answer from context and history.
   *
   * @param string $question
   *   The user question.
   * @param list<array{id: string, title: string, url: string, excerpt: string, score: int}> $contexts
   *   The retrieved context items.
   * @param list<array{role: string, content: string}> $history
   *   The conversation history.
   *
   * @return array{answer: string, sources: list<array{title: string, url: string}>}
   *   The generated answer and sources.
   */
  public function generateAnswer(string $question, array $contexts, array $history): array;

  /**
   * Checks if a question is a greeting.
   */
  public function isGreeting(string $question): bool;

  /**
   * Checks if a question asks about capabilities.
   */
  public function isCapabilityQuestion(string $question): bool;

}
