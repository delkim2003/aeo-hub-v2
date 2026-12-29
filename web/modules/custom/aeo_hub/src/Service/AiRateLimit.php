<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Flood-Schutz und Laengenlimits fuer alle Endpunkte, die das LLM aufrufen.
 */
class AiRateLimit {

  /**
   * Hoechstzahl der Anfragen je Endpunkt und Nutzer im Zeitfenster.
   */
  public const int LIMIT = 10;

  /**
   * Zeitfenster in Sekunden.
   */
  public const int WINDOW = 3600;

  /**
   * Maximale Zeichenzahl je Eingabefeld vor dem LLM-Aufruf.
   */
  public const int MAX_INPUT_LENGTH = 2000;

  /**
   * Maximale Zeichenzahl beim Korrekturlesen.
   *
   * Hoeher als MAX_INPUT_LENGTH: geprueft werden ganze Artikel.
   */
  public const int MAX_PROOFREAD_LENGTH = 20000;

  public const string EVENT_RECHECK = 'aeo_hub_ai_recheck';
  public const string EVENT_ANSWER = 'aeo_hub_ai_answer';
  public const string EVENT_CHAT_TEST = 'aeo_hub_ai_chat_test';
  public const string EVENT_LIVE_SCORE = 'aeo_hub_ai_live_score';
  public const string EVENT_BUSINESS_REPORT = 'aeo_hub_ai_business_report';
  public const string EVENT_REPORT_PDF = 'aeo_hub_ai_report_pdf';
  public const string EVENT_SOV_RUN = 'aeo_hub_ai_sov_run';

  public function __construct(
    private readonly FloodInterface $flood,
    private readonly AccountProxyInterface $currentUser,
    private readonly RequestStack $requestStack,
  ) {}

  /**
   * Verbucht eine Anfrage, sofern das Kontingent noch reicht.
   *
   * @param string $event
   *   Eine der EVENT_-Konstanten.
   *
   * @return bool
   *   FALSE, wenn das Limit erreicht ist.
   */
  public function acquire(string $event): bool {
    $identifier = $this->identifier();
    if (!$this->flood->isAllowed($event, self::LIMIT, self::WINDOW, $identifier)) {
      return FALSE;
    }
    $this->flood->register($event, self::WINDOW, $identifier);
    return TRUE;
  }

  /**
   * Kennung: Benutzerkonto, bei anonymen Anfragen die IP-Adresse.
   */
  public function identifier(): string {
    if ($this->currentUser->isAuthenticated()) {
      return 'uid:' . $this->currentUser->id();
    }
    return 'ip:' . ($this->requestStack->getCurrentRequest()?->getClientIp() ?? 'unknown');
  }

  /**
   * Die Meldung bei erreichtem Limit.
   */
  public static function message(): TranslatableMarkup {
    return new TranslatableMarkup('Zu viele KI-Anfragen: Höchstens @limit pro Stunde. Bitte später erneut versuchen.', ['@limit' => self::LIMIT]);
  }

}
