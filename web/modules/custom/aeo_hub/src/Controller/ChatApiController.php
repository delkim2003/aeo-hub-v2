<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Controller;

use Drupal\aeo_analytics\Service\ChatLoggerServiceInterface;
use Drupal\aeo_hub\Exception\LlmException;
use Drupal\aeo_hub\Service\AeoChatServiceInterface;
use Drupal\aeo_hub\Service\ChatBudgetServiceInterface;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\State\StateInterface;
use Drupal\Core\Access\CsrfTokenGenerator;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Provides the chat API endpoint.
 */
final class ChatApiController extends ControllerBase {

  public function __construct(
    private readonly FloodInterface $flood,
    private readonly AeoChatServiceInterface $aeoChat,
    private readonly ChatBudgetServiceInterface $budget,
    private readonly StateInterface $state,
    private readonly RequestStack $requestStack,
    private readonly CsrfTokenGenerator $csrfToken,
    private readonly ChatLoggerServiceInterface $chatLogger,
  ) {}

  /**
   * Creates a new controller instance.
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('flood'),
      $container->get('aeo_hub.aeo_chat'),
      $container->get('aeo_hub.chat_budget'),
      $container->get('state'),
      $container->get('request_stack'),
      $container->get('csrf_token'),
      $container->get('aeo_analytics.chat_logger'),
    );
  }

  /**
   * CSRF-Schutz fuer EINGELOGGTE Sessions, anon bleibt frei.
   *
   * Der Audit-Fund S-P0.3 betraf externe Formulare gegen eingeloggte Admins.
   * Bei anon-Kunden gibt es kein CSRF-Risiko (keine privilegierte Aktion);
   * zudem scheitert der Drupal-CSRF-Token bei anon + gecachten Seiten (kein
   * Session-Cookie) — Rate-Limit + Budget schuetzen den Chat weiterhin.
   */
  public function csrfOrAnonymousAccess(): AccessResultInterface {
    $account = $this->currentUser();
    if ($account->isAnonymous()) {
      return AccessResult::allowed();
    }
    $token = (string) $this->requestStack->getCurrentRequest()->headers->get('X-CSRF-Token', '');
    if ($token !== '' && $this->csrfToken->validate($token)) {
      return AccessResult::allowed();
    }
    return AccessResult::forbidden();
  }

  /**
   * Records chat consent for the session.
   */
  public function consent(Request $request): JsonResponse {
    // Method-Enforcement: Nur POST erlaubt (Route deklariert _method, aber
    // csrfOrAnonymousAccess gibt für anonyme User allowed() VOR der Method-Prüfung)
    if (!$request->isMethod('POST')) {
      return new JsonResponse(['error' => 'Method not allowed'], 405);
    }
    $request->getSession()->set('aeo_chat_consent', TRUE);
    return new JsonResponse(['status' => 'ok']);
  }

