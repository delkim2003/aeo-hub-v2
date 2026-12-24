<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Component\Utility\UrlHelper;
use Symfony\Component\HttpFoundation\RequestStack;
use Drupal\node\NodeInterface;

/**
 * Berechnet den AEO-Score für einen Node.
 */
final class ScoreCalculator implements ScoreCalculatorInterface {

  /**
   * Constructs a ScoreCalculator.
   */
  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly RequestStack $requestStack,
  ) {}

  /**
   * Body-Parse-Cache: ein Durchlauf je Pattern pro calculateNodeScore().
   *
   * @var array{raw: string, plain: string, h2_full: array<int, array{0: string, 1: int}>,
   *   h2_inner: array<int, string>, h3_count: int, p_count: int, list_count: int,
   *   table_count: int, hrefs: array<int, string>, imgs: array<int, string>}|null
   */
  private ?array $bodyParse = NULL;

  /**
   * Parst den Body genau einmal und cached die Teile fuer alle Faktoren.
   *
   * Vorher hat jeder Faktor selbst geparst (bis zu 10 Regex-Durchlaeufe
   * ueber denselben 50-KB-String je Score-Berechnung).
   *
   * @param string $bodyHtml
   *   Das rohe Body-HTML.
   *
   * @return array{raw: string, plain: string, h2_full: array<int, array{0: string, 1: int}>,
   *   h2_inner: array<int, string>, h3_count: int, p_count: int, list_count: int,
   *   table_count: int, hrefs: array<int, string>, imgs: array<int, string>}
   *   Die geparsten Bestandteile.
   */
  private function parseBody(string $bodyHtml): array {
    if ($this->bodyParse !== NULL && $this->bodyParse['raw'] === $bodyHtml) {
      return $this->bodyParse;
    }
    preg_match_all('/<h2[^>]*>(.*?)<\/h2>/is', $bodyHtml, $h2, PREG_OFFSET_CAPTURE);
    preg_match_all('/<h3[^>]*>(.*?)<\/h3>/is', $bodyHtml, $h3);
    preg_match_all('/<p[^>]*>.*?<\/p>/is', $bodyHtml, $p);
    preg_match_all('/<(ul|ol)[^>]*>.*?<\/\1>/is', $bodyHtml, $lists);
    preg_match_all('/<table[^>]*>.*?<\/table>/is', $bodyHtml, $tables);
    preg_match_all('/<a\s[^>]*href\s*=\s*["\']([^"\']+)["\'][^>]*>/is', $bodyHtml, $a);
    preg_match_all('/<img[^>]*>/is', $bodyHtml, $imgTags);

    $h2Full = [];
    $h2Inner = [];
    foreach ($h2[0] as $i => $m) {
      $h2Full[] = [(string) $m[0], (int) $m[1]];
      $h2Inner[] = (string) $h2[1][$i][0];
    }
    $hrefs = [];
    foreach ($a[1] as $href) {
      $hrefs[] = (string) $href;
    }
    $imgs = [];
    foreach ($imgTags[0] as $img) {
      $imgs[] = (string) $img;
    }

    $this->bodyParse = [
      'raw' => $bodyHtml,
      // Entities dekodieren (&nbsp; etc.): CKEditor erzeugt Blindtext-Paragraphen
      // aus Entities, die strip_tags ueberleben und sonst als Antwort/Woerter
      // gezaehlt werden (Re-Audit 24.12.2026). U+00A0 -> normales Leerzeichen,
      // damit \S+ und trim korrekt zaehlen.
      'plain' => trim(str_replace("\xC2\xA0", ' ', html_entity_decode(strip_tags($bodyHtml), ENT_QUOTES | ENT_HTML5, 'UTF-8'))),
      'h2_full' => $h2Full,
      'h2_inner' => $h2Inner,
      'h3_count' => count($h3[1]),
      'p_count' => count($p[0]),
      'list_count' => count($lists[0]),
      'table_count' => count($tables[0]),
      'hrefs' => $hrefs,
      'imgs' => $imgs,
    ];
    return $this->bodyParse;
  }

  /**
   * Berechnet den AEO-Score für den übergebenen Node.
   *
   * @return array
   *   Assoc: score (int), level (string), factors (array).
   */
  public function calculateNodeScore(NodeInterface $node): array {
    $bodyHtml = $this->getBodyHtml($node);
    $aeoAnswer = $this->getAeoAnswer($node);

    $factors = [];
    $factors[] = $this->factorAnswer($aeoAnswer);
    $factors[] = $this->factorFaq($node);
    $factors[] = $this->factorHeadings($bodyHtml);
    $factors[] = $this->factorContent($bodyHtml);
    $factors[] = $this->factorAnswerSections($bodyHtml);
    $factors[] = $this->factorKeyword($node, $bodyHtml, $aeoAnswer);
    $factors[] = $this->factorTitle($node);
    $factors[] = $this->factorLinks($bodyHtml);
    $factors[] = $this->factorTitleImage($node);
    $factors[] = $this->factorImages($bodyHtml);
    $factors[] = $this->factorTags($node);
    $factors[] = $this->factorProducts($node);

    $total = 0;
    foreach ($factors as $i => $f) {
      // Sicherheitsdeckel: kein Faktor darf sein angezeigtes Max
      // uebersteigen (sonst kann die 100er-Skala brechen).
      $factors[$i]['score'] = min((int) $f['score'], (int) $f['max']);
      $total += $factors[$i]['score'];
    }

    $config = $this->configFactory->get('aeo_hub.settings');
    $green = $config->get('score_threshold_green');
    $yellow = $config->get('score_threshold_yellow');
    if ($green === NULL) {
      $green = 70;
    }
    if ($yellow === NULL) {
      $yellow = 40;
    }

    if ($total >= $green) {
      $level = 'green';
    }
    elseif ($total >= $yellow) {
      $level = 'yellow';
    }
    else {
      $level = 'red';
    }

    return [
      'score' => (int) $total,
      'level' => $level,
      'factors' => $factors,
    ];
  }

  /**
   * Liefert den bereinigten Body-HTML-Text des Nodes.
   */
  protected function getBodyHtml(NodeInterface $node): string {
    if ($node->hasField('body')) {
      $val = $node->get('body')->value;
      if (is_string($val)) {
        return $val;
      }
    }
    return '';
  }

  /**
   * Liefert die AEO-Kurzantwort des Nodes (field_aeo_answer).
   */
  protected function getAeoAnswer(NodeInterface $node): string {
    if ($node->hasField('field_aeo_answer')) {
      $val = $node->get('field_aeo_answer')->value;
      if (is_string($val)) {
        return $val;
      }
    }
    return '';
  }

  /**
   * Bewertet Praesenz und Laenge der AEO-Kurzantwort.
   */
  protected function factorAnswer(string $aeoAnswer): array {
    $len = mb_strlen(trim($aeoAnswer));
    if ($len === 0) {
      $score = 0;
    }
    elseif ($len <= 49) {
      $score = 8;
    }
    elseif ($len <= 300) {
      $score = 20;
    }
    else {
      $score = 14;
    }
    return [
      'name' => 'answer',
      'label' => 'Antwort zuerst (AEO Answer)',
      'score' => $score,
      'max' => 20,
      'weight' => 20,
      'detail' => ['len' => $len],
      'tips' => [
        'Schreibe eine kompakte AEO-Antwort (50 bis 300 Zeichen) im AEO-Answer-Feld.',
      ],
    ];
  }

  /**
   * Bewertet die FAQ-Struktur des Nodes.
   */
  protected function factorFaq(NodeInterface $node): array {
    $items = 0;
    $complete = 0;
    if ($node->hasField('field_faq_items')) {
      $paragraphs = $node->get('field_faq_items')->referencedEntities();
      foreach ($paragraphs as $p) {
        $items++;
        $question = '';
        $answer = '';
        if ($p->hasField('field_question')) {
          $qval = $p->get('field_question')->value;
          if (is_string($qval)) {
            $question = trim($qval);
          }
        }
        if ($p->hasField('field_answer')) {
          $aval = $p->get('field_answer')->value;
          if (is_string($aval)) {
            $answer = trim($aval);
          }
        }
        if (mb_strlen($question) >= 10 && mb_strlen($answer) >= 40) {
          $complete++;
        }
      }
    }
    if ($complete >= 2) {
      $score = 15;
    }
    elseif ($complete === 1) {
      $score = 8;
    }
    elseif ($items > 0) {
      $score = 4;
    }
    else {
      $score = 0;
    }
    return [
      'name' => 'faq',
      'label' => 'Fragen & FAQ',
      'score' => $score,
      'max' => 15,
      'weight' => 15,
      'detail' => ['items' => $items, 'complete' => $complete],
      'tips' => [
        'Lege mindestens zwei vollständige FAQ-Items an: Frage ab 10 Zeichen, Antwort ab 40 Zeichen.',
      ],
    ];
  }

  /**
   * Bewertet H2-Ueberschriften mit direkt folgenden Antwortabsaetzen.
   */
  protected function factorHeadings(string $bodyHtml): array {
    $parsed = $this->parseBody($bodyHtml);
    $h2Count = count($parsed['h2_full']);
    $h3Count = $parsed['h3_count'];

    $questionH2 = 0;
    foreach ($parsed['h2_inner'] as $inner) {
      $text = trim(strip_tags($inner));
      if ($text === '') {
        continue;
      }
      if (str_ends_with($text, '?') || preg_match('/^(Wie|Was|Warum|Wann|Wo|Welche|Wer)\b/iu', $text)) {
        $questionH2++;
      }
    }

    $score = 0;
    if ($h2Count >= 2) {
      $score += 7;
    }
    elseif ($h2Count === 1) {
      $score += 4;
    }
    if ($h3Count >= 1) {
      $score += 4;
    }
    if ($questionH2 >= 1) {
      $score += 4;
    }

    return [
      'name' => 'headings',
      'label' => 'Überschriften & Fragen',
      'score' => $score,
      'max' => 15,
      'weight' => 15,
      'detail' => ['h2' => $h2Count, 'h3' => $h3Count, 'question_h2' => $questionH2],
      'tips' => [
        'Verwende mindestens zwei H2-Überschriften und formuliere eine als Frage.',
      ],
    ];
  }

  /**
   * Bewertet Umfang und Struktur des Body-Inhalts.
   */
  protected function factorContent(string $bodyHtml): array {
    $parsed = $this->parseBody($bodyHtml);
    $plainText = $parsed['plain'];
    $words = $plainText === '' ? 0 : preg_match_all('/\S+/u', $plainText);
    $words = $words === FALSE ? 0 : $words;

    $pCount = $parsed['p_count'];
    $listCount = $parsed['list_count'];
    $tableCount = $parsed['table_count'];

    $score = 0;
    if ($words >= 800) {
      $score += 6;
    }
    elseif ($words >= 500) {
      $score += 4;
    }
    elseif ($words >= 300) {
      $score += 2;
    }
    if ($pCount >= 4) {
      $score += 2;
    }
    elseif ($pCount >= 2) {
      $score += 1;
    }
    if ($listCount >= 1) {
      $score += 2;
    }
    if ($tableCount >= 1) {
      $score += 2;
    }

    return [
      'name' => 'content',
      'label' => 'Inhaltstiefe',
      'score' => $score,
      'max' => 12,
      'weight' => 12,
      'detail' => [
        'words' => $words,
        'paragraphs' => $pCount,
        'lists' => $listCount,
        'tables' => $tableCount,
      ],
      'tips' => [
        'Schreibe mindestens 500 Wörter und ergänze Listen oder Tabellen für Struktur.',
      ],
    ];
  }

  /**
   * Bewertet Antwort-Absaetze unter Ueberschriften.
   */
  protected function factorAnswerSections(string $bodyHtml): array {
    // Alle Ueberschriften H2-H4 mit Positionen. Nicht nur H2: der Check heisst
    // „Ueberschriften“, und Autoren nutzen H3/H4 in verschachtelten Artikeln
    // (Bug 24.12.2026: H3-Antworten zaehlten 0 Punkte).
    preg_match_all('/<h[2-4][^>]*>.*?<\/h[2-4]>/is', $bodyHtml, $hm, PREG_OFFSET_CAPTURE);
    $headings = $hm[0];
    // Nenner der Quote: H2 IMMER + H3/H4 nur wenn beantwortet (nicht
    // count($headings) + Inkremente — das zaehlt doppelt).
    $headingCount = 0;
    $h2Count = 0;
    $direct = 0;
    $near = 0;
    $partial = 0;
    $credits = 0.0;
    foreach ($headings as $match) {
      [$headingText, $offset] = $match;
      $isH2 = (bool) preg_match('/^<h2/i', $headingText);
      if ($isH2) {
        $h2Count++;
      }
      $answered = FALSE;
      $after = substr($bodyHtml, $offset + strlen($headingText));
      // Antwort-Abschnitt = alles bis zur NAECHSTEN Ueberschrift (2a:
      // nicht nur der erste <p>, Re-Audit 24.12.2026).
      $section = $after;
      if (preg_match('/<h[2-4][^>]*>/i', $after, $nextH, PREG_OFFSET_CAPTURE)) {
        $section = substr($after, 0, $nextH[0][1]);
      }
      // Alle <p>-Absaetze durchsuchen: der erste mit >= 20 Zeichen ist die
      // Antwort (2a: frueher zaehlte nur der allererste Absatz).
      $pLen = 0;
      if (preg_match_all('/<p[^>]*>(.*?)<\/p>/is', $section, $pms, PREG_SET_ORDER)) {
        foreach ($pms as $pm) {
          // Entities dekodieren wie in parseBody(): &nbsp;-Blindtext zaehlt
          // sonst als Antwort (Re-Audit 24.12.2026).
          $pText = trim(str_replace("\xC2\xA0", ' ', html_entity_decode(strip_tags($pm[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
          $pLen = mb_strlen($pText);
          if ($pLen >= 20) {
            break;
          }
          $pLen = 0;
        }
      }
      // Fallback (2b): Listen/Tabellen-Antworten, wenn kein gueltiger <p>.
      if ($pLen < 20 && preg_match('/<(ul|ol|table)[^>]*>(.*?)<\/\1>/is', $section, $lm)) {
        $lText = trim(str_replace("\xC2\xA0", ' ', html_entity_decode(strip_tags($lm[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        if (mb_strlen($lText) >= 20) {
          $near++;
          $credits += 0.5;
          $answered = TRUE;
        }
      }
      if ($pLen >= 20 && $pLen <= 1200) {
        // 20-400: volle Anerkennung; 401-800: halbe; 801-1200: viertel
        // (2c: vorher harter Cut auf 0 bei 801+). Ueber 1200 Zeichen ist es
        // kein Antwort-Absatz mehr, sondern Flies-Text (kein Credit).
        if ($pLen <= 400) {
          $direct++;
          $credits += 1.0;
        }
        elseif ($pLen <= 800) {
          $near++;
          $credits += 0.5;
        }
        else {
          $partial++;
          $credits += 0.25;
        }
        $answered = TRUE;
      }
      // Quote: H2 zaehlt IMMER (Hauptueberschrift muss beantwortet sein),
      // H3/H4 nur wenn sie tatsaechlich eine Antwort tragen — reine
      // Struktur-Zwischenueberschriften senken die Quote sonst (Regression
      // ScoreCalculatorTest::testPerfectNodeReachesExactly100: 96 statt 100).
      if ($isH2 || $answered) {
        $headingCount++;
      }
    }
    $ratio = $headingCount > 0 ? $credits / $headingCount : 0.0;

    // Volle Punkte erst ab zwei Ueberschriften (Widget-Ziel: ab 2).
    $score = 0;
    if ($headingCount >= 2) {
      if ($ratio >= 1.0) {
        $score = 10;
      }
      elseif ($ratio >= 0.5) {
        $score = 6;
      }
      elseif ($ratio > 0.0) {
        $score = 3;
      }
    }
    elseif ($ratio >= 1.0) {
      // Eine einzelne Ueberschrift bringt hoechstens die Grundpunkte.
      $score = 3;
    }
    elseif ($ratio >= 0.5) {
      $score = 2;
    }
    elseif ($ratio > 0.0) {
      $score = 1;
    }

    return [
      'name' => 'answer_sections',
      'label' => 'Direkte Antworten unter Überschriften',
      'score' => $score,
      'max' => 10,
      'weight' => 10,
      'detail' => [
        'h2' => $h2Count,
        'headings' => $headingCount,
        'direct' => $direct,
        'near' => $near,
        'partial' => $partial,
        'credits' => round($credits, 2),
      ],
      'tips' => [
        'Platziere unter jeder H2 einen kurzen Antwort-Absatz (mindestens 20, höchstens 400 Zeichen). Auch unter H3/H4 lohnt sich eine Antwort, und Absätze mit 401 bis 1200 Zeichen zählen abgestuft.',
      ],
    ];
  }

  /**
   * Bewertet die Keyword-Abdeckung in Titel und Inhalt.
   */
  protected function factorKeyword(NodeInterface $node, string $bodyHtml, string $aeoAnswer): array {
    $title = trim((string) $node->label());
    $titleWords = preg_split('/\s+/u', $title);
    if ($titleWords === FALSE) {
      $titleWords = [];
    }
    $keywords = [];
    // Fallback-Kaskade: gibt es keine langen Titelwoerter (z. B. „Der Lenz
    // ist da!“), dann kuerzere zulassen — sonst ist der Faktor fuer kurze
    // Titel prinzipiell unschlagbar (0/8 egal wie gut der Text ist).
    foreach ([4, 3, 2, 0] as $minLen) {
      foreach ($titleWords as $w) {
        $clean = trim($w, ".,!?:;\"'()[]{}");
        if (mb_strlen($clean) > $minLen) {
          $keywords[] = $clean;
        }
      }
      if ($keywords !== []) {
        break;
      }
    }
    usort($keywords, function ($a, $b) {
      return mb_strlen($b) <=> mb_strlen($a);
    });
    $keywords = array_slice($keywords, 0, 3);

    $parsed = $this->parseBody($bodyHtml);
    $plainText = $parsed['plain'];
    $first200 = mb_substr($plainText, 0, 200);

    $inBody = FALSE;
    foreach ($keywords as $kw) {
      if (mb_stripos($plainText, $kw) !== FALSE) {
        $inBody = TRUE;
        break;
      }
    }
    $inFirst200 = FALSE;
    foreach ($keywords as $kw) {
      if (mb_stripos($first200, $kw) !== FALSE) {
        $inFirst200 = TRUE;
        break;
      }
    }
    $h2Concat = implode(' ', $parsed['h2_inner']);
    $inAnswerH2 = FALSE;
    foreach ($keywords as $kw) {
      if (mb_stripos($aeoAnswer, $kw) !== FALSE || mb_stripos($h2Concat, $kw) !== FALSE) {
        $inAnswerH2 = TRUE;
        break;
      }
    }
    $score = ($inBody ? 3 : 0) + ($inFirst200 ? 2 : 0) + ($inAnswerH2 ? 3 : 0);

    return [
      'name' => 'keyword',
      'label' => 'Keyword-Relevanz',
      'score' => $score,
      'max' => 8,
      'weight' => 8,
      'detail' => [
        'keyword' => $keywords,
        'in_body' => $inBody,
        'in_first200' => $inFirst200,
        'in_answer_h2' => $inAnswerH2,
      ],
      'tips' => [
        'Nutze mindestens ein Titelwort im Fließtext (3 Punkte), in den ersten 200 Zeichen (2 Punkte) und im AEO-Answer oder in einer H2 (3 Punkte).',
      ],
    ];
  }

  /**
   * Bewertet die Titellaenge des Nodes.
   */
  protected function factorTitle(NodeInterface $node): array {
    $title = trim((string) $node->label());
    $len = mb_strlen($title);
    if ($len >= 30 && $len <= 65) {
      $score = 7;
    }
    elseif ($len >= 66 && $len <= 80) {
      // Knapp zu lang: halber Abzug statt Absturz (65->66 kostete 4 Punkte).
      $score = 5;
    }
    elseif ($len >= 15 && $len <= 29) {
      $score = 4;
    }
    elseif ($len > 80) {
      $score = 3;
    }
    else {
      $score = 1;
    }
    if (str_ends_with($title, '.')) {
      $score = max(0, $score - 1);
    }
    return [
      'name' => 'title',
      'label' => 'Titel-Qualität',
      'score' => $score,
      'max' => 7,
      'weight' => 7,
      'detail' => ['len' => $len],
      'tips' => [
        'Wähle einen Titel mit 30 bis 65 Zeichen und ohne abschließenden Punkt.',
      ],
    ];
  }

  /**
   * Bewertet die interne und externe Verlinkung.
   */
  protected function factorLinks(string $bodyHtml): array {
    $parsed = $this->parseBody($bodyHtml);
    $internal = 0;
    $host = $this->requestStack->getCurrentRequest()?->getHost() ?? '';
    foreach ($parsed['hrefs'] as $href) {
      if ($this->isInternalHref((string) $href, $host)) {
        $internal++;
      }
    }
    if ($internal >= 2) {
      $score = 4;
    }
    elseif ($internal === 1) {
      $score = 2;
    }
    else {
      $score = 0;
    }
    return [
      'name' => 'links',
      'label' => 'Interne Verlinkung',
      'score' => $score,
      'max' => 4,
      'weight' => 4,
      'detail' => ['internal' => $internal],
      'tips' => [
        'Setze mindestens zwei interne Links (relativer Pfad oder URL mit eigener Domain).',
      ],
    ];
  }

  /**
   * Prüft, ob ein Link intern ist: relativ oder gleicher Host.
   *
   * @param string $href
   *   Das href-Attribut des Links.
   * @param string $host
   *   Der Host der aktuellen Anfrage.
   *
   * @return bool
   *   TRUE, wenn der Link intern ist.
   */
  private function isInternalHref(string $href, string $host): bool {
    if ($href === '' || str_starts_with($href, '#')) {
      return FALSE;
    }
    if (str_starts_with($href, '/') && !str_starts_with($href, '//')) {
      return TRUE;
    }
    if (!UrlHelper::isExternal($href)) {
      return TRUE;
    }
    $linkHost = parse_url($href, PHP_URL_HOST);
    if (!is_string($linkHost) || $linkHost === '') {
      return FALSE;
    }
    if ($host !== '' && strcasecmp($linkHost, $host) === 0) {
      return TRUE;
    }
    // Eigene Domain = alle Hubs (www./boilies./schnuere./tackle.) — auch
    // wenn kein Request-Host gesetzt ist (CLI/Tests) oder der Link von
    // einem anderen Hub zeigt.
    $base = 'watercraft-fishing.com';
    return strcasecmp($linkHost, $base) === 0
      || str_ends_with(strtolower($linkHost), '.' . $base);
  }

  /**
   * Bewertet das Titelbild des Nodes.
   */
  protected function factorTitleImage(NodeInterface $node): array {
    $present = 0;
    $alt = 0;
    if ($node->hasField('field_image') && $node->get('field_image')->count() >= 1) {
      $present = 1;
      $firstItem = $node->get('field_image')->first();
      if ($firstItem) {
        $values = $firstItem->getValue();
        if (is_array($values) && trim((string) ($values['alt'] ?? '')) !== '') {
          $alt = 1;
        }
      }
    }

    $score = 0;
    if ($present) {
      $score += 1;
    }
    if ($alt) {
      $score += 1;
    }
    return [
      'name' => 'titelbild',
      'label' => 'Titelbild',
      'score' => $score,
      'max' => 2,
      'weight' => 2,
      'detail' => ['present' => $present, 'alt' => $alt],
      'tips' => [
        'Lade ein Titelbild (Featured Image) hoch und vergib einen aussagekräftigen Alt-Text.',
      ],
    ];
  }

  /**
   * Bewertet Bildanzahl und Alt-Texte im Inhalt.
   */
  protected function factorImages(string $bodyHtml): array {
    $imgMatches = $this->parseBody($bodyHtml)['imgs'];
    $bodyImages = count($imgMatches);
    $bodyWithAlt = 0;
    foreach ($imgMatches as $img) {
      if (preg_match('/\balt\s*=\s*["\']([^"\']*)["\']/i', $img, $am)) {
        if (trim($am[1]) !== '') {
          $bodyWithAlt++;
        }
      }
    }

    // Bis zu 20% der Bilder duerfen ohne Alt sein (Aufrunden faellt weg:
    // 1-4 Bilder bleiben streng, ab 5 Bildern ist 1 Ausnahme toleriert).
    // Ziel bleibt: alle Bilder mit Alt-Text.
    $missing = $bodyImages - $bodyWithAlt;
    $tolerance = (int) floor($bodyImages * 0.2);
    $score = 0;
    if ($bodyImages >= 1 && $missing <= $tolerance) {
      $score = 1;
    }
    // Konkreter Hinweis statt nackter 0/1 (Abnahme-Fund: „Bilder werden
    // nicht gezaehlt" — sie wurden gezaehlt, der Alt-Text-Mangel zog auf 0).
    $tips = [];
    if ($bodyImages === 0) {
      $tips[] = 'Ergänze mindestens ein Bild im Text und vergib für jedes einen Alt-Text.';
    }
    elseif ($missing > $tolerance) {
      $tips[] = sprintf('%d von %d Bildern ohne Alt-Text – ergänze die Bildbeschreibungen.', $missing, $bodyImages);
    }
    elseif ($missing > 0) {
      $tips[] = sprintf('%d von %d Bildern ohne Alt-Text (noch toleriert).', $missing, $bodyImages);
    }
    return [
      'name' => 'images',
      'label' => 'Bilder im Text',
      'score' => $score,
      'max' => 1,
      'weight' => 1,
      'detail' => ['images' => $bodyImages, 'with_alt' => $bodyWithAlt],
      'tips' => $tips,
    ];
  }

  /**
   * Bewertet gesetzte Tags und Taxonomie-Begriffe.
   */
  protected function factorTags(NodeInterface $node): array {
    $count = 0;
    if ($node->hasField('field_tags')) {
      $count = (int) $node->get('field_tags')->count();
    }
    if ($count >= 2) {
      $score = 3;
    }
    elseif ($count === 1) {
      $score = 2;
    }
    else {
      $score = 0;
    }
    return [
      'name' => 'tags',
      'label' => 'Tags',
      'score' => $score,
      'max' => 3,
      'weight' => 3,
      'detail' => ['count' => $count],
      'tips' => [
        'Verwende mindestens zwei Tags zur thematischen Einordnung.',
      ],
    ];
  }

  /**
   * Faktor 'products': eingebettete Produkt-Empfehlungen.
   *
   * Zaehlt alle ueber field_product_embeds-Paragraphs eingebetteten Produkte
   * (field_products). +3 bei >= 1 eingebettetem Produkt, sonst 0.
   */
  protected function factorProducts(NodeInterface $node): array {
    $count = 0;
    if ($node->hasField('field_product_embeds')) {
      foreach ($node->get('field_product_embeds')->referencedEntities() as $paragraph) {
        if (!$paragraph->hasField('field_products')) {
          continue;
        }
        $products = $paragraph->get('field_products');
        if ($products->isEmpty()) {
          continue;
        }
        $count += (int) $products->count();
      }
    }
    $score = $count >= 1 ? 3 : 0;
    return [
      'name' => 'products',
      'label' => 'Produkt-Empfehlungen',
      'score' => $score,
      'max' => 3,
      'weight' => 3,
      'detail' => ['count' => $count],
      'tips' => [
        'Bette mindestens ein passendes Produkt als Empfehlung ein.',
      ],
    ];
  }

}
