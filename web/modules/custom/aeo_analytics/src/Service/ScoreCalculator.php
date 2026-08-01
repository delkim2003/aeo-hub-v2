<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Service;

use Drupal\aeo_hub\Service\JsonLdGeneratorInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\node\NodeInterface;

final class ScoreCalculator implements ScoreCalculatorInterface {

  public function __construct(
    private readonly JsonLdGeneratorInterface $jsonLdGenerator,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  public function calculateNodeScore(NodeInterface $node): array {
    $score = 0;
    $factors = [];

    $answerScore = $this->evaluateAnswerFirst($node);
    $score += $answerScore;
    $factors[] = [
      'name' => 'answer_first',
      'label' => 'AEO Answer',
      'score' => $answerScore,
      'max' => 30,
      'weight' => 30,
    ];

    $jsonLdScore = $this->evaluateJsonLd($node);
    $score += $jsonLdScore;
    $factors[] = [
      'name' => 'jsonld',
      'label' => 'JSON-LD Schema',
      'score' => $jsonLdScore,
      'max' => 25,
      'weight' => 25,
    ];

    $metaScore = $this->evaluateMeta($node);
    $score += $metaScore;
    $factors[] = [
      'name' => 'meta',
      'label' => 'Content Length',
      'score' => $metaScore,
      'max' => 25,
      'weight' => 25,
    ];

    $structureScore = $this->evaluateStructure($node);
    $score += $structureScore;
    $factors[] = [
      'name' => 'structure',
      'label' => 'Published',
      'score' => $structureScore,
      'max' => 20,
      'weight' => 20,
    ];

    $config = $this->configFactory->get('aeo_hub.settings');
    $greenThreshold = (int) ($config->get('score_threshold_green') ?? 70);
    $yellowThreshold = (int) ($config->get('score_threshold_yellow') ?? 40);
    $level = $score >= $greenThreshold ? 'green' : ($score >= $yellowThreshold ? 'yellow' : 'red');

    return [
      'score' => $score,
      'level' => $level,
      'factors' => $factors,
    ];
  }

  private function evaluateAnswerFirst(NodeInterface $node): int {
    if ($node->hasField('field_aeo_answer') && !$node->get('field_aeo_answer')->isEmpty()) {
      return 30;
    }
    return 0;
  }

  private function evaluateJsonLd(NodeInterface $node): int {
    $title = $node->getTitle();
    if (empty($title) || (is_string($title) && trim($title) === '')) {
      return 0;
    }
    try {
      $jsonLd = $this->jsonLdGenerator->generateForNode($node);
      if ($jsonLd !== '') {
        return 25;
      }
    }
    catch (\Throwable) {
    }
    return 0;
  }

  private function evaluateMeta(NodeInterface $node): int {
    if ($node->hasField('body') && !$node->get('body')->isEmpty()) {
      $bodyValue = $node->get('body')->getValue();
      $bodyText = strip_tags($bodyValue[0]['value'] ?? '');
      if (mb_strlen($bodyText) > 500) {
        return 25;
      }
    }
    return 0;
  }

  private function evaluateStructure(NodeInterface $node): int {
    if ($node->isNew()) {
      return 0;
    }
    return $node->isPublished() ? 20 : 0;
  }

}