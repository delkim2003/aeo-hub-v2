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
   * Block-Tags als Regex-Alternativen; ohne br, das nur eine Zeile trennt.
   */
  private const string BLOCK_TAGS = 'address|article|aside|blockquote|caption|dd|details|div|dl|dt|fieldset|figcaption|figure|footer|form|h[1-6]|header|hr|li|main|nav|ol|p|pre|section|summary|table|tbody|td|tfoot|th|thead|tr|ul';

  /**
   * Fragewoerter, die einen FAQ-Titel als Frage ausweisen.
   */
  private const QUESTION_WORDS = '/\b(wie|wieso|wieviele?|was|warum|weshalb|wann|wo|woran|womit|wofür|wodurch|woher|wohin|welche[rsnm]?|wer|wen|wem|wessen)\b/iu';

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
      if ($this->isEmptyHeading((string) $m[0])) {
        continue;
      }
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
      'plain' => $this->plainText($bodyHtml),
      'h2_full' => $h2Full,
      'h2_inner' => $h2Inner,
      'h3_count' => count(array_filter($h3[0], fn(string $h): bool => !$this->isEmptyHeading($h))),
      'p_count' => count($p[0]),
      'list_count' => count($lists[0]),
      'table_count' => count($tables[0]),
      'hrefs' => $hrefs,
      'imgs' => $imgs,
    ];
    return $this->bodyParse;
  }

  /**
   * Wandelt HTML in sichtbaren Text ohne Blindzeichen um.
   *
   * CKEditor erzeugt Blindtext aus Entities, der strip_tags() ueberlebt und
   * sonst als Antwort/Woerter zaehlt (Re-Audit 24.12.2026).
   *
   * Block-Tags werden zu Leerzeichen, sonst verklebt "</p><p>" zwei Woerter.
   * Inline-Tags nicht: "<strong>Boilie</strong>s" bleibt ein Wort.
   *
   * @param string $html
   *   Das HTML-Fragment.
   *
   * @return string
   *   Der sichtbare Text, Leerraum auf einfache Leerzeichen reduziert.
   */
  private function plainText(string $html): string {
    $text = preg_replace('/<\/?(?:br|' . self::BLOCK_TAGS . ')\b[^>]*>/i', ' ', $html) ?? $html;
    $text = strip_tags($text);
    // Zweimal dekodieren: doppelt kodierte Entities (&amp;nbsp;) werden erst
    // im zweiten Durchlauf zum Zeichen.
    for ($i = 0; $i < 2; $i++) {
      $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    // Breitenlose Steuerzeichen (U+200B, U+200C, U+00AD ...) ersatzlos
    // entfernen: ein Leerzeichen wuerde "Karpfen&shy;angeln" zerteilen.
    $text = preg_replace('/\p{Cf}+/u', '', $text) ?? $text;
    $text = preg_replace('/[\s\p{Z}]+/u', ' ', $text) ?? $text;
    return trim($text);
  }

  /**
   * Zaehlt die sichtbaren Zeichen je Block, ohne die Trenner dazwischen.
   *
   * Die Leerzeichen, die plainText() zwischen Bloecken einsetzt, stehen nicht
   * im Text. Mitgezaehlt wuerden sie die 400er-Grenze des Vorlaufs mit jedem
   * Absatz verschieben.
   *
   * @param string $html
   *   Das HTML-Fragment, auch mit unvollstaendig geschlossenen Bloecken.
   *
   * @return int
   *   Die Summe der Textlaengen aller Bloecke.
   */
  private function blockTextLength(string $html): int {
    $parts = preg_split('/<\/?(?:' . self::BLOCK_TAGS . ')\b[^>]*>/i', $html);
    if ($parts === FALSE) {
      $parts = [$html];
    }
    return array_sum(array_map(fn(string $part): int => mb_strlen($this->plainText($part)), $parts));
  }

  /**
   * Prueft, ob eine Ueberschrift praktisch leer ist.
   *
   * CKEditor hinterlaesst <h2>&nbsp;</h2>; solche Reste zaehlten im Nenner
   * und schnitten der echten Ueberschrift davor die Antwort ab (nid 415).
   *
   * @param string $html
   *   Das HTML der Ueberschrift.
   *
   * @return bool
   *   TRUE bei weniger als 3 sichtbaren Zeichen.
   */
  private function isEmptyHeading(string $html): bool {
    return mb_strlen($this->plainText($html)) < 3;
  }

  /**
   * Entfernt Kommentare, Skripte und Styles samt Inhalt.
   *
   * Ihr Inhalt ist nie sichtbar; strip_tags() laesst den Text von script und
   * style stehen, und ein auskommentiertes <p> zaehlte als Antwort.
   *
   * @param string $html
   *   Das rohe Body-HTML.
   *
   * @return string
   *   Das HTML ohne unsichtbare Bloecke.
   */
  private function removeInvisibleBlocks(string $html): string {
    return preg_replace('/<!--.*?-->|<(script|style)\b[^>]*>.*?<\/\1\s*>/is', '', $html) ?? $html;
  }

  /**
   * Berechnet den AEO-Score für den übergebenen Node.
   *
   * FAQs haben weder Body noch Tags oder Bild und laufen deshalb ueber eine
   * eigene 100-Punkte-Skala.
   *
   * @return array{score: int, level: string, factors: array<int, array<string, mixed>>, scale?: string}
   *   Das Score-Ergebnis, bei FAQs zusaetzlich mit scale ('faq').
   */
  public function calculateNodeScore(NodeInterface $node): array {
    if ($node->bundle() === 'faq') {
      return $this->calculateFaqScore($node);
    }

    $bodyHtml = $this->removeInvisibleBlocks($this->getBodyHtml($node));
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

    return $this->buildResult($factors);
  }

  /**
   * Berechnet den Score eines FAQ-Nodes auf eigener 100-Punkte-Skala.
   *
   * Bewertet nur, was das Bundle hergibt: Titel und field_aeo_answer. Ohne
   * Antwort sind alle Faktoren 0, auch bei gutem Titel.
   *
   * @param \Drupal\node\NodeInterface $node
   *   Der FAQ-Node.
   *
   * @return array{score: int, level: string, factors: array<int, array<string, mixed>>, scale?: string}
   *   Das Score-Ergebnis mit scale 'faq'.
   */
  public function calculateFaqScore(NodeInterface $node): array {
    $title = $this->plainText((string) $node->label());
    $answer = $this->plainText($this->getAeoAnswer($node));
    // Erster Satz: endet nach mindestens zwei Buchstaben/Ziffern vor einem
    // Grossbuchstaben, damit "z.B. Fishmeal" den Satz nicht teilt.
    $sentences = preg_split('/(?<=[\p{L}\p{N})]{2}[.!?])\s+(?=\p{Lu})/u', $answer, 2);
    $firstSentence = $sentences === FALSE ? $answer : $sentences[0];

    $factors = [
      $this->factorFaqAnswer($answer),
      $this->factorFaqDirectness($firstSentence),
      $this->factorFaqTitle($title),
      $this->factorFaqKeyword($title, $answer, $firstSentence),
      $this->factorFaqAnswerability($answer),
    ];
    foreach ($factors as $i => $factor) {
      if ($answer === '') {
        $factors[$i]['score'] = 0;
      }
      $factors[$i]['detail']['scale'] = 'faq';
    }

    return $this->buildResult($factors) + ['scale' => 'faq'];
  }

  /**
   * FAQ-Faktor: Laenge der Antwort (ideal 50 bis 300 Zeichen).
   *
   * @param string $answer
   *   Die Antwort als sichtbarer Text.
   *
   * @return array<string, mixed>
   *   Der bewertete Faktor.
   */
  private function factorFaqAnswer(string $answer): array {
    $len = mb_strlen($answer);
    $score = match (TRUE) {
      $len === 0 => 0,
      $len < 50 => 15,
      $len <= 300 => 50,
      $len <= 350 => 30,
      $len <= 450 => 16,
      default => 8,
    };
    return [
      'name' => 'answer',
      'label' => 'Antwort-Länge (AEO Answer)',
      'score' => $score,
      'max' => 50,
      'weight' => 50,
      'detail' => ['len' => $len],
      'tips' => [
        'Schreibe eine kompakte Antwort mit 50 bis 300 Zeichen.',
      ],
    ];
  }

  /**
   * FAQ-Faktor: der erste Satz ist kurz und traegt eine Aussage.
   *
   * @param string $firstSentence
   *   Der erste Satz der Antwort.
   *
   * @return array<string, mixed>
   *   Der bewertete Faktor.
   */
  private function factorFaqDirectness(string $firstSentence): array {
    $len = mb_strlen($firstSentence);
    $score = 0;
    if ($len >= 20 && !str_ends_with($firstSentence, '?')) {
      $score = $len <= 160 ? 10 : ($len <= 250 ? 5 : 0);
    }
    return [
      'name' => 'faq_directness',
      'label' => 'Direkte Antwort im ersten Satz',
      'score' => $score,
      'max' => 10,
      'weight' => 10,
      'detail' => ['first_sentence_len' => $len],
      'tips' => [
        'Beantworte die Frage gleich im ersten Satz, mit 20 bis 160 Zeichen und ohne Gegenfrage.',
      ],
    ];
  }

  /**
   * FAQ-Faktor: der Titel ist eine Frage (Fragewort und Fragezeichen).
   *
   * @param string $title
   *   Der Titel.
   *
   * @return array<string, mixed>
   *   Der bewertete Faktor.
   */
  private function factorFaqTitle(string $title): array {
    $hasWord = preg_match(self::QUESTION_WORDS, $title) === 1;
    $hasMark = str_ends_with($title, '?');
    return [
      'name' => 'faq_title',
      'label' => 'Titel als Frage',
      'score' => ($hasWord ? 10 : 0) + ($hasMark ? 10 : 0),
      'max' => 20,
      'weight' => 20,
      'detail' => ['question_word' => $hasWord, 'question_mark' => $hasMark],
      'tips' => [
        'Formuliere den Titel als Frage mit Fragewort (Wie, Was, Welche …) und Fragezeichen am Ende.',
      ],
    ];
  }

  /**
   * FAQ-Faktor: ein Titelwort steht in der Antwort, am besten im ersten Satz.
   *
   * @param string $title
   *   Der Titel.
   * @param string $answer
   *   Die Antwort als sichtbarer Text.
   * @param string $firstSentence
   *   Der erste Satz der Antwort.
   *
   * @return array<string, mixed>
   *   Der bewertete Faktor.
   */
  private function factorFaqKeyword(string $title, string $answer, string $firstSentence): array {
    // Fragewoerter sind keine Keywords.
    $keywords = $this->titleKeywords(preg_replace(self::QUESTION_WORDS, ' ', $title) ?? $title);
    $inAnswer = $this->containsAny($answer, $keywords);
    $inFirst = $this->containsAny($firstSentence, $keywords);
    return [
      'name' => 'faq_keyword',
      'label' => 'Keyword-Relevanz',
      'score' => ($inAnswer ? 6 : 0) + ($inFirst ? 4 : 0),
      'max' => 10,
      'weight' => 10,
      'detail' => [
        'keyword' => $keywords,
        'in_answer' => $inAnswer,
        'in_first_sentence' => $inFirst,
      ],
      'tips' => [
        'Greife ein Titelwort in der Antwort auf (6 Punkte), am besten schon im ersten Satz (4 Punkte).',
      ],
    ];
  }

  /**
   * FAQ-Faktor: die Antwort ist ohne Kontext zitierbar.
   *
   * @param string $answer
   *   Die Antwort als sichtbarer Text.
   *
   * @return array<string, mixed>
   *   Der bewertete Faktor.
   */
  private function factorFaqAnswerability(string $answer): array {
    $words = (int) preg_match_all('/\S+/u', $answer);
    $complete = $words >= 5 && preg_match('/[.!]["“”»)]*$/u', $answer) === 1;
    // Verweise und Ausfluechte beantworten die Frage nicht.
    $standalone = $words >= 5 && preg_match('/^(siehe|hier (findest|finden|klicken|geht)|klick|mehr (dazu|infos?|informationen)|(das|es) kommt (ganz )?(darauf|drauf) an)\b/iu', $answer) !== 1;
    return [
      'name' => 'faq_answerability',
      'label' => 'Antwortbarkeit',
      'score' => ($complete ? 5 : 0) + ($standalone ? 5 : 0),
      'max' => 10,
      'weight' => 10,
      'detail' => ['words' => $words, 'complete' => $complete, 'standalone' => $standalone],
      'tips' => [
        'Schreibe ganze Sätze mit Satzzeichen am Ende, die ohne Verweis („Siehe …“) für sich stehen.',
      ],
    ];
  }

  /**
   * Prueft, ob der Text mindestens eines der Woerter enthaelt.
   *
   * @param string $text
   *   Der Text.
   * @param array<int, string> $words
   *   Die gesuchten Woerter.
   *
   * @return bool
   *   TRUE bei mindestens einem Treffer (ohne Gross-/Kleinschreibung).
   */
  private function containsAny(string $text, array $words): bool {
    foreach ($words as $word) {
      if (mb_stripos($text, $word) !== FALSE) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Summiert die Faktoren und bestimmt die Ampelstufe.
   *
   * @param array<int, array<string, mixed>> $factors
   *   Die bewerteten Faktoren.
   *
   * @return array{score: int, level: string, factors: array<int, array<string, mixed>>}
   *   Das Score-Ergebnis.
   */
  private function buildResult(array $factors): array {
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
            $answer = $this->plainText($aval);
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
      $text = $this->plainText($inner);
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
   * Trennt Listen und Tabellen vom uebrigen HTML eines Abschnitts.
   *
   * Zaehlt die Verschachtelungstiefe, damit eine Liste mit Unterlisten als
   * ein Block gilt und nicht am ersten schliessenden Tag endet.
   *
   * @param string $html
   *   Das HTML des Abschnitts.
   *
   * @return array{0: string, 1: array<int, string>}
   *   Das HTML, in dem jeder Block durch gleich viele Leerzeichen ersetzt ist
   *   (Positionen bleiben gueltig), und die aeussersten Bloecke.
   */
  private function splitListBlocks(string $html): array {
    preg_match_all('/<(\/?)(?:ul|ol|dl|table)\b[^>]*>/i', $html, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    $flow = '';
    $blocks = [];
    $depth = 0;
    $pos = 0;
    foreach ($tags as $tag) {
      [$text, $offset] = $tag[0];
      if ($tag[1][0] === '') {
        if ($depth === 0) {
          $flow .= substr($html, $pos, $offset - $pos);
          $pos = $offset;
        }
        $depth++;
      }
      elseif ($depth > 0) {
        $depth--;
        if ($depth === 0) {
          $end = $offset + strlen($text);
          $blocks[] = substr($html, $pos, $end - $pos);
          $flow .= str_repeat(' ', $end - $pos);
          $pos = $end;
        }
      }
    }
    // Nicht geschlossener Block: der Rest gehoert zur Liste.
    if ($depth > 0) {
      $blocks[] = substr($html, $pos);
      $flow .= str_repeat(' ', strlen($html) - $pos);
    }
    else {
      $flow .= substr($html, $pos);
    }
    return [$flow, $blocks];
  }

  /**
   * Prueft, ob ein Block nur aus Links besteht (Inhaltsverzeichnis).
   *
   * @param string $html
   *   Das HTML der Liste, der Tabelle oder des Absatzes.
   *
   * @return bool
   *   TRUE, wenn ausserhalb der Links kein Buchstabe steht; Nummern und
   *   Trennzeichen gelten nicht als Text.
   */
  private function isLinkOnly(string $html): bool {
    $rest = preg_replace('/<a\b[^>]*>.*?<\/a>/is', '', $html, -1, $links) ?? $html;
    return $links > 0 && preg_match('/\p{L}/u', $this->plainText($rest)) !== 1;
  }

  /**
   * Liefert die Textlaenge des laengsten Eintrags einer Liste oder Tabelle.
   *
   * @param string $html
   *   Das HTML der Liste oder Tabelle.
   *
   * @return int
   *   Die Zeichenzahl des laengsten li-, td-, th-, dt- oder dd-Eintrags.
   *   Unterlisten zaehlen als eigene Eintraege; der Text davor und danach
   *   gehoert zusammen zum umgebenden Eintrag.
   */
  private function longestEntryLength(string $html): int {
    $parts = preg_split('/(<\/?(?:li|td|th|dt|dd)\b[^>]*>)/i', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
    if ($parts === FALSE) {
      $parts = [$html];
    }
    // Index 0 sammelt Text ausserhalb der Eintraege (z. B. caption). $open
    // haelt die Indizes der offenen Eintraege, der innerste steht am Ende.
    $entries = [''];
    $open = [0];
    foreach ($parts as $i => $part) {
      if ($i % 2 === 0) {
        $entries[$open[count($open) - 1]] .= ' ' . $part;
      }
      elseif (!str_starts_with($part, '</')) {
        $open[] = count($entries);
        $entries[] = '';
      }
      elseif (count($open) > 1) {
        array_pop($open);
      }
    }
    return max(array_map(fn(string $entry): int => mb_strlen($this->plainText($entry)), $entries));
  }

  /**
   * Bewertet einen einzelnen Antwort-Absatz nach seiner Laenge.
   *
   * @param string $html
   *   Der Inhalt des <p>-Tags.
   *
   * @return float
   *   20-400 Zeichen: 1.0; 401-800: 0.5; 801-1200: 0.25; sonst 0.0. Reine
   *   Link-Absaetze (Inhaltsverzeichnis) sind keine Antwort.
   */
  private function paragraphCredit(string $html): float {
    $length = mb_strlen($this->plainText($html));
    if ($length < 20 || $length > 1200 || $this->isLinkOnly($html)) {
      return 0.0;
    }
    if ($length <= 400) {
      return 1.0;
    }
    return $length <= 800 ? 0.5 : 0.25;
  }

  /**
   * Berechnet die Punkte fuer die Antworten unter den Ueberschriften.
   *
   * @param array<int, float> $credits
   *   Die Anerkennung je gezaehlter Ueberschrift (0.0 bis 1.0).
   *
   * @return int
   *   Die Punkte (0 bis 10).
   */
  private function answerSectionsScore(array $credits): int {
    $headingCount = count($credits);
    $ratio = $headingCount > 0 ? array_sum($credits) / $headingCount : 0.0;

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

    return $score;
  }

  /**
   * Formuliert den Hinweis, wenn es nur teilweise zaehlende Antworten gibt.
   *
   * @param int $headings
   *   Die Zahl der gezaehlten Ueberschriften.
   * @param int $direct
   *   Die Zahl der direkten Antworten.
   * @param int $reduced
   *   Die Zahl der Antworten, die nur teilweise zaehlen (near und partial).
   * @param int $tooLong
   *   Wie viele davon zu lang sind; der Rest ist eine Liste oder Tabelle
   *   oder steht erst nach mehr als 400 Zeichen Vorlauf.
   *
   * @return string
   *   Der Hinweistext.
   */
  private function answerSectionsTip(int $headings, int $direct, int $reduced, int $tooLong): string {
    $tip = sprintf('%d von %d Überschriften haben eine direkte Antwort', $direct, $headings);
    if ($tooLong > 0) {
      $tip .= sprintf('; %d %s zu lang (401+ Zeichen) – kürze sie auf unter 400', $tooLong, $tooLong === 1 ? 'weitere Antwort ist' : 'weitere Antworten sind');
    }
    $other = $reduced - $tooLong;
    if ($other > 0) {
      $tip .= sprintf('; %d %s nur in einer Liste/Tabelle oder zu weit unten – setze einen kurzen Absatz direkt unter die Überschrift', $other, $other === 1 ? 'weitere Antwort steht' : 'weitere Antworten stehen');
    }
    return $tip . '.';
  }

  /**
   * Bewertet Antwort-Absaetze unter Ueberschriften.
   */
  protected function factorAnswerSections(string $bodyHtml): array {
    // Alle Ueberschriften H2-H4 mit Positionen. Nicht nur H2: der Check heisst
    // „Ueberschriften“, und Autoren nutzen H3/H4 in verschachtelten Artikeln
    // (Bug 24.12.2026: H3-Antworten zaehlten 0 Punkte).
    preg_match_all('/<h[2-4][^>]*>.*?<\/h[2-4]>/is', $bodyHtml, $hm, PREG_OFFSET_CAPTURE);
    // Leere Ueberschriften sind weder Nenner noch Abschnittsgrenze: der Text
    // darunter gehoert zur letzten echten Ueberschrift davor.
    $headings = array_values(array_filter($hm[0], fn(array $m): bool => !$this->isEmptyHeading($m[0])));
    $h2Count = 0;
    // Je Ueberschrift: Credit (1.0 direct, 0.5 near, 0.25 partial, 0.0 keine)
    // und ob die Antwort nur wegen ihrer Laenge nicht voll zaehlt.
    $h2Answers = [];
    $subAnswers = [];
    foreach ($headings as $i => $match) {
      [$headingText, $offset] = $match;
      $isH2 = (bool) preg_match('/^<h2/i', $headingText);
      if ($isH2) {
        $h2Count++;
      }
      $credit = 0.0;
      $tooLong = FALSE;
      // Antwort-Abschnitt = alles bis zur NAECHSTEN Ueberschrift (2a:
      // nicht nur der erste <p>, Re-Audit 24.12.2026).
      $start = $offset + strlen($headingText);
      $end = $headings[$i + 1][1] ?? strlen($bodyHtml);
      $section = substr($bodyHtml, $start, $end - $start);
      // Alle <p>-Absaetze durchsuchen: der beste ist die Antwort, nicht der
      // erste passende (Re-Audit 24.12.2026: Kuerzen eines Absatzes von 1300
      // auf 1200 Zeichen verdeckte die kurze Antwort danach, 10 -> 3).
      // Nach 400 Zeichen Vorlauf zaehlt ein Absatz hoechstens halb: ein kurzer
      // Satz weit unten ist keine direkte Antwort auf die Ueberschrift.
      // Zum Vorlauf gehoert jeder sichtbare Text davor, auch Listen, Tabellen
      // und Text direkt in <div> (nid 312: Liste vor dem Absatz).
      // <p> in Listen/Tabellen gehoert zum Listen-Fallback, nicht hierher.
      [$flow, $blocks] = $this->splitListBlocks($section);
      if (preg_match_all('/<p[^>]*>(.*?)<\/p>/is', $flow, $pms, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        $before = 0;
        $pos = 0;
        foreach ($pms as $pm) {
          // $flow und $section haben dieselben Positionen.
          $before += $this->blockTextLength(substr($section, $pos, $pm[0][1] - $pos));
          $pos = $pm[0][1];
          $paragraph = $this->paragraphCredit($pm[1][0]);
          $value = $before > 400 ? min($paragraph, 0.5) : $paragraph;
          if ($value > $credit) {
            $credit = $value;
            // Unter 1.0 schon vor dem Vorlauf-Deckel: 401+ Zeichen.
            $tooLong = $paragraph < 1.0;
          }
        }
      }
      // Fallback (2b): Listen/Tabellen-Antworten, wenn kein <p> mindestens
      // halb zaehlt. Die erste Liste ab 20 Zeichen zaehlt halb, wenn kein
      // Eintrag laenger als 400 Zeichen ist (pro Eintrag, damit FAQ-Tabellen
      // und Anleitungen mit vielen kurzen Eintraegen zaehlen). Reine
      // Link-Listen (Inhaltsverzeichnis) sind keine Antwort.
      if ($credit < 0.5) {
        foreach ($blocks as $block) {
          $lLen = mb_strlen($this->plainText($block));
          if ($lLen >= 20 && $this->longestEntryLength($block) <= 400 && !$this->isLinkOnly($block)) {
            $credit = 0.5;
            $tooLong = FALSE;
            break;
          }
        }
      }
      if ($isH2) {
        $h2Answers[] = ['credit' => $credit, 'too_long' => $tooLong];
      }
      elseif ($credit > 0.0) {
        $subAnswers[] = ['credit' => $credit, 'too_long' => $tooLong];
      }
    }
    // Quote: H2 zaehlt IMMER (Hauptueberschrift muss beantwortet sein),
    // H3/H4 so weit, wie der Endscore nicht sinkt (Re-Audit 24.12.2026: der
    // Vergleich der Quote bestrafte 1x H2 + H3-Teilantwort mit 3 statt 6).
    // Absteigend sortiert, damit die Reihenfolge im Text egal ist.
    usort($subAnswers, fn(array $a, array $b): int => $b['credit'] <=> $a['credit']);
    $countedAnswers = $h2Answers;
    $candidate = $h2Answers;
    foreach ($subAnswers as $answer) {
      $candidate[] = $answer;
      if ($this->answerSectionsScore(array_column($candidate, 'credit')) >= $this->answerSectionsScore(array_column($countedAnswers, 'credit'))) {
        $countedAnswers = $candidate;
      }
    }
    $counted = array_column($countedAnswers, 'credit');
    $headingCount = count($counted);
    $credits = (float) array_sum($counted);
    $direct = count(array_keys($counted, 1.0, TRUE));
    $near = count(array_keys($counted, 0.5, TRUE));
    $partial = count(array_keys($counted, 0.25, TRUE));
    $tooLongCount = count(array_filter(array_column($countedAnswers, 'too_long')));

    return [
      'name' => 'answer_sections',
      'label' => 'Direkte Antworten unter Überschriften',
      'score' => $this->answerSectionsScore($counted),
      'max' => 10,
      'weight' => 10,
      'detail' => [
        'h2' => $h2Count,
        'headings' => $headingCount,
        'direct' => $direct,
        'near' => $near,
        'partial' => $partial,
        'too_long' => $tooLongCount,
        'credits' => round($credits, 2),
      ],
      'tips' => $near + $partial > 0 ? [
        $this->answerSectionsTip($headingCount, $direct, $near + $partial, $tooLongCount),
      ] : [
        'Platziere direkt unter jeder H2 einen kurzen Antwort-Absatz (mindestens 20, höchstens 400 Zeichen); nach mehr als 400 Zeichen Vorlauf zählt er höchstens halb. Auch unter H3/H4 lohnt sich eine Antwort, und Absätze mit 401 bis 1200 Zeichen zählen abgestuft.',
      ],
    ];
  }

  /**
   * Liefert die bis zu drei laengsten Titelwoerter als Keywords.
   *
   * @param string $title
   *   Der Titel.
   *
   * @return array<int, string>
   *   Die Keywords, laengstes zuerst.
   */
  private function titleKeywords(string $title): array {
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
    return array_slice($keywords, 0, 3);
  }

  /**
   * Bewertet die Keyword-Abdeckung in Titel und Inhalt.
   */
  protected function factorKeyword(NodeInterface $node, string $bodyHtml, string $aeoAnswer): array {
    $keywords = $this->titleKeywords(trim((string) $node->label()));

    $parsed = $this->parseBody($bodyHtml);
    $plainText = $parsed['plain'];
    $first200 = mb_substr($plainText, 0, 200);

    $h2Concat = implode(' ', $parsed['h2_inner']);
    $inBody = $this->containsAny($plainText, $keywords);
    $inFirst200 = $this->containsAny($first200, $keywords);
    $inAnswerH2 = $this->containsAny($aeoAnswer, $keywords) || $this->containsAny($h2Concat, $keywords);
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
