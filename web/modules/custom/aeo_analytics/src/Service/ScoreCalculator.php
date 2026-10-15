<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Service;

use Drupal\aeo_hub\Service\JsonLdGeneratorInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\node\NodeInterface;

/**
 *
 */
final class ScoreCalculator implements ScoreCalculatorInterface {

  public function __construct(
    private readonly JsonLdGeneratorInterface $jsonLdGenerator,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   *
   */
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
      'tips' => $this->buildTips('answer_first', $answerScore, 15),
    ];

    $jsonLdScore = $this->evaluateJsonLd($node);
    $score += $jsonLdScore;
    $factors[] = [
      'name' => 'jsonld',
      'label' => 'JSON-LD Schema',
      'score' => $jsonLdScore,
      'max' => 15,
      'weight' => 15,
      'tips' => $this->buildTips('jsonld', $jsonLdScore, 15),
    ];

    $titleScore = $this->evaluateTitle($node);
    $score += $titleScore;
    $factors[] = [
      'name' => 'title',
      'label' => 'Titel-Qualität',
      'score' => $titleScore,
      'max' => 12,
      'weight' => 12,
      'tips' => $this->buildTips('title', $titleScore, 12),
    ];

    $metaScore = $this->evaluateMetaDescription($node);
    $score += $metaScore;
    $factors[] = [
      'name' => 'meta',
      'label' => 'Meta-Description',
      'score' => $metaScore,
      'max' => 10,
      'weight' => 10,
      'tips' => $this->buildTips('meta', $metaScore, 10),
    ];

    $headingsScore = $this->evaluateHeadings($node);
    $score += $headingsScore;
    $factors[] = [
      'name' => 'headings',
      'label' => 'Überschriften-Struktur',
      'score' => $headingsScore,
      'max' => 10,
      'weight' => 10,
      'tips' => $this->buildTips('headings', $headingsScore, 10),
    ];

    $contentScore = $this->evaluateContentDepth($node);
    $score += $contentScore;
    $factors[] = [
      'name' => 'content',
      'label' => 'Content-Tiefe',
      'score' => $contentScore,
      'max' => 10,
      'weight' => 10,
      'tips' => $this->buildTips('content', $contentScore, 10),
    ];

    $keywordScore = $this->evaluateKeywordRelevance($node);
    $score += $keywordScore;
    $factors[] = [
      'name' => 'keyword',
      'label' => 'Keyword-Relevanz',
      'score' => $keywordScore,
      'max' => 8,
      'weight' => 8,
      'tips' => $this->buildTips('keyword', $keywordScore, 8),
    ];

    $imagesScore = $this->evaluateImages($node);
    $score += $imagesScore;
    $factors[] = [
      'name' => 'images',
      'label' => 'Bilder & Alt',
      'score' => $imagesScore,
      'max' => 7,
      'weight' => 7,
      'tips' => $this->buildTips('images', $imagesScore, 7),
    ];

    $linksScore = $this->evaluateLinks($node);
    $score += $linksScore;
    $factors[] = [
      'name' => 'links',
      'label' => 'Interne Verlinkung',
      'score' => $linksScore,
      'max' => 7,
      'weight' => 7,
      'tips' => $this->buildTips('links', $linksScore, 7),
    ];

    $tagsScore = $this->evaluateTags($node);
    $score += $tagsScore;
    $factors[] = [
      'name' => 'Tags',
      'label' => 'Tags',
      'score' => $tagsScore,
      'max' => 8,
      'weight' => 8,
      'tips' => $tagsScore > 0 ? [] : ['Mindestens ein thematisches Tag vergeben'],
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

  /**
   *
   */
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

  /**
   *
   */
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
    catch (\Throwable $e) {
      \Drupal::logger('aeo_analytics')->warning('JSON-LD generation failed: @msg', ['@msg' => $e->getMessage()]);
    }
    return 0;
  }

  /**
   *
   */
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

  /**
   *
   */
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

  /**
   *
   */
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

