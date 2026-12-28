<?php

declare(strict_types=1);

namespace Drupal\aeo_teamer_data\Controller;

use Drupal\aeo_teamer_data\TeamerDataStore;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Flood\FloodInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Empfaenger fuer das statische Teamer-Anmeldeformular.
 *
 * Ersetzt die zuvor statische submit.php. Die Logik ist 1:1 uebernommen.
 */
final class TeamerSubmitController extends ControllerBase {

  /**
   * Constructs a TeamerSubmitController.
   *
   * @param \Drupal\aeo_teamer_data\TeamerDataStore $store
   *   Der Teamer-Daten-Store.
   * @param \Drupal\Core\Flood\FloodInterface $flood
   *   Der Flood-Dienst fuer das Rate-Limit.
   */
  public function __construct(
    private readonly TeamerDataStore $store,
    private readonly FloodInterface $flood,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('aeo_teamer_data.store'),
      $container->get('flood'),
    );
  }

  /**
   * Nimmt einen Formular-POST entgegen und speichert gueltige Eintraege.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   Die eingehende Anfrage.
   *
   * @return \Symfony\Component\HttpFoundation\Response
   *   Redirect auf die Danke-Seite oder eine 400-Fehlerseite.
   */
  public function submit(Request $request): Response {
    $contentType = (string) $request->server->get('CONTENT_TYPE', '');
    if (stripos($contentType, 'application/x-www-form-urlencoded') === FALSE) {
      return $this->errorResponse(
        'Ungültiger Anfrage-Typ. Bitte sende das Formular erneut ab.'
      );
    }

    if ($request->cookies->get('teamer_form', '') !== '1') {
      return $this->errorResponse(
        'Deine Sitzung konnte nicht bestätigt werden. Bitte stelle sicher, dass JavaScript aktiviert ist, lade die Seite neu und sende das Formular erneut.'
      );
    }

    $name = $this->stringParam($request, 'name');
    $email = $this->stringParam($request, 'email');
    $consent = $request->request->get('consent') === '1';
    $honeypot = $this->stringParam($request, 'website');

    // Honeypot gefuellt: stiller Erfolg fuer Bots, nichts speichern.
    if ($honeypot !== '') {
      return new RedirectResponse('/teamer-anmeldung/danke.html', 303);
    }

    $nameLength = function_exists('mb_strlen')
      ? mb_strlen($name, 'UTF-8')
      : strlen($name);
    if ($nameLength < 2 || $nameLength > 100) {
      return $this->errorResponse(
        'Bitte gib einen Namen mit 2 bis 100 Zeichen an.'
      );
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
      return $this->errorResponse(
        'Bitte gib eine gültige E-Mail-Adresse an.'
      );
    }

    if (!$consent) {
      return $this->errorResponse(
        'Bitte bestätige die Einwilligung zur Verarbeitung deiner Angaben.'
      );
    }

    // Rate-Limit wie FeedbackForm: 5 Anmeldungen pro Stunde und Client.
    if (!$this->flood->isAllowed('aeo_teamer_submit', 5, 3600)) {
      return $this->errorResponse(
        'Zu viele Versuche. Bitte versuche es spaeter noch einmal.',
        429
      );
    }

    $now = new \DateTimeImmutable('now', new \DateTimeZone('Europe/Vienna'));

    $entry = [
      'zeit' => $now->format(\DateTimeInterface::ATOM),
      'name' => $name,
      'email' => $email,
    ];

    try {
      $this->store->appendEntry($entry);
    }
    catch (\RuntimeException $e) {
      \Drupal::logger('aeo_teamer_data')->error(
        'Teamer-Anmeldung konnte nicht gespeichert werden: @message',
        ['@message' => $e->getMessage()]
      );
      return $this->errorResponse(
        'Interner Fehler beim Speichern deiner Daten. Bitte versuche es später erneut.'
      );
    }

    $this->flood->register('aeo_teamer_submit', 3600);
    $this->sendAdminNotification($name, $email);

    return new RedirectResponse('/teamer-anmeldung/danke.html', 303);
  }

  /**
   * Versendet eine Admin-Benachrichtigung ueber eine neue Anmeldung.
   *
   * @param string $name
   *   Name des Anmelders.
   * @param string $email
   *   E-Mail-Adresse des Anmelders.
   */
  private function sendAdminNotification(string $name, string $email): void {
    $to = (string) \Drupal::config('system.site')->get('mail');
    if ($to === '') {
      return;
    }

    $langcode = \Drupal::languageManager()->getCurrentLanguage()->getId();
    try {
      \Drupal::service('plugin.manager.mail')->mail(
        'aeo_teamer_data',
        'new_registration',
        $to,
        $langcode,
        ['name' => $name, 'email' => $email]
      );
    }
    catch (\Throwable $e) {
      \Drupal::logger('aeo_teamer_data')->error(
        'Admin-Mail fuer neue Teamer-Anmeldung konnte nicht gesendet werden: @message',
        ['@message' => $e->getMessage()]
      );
    }
  }

  /**
   * Baut die 400-Fehlerseite analog zu teamer_error() in submit.php.
   *
   * @param string $message
   *   Fehlermeldung fuer den Nutzer.
   * @param int $status
   *   HTTP-Statuscode.
   *
   * @return \Symfony\Component\HttpFoundation\Response
   *   Fehlerseite mit dem Statuscode.
   */
  private function errorResponse(string $message, int $status = 400): Response {
    $safeMessage = htmlspecialchars(
      $message,
      ENT_QUOTES | ENT_SUBSTITUTE,
      'UTF-8'
    );

    $html = '<!DOCTYPE html>' . "\n"
      . '<html lang="de">' . "\n"
      . '<head>' . "\n"
      . '<meta charset="utf-8">' . "\n"
      . '<meta name="viewport" content="width=device-width, initial-scale=1">' . "\n"
      . '<meta name="robots" content="noindex, nofollow">' . "\n"
      . '<title>Fehler - Watercraft Teamer-Programm</title>' . "\n"
      . '<style>'
      . 'body{margin:0;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;background:#f2f3f5;color:#1f2a24;line-height:1.6;}'
      . 'header{background:#0b3d2e;color:#fff;padding:2rem 1.25rem;}'
      . 'header .inner{max-width:720px;margin:0 auto;}'
      . 'header h1{margin:0;font-size:1.6rem;}'
      . 'main{max-width:720px;margin:2rem auto;padding:0 1.25rem;}'
      . '.card{background:#fff;border-radius:14px;padding:1.75rem 1.5rem;box-shadow:0 6px 24px rgba(11,61,46,.08);}'
      . 'a.btn{display:inline-block;margin-top:1.2rem;padding:.75rem 1.6rem;background:#c9a227;color:#1f2a24;font-weight:700;text-decoration:none;border-radius:999px;}'
      . 'footer{background:#0b3d2e;color:#d6e4dd;padding:1.5rem 1.25rem;margin-top:2.5rem;}'
      . 'footer .inner{max-width:720px;margin:0 auto;font-size:.9rem;}'
      . 'footer a{color:#f0d786;}'
      . '</style>' . "\n"
      . '</head>' . "\n"
      . '<body>' . "\n"
      . '<header><div class="inner"><h1>Watercraft Teamer-Programm</h1></div></header>' . "\n"
      . '<main><div class="card">' . "\n"
      . '<h2>Deine Daten konnten nicht gesendet werden</h2>' . "\n"
      . '<p>' . $safeMessage . '</p>' . "\n"
      . '<a class="btn" href="/teamer-anmeldung/">Zurück zum Formular</a>' . "\n"
      . '</div></main>' . "\n"
      . '<footer><div class="inner">'
      . '<a href="https://www.watercraft-fishing.com/impressum" target="_blank" rel="noopener">Impressum</a>'
      . ' &nbsp;·&nbsp; '
      . '<a href="https://www.watercraft-fishing.com/datenschutz" target="_blank" rel="noopener">Datenschutz</a>'
      . '</div></footer>' . "\n"
      . '</body>' . "\n"
      . '</html>' . "\n";

    return new Response($html, $status, [
      'Content-Type' => 'text/html; charset=utf-8',
    ]);
  }

  /**
   * Liest einen POST-Parameter als getrimmten String.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   Die Anfrage.
   * @param string $key
   *   Parameter-Schluessel.
   *
   * @return string
   *   Getrimmter Wert oder leerer String.
   */
  private function stringParam(Request $request, string $key): string {
    $value = $request->request->get($key);
    return is_string($value) ? trim($value) : '';
  }

}