  /**
   * Handles a chat message request.
   */
  public function handle(Request $request): JsonResponse {
    // Method-Enforcement: Nur POST erlaubt. Die Route deklariert zwar
    // _method: POST, aber csrfOrAnonymousAccess() gibt fuer anonyme User
    // allowed() VOR der Method-Pruefung zurueck und _method ist kein echtes
    // Drupal-Access-Requirement -> hier explizit pruefen (wie in consent()).
    if (!$request->isMethod('POST')) {
      return new JsonResponse(['error' => 'Method not allowed'], 405);
    }

    if (!$request->getSession()->get('aeo_chat_consent')) {
      return new JsonResponse(['error' => 'consent_required'], 403);
    }

    $body = json_decode($request->getContent(), TRUE);
    if (!is_array($body)) {
      return new JsonResponse(['error' => 'Invalid JSON body'], 400);
    }
    $question = strip_tags(trim((string) ($body['question'] ?? '')));
    if ($question === '' || mb_strlen($question) > 300) {
      return new JsonResponse(['error' => 'Invalid question'], 400);
    }

    $ip = $request->getClientIp() ?? 'unknown';
    $clientKey = $this->aggregateIpv6($ip);

    // Skip flood control for debug/localhost requests (127.0.0.1, ::1)
    // Prevents debug/test sessions from filling the flood table.
    if (!(PHP_SAPI === 'cli' || $this->isPrivateIp($ip))) {
      $floodKey = 'aeo_chat_' . $clientKey;
      if (!$this->flood->isAllowed($floodKey, 3, 1800)) {
        return new JsonResponse(['error' => 'Too many requests'], 429);
      }
      $this->flood->register($floodKey, 1800);

      $minuteKey = 'aeo_chat_global_minute_' . date('YmdHi');
      $minuteCount = (int) $this->state->get($minuteKey, 0);
      if ($minuteCount > 50) {
        return new JsonResponse(['error' => 'Too many requests'], 429);
      }
      $this->state->set($minuteKey, $minuteCount + 1);
    }

    if (!$this->budget->isAllowed($clientKey)) {
      return new JsonResponse([
        'answer' => 'Das Tageslimit für den Chat ist erreicht. Bitte versuche es morgen wieder.',
        'sources' => [],
      ], 503);
    }

    if ($this->aeoChat->isGreeting($question)) {
      $response = new JsonResponse([
        'answer' => 'Hallo! Ich bin der Watercraft-Berater. 👋 Ich beantworte Fragen rund ums Karpfenangeln, Köder, Montagen, Gewässer und das Watercraft-Sortiment. Womit kann ich dir helfen?',
        'sources' => [],
      ]);
      $response->headers->set('X-Content-Type-Options', 'nosniff');
      return $response;
    }

    if ($this->aeoChat->isCapabilityQuestion($question)) {
      $response = new JsonResponse([
        'answer' => 'Ich bin der Watercraft-Berater und helfe dir bei allem rund ums Karpfenangeln. Ich kann dir z.B. sagen, welche Boilies oder Pellets zu deiner Situation passen (Jahreszeit, Gewässer, Erfahrung), wie du Köder richtig zubereitest (z.B. Tigernüsse), und welche Watercraft-Produkte für deine Strategie am besten geeignet sind. Was möchtest du wissen?',
        'sources' => [],
      ]);
      $response->headers->set('X-Content-Type-Options', 'nosniff');
      return $response;
    }

    $contexts = $this->aeoChat->retrieve($question, 5);

    if (count($contexts) === 0) {
      try {
        $this->chatLogger->log(
          $question,
          'Zu diesem Thema habe ich leider keine Informationen. Versuche eine andere Formulierung.',
          [],
          FALSE,
          0,
        );
      }
      catch (\Throwable $e) {
        \Drupal::logger('aeo_hub')->warning('Chat logging failed (no contexts): @msg', ['@msg' => $e->getMessage()]);
      }
      return new JsonResponse([
        'answer' => 'Zu diesem Thema habe ich leider keine Informationen. Versuche eine andere Formulierung.',
        'sources' => [],
      ]);
    }

    $maxScore = max(array_column($contexts, 'score'));
    if ($maxScore < 3) {
      try {
        $this->chatLogger->log(
          $question,
          'Zu diesem Thema habe ich leider keine Informationen. Versuche eine andere Formulierung.',
          [],
          FALSE,
          0,
        );
      }
      catch (\Throwable $e) {
        \Drupal::logger('aeo_hub')->warning('Chat logging failed (low score): @msg', ['@msg' => $e->getMessage()]);
      }
      return new JsonResponse([
        'answer' => 'Zu diesem Thema habe ich leider keine Informationen. Versuche eine andere Formulierung.',
        'sources' => [],
      ]);
    }

    try {
      $session = $request->getSession();
      $history = $session->get('aeo_chat_history', []);
      if (!is_array($history)) {
        $history = [];
      }
      $history = array_slice($history, -6);

      $result = $this->aeoChat->generateAnswer($question, $contexts, $history);
    }
    catch (LlmException) {
      return new JsonResponse(['error' => 'LLM service unavailable, please try again later.'], 503);
    }
    catch (\Throwable) {
      return new JsonResponse(['error' => 'An internal error occurred.'], 500);
    }

    // M1: Echte Token-Zahl aus der LLM-Response zaehlen; nur bei fehlendem
    // Wert auf die Groessen-Schaetzung der Frage zurueckfallen.
    $tokens = (int) ($result['tokens_used'] ?? 0);
    unset($result['tokens_used']);
    if ($tokens <= 0) {
      $tokens = max(1, (int) (mb_strlen($question) / 4));
    }
    $this->budget->increment($clientKey, $tokens);

    // Fallback/Degradierung erkennen: generateAnswer() liefert 'degraded' => TRUE,
    // wenn der LLM-Call scheiterte und der Auslastungs-Text zurueckfiel. Solche
    // Laeufe duerfen NICHT als answered_ok=1 zaehlen (Analytics-Verfaelschung,
    // siehe Befund 2 / Folgekarte t_4ce738f2).
    $degraded = !empty($result['degraded']);
    unset($result['degraded']);

    try {
      $this->chatLogger->log(
        $question,
        $result['answer'],
        $result['sources'] ?? [],
        !$degraded,
        $tokens,
        'default',
        $degraded,
      );
    }
    catch (\Throwable $e) {
      \Drupal::logger('aeo_hub')->warning('Chat logging failed (answer): @msg', ['@msg' => $e->getMessage()]);
    }

    $history[] = ['role' => 'user', 'content' => $question];
    $history[] = ['role' => 'assistant', 'content' => $result['answer']];
    $history = array_slice($history, -6);
    $request->getSession()->set('aeo_chat_history', $history);

    $response = new JsonResponse($result);
    $response->headers->set('X-Content-Type-Options', 'nosniff');
    return $response;
  }

  /**
   * Aggregates an IPv6 address to its /64 prefix.
   */
  private function aggregateIpv6(string $ip): string {
    if (str_contains($ip, ':')) {
      $parts = explode(':', $ip);
      if (count($parts) >= 4) {
        return $parts[0] . ':' . $parts[1] . ':' . $parts[2] . ':' . $parts[3];
      }
    }
    return $ip;
  }

  /**
   * Check if an IP is private/localhost (debug session detection).
   *
   * Prevents debug/CLI/test sessions from filling the flood table.
   * Same pattern as LlmTracker::isPrivateIp().
   */
  private function isPrivateIp(string $ip): bool {
    if ($ip === '127.0.0.1' || $ip === '::1' || $ip === 'unknown') {
      return TRUE;
    }
    $long = ip2long($ip);
    if ($long === FALSE) {
      return FALSE;
    }
    return ($long >= ip2long('10.0.0.0') && $long <= ip2long('10.255.255.255'))
      || ($long >= ip2long('172.16.0.0') && $long <= ip2long('172.31.255.255'))
      || ($long >= ip2long('192.168.0.0') && $long <= ip2long('192.168.255.255'));
  }

}
