<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

/**
 * Defines the LLM client interface.
 */
interface LlmClientInterface {

  /**
   * Sends a chat request to the LLM.
   *
   * @param array $messages
   *   OpenAI-Format [['role' => 'system'|'user'|'assistant', 'content' => string], ...].
   * @param array $options
   *   Model, temperature, max_tokens, json_mode, timeout (Sekunden).
   *
   * @return array{content: string, tokens_used: int, model: string, finish_reason?: string}
   *   The LLM response.
   *
   * @throws \Drupal\aeo_hub\Exception\LlmException
   */
  public function chat(array $messages, array $options = []): array;

}
