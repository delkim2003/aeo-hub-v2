<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Plugin\Block;

use Drupal\Core\Access\CsrfTokenGenerator;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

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
final class AeoChatWidgetBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * Constructs the AEO Chat Widget block.
   *
   * @param array $configuration
   *   The block configuration.
   * @param string $plugin_id
   *   The plugin ID.
   * @param mixed $plugin_definition
   *   The plugin definition.
   * @param \Drupal\Core\Access\CsrfTokenGenerator $csrfToken
   *   The CSRF token generator.
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    private readonly CsrfTokenGenerator $csrfToken,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('csrf_token'),
    );
  }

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
            'csrfToken' => $this->csrfToken->get(),
          ],
        ],
      ],
      // Session/Consent-abhängig (chat-consent setzt ein Session-Flag).
      '#cache' => ['max-age' => 0],
    ];
  }

}
