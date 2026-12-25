<?php

declare(strict_types=1);

namespace Drupal\aeo_multihub\Service;

use Drupal\Core\Render\Markup;

/**
 * Laedt Matomo erst nach der Klaro-Einwilligung (DSGVO).
 *
 * Das Skript des Moduls matomo wird als text/plain ausgeliefert. Klaro macht es
 * ueber data-name erst nach Freigabe des Dienstes 'matomo' ausfuehrbar, vorher
 * gibt es keinen Abruf von matomo.js. Laeuft Klaro nicht, laedt auch Matomo
 * nicht.
 */
final class MatomoConsentGate {

  /**
   * Name des Dienstes in window.klaroConfig (js/klaro-init.js).
   */
  public const string SERVICE = 'matomo';

  /**
   * Ersatz fuer _paq, solange Matomo nicht laeuft.
   *
   * Das Modul-JavaScript (matomo/js/matomo.js) braucht _paq schon beim Laden
   * und behaelt diese Referenz. Vor der Einwilligung verwirft push() alles,
   * danach sammelt es wie gewohnt. matomo.js ersetzt window._paq spaeter durch
   * ein eigenes Objekt, dorthin wird dann weitergeleitet.
   */
  private const string QUEUE = 'window._paq = window._paq || [];'
    . '(function (queue) {'
    . 'queue.push = function () {'
    . 'if (window._paq !== queue) { return window._paq.push.apply(window._paq, arguments); }'
    . 'return window.aeoMatomoStarted ? Array.prototype.push.apply(queue, arguments) : queue.length;'
    . '};'
    . '})(window._paq);';

  /**
   * Stellt das Matomo-Skript in den html_head-Elementen um.
   *
   * @param array<int|string, mixed> $head
   *   Der Inhalt von $attachments['#attached']['html_head'].
   */
  public static function gate(array &$head): void {
    $gated = FALSE;
    foreach ($head as &$item) {
      if (!is_array($item) || !self::isMatomoScript($item)) {
        continue;
      }
      $item[0]['#attributes'] = [
        'type' => 'text/plain',
        'data-type' => 'text/javascript',
        'data-name' => self::SERVICE,
      ] + ($item[0]['#attributes'] ?? []);
      // Das Skript laeuft nur mit Einwilligung, darf sie also selbst melden.
      // Das 'requireConsent' aus matomo.settings bleibt als zweite Sperre.
      $item[0]['#value'] = Markup::create(
        'window.aeoMatomoStarted = true;' . $item[0]['#value'] . '_paq.push(["setConsentGiven"]);'
      );
      $gated = TRUE;
    }
    unset($item);
    if ($gated) {
      $head[] = [
        ['#tag' => 'script', '#value' => Markup::create(self::QUEUE)],
        'aeo_matomo_queue',
      ];
    }
  }

  /**
   * Erkennt das Skript am Schluessel oder an der geladenen Datei.
   *
   * @param array<int|string, mixed> $item
   *   Ein html_head-Eintrag: [Element, Schluessel].
   */
  private static function isMatomoScript(array $item): bool {
    if (($item[0]['#tag'] ?? '') !== 'script') {
      return FALSE;
    }
    return ($item[1] ?? '') === 'matomo_tracking_script'
      || str_contains((string) ($item[0]['#value'] ?? ''), 'matomo.js');
  }

}
