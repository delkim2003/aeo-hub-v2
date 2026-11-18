<?php

declare(strict_types=1);

namespace Drupal\aeo_multihub\Routing;

use Drupal\Core\Routing\RequestContext as CoreRequestContext;

/**
 * Request-Context mit CLI-Fallback auf den Default-Hub.
 *
 * Drush setzt in CLI $_SERVER['HTTP_HOST'] = 'default' (--uri-Default),
 * Symfony's Context-Default ist 'localhost'; ohne Population bleibt der
 * Host leer. Alle drei Werte sind kein echter Host — Cron-/CLI-Mails
 * trugen sonst Links wie http://default/... (bewiesen 18.11.2026,
 * Update-Mail). Web-Requests sind unberuehrt.
 */
final class RequestContext extends CoreRequestContext {

  /**
   * Host des Default-Hubs fuer CLI-Kontexte.
   */
  private const CLI_DEFAULT_HOST = 'www.watercraft-fishing.com';

  /**
   * Prueft, ob der CLI-Fallback greift.
   *
   * @return bool
   *   TRUE wenn CLI-Kontext und der Host kein echter Host ist.
   */
  private function cliFallback(): bool {
    if (PHP_SAPI !== 'cli') {
      return FALSE;
    }
    $host = parent::getHost();
    return ($host === '' || $host === 'default' || $host === 'localhost');
  }

  /**
   * Gibt den Host mit CLI-Fallback zurueck.
   *
   * @return string
   *   Der Host.
   */
  public function getHost(): string {
    return $this->cliFallback() ? self::CLI_DEFAULT_HOST : parent::getHost();
  }

  /**
   * Gibt das Schema mit CLI-Fallback zurueck.
   *
   * @return string
   *   Das Schema.
   */
  public function getScheme(): string {
    return $this->cliFallback() ? 'https' : parent::getScheme();
  }

}
