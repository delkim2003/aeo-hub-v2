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
      'max' => 15,
      'weight' => 15,
    ];

    $jsonLdScore = $this->evaluateJsonLd($node);
    $score += $jsonLdScore;
    $factors[] = [
      'name' => 'jsonld',
      'label' => 'JSON-LD Schema',
      'score' => $jsonLdScore,
      'max' => 15,
      'weight' => 15,
    ];

    $titleScore = $this->evaluateTitle($node);
    $score += $titleScore;
    $factors[] = [
      'name' => 'title',
      'label' => 'Titel-Qualität',
      'score' => $titleScore,
      'max' => 12,
      'weight' => 12,
    ];

    $metaScore = $this->evaluateMetaDescription($node);
    $score += $metaScore;
    $factors[] = [
      'name' => 'meta',
      'label' => 'Meta-Description',
      'score' => $metaScore,
      'max' => 10,
      'weight' => 10,
    ];

    $headingsScore = $this->evaluateHeadings($node);
    $score += $headingsScore;
    $factors[] = [
      'name' => 'headings',
      'label' => 'Überschriften-Struktur',
      'score' => $headingsScore,
      'max' => 10,
      'weight' => 10,
    ];

    $contentScore = $this->evaluateContentDepth($node);
    $score += $contentScore;
    $factors[] = [
      'name' => 'content',
      'label' => 'Content-Tiefe',
      'score' => $contentScore,
      'max' => 10,
      'weight' => 10,
    ];

    $keywordScore = $this->evaluateKeywordRelevance($node);
    $score += $keywordScore;
    $factors[] = [
      'name' => 'keyword',
      'label' => 'Keyword-Relevanz',
      'score' => $keywordScore,
      'max' => 8,
      'weight' => 8,
    ];

    $imagesScore = $this->evaluateImages($node);
    $score += $imagesScore;
    $factors[] = [
      'name' => 'images',
      'label' => 'Bilder & Alt',
      'score' => $imagesScore,
      'max' => 7,
      'weight' => 7,
    ];

    $linksScore = $this->evaluateLinks($node);
    $score += $linksScore;
    $factors[] = [
      'name' => 'links',
      'label' => 'Interne Verlinkung',
      'score' => $linksScore,
      'max' => 7,
      'weight' => 7,
    ];

    $structureScore = $this->evaluateStructure($node);
    $score += $structureScore;
    $factors[] = [
      'name' => 'structure',
      'label' => 'Published',
      'score' => $structureScore,
      'max' => 6,
      'weight' => 6,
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
    if (!$node->hasField('field_aeo_answer') || $node->get('field_aeo_answer')->isEmpty()) {
      return 0;
    }
    $answer = trim((string) $node->get('field_aeo_answer')->value);
    $len = mb_strlen($answer);
    if ($len < 50) {
      return 5;
    }
    if ($len <= 300) {
      return 15;
    }
    return 10;
  }

  private function evaluateJsonLd(NodeInterface $node): int {
    $title = $node->getTitle();
    if ($title === NULL || (is_string($title) && trim($title) === '')) {
      return 0;
    }
    try {
      $jsonLd = $this->jsonLdGenerator->generateForNode($node);
      if ($jsonLd !== '') {
        return 15;
      }
    }
    catch (\Throwable) {
    }
    return 0;
  }

  private function evaluateTitle(NodeInterface $node): int {
    $title = $node->getTitle();
    if ($title === NULL || (is_string($title) && trim($title) === '')) {
      return 0;
    }
    $title = trim((string) $title);
    $len = mb_strlen($title);

    if ($len < 30) {
      $base = 4;
    }
    elseif ($len <= 65) {
      $base = 12;
    }
    else {
      $base = 8;
    }

    if (str_ends_with($title, '.') && $base > 0) {
      $base = max(0, $base - 2);
    }

    return $base;
  }

  private function evaluateMetaDescription(NodeInterface $node): int {
    if (!$node->hasField('field_aeo_answer') || $node->get('field_aeo_answer')->isEmpty()) {
      return 0;
    }
    $answer = trim((string) $node->get('field_aeo_answer')->value);
    $len = mb_strlen($answer);
    if ($len < 120) {
      return 5;
    }
    return 10;
  }

  private function evaluateHeadings(NodeInterface $node): int {
    $bodyHtml = $this->getBodyHtml($node);
    if ($bodyHtml === NULL) {
      return 0;
    }

    $h2Count = preg_match_all('/<h2[>\s]/i', $bodyHtml);
    $h3Count = preg_match_all('/<h3[>\s]/i', $bodyHtml);

    $score = 0;
    if ($h2Count >= 2) {
      $score += 6;
    }
    elseif ($h2Count === 1) {
      $score += 3;
    }
    if ($h3Count >= 1) {
      $score += 4;
    }

    return $score;
  }

  private function evaluateContentDepth(NodeInterface $node): int {
    $bodyText = $this->getBodyText($node);
    if ($bodyText === NULL) {
      return 0;
    }
    $wordCount = str_word_count($bodyText);
    if ($wordCount >= 800) {
      return 10;
    }
    if ($wordCount >= 400) {
      return 5;
    }
    return 0;
  }

  private function evaluateKeywordRelevance(NodeInterface $node): int {
    $title = $node->getTitle();
    if ($title === NULL || (is_string($title) && trim($title) === '')) {
      return 0;
    }
    $bodyText = $this->getBodyText($node);
    if ($bodyText === NULL || $bodyText === '') {
      return 0;
    }

    $titleWords = preg_split('/\s+/', trim((string) $title));
    $candidates = array_filter($titleWords, fn(string $w) => mb_strlen($w) > 4);
    usort($candidates, fn(string $a, string $b) => mb_strlen($b) <=> mb_strlen($a));
    $keywords = array_slice($candidates, 0, 3);

    $bodyLower = mb_strtolower($bodyText);
    foreach ($keywords as $kw) {
      if (mb_strpos($bodyLower, mb_strtolower($kw)) !== FALSE) {
        return 8;
      }
    }
    return 0;
  }

  private function evaluateImages(NodeInterface $node): int {
    $bodyHtml = $this->getBodyHtml($node);
    if ($bodyHtml === NULL || $bodyHtml === '') {
      return 0;
    }

    $imgCount = preg_match_all('/<img[^>]*>/i', $bodyHtml, $matches);
    if ($imgCount === 0) {
      return 0;
    }

    $hasAlt = FALSE;
    foreach ($matches[0] as $imgTag) {
      if (preg_match('/\salt\s*=\s*["\'][^"\']+["\']/i', $imgTag)) {
        $hasAlt = TRUE;
        break;
      }
    }

    return $hasAlt ? 7 : 3;
  }

  private function evaluateLinks(NodeInterface $node): int {
    $internalCount = 0;

    $bodyHtml = $this->getBodyHtml($node);
    if ($bodyHtml !== NULL) {
      $linkCount = preg_match_all('/<a\s[^>]*href\s*=\s*["\']([^"\']*)["\'][^>]*>/i', $bodyHtml, $matches);
      if ($linkCount > 0) {
        foreach ($matches[1] as $href) {
          if (str_starts_with($href, '/de/') || str_starts_with($href, '/') && !str_starts_with($href, '//')) {
            $internalCount++;
          }
        }
      }
    }

    // field_faq_reference existiert nicht mehr (FAQ-Umbau auf Inline-Paragraphs, 5.25b).
    // Der alte Check war toter Code — hasField() lieferte immer false.

    if ($internalCount >= 2) {
      return 7;
    }
    if ($internalCount === 1) {
      return 4;
    }
    return 0;
  }

  private function evaluateStructure(NodeInterface $node): int {
    if ($node->isNew()) {
      return 0;
    }
    return $node->isPublished() ? 6 : 0;
  }

  private function getBodyHtml(NodeInterface $node): ?string {
    if (!$node->hasField('body') || $node->get('body')->isEmpty()) {
      return NULL;
    }
    $bodyValue = $node->get('body')->getValue();
    return (string) ($bodyValue[0]['value'] ?? '');
  }

  private function getBodyText(NodeInterface $node): ?string {
    $html = $this->getBodyHtml($node);
    if ($html === NULL || $html === '') {
      return NULL;
    }
    return strip_tags($html);
  }

}