<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_multihub\Unit;

use Drupal\aeo_multihub\Service\MatomoConsentGate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Matomo laedt nie ohne Einwilligung.
 *
 * @group aeo_multihub
 */
final class MatomoConsentGateTest extends TestCase {

  /**
   * Das Skript wird unter beiden Erkennungsmerkmalen gesperrt.
   */
  #[DataProvider('scripts')]
  public function testScriptIsInert(string $key, string $script): void {
    $meta = [['#tag' => 'meta', '#attributes' => ['name' => 'robots']], 'robots'];
    $head = [$meta, [['#tag' => 'script', '#value' => $script], $key]];
    MatomoConsentGate::gate($head);

    $this->assertSame($meta, $head[0]);
    $this->assertSame([
      'type' => 'text/plain',
      'data-type' => 'text/javascript',
      'data-name' => 'matomo',
    ], $head[1][0]['#attributes']);
    $this->assertSame(
      'window.aeoMatomoStarted = true;' . $script . '_paq.push(["setConsentGiven"]);',
      (string) $head[1][0]['#value'],
    );
    // Die Warteschlange selbst laedt nichts nach.
    $this->assertSame('aeo_matomo_queue', $head[2][1]);
    $this->assertStringNotContainsString('matomo.js', (string) $head[2][0]['#value']);
  }

  /**
   * Schluessel und Skript.
   *
   * @return array<string, array{string, string}>
   *   Die Faelle.
   */
  public static function scripts(): array {
    return [
      'Schluessel des Moduls' => ['matomo_tracking_script', 'var _paq = [];'],
      'anderer Schluessel' => ['umbenannt', 'g.src=u+"matomo.js";'],
    ];
  }

  /**
   * Seiten ohne Matomo bleiben unveraendert.
   */
  public function testOtherPagesUntouched(): void {
    $head = [[['#tag' => 'script', '#value' => 'var a = 1;'], 'anderes']];
    $before = $head;
    MatomoConsentGate::gate($head);
    $this->assertSame($before, $head);
  }

  /**
   * PHP und Klaro-Konfiguration nutzen denselben Dienstnamen.
   */
  public function testServiceExistsInKlaroConfig(): void {
    $js = (string) file_get_contents(dirname(__DIR__, 6) . '/themes/custom/aeo_theme/js/klaro-init.js');
    $this->assertMatchesRegularExpression(
      "/name: '" . MatomoConsentGate::SERVICE . "',[^}]*required: false,[^}]*onlyOnce: true/",
      $js,
    );
  }

}
