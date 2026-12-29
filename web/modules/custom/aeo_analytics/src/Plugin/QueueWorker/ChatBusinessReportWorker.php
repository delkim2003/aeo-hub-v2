<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Plugin\QueueWorker;

use Drupal\aeo_analytics\Service\ChatAnalyticsServiceInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Queue\Attribute\QueueWorker;
use Drupal\Core\Queue\QueueWorkerBase;
use Drupal\Core\State\StateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Erzeugt den Chat-Business-Bericht im Hintergrund (Pre-Warm).
 */
#[QueueWorker(
  id: 'aeo_analytics_chat_report',
  title: new TranslatableMarkup('Chat-Business-Bericht'),
  cron: ['time' => 120],
)]
final class ChatBusinessReportWorker extends QueueWorkerBase implements ContainerFactoryPluginInterface {

  /**
   * Konstruktor.
   *
   * @param array<mixed> $configuration
   *   Plugin-Konfiguration.
   * @param string $plugin_id
   *   Plugin-ID.
   * @param mixed $plugin_definition
   *   Plugin-Definition.
   * @param \Drupal\aeo_analytics\Service\ChatAnalyticsServiceInterface $chatAnalytics
   *   Chat-Analytics-Service.
   * @param \Drupal\Core\State\StateInterface $state
   *   State-Service.
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    private readonly ChatAnalyticsServiceInterface $chatAnalytics,
    private readonly StateInterface $state,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   Service-Container.
   * @param array<mixed> $configuration
   *   Plugin-Konfiguration.
   * @param string $plugin_id
   *   Plugin-ID.
   * @param mixed $plugin_definition
   *   Plugin-Definition.
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('aeo_analytics.chat_analytics'),
      $container->get('state'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function processItem($data): void {
    // Der LLM-Call darf bis 90 s dauern.
    set_time_limit(120);
    $this->chatAnalytics->generateBusinessReport(30, TRUE);
    $this->state->delete('aeo_chat_report_pending_' . ($data['date'] ?? date('Ymd')));
  }

}
