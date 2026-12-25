<?php

declare(strict_types=1);

namespace Drupal\aeo_multihub\Twig;

use Drupal\aeo_multihub\Service\ConsentImageGate;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Twig-Funktion fuer Bilder, die eine Einwilligung brauchen.
 *
 * Aufruf im Template: <img {{ consent_image_src(image_url) }} alt="...">.
 */
final class ConsentImageExtension extends AbstractExtension {

  /**
   * {@inheritdoc}
   */
  public function getFunctions(): array {
    return [
      new TwigFunction('consent_image_src', ConsentImageGate::attributes(...), ['is_safe' => ['html']]),
    ];
  }

}
