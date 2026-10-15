<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Controller;

use Drupal\aeo_analytics\Service\ScoreCalculatorInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Access\CsrfTokenGenerator;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 *
 */
final class LiveScoreController extends ControllerBase {

  public function __construct(
    private readonly ScoreCalculatorInterface $scoreCalculator,
    EntityTypeManagerInterface $entityTypeManager,
    private readonly CsrfTokenGenerator $csrfTokenGenerator,
  ) {
    $this->entityTypeManager = $entityTypeManager;
  }

  /**
   *
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('aeo_analytics.score_calculator'),
      $container->get('entity_type.manager'),
      $container->get('csrf_token'),
    );
  }

  /**
   *
   */
  public function analyze(Request $request): JsonResponse {
    // Route restricted to POST via routing YAML; explicit guard for D11.4 method-check bypass.
    if (!$request->isMethod('POST')) {
      return new JsonResponse(['error' => 'Method not allowed'], 405);
    }
    // Flood protection: max 30 requests per minute per client IP.
    $floodId = $request->getClientIp();
    if (!\Drupal::flood()->isAllowed('aeo_live_score', 30, 60, $floodId)) {
      return new JsonResponse(['error' => 'Zu viele Anfragen, bitte kurz warten.'], 429);
    }
    \Drupal::flood()->register('aeo_live_score', 60, $floodId);
    $token = $request->headers->get('X-CSRF-Token', '');
    if (!$this->csrfTokenGenerator->validate($token)) {
      return new JsonResponse(['error' => 'Invalid CSRF token'], 403);
    }

    $data = json_decode($request->getContent(), TRUE);
    if (json_last_error() !== JSON_ERROR_NONE) {
      return new JsonResponse(['error' => 'Ungültiges JSON-Format.'], 400);
    }

    if (!$data || empty($data['title'])) {
      return new JsonResponse(['error' => 'Titel ist erforderlich.'], 400);
    }

    $title = strip_tags($data['title']);
    // Body NICHT strippen — ScoreCalculator braucht HTML-Tags
    // (H2/H3, <a>, <img>) für headings/images/links-Kriterien.
    // Er strippt selbst via getBodyText() für Text-Kriterien.
    $body = (string) ($data['body'] ?? '');
    $answer = strip_tags($data['answer'] ?? '');
    $type = $data['type'] ?? 'blog';

    $node = $this->entityTypeManager->getStorage('node')->create([
      'type' => $type,
      'title' => $title,
    ]);

    /** @var \Drupal\node\NodeInterface $node */
    if (!empty($body) && $node->hasField('body')) {
      $node->set('body', ['value' => $body, 'format' => 'basic_html']);
    }
    if (!empty($answer) && $node->hasField('field_aeo_answer')) {
      $node->set('field_aeo_answer', ['value' => $answer]);
    }

    $result = $this->scoreCalculator->calculateNodeScore($node);

    $checks = $this->buildChecks($result['factors'] ?? []);
    $suggestions = $this->buildSuggestions($checks, $title, $body, $answer);

    $tips = [];
    foreach ($result['factors'] ?? [] as $f) {
      if (!empty($f['tips'])) {
        $tips[] = ['factor' => $f['label'], 'messages' => $f['tips']];
      }
    }

    return new JsonResponse([
      'score' => $result['score'],
      'status' => $result['level'] ?? 'red',
      'checks' => $checks,
      'suggestions' => $suggestions,
      'tips' => $tips,
      'timestamp' => time(),
    ]);
  }

  /**
   * Maps ScoreCalculator factors to check items with pass/fail.
   */
  private function buildChecks(array $factors): array {
    return array_map(function (array $f): array {
      $points = (int) ($f['score'] ?? 0);
      $max = (int) ($f['max'] ?? 1);
      return [
        'label' => $f['label'] ?? $f['name'] ?? '',
        'points' => $points,
        'max' => $max,
        'pass' => ($points / max($max, 1)) >= 0.7,
      ];
    }, $factors);
  }

  /**
   * Builds SEO/GEO suggestions from template fallbacks.
   *
   * Checks each factor that scored below 70 % and returns a matching tip.
   */
  private function buildSuggestions(array $checks, string $title, string $body, string $answer): array {
    $suggestions = [];

    $wordCount = str_word_count(strip_tags($body));
    $titleLen = mb_strlen($title);

    foreach ($checks as $c) {
      if ($c['pass']) {
        continue;
      }

      $label = $c['label'];
      $key = strtolower($label);

      $msg = $this->suggestionFor($key, $title, $wordCount, $titleLen, $answer);
      if ($msg !== NULL) {
        $suggestions[] = ['type' => $label, 'message' => $msg, 'priority' => 'medium'];
        if (count($suggestions) >= 5) {
          break;
        }
      }
    }

    return $suggestions;
  }

  /**
   *
   */
  private function suggestionFor(string $key, string $title, int $wordCount, int $titleLen, string $answer): ?string {
    return match (TRUE) {
      $key === 'aeo answer' && $answer === '' =>
        'Schreib eine klare, direkte Antwort auf die Nutzerfrage in das AEO Answer-Feld. 2–3 Sätze, einfach formuliert. Beispiel: "In diesem Beitrag zeigen wir, wie du …"',

      $key === 'aeo answer' && mb_strlen($answer) < 80 =>
        'Deine AEO Answer ist sehr kurz (' . mb_strlen($answer) . ' Zeichen). Formuliere die Kernaussage in 2–3 prägnanten Sätzen aus.',

      $key === 'json-ld schema' && $titleLen < 15 =>
        sprintf('Dein Titel (%d Zeichen) ist kurz. Mach ihn konkreter wie "%s – So geht\'s richtig".', $titleLen, $title),

      $key === 'json-ld schema' =>
        'Gib dem Beitrag einen aussagekräftigen Titel (15–70 Zeichen) – das bildet die Basis für strukturierte Daten (JSON-LD).',

      $key === 'content length' && $wordCount < 50 =>
        sprintf('Dein Text hat nur %d Wörter. Schreib Details, Erfahrungen und Beispiele – mindestens 500 Zeichen Inhalt.', $wordCount),

      $key === 'content length' =>
        sprintf('Dein Text ist zu kurz (%d Wörter). Erzähle mehr Details, füge Erklärungen und konkrete Beispiele hinzu.', $wordCount),

      default => NULL,
    };
  }

}
