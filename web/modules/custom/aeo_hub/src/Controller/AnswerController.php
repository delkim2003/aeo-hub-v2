<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Access\CsrfTokenGenerator;
use Drupal\aeo_hub\Exception\LlmException;
use Drupal\aeo_hub\Service\AiRateLimit;
use Drupal\aeo_hub\Service\AnswerGeneratorInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Controller for Ajax answer generation.
 */
final class AnswerController extends ControllerBase {

  public function __construct(
    private readonly CsrfTokenGenerator $csrfTokenGenerator,
    private readonly AnswerGeneratorInterface $answerGenerator,
    private readonly AiRateLimit $rateLimit,
  ) {
  }

  /**
   * Creates an instance of the controller.
   */
  public static function create(ContainerInterface $container): static {
    $instance = new static(
      $container->get('csrf_token'),
      $container->get('aeo_hub.answer_generator'),
      $container->get('aeo_hub.ai_rate_limit'),
    );
    $instance->setLoggerFactory($container->get('logger.factory'));
    return $instance;
  }

  /**
   * Validates the X-CSRF-Token header from the request.
   */
  private function validateCsrf(Request $request): ?JsonResponse {
    $token = $request->headers->get('X-CSRF-Token', '');
    if (!$this->csrfTokenGenerator->validate($token)) {
      return new JsonResponse(['error' => 'Invalid CSRF token'], 403);
    }
    return NULL;
  }

  /**
   * Liefert die 429-Antwort, wenn das KI-Kontingent verbraucht ist.
   */
  private function checkRateLimit(): ?JsonResponse {
    if ($this->rateLimit->acquire(AiRateLimit::EVENT_ANSWER)) {
      return NULL;
    }
    return new JsonResponse(['error' => (string) AiRateLimit::message()], 429);
  }

  /**
   * Generates an AI answer for a node without saving.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The current request.
   * @param int $node
   *   The node ID.
   *
   * @return \Symfony\Component\HttpFoundation\JsonResponse
   *   JSON response with the answer or an error.
   */
  public function generate(Request $request, int $node): JsonResponse {
    // Route restricted to POST via routing YAML; explicit guard for D11.4 method-check bypass.
    if (!$request->isMethod('POST')) {
      return new JsonResponse(['error' => 'Method not allowed'], 405);
    }
    if ($err = $this->validateCsrf($request)) {
      return $err;
    }
    $nodeEntity = $this->entityTypeManager()->getStorage('node')->load($node);
    if (!$nodeEntity || !$nodeEntity->access('update')) {
      return new JsonResponse(['error' => 'Access denied'], 403);
    }
    $limited = $this->checkRateLimit();
    if ($limited !== NULL) {
      return $limited;
    }
    /** @var \Drupal\node\NodeInterface $nodeEntity */
    try {
      $answer = $this->answerGenerator->generateWithoutSave($nodeEntity);
      return new JsonResponse(['answer' => $answer]);
    }
    catch (\Throwable $e) {
      return $this->buildError($e);
    }
  }

  /**
   * Generates an AI answer from form data (title + body).
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The current request with JSON body {title, body}.
   *
   * @return \Symfony\Component\HttpFoundation\JsonResponse
   *   JSON response with the answer or an error.
   */
  public function generateFromForm(Request $request): JsonResponse {
    // Route restricted to POST via routing YAML; explicit guard for D11.4 method-check bypass.
    if (!$request->isMethod('POST')) {
      return new JsonResponse(['error' => 'Method not allowed'], 405);
    }
    if ($err = $this->validateCsrf($request)) {
      return $err;
    }
    $content = json_decode($request->getContent(), TRUE);
    $title = (string) ($content['title'] ?? '');
    $body = (string) ($content['body'] ?? '');
    $limited = $this->checkRateLimit();
    if ($limited !== NULL) {
      return $limited;
    }

    try {
      $answer = $this->answerGenerator->generateFromData($title, $body);
      return new JsonResponse(['answer' => $answer]);
    }
    catch (\Throwable $e) {
      return $this->buildError($e);
    }
  }

  /**
   * Protokolliert einen Fehler und baut die Meldung fuer das Formular.
   */
  private function buildError(\Throwable $e): JsonResponse {
    $this->getLogger('aeo_hub')->error('Answer generation failed: @message', ['@message' => $e->getMessage()]);
    $code = $e instanceof LlmException ? $e->statusCode : 500;
    $message = match ($code) {
      422 => $this->t('Bitte zuerst Titel oder Text eingeben.'),
      429 => $this->t('Der KI-Dienst ist gerade überlastet. Bitte in einer Minute erneut versuchen.'),
      502 => $this->t('Die KI hat keine brauchbare Antwort geliefert. Bitte erneut versuchen.'),
      default => $this->t('Der KI-Dienst ist nicht erreichbar oder nicht eingerichtet.'),
    };
    return new JsonResponse(['error' => (string) $message], $code);
  }

}