  /**
   *
   */
  private function evaluateContentDepth(NodeInterface $node): int {
    $bodyHtml = $this->getBodyHtml($node);
    if ($bodyHtml === NULL) {
      return 0;
    }
    $bodyText = strip_tags($bodyHtml);
    $wordCount = str_word_count($bodyText);
    $score = 0;

    if ($wordCount >= 1000) {
      $score += 4;
    }
    elseif ($wordCount >= 600) {
      $score += 2;
    }

    $pCount = preg_match_all('/<p[>\s]/i', $bodyHtml);
    if ($pCount >= 4) {
      $score += 2;
    }
    elseif ($pCount >= 2) {
      $score += 1;
    }

    $listCount = preg_match_all('/<(ul|ol)[>\s]/i', $bodyHtml);
    if ($listCount >= 1) {
      $score += 2;
    }

    $boldCount = preg_match_all('/<(strong|b)[>\s]/i', $bodyHtml);
    if ($boldCount >= 2) {
      $score += 1;
    }

    if (preg_match('/<p[>\s][^>]*>(.{80,})<\/p>/is', $bodyHtml)) {
      $score += 1;
    }

    return $score;
  }

  /**
   *
   */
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

  /**
   *
   */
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

  /**
   *
   */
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

  /**
   *
   */
  private function buildTips(string $name, int $score, int $max): array {
    return match (TRUE) {
      $name === 'answer_first' && $score === 0 => [
        '⚠️ Das AEO Answer-Feld ist leer. Trage eine prägnante Antwort ein (50–300 Zeichen), die die Hauptfrage direkt beantwortet. Dies ist der wichtigste Faktor für die Sichtbarkeit in KI-Antworten wie ChatGPT, Perplexity und Google AI Overviews.',
      ],
      $name === 'answer_first' && $score < 8 => [
        '📝 Deine AEO Answer ist zu kurz (unter 50 Zeichen). Erweitere sie auf 2–3 vollständige Sätze, die die Kernfrage des Beitrags direkt beantworten. KI-Modelle bevorzugen Antworten, die eigenständig verständlich sind.',
      ],
      $name === 'answer_first' && $score === 15 => [
        '✅ Perfekt! Deine AEO Answer hat die optimale Länge (50–300 Zeichen) und liefert KI-Assistenten eine klare, eigenständige Antwort.',
      ],

      $name === 'jsonld' && $score === 0 => [
        '⚠️ Kein JSON-LD Schema vorhanden. Strukturierte Daten sind essenziell für Rich Results in Google und helfen KI-Assistenten, deinen Beitrag korrekt zu interpretieren. Stelle sicher, dass der Beitrag einen aussagekräftigen Titel hat und der JSON-LD Generator aktiv ist.',
      ],
      $name === 'jsonld' && $score === 15 => [
        '✅ JSON-LD Schema erfolgreich generiert — dein Beitrag ist optimal für Rich Results und KI-Assistenten strukturiert.',
      ],

      $name === 'title' && $score === 0 => [
        '⚠️ Dein Beitrag hat keinen Titel. Vergib einen aussagekräftigen SEO-Titel mit 30–65 Zeichen, der das Hauptkeyword enthält und Neugier weckt.',
      ],
      $name === 'title' && $score < 6 => [
        '📝 Dein Titel ist zu kurz (unter 30 Zeichen) oder endet mit einem Punkt. Optimal: 30–65 Zeichen, kein Punkt am Ende, Hauptkeyword möglichst am Anfang.',
      ],
      $name === 'title' && $score === 12 => [
        '✅ Dein Titel hat die optimale Länge (30–65 Zeichen) und ist suchmaschinenfreundlich formatiert.',
      ],

      $name === 'meta' && $score === 0 => [
        '⚠️ Das AEO Answer-Feld ist leer — es dient gleichzeitig als Meta-Description. Trage einen beschreibenden Text mit mindestens 120 Zeichen ein. Eine gute Meta-Description verbessert die Klickrate (CTR) in Google und dient KI-Assistenten als Zusammenfassung.',
      ],
      $name === 'meta' && $score === 10 => [
        '✅ Deine Meta-Description hat die optimale Länge und wurde aus deiner AEO Answer abgeleitet.',
      ],

      $name === 'headings' && $score === 0 => [
        '⚠️ Kein Body-Text vorhanden. Füge Inhalte mit einer klaren Überschriftenstruktur hinzu: mindestens 2 H2-Überschriften für Hauptabschnitte und 1 H3 für Unterpunkte.',
      ],
      $name === 'headings' && $score < 5 => [
        '📝 Deine Überschriftenstruktur ist unzureichend. Verwende mindestens 2 H2-Überschriften für Hauptabschnitte und mindestens 1 H3 für Unterpunkte. Überschriften gliedern deinen Text, verbessern die Lesbarkeit und erhöhen die Chance auf Featured Snippets.',
      ],
      $name === 'headings' && $score === 10 => [
        '✅ Perfekte Überschriftenstruktur: 2+ H2-Überschriften mit H3-Unterpunkten.',
      ],

      $name === 'content' && $score === 0 => [
        '⚠️ Dein Text hat weniger als 400 Wörter. Ein guter Blog-Beitrag im AEO-Kontext sollte mindestens 800–1.000 Wörter umfassen, um als umfassende Ressource zu gelten.',
      ],
      $name === 'content' && $score < 5 => [
        '📝 Dein Text hat 400–799 Wörter — das ist ein guter Anfang, aber erweitere auf mindestens 800 Wörter. Füge konkrete Beispiele, Daten und Erklärungen hinzu.',
      ],
      $name === 'content' && $score === 10 => [
        '✅ Dein Beitrag hat mit 800+ Wörtern eine sehr gute Content-Tiefe.',
      ],

      $name === 'keyword' && $score === 0 => [
        '⚠️ Kein Titel-Keyword im Body-Text gefunden. Verwende die wichtigsten Begriffe aus deinem Titel auch mehrfach im Fließtext.',
      ],
      $name === 'keyword' && $score === 8 => [
        '✅ Keyword-Relevanz gegeben: Wichtige Begriffe aus deinem Titel erscheinen auch im Body-Text.',
      ],

      $name === 'images' && $score === 0 => [
        '⚠️ Keine Bilder im Beitrag. Füge mindestens ein relevantes Bild mit Alt-Text ein. Alt-Texte verbessern die Barrierefreiheit, das Google-Bildersuche-Ranking und helfen KI-Modellen, den Bildinhalt zu verstehen.',
      ],
      $name === 'images' && $score === 3 => [
        '📝 Deine Bilder haben keine Alt-Texte. Ergänze für jedes Bild einen beschreibenden Alternativtext (5–10 Wörter).',
      ],
      $name === 'images' && $score === 7 => [
        '✅ Alle Bilder haben Alt-Texte — optimal für SEO, Barrierefreiheit und KI-Verständnis.',
      ],

      $name === 'links' && $score === 0 => [
        '⚠️ Keine internen Links vorhanden. Verlinke mindestens 2 thematisch verwandte Beiträge deiner Website.',
      ],
      $name === 'links' && $score === 4 => [
        '📝 Nur ein interner Link gefunden. Füge mindestens einen weiteren Link zu einem thematisch verwandten Beitrag hinzu.',
      ],
      $name === 'links' && $score === 7 => [
        '✅ Mehrere interne Links vorhanden — deine Seitenarchitektur profitiert von einer starken internen Vernetzung.',
      ],

      default => [],
    };
  }

  /**
   *
   */
  private function getBodyHtml(NodeInterface $node): ?string {
    if (!$node->hasField('body') || $node->get('body')->isEmpty()) {
      return NULL;
    }
    $bodyValue = $node->get('body')->getValue();
    return (string) ($bodyValue[0]['value'] ?? '');
  }

  /**
   *
   */
  private function getBodyText(NodeInterface $node): ?string {
    $html = $this->getBodyHtml($node);
    if ($html === NULL || $html === '') {
      return NULL;
    }
    return strip_tags($html);
  }

  /**
   *
   */
  private function evaluateTags(NodeInterface $node): int {
    if (!$node->hasField('field_tags') || $node->get('field_tags')->isEmpty()) {
      return 0;
    }
    return 8;
  }

}
