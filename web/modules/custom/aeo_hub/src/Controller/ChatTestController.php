<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Controller;

use Drupal\Core\Controller\ControllerBase;

/**
 * Provides a test page for the chat widget.
 */
final class ChatTestController extends ControllerBase {

  /**
   * Renders the chat test page.
   */
  public function page(): array {
    return [
      '#theme' => 'aeo_chat_test',
      '#attached' => ['library' => ['aeo_hub/aeo_chat_test']],
      '#cache' => ['max-age' => 0],
    ];
  }

}
