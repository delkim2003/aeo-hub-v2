<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Plugin\Block;

use Drupal\Core\Block\BlockBase;

/**
 * Provides the AEO Chat Widget block.
 *
 * Slim, customer-ready chat widget (consent + conversation + sources),
 * decoupled from the future SDC templating.
 *
 * @Block(
 *   id = "aeo_chat_widget",
 *   admin_label = @Translation("AEO Chat Widget"),
 *   category = @Translation("AEO Hub"),
 * )
 */
final class AeoChatWidgetBlock extends BlockBase {

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    return [
      '#theme' => 'aeo_chat_widget',
      '#attached' => [
        'library' => ['aeo_hub/aeo_chat_widget'],
        // CSRF-Token fuer die geschuetzten Chat-Routen (Audit S-P0.3).
        'drupalSettings' => [
          'aeo_chat_widget' => [
            'csrfToken' => \Drupal::csrfToken()->get(),
          ],
        ],
      ],
      // Session/Consent-abhängig (chat-consent setzt ein Session-Flag).
      '#cache' => ['max-age' => 0],
    ];
  }

}
