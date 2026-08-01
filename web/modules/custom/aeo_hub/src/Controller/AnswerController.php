<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Controller;

use Drupal\Core\Controller\ControllerBase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Controller for Ajax answer generation.
 */
final class AnswerController extends ControllerBase {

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
    $nodeEntity = $this->entityTypeManager()->getStorage('node')->load($node);
    if (!$nodeEntity || !$nodeEntity->access('update')) {
      return new JsonResponse(['error' => 'Access denied'], 403);
    }
    try {
      $generator = \Drupal::service('aeo_hub.answer_generator');
      $answer = $generator->generateWithoutSave($nodeEntity);
      return new JsonResponse(['answer' => $answer]);
    }
    catch (\Exception $e) {
      return new JsonResponse(['error' => $e->getMessage()], 500);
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
    $content = json_decode($request->getContent(), TRUE);
    $title = (string) ($content['title'] ?? '');
    $body = (string) ($content['body'] ?? '');

    try {
      $generator = \Drupal::service('aeo_hub.answer_generator');
      $answer = $generator->generateFromData($title, $body);
      return new JsonResponse(['answer' => $answer]);
    }
    catch (\Exception $e) {
      return new JsonResponse(['error' => $e->getMessage()], 500);
    }
  }

}