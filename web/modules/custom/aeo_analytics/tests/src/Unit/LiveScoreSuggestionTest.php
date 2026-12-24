<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_analytics\Unit;

use Drupal\aeo_analytics\Controller\LiveScoreController;
use Drupal\aeo_analytics\Service\ScoreCalculator;
use Drupal\Core\Config\ConfigFactoryInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Prueft den Hinweis zu Antwort-Absaetzen im Live-Score.
 */
final class LiveScoreSuggestionTest extends TestCase {

  /**
   * Zaehler und Nenner beziehen sich beide auf alle gezaehlten Ueberschriften.
   */
  public function testAnswerSectionsProblemCountsAllHeadings(): void {
    $h2 = '<h2>Frage?</h2>';
    $h3 = '<h3>Frage?</h3>';
    $direct = '<p>' . str_repeat('a', 100) . '</p>';
    $near = '<p>' . str_repeat('a', 600) . '</p>';
    $list = '<ul><li>' . str_repeat('a', 100) . '</li></ul>';
    $cases = [
      '6 von 6 Überschriften' => str_repeat($h2 . $direct, 3) . str_repeat($h3 . $direct, 3),
      '5 von 6 Überschriften haben eine direkte Antwort; 1 weitere Antwort ist zu lang (401+ Zeichen)' => $h2 . $near . str_repeat($h2 . $direct, 2) . str_repeat($h3 . $direct, 3),
      '1 von 1 Überschriften' => $h2 . $direct,
      // Artefakt nid 415: zwei zu lange Antworten und eine leere H2.
      '0 von 2 Überschriften haben eine direkte Antwort; 2 weitere Antworten sind zu lang (401+ Zeichen) – kürze sie auf unter 400.' => $h2 . $near . '<h2>&nbsp;</h2>' . $h2 . $near,
      '1 von 2 Überschriften haben eine direkte Antwort; 1 weitere Antwort steht nur in einer Liste/Tabelle' => $h2 . $direct . $h2 . $list,
      '0 von 2 Überschriften haben eine direkte Antwort; 2 weitere Antworten stehen nur in einer Liste/Tabelle' => str_repeat($h2 . $list, 2),
      'Nur 1 von 2 Überschriften' => $h2 . $direct . $h2,
      'Keine deiner 2 Überschriften' => $h2 . $h2,
      'Dein Text hat keine Überschrift' => $direct,
    ];
    foreach ($cases as $expected => $body) {
      $problem = $this->problem($body);
      $this->assertStringStartsWith($expected, $problem);
      $this->assertStringNotContainsString('H2', $problem);
    }
  }

  /**
   * Liefert den Problem-Text fuer ein Body-HTML mit echter Score-Berechnung.
   */
  private function problem(string $body): string {
    $calculator = new ScoreCalculator($this->createMock(ConfigFactoryInterface::class), new RequestStack());
    $factor = (new \ReflectionMethod($calculator, 'factorAnswerSections'))->invoke($calculator, $body);
    $controller = (new \ReflectionClass(LiveScoreController::class))->newInstanceWithoutConstructor();
    return (new \ReflectionMethod($controller, 'buildSuggestion'))->invoke($controller, $factor)['problem'];
  }

}
