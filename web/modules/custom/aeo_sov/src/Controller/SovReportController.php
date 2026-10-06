<?php

declare(strict_types=1);

namespace Drupal\aeo_sov\Controller;

use Drupal\Core\Render\Markup;
use Drupal\aeo_sov\Service\SovAggregatorInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Template\TwigEnvironment;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Renders the Share-of-Voice report and its methodology page.
 */
final class SovReportController extends ControllerBase {

  /**
   * Constructs a SovReportController object.
   *
   * @param \Drupal\aeo_sov\Service\SovAggregatorInterface $aggregator
   *   The SoV aggregator service.
   * @param \Drupal\Core\Template\TwigEnvironment $twig
   *   The Twig environment.
   * @param string $appRoot
   *   The app root directory path.
   */
  public function __construct(
    private readonly SovAggregatorInterface $aggregator,
    private readonly TwigEnvironment $twig,
    private readonly string $appRoot,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    $appRoot = defined('DRUPAL_APP_ROOT') ? DRUPAL_APP_ROOT : $container->getParameter('app.root');
    return new static(
      $container->get(SovAggregatorInterface::class),
      $container->get('twig'),
      $appRoot,
    );
  }

  /**
   * Renders the SoV report page.
   *
   * @return array
   *   A render array.
   */
  public function report(): array {
    $data = $this->aggregator->aggregate();
    ksort($data['engines']);

    $answerCount = 0;
    $halfWidths = [];
    foreach ($data['engines'] as $engine) {
      foreach ($engine['clusters'] as $cluster) {
        $answerCount += $cluster['mention_rate']['total'];
        $noise = $cluster['noise_band'] ?? [];
        if (isset($noise['min'], $noise['max']) && $noise['min'] !== NULL && $noise['max'] !== NULL) {
          $halfWidths[] = ($noise['max'] - $noise['min']) * 50;
        }
      }
    }
    $data['meta']['answer_count'] = $answerCount;
    $data['meta']['noise_half_width_pp'] = !empty($halfWidths) ? round(max($halfWidths), 1) : NULL;

    $html = $this->twig->load('@aeo_sov/sov-report.html.twig')->render(['aggregate' => $data]);

    return [
      '#markup' => Markup::create($html),
      '#attached' => ['library' => ['aeo_sov/report']],
      '#cache' => ['max-age' => 0],
    ];
  }

  /**
   * Renders the methodology page (Messplan §5, raw text).
   *
   * @return array
   *   A render array.
   */
  public function methodik(): array {
    $appRoot = defined('DRUPAL_APP_ROOT') ? DRUPAL_APP_ROOT : $this->appRoot;
    $path = dirname($appRoot) . '/01_Design/P14_SHARE_OF_VOICE_MESSPLAN.md';

    if (!is_file($path) || !is_readable($path)) {
      $body = $this->t('Der Messplan (P14_SHARE_OF_VOICE_MESSPLAN.md) ist derzeit nicht verfügbar. Bitte die Datei unter @path ablegen.', ['@path' => $path]);
    }
    else {
      $body = Html::escape((string) file_get_contents($path));
    }

    return [
      '#markup' => '<pre class="sov-methodik">' . $body . '</pre>',
      '#attached' => ['library' => ['aeo_sov/report']],
      '#cache' => ['max-age' => 0],
    ];
  }

}
