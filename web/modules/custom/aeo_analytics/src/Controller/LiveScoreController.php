<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Controller;

use Drupal\paragraphs\Entity\Paragraph;
use Drupal\aeo_analytics\Service\LiveScoreServiceInterface;
use Drupal\aeo_analytics\Service\ScoreCalculatorInterface;
use Drupal\aeo_hub\Service\AiRateLimit;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Access\CsrfTokenGenerator;
use Drupal\Core\Flood\FloodInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Controller for live SEO/GEO score analysis.
 */
final class LiveScoreController extends ControllerBase {

  public function __construct(
    private readonly ScoreCalculatorInterface $scoreCalculator,
    EntityTypeManagerInterface $entityTypeManager,
    private readonly CsrfTokenGenerator $csrfTokenGenerator,
    private readonly LiveScoreServiceInterface $liveScoreService,
    private readonly FloodInterface $flood,
    private readonly AiRateLimit $rateLimit,
  ) {
    $this->entityTypeManager = $entityTypeManager;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('aeo_analytics.score_calculator'),
      $container->get('entity_type.manager'),
      $container->get('csrf_token'),
      $container->get('aeo_analytics.live_score'),
      $container->get('flood'),
      $container->get('aeo_hub.ai_rate_limit'),
    );
  }

  /**
   * Analyzes content via POST and returns a live AEO score.
   */
  public function analyze(Request $request): JsonResponse {
    // Route restricted to POST via routing YAML; explicit guard for D11.4 method-check bypass.
    if (!$request->isMethod('POST')) {
      return new JsonResponse(['error' => 'Method not allowed'], 405);
    }
    // Flood protection: 30 requests per minute per user+IP. Nicht nur IP:
    // hinter NAT teilen sonst alle Redakteure dasselbe Kontingent.
    $floodId = $request->getClientIp() . ':' . $this->currentUser()->id();
    if (!$this->flood->isAllowed('aeo_live_score', 30, 60, $floodId)) {
      return new JsonResponse(['error' => 'Zu viele Anfragen, bitte kurz warten.'], 429);
    }
    $this->flood->register('aeo_live_score', 60, $floodId);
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
    // Body-Limit: 200 KB. Begrenzt die Regex-Analyse (ScoreCalculator) und
    // haelt den Request auch bei boesartig konstruierten Payloads klein.
    if (mb_strlen($body) > 200000) {
      return new JsonResponse(['error' => 'Body zu groß (maximal 200 KB).'], 413);
    }
    $answer = strip_tags($data['answer'] ?? '');
    $type = $data['type'] ?? 'blog';
    // Type-Whitelist: nur existierende Node-Bundles zulassen. Verhindert
    // FieldException/500er und Error-Log-Muell bei unbekanntem Type.
    $allowedTypes = array_keys($this->entityTypeManager->getStorage('node_type')->loadMultiple());
    if (!is_string($type) || !in_array($type, $allowedTypes, TRUE)) {
      return new JsonResponse(['error' => 'Ungültiger Inhaltstyp.'], 400);
    }

    // Nur die KI-Analyse kostet; der reine Score bleibt beim Minutenlimit.
    if ((bool) ($data['analysis'] ?? FALSE) && !$this->rateLimit->acquire(AiRateLimit::EVENT_LIVE_SCORE)) {
      return new JsonResponse(['error' => (string) AiRateLimit::message()], 429);
    }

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

    if (!empty($data['faq_items']) && is_array($data['faq_items']) && $node->hasField('field_faq_items')) {
      foreach ($data['faq_items'] as $item) {
        if (!is_array($item)) {
          continue;
        }
        $p = Paragraph::create([
          'type' => 'faq_item',
          'field_question' => strip_tags($item['question'] ?? ''),
          'field_answer' => strip_tags($item['answer'] ?? ''),
        ]);
        $node->get('field_faq_items')->appendItem($p);
      }
    }
    if (!empty($data['tags']) && is_array($data['tags']) && $node->hasField('field_tags')) {
      $node->set('field_tags', $data['tags']);
    }
    if (!empty($data['image']) && $node->hasField('field_image')) {
      $node->set('field_image', [['target_id' => 1, 'alt' => (string) ($data['image_alt'] ?? '')]]);
    }
    // Produkt-Empfehlungen: products[] als Array von Ziel-IDs (Entity-Referenzen
    // auf product-Nodes). Ein product_embed-Paragraph bündelt alle IDs.
    if (isset($data['products']) && is_array($data['products']) && $data['products'] !== [] && $node->hasField('field_product_embeds')) {
      $productIds = array_values(array_filter($data['products'],
        static fn ($id): bool => is_numeric($id) && (int) $id > 0,
      ));
      if ($productIds !== []) {
        // Defensive Pruefung: nur echte, existierende product-Nodes zaehlen.
        $requestedIds = array_map('intval', $productIds);
        $productIds = [];
        foreach ($this->entityTypeManager->getStorage('node')->loadMultiple($requestedIds) as $candidate) {
          if ($candidate->bundle() === 'product') {
            $productIds[] = $candidate->id();
          }
        }
      }
      if ($productIds !== []) {
        $p = Paragraph::create([
          'type' => 'product_embed',
          'field_products' => array_map(
            static fn ($id): array => ['target_id' => (int) $id],
            $productIds,
          ),
        ]);
        $node->get('field_product_embeds')->appendItem($p);
      }
    }

    try {
      $result = $this->scoreCalculator->calculateNodeScore($node);
    }
    catch (\Throwable $e) {
      $this->getLogger('aeo_analytics')->error('Score-Berechnung fehlgeschlagen: @msg', ['@msg' => $e->getMessage()]);
      return new JsonResponse(['error' => 'Score-Berechnung fehlgeschlagen.'], 500);
    }

    $checks = $this->buildChecks($result['factors'] ?? []);
    $suggestions = $this->buildSuggestions($result['factors'] ?? []);

    $response = [
      'score' => $result['score'],
      'status' => $result['level'] ?? 'red',
      'checks' => $checks,
      'suggestions' => $suggestions,
      'timestamp' => time(),
    ];

    // When analysis:true is sent, also run the LLM analysis.
    if (!empty($data['analysis'])) {
      $analysisBody = strip_tags($body);
      $response['analysis'] = $this->liveScoreService->analyze($title, $analysisBody, $type);
    }

    return new JsonResponse($response);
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
   * Baut konkrete Verbesserungsvorschläge aus den Score-Faktoren.
   *
   * Für jeden Faktor mit score < max entsteht ein Vorschlag mit
   * problem/why/how. Maximal 6 Stück, absteigend nach Punktabstand
   * (max - score) sortiert.
   */
  private function buildSuggestions(array $factors): array {
    $candidates = [];
    foreach ($factors as $f) {
      $score = (int) ($f['score'] ?? 0);
      $max = (int) ($f['max'] ?? 1);
      if ($score < $max) {
        $candidates[] = $f;
      }
    }

    usort($candidates, function (array $a, array $b): int {
      $gapA = (int) ($a['max'] ?? 1) - (int) ($a['score'] ?? 0);
      $gapB = (int) ($b['max'] ?? 1) - (int) ($b['score'] ?? 0);
      return $gapB <=> $gapA;
    });

    $candidates = array_slice($candidates, 0, 6);

    $suggestions = [];
    foreach ($candidates as $f) {
      $suggestions[] = $this->buildSuggestion($f);
    }
    return $suggestions;
  }

  /**
   * Provides suggestion for a single factor with factor/problem/why/how derived from name and detail.
   */
  private function buildSuggestion(array $factor): array {
    $name = (string) ($factor['name'] ?? '');
    $label = (string) ($factor['label'] ?? $name);
    $detail = $factor['detail'] ?? [];
    if (!is_array($detail)) {
      $detail = [];
    }

    [$problem, $why, $how] = $this->suggestionTexts($name, $label, $detail);
    // Bei teilweise zaehlenden Antworten kennt nur der ScoreCalculator den
    // Grund (zu lang, Liste, zu weit unten) und liefert den fertigen Satz.
    if ($name === 'answer_sections' && $this->intFromDetail($detail, ['near']) + $this->intFromDetail($detail, ['partial']) > 0) {
      $problem = (string) ($factor['tips'][0] ?? $problem);
    }
    // FAQ-Faktoren haben keine eigenen Textbausteine: der Tipp ist konkret.
    if (str_starts_with($name, 'faq_')) {
      $problem = sprintf('%s: %d von %d Punkten.', $label, (int) ($factor['score'] ?? 0), (int) ($factor['max'] ?? 0));
      $how = (string) ($factor['tips'][0] ?? $how);
    }

    return [
      'factor' => $label,
      'problem' => $problem,
      'why' => $why,
      'how' => $how,
    ];
  }

  /**
   * Erzeugt die drei Textbausteine (problem/why/how) je Faktor-Name.
   *
   * Die elf bekannten Faktor-Namen aus ScoreCalculator erhalten je
   * einen eigenen, spezifischen Vorschlag. Nur unbekannte Namen laufen
   * auf den generischen Fallback.
   */
  private function suggestionTexts(string $name, string $label, array $detail): array {
    return match ($name) {
      'answer' => $this->suggestionAnswer($detail),
      'faq' => $this->suggestionFaq($detail),
      'headings' => $this->suggestionHeadings($detail),
      'content' => $this->suggestionContent($detail),
      'answer_sections' => $this->suggestionAnswerSections($detail),
      'keyword' => $this->suggestionKeyword($detail),
      'title' => $this->suggestionTitle($detail),
      'links' => $this->suggestionLinks($detail),
      'images' => $this->suggestionImages($detail),
      'titelbild' => $this->suggestionTitleImage($detail),
      'tags' => $this->suggestionTags($detail),
      'products' => $this->suggestionProducts($detail),
      default => $this->suggestionGeneric($detail),
    };
  }

  /**
   * Faktor 'answer': AEO Answer-Feld als direkte Zitatquelle für Antwort-KIs.
   */
  private function suggestionAnswer(array $detail): array {
    $length = $this->intFromDetail($detail, ['len', 'length', 'chars', 'char_count', 'answer_length', 'answer_chars']);
    if ($length <= 0) {
      $problem = 'Das AEO Answer-Feld ist leer.';
    }
    else {
      $problem = sprintf('Dein AEO Answer hat %d Zeichen (Ziel: 50–300).', $length);
    }
    $why = 'Antwort-KIs wie ChatGPT, Gemini oder Perplexity lesen dieses Feld als direkte Zitatquelle. Eine klare, kompakte Kernaussage von 50 bis 300 Zeichen landet als erstes in der KI-Antwort und zusätzlich als FAQ-Schema in den Google-Suchergebnissen.';
    $how = 'Schreib in zwei bis drei kurzen Sätzen die wichtigste Antwort auf die Nutzerfrage ins AEO-Feld, etwa: „Boilies für kühles Wasser sind proteinreich, etwas weicher und 14–18 mm groß – sie halten länger und fangen im Herbst zuverlässig." Wiederhol danach den wichtigsten Satz im ersten Absatz deines Textes.';
    return [$problem, $why, $how];
  }

  /**
   * Faktor 'faq': Frage-Antwort-Paare für FAQ-Schema und KI-Zitate.
   */
  private function suggestionFaq(array $detail): array {
    $items = $this->intFromDetail($detail, ['items', 'total', 'faq_count', 'count']);
    $complete = $this->intFromDetail($detail, ['complete', 'completed', 'complete_count', 'completed_count']);
    if ($items <= 0) {
      $problem = 'Es sind keine FAQ-Fragen angelegt (Ziel: ab 2 vollständige).';
    }
    else {
      $problem = sprintf('%d von %d FAQ-Fragen sind vollständig (Frage ab 10 Zeichen, Antwort ab 40 Zeichen).', $complete, $items);
    }
    $why = 'FAQ-Paare aus Frage und Antwort landen als FAQ-Schema in den Google-Suchergebnissen und werden von Antwort-KIs bevorzugt als Zitat übernommen, weil sie exakt dem Frage-Antwort-Aufbau der KIs entsprechen.';
    $how = 'Leg mindestens zwei FAQ-Items an, je eine konkrete Frage ab 10 Zeichen und eine Antwort ab 40 Zeichen. Beispiel: Frage „Welche Boilies fangen im kühlen Wasser?" – Antwort „Proteinreiche 14–18-mm-Fischmischungen, etwas weicher gerollt, fangen bei 8–12 °C zuverlässig."';
    return [$problem, $why, $how];
  }

  /**
   * Faktor 'headings': H2/H3-Überschriften und Frage-Formulierung.
   */
  private function suggestionHeadings(array $detail): array {
    $h2 = $this->intFromDetail($detail, ['h2', 'h2_count', 'headings', 'heading_count']);
    $h3 = $this->intFromDetail($detail, ['h3', 'h3_count']);
    $questionH2 = $this->intFromDetail($detail, [
      'question_h2', 'questions', 'question_count', 'questions_count',
      'as_questions',
    ]);
    $total = $h2 + $h3;
    if ($total <= 0) {
      $problem = 'Dein Text hat keine Überschriften (Ziel: ab 2 H2, davon eine als Frage).';
    }
    elseif ($questionH2 <= 0) {
      $problem = sprintf('Keine deiner %d Überschriften ist als Frage formuliert.', $total);
    }
    else {
      $problem = sprintf('Nur %d von %d Überschriften ist als Frage formuliert.', $questionH2, $total);
    }
    $why = 'Frage-Antwort-Paare unter H2-Überschriften landen als FAQ-Schema in den Google-Suchergebnissen und werden von Antwort-KIs bevorzugt als Zitat genommen, weil sie exakt dem Frage-Antwort-Aufbau der KIs entsprechen.';
    $how = 'Formuliere mindestens eine H2 als Frage und schreib darunter in zwei bis drei Sätzen sofort die Antwort. Beispiel: „Welche Boilies eignen sich für kühles Wasser?" – direkt gefolgt von „Proteinreiche, weiche 14–18-mm-Fischmischungen halten im Herbst länger und fangen zuverlässig." Setz insgesamt mindestens zwei H2 ein.';
    return [$problem, $why, $how];
  }

  /**
   * Faktor 'content': Inhaltstiefe, Wortzahl und Struktur.
   */
  private function suggestionContent(array $detail): array {
    $words = $this->intFromDetail($detail, ['words', 'word_count', 'count', 'word_count_total']);
    $paragraphs = $this->intFromDetail($detail, ['paragraphs', 'paragraph_count', 'p_count']);
    $lists = $this->intFromDetail($detail, ['lists', 'list_count']);
    $tables = $this->intFromDetail($detail, ['tables', 'table_count']);
    if ($words < 800) {
      $problem = sprintf('Dein Text hat %d Wörter. Punkteverteilung: ab 300 Wörtern 2, ab 500 4, ab 800 volle 6 Punkte – dazu je 2 Punkte für ab 4 Absätze, mindestens eine Liste und mindestens eine Tabelle.', $words);
    }
    else {
      $structure = $lists + $tables;
      $problem = sprintf('Dein Text hat %d Wörter, aber nur %d Absätze und %d strukturierte Elemente (Listen/Tabellen).', $words, $paragraphs, $structure);
    }
    $why = 'Längere, thematisch vollständige Beiträge zitieren Antwort-KIs häufiger, weil sie die Frage vollständig abdecken. Google rankt ausführliche Inhalte eher, wenn sie Suchintention und Tiefe zeigen – Listen und Tabellen lassen sich von KIs besonders leicht extrahieren.';
    $how = 'Ergänz um Erfahrungen, konkrete Zahlen und einen Schritt-für-Schritt-Abschnitt, etwa: „Bei 8–10 °C roll ich 16-mm-Fischmischung, 30 Min. hart, 4 Min. kochen." Füg eine Aufzählung der besten Sorten und eine kleine Tabelle mit Sorte/Einsatz/Fangrate hinzu, so füllst du leicht 300–500 weitere Wörter.';
    return [$problem, $why, $how];
  }

  /**
   * Faktor 'answer_sections': direkte Antwort-Absätze unter Überschriften.
   */
  private function suggestionAnswerSections(array $detail): array {
    // 'direct' zählt auch H3/H4, der Nenner muss daher 'headings' sein.
    $headings = $this->intFromDetail($detail, ['headings', 'heading_count', 'h2', 'h2_count']);
    $direct = $this->intFromDetail($detail, ['direct', 'direct_count', 'direct_answers', 'direct_answer_count']);
    if ($headings <= 0) {
      $problem = 'Dein Text hat keine Überschrift mit einem direkten Antwort-Absatz (max. 400 Zeichen).';
    }
    elseif ($direct <= 0) {
      $problem = sprintf('Keine deiner %d Überschriften hat direkt darunter einen kurzen Antwort-Absatz (max. 400 Zeichen).', $headings);
    }
    elseif ($direct >= $headings) {
      $problem = sprintf('%d von %d Überschriften mit kurzem Antwort-Absatz direkt darunter (volle Punkte ab 2 Überschriften).', $direct, $headings);
    }
    else {
      $problem = sprintf('Nur %d von %d Überschriften mit kurzem Antwort-Absatz direkt darunter (max. 400 Zeichen).', $direct, $headings);
    }
    $why = 'Antwort-KIs zitieren Kernaussagen à 40 bis 60 Wörter, die direkt unter einer Frage- oder Themen-Überschrift stehen, besonders häufig. Ein kurzer Antwort-Absatz unter jeder H2 liefert der KI sofort verwertbaren Stoff.';
    $how = 'Schreib unter jede H2 als erstes einen kurzen Absatz mit der Kernaussage, maximal 400 Zeichen. Beispiel unter „Boilies für kühles Wasser": „Proteinreiche 14–18-mm-Fischmischungen, weicher gerollt und ohne scharfe Marinade, fangen bei 8–12 °C zuverlässig." Erst danach folgt die ausführliche Erklärung.';
    return [$problem, $why, $how];
  }

  /**
   * Faktor 'keyword': Titelwörter im Text, AEO-Answer und H2.
   */
  private function suggestionKeyword(array $detail): array {
    $keywords = [];
    if (isset($detail['keyword']) && is_array($detail['keyword'])) {
      $keywords = array_values(array_filter($detail['keyword'], static fn ($v): bool => is_string($v) && trim($v) !== ''));
    }
    if ($keywords === []) {
      $problem = 'Dein Titel enthält keine brauchbaren Keyword-Anker – Titelwörter brauchen mindestens 3 Zeichen, um als Anker zu dienen.';
    }
    else {
      $list = implode(', ', $keywords);
      $missing = [];
      if (($detail['in_body'] ?? FALSE) !== TRUE) {
        $missing[] = 'im Fließtext';
      }
      if (($detail['in_first200'] ?? FALSE) !== TRUE) {
        $missing[] = 'in den ersten 200 Zeichen';
      }
      if (($detail['in_answer_h2'] ?? FALSE) !== TRUE) {
        $missing[] = 'im AEO-Answer oder in einer H2-Überschrift';
      }
      if ($missing === []) {
        $problem = sprintf('Die Titelwörter (%s) sind gesetzt – prüfe die Gewichtung (Fließtext 3, erste 200 Zeichen 2, AEO-Answer/H2 3 Punkte).', $list);
      }
      else {
        $problem = sprintf('Die Titelwörter (%s) fehlen noch %s.', $list, implode(', ', $missing));
      }
    }
    $why = 'Antwort-KIs und Google ordnen deinen Beitrag genauer zu, wenn die wichtigsten Titelwörter im Fließtext, in den ersten 200 Zeichen und im AEO-Answer oder in H2-Überschriften wiederkehren. Das stärkt die thematische Relevanz und das Vertrauen (EEAT).';
    $how = 'Nimm die längsten Wörter aus deinem Titel und baue sie natürlich in den ersten Absatz, ins AEO-Feld und in eine H2 ein. Beispiel bei Titel „Boilies für kühles Wasser": verwende „Boilies" und „kühles Wasser" jeweils im Einleitungssatz, im AEO-Answer und unter einer H2 wie „Boilies für kühles Wasser: die richtige Wahl".';
    return [$problem, $why, $how];
  }

  /**
   * Faktor 'title': Titel-Länge für JSON-LD und Suchergebnis-Titel.
   */
  private function suggestionTitle(array $detail): array {
    $length = $this->intFromDetail($detail, ['len', 'length', 'chars', 'title_length', 'title_chars']);
    if ($length <= 0) {
      $problem = 'Dein Beitrag hat keinen Titel.';
    }
    else {
      $problem = sprintf('Dein Titel ist %d Zeichen lang (Ziel: 30–65).', $length);
    }
    $why = 'Der Titel ist das erste Element im JSON-LD-Schema und bestimmt, wie dein Beitrag in KI-Antworten und Google-Suchergebnissen betitelt wird. Ein konkreter Titel mit 30 bis 65 Zeichen klickt besser und wird genauer zugeordnet.';
    $how = 'Mach den Titel konkreter mit Thema plus Nutzen, etwa „Boilies für kühles Wasser – 6 Sorten, die im Herbst fangen". Setz das Hauptkeyword nach vorn und bleib zwischen 30 und 65 Zeichen, ohne abschließenden Punkt.';
    return [$problem, $why, $how];
  }

  /**
   * Faktor 'links': interne Verlinkung für Crawler und Kontext.
   */
  private function suggestionLinks(array $detail): array {
    $count = $this->intFromDetail($detail, ['internal', 'internal_count', 'internal_links', 'count', 'links']);
    if ($count <= 0) {
      $problem = 'Keine interne Verlinkung gefunden.';
    }
    else {
      $problem = sprintf('Dein Text hat nur %d interne Links (Ziel: ab 2).', $count);
    }
    $why = 'Interne Links führen Crawler und Leser tiefer in verwandte Beiträge und zeigen Zusammenhänge. Das stärkt die Sichtbarkeit einzelner Seiten und hilft Antwort-KIs, den Kontext schneller aufzubauen.';
    $how = 'Setz zwei bis drei Links auf verwandte Köder- oder Saisonbeiträge, etwa vom Boilie-Artikel auf „Köder-Wahl im Herbst" und „Partikel-Mischung für kühle Wasser". Verlink aus dem ersten Absatz und aus einem späteren Detail-Abschnitt.';
    return [$problem, $why, $how];
  }

  /**
   * Faktor 'images': Bilder mit beschreibendem Alt-Text.
   */
  private function suggestionImages(array $detail): array {
    $images = $this->intFromDetail($detail, ['images', 'image_count', 'media_count', 'count']);
    $withAlt = $this->intFromDetail($detail, ['with_alt', 'with_alt_count', 'alt_count', 'images_with_alt']);
    if ($images <= 0) {
      $problem = 'Dein Text enthält kein Bild (Ziel: ab 1, mit Alt-Text).';
    }
    elseif ($withAlt < $images) {
      $problem = sprintf('Nur %d von %d Bildern haben einen Alt-Text.', $withAlt, $images);
    }
    else {
      $problem = sprintf('Dein Text hat %d Bild(er) – alle mit Alt-Text; ergänze falls nötig weitere passende Bilder.', $images);
    }
    $why = 'Bilder mit beschreibendem Alt-Text erscheinen in der Bildersuche und geben Antwort-KIs zusätzlichen Kontext. Ein Beitrag mit passendem Bild wird in Google-Ergebnissen häufiger angeklickt.';
    $how = 'Füg ein Foto der fertigen Boilie-Mischung und eins der Montage ein. Schreib als Alt-Text z. B. „16-mm-Fischboilies für kaltes Wasser, hart gerollt" – konkret und mit Keyword, nicht nur „Boilies". Prüfe jedes Bild auf einen aussagekräftigen Alt-Text.';
    return [$problem, $why, $how];
  }

  /**
   * Faktor 'titelbild': Titelbild (Featured Image) mit Alt-Text.
   */
  private function suggestionTitleImage(array $detail): array {
    $present = $this->intFromDetail($detail, ['present', 'has_image', 'image_present']);
    $alt = $this->intFromDetail($detail, ['alt', 'has_alt', 'alt_ok']);
    if ($present <= 0) {
      $problem = 'Es ist kein Titelbild (Featured Image) gesetzt.';
    }
    elseif ($alt <= 0) {
      $problem = 'Das Titelbild hat keinen Alt-Text.';
    }
    else {
      $problem = 'Das Titelbild ist gesetzt und hat einen Alt-Text – ergänze falls nötig weitere passende Bilder im Text.';
    }
    $why = 'Das Titelbild erscheint in der Google-Bildersuche und als Vorschau in Social-Media- und KI-Antworten. Ein Alt-Text macht es barrierefrei und für Bild-KIs verständlich.';
    $how = 'Lade unter dem Titel ein Querformat (z.B. 2592x864) hoch und beschreibe den Alt-Text wie eine kurze Bildbeschreibung.';
    return [$problem, $why, $how];
  }

  /**
   * Faktor 'tags': thematische Einordnung über Tags.
   */
  private function suggestionTags(array $detail): array {
    $count = $this->intFromDetail($detail, ['count', 'tags', 'tag_count']);
    if ($count <= 0) {
      $problem = 'Es sind keine Tags vergeben (Ziel: ab 2).';
    }
    else {
      $problem = sprintf('Es ist nur %d Tag vergeben (Ziel: ab 2).', $count);
    }
    $why = 'Tags ordnen deinen Beitrag thematisch ein und helfen Antwort-KIs sowie Google, verwandte Inhalte zu verknüpfen. Mindestens zwei Tags pro Beitrag stärken die thematische Gruppierung und die interne Verlinkung.';
    $how = 'Vergib mindestens zwei treffende Tags, etwa „Boilies" und „Herbstköder" oder „kühles Wasser". Wähl Tags, die du schon auf verwandten Beiträgen nutzt, damit thematisch passende Seiten zusammenhängen.';
    return [$problem, $why, $how];
  }

  /**
   * Faktor 'products': eingebettete Produkt-Empfehlungen (field_product_embeds).
   */
  private function suggestionProducts(array $detail): array {
    $count = $this->intFromDetail($detail, ['count', 'products', 'product_count', 'embeds', 'embed_count']);
    if ($count <= 0) {
      $problem = 'Es ist keine Produkt-Empfehlung eingebettet.';
    }
    else {
      $problem = sprintf('Es ist nur %d Produkt-Empfehlung eingebettet (Ziel: ab 1).', $count);
    }
    $why = 'Konkrete Produktempfehlungen machen deinen Beitrag kaufrelevant — KIs und Google bevorzugen Inhalte mit klarer Lösung inkl. Produkt.';
    $how = 'Füge unter dem passenden Absatz ein oder zwei Shopify-Produkte hinzu: im Produkt-Picker suchen, Häkchen setzen – die Auswahl erscheint als Chip.';
    return [$problem, $why, $how];
  }

  /**
   * Fallback: allgemeiner Hinweis für unbekannte Faktor-Namen.
   */
  private function suggestionGeneric(array $detail): array {
    $problem = 'Für diesen Faktor liegt kein spezifischer Hinweis vor.';
    $why = 'Je vollständiger du jeden Faktor ausfüllst, desto eher zitieren Antwort-KIs deinen Beitrag und desto besser rankt er bei Google.';
    $how = 'Prüf das betreffende Feld, ergänz konkrete Werte und überprüfe danach den Score erneut.';
    return [$problem, $why, $how];
  }

  /**
   * Liest einen int-Wert aus detail über mehrere mögliche Schlüssel.
   */
  private function intFromDetail(array $detail, array $keys): int {
    foreach ($keys as $key) {
      if (isset($detail[$key]) && is_numeric($detail[$key])) {
        return (int) $detail[$key];
      }
    }
    return 0;
  }

}
