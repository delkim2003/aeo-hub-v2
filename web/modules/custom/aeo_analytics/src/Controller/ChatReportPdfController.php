<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Controller;

use Dompdf\Dompdf;
use Drupal\aeo_analytics\Service\ChatAnalyticsServiceInterface;
use Drupal\aeo_hub\Service\AiRateLimit;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Generates KI-Chat-Business-Report as PDF (dompdf) for a date range. The live report in the dashboard stays unchanged.
 */
final class ChatReportPdfController extends ControllerBase {

  public function __construct(
    private readonly ChatAnalyticsServiceInterface $chatAnalytics,
    LoggerChannelFactoryInterface $logger_factory,
    private readonly AiRateLimit $rateLimit,
  ) {
    $this->loggerFactory = $logger_factory;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('aeo_analytics.chat_analytics'),
      $container->get('logger.factory'),
      $container->get('aeo_hub.ai_rate_limit'),
    );
  }

  /**
   * Generates the chat report PDF for the given date range.
   *
   * Bewusst ohne eigene Route: Aufruf nur aus dem POST von ChatReportPdfForm,
   * weil der Export einen LLM-Aufruf ausloesen kann (N14).
   */
  public function generate(string $from, string $to): Response {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)
      || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
      return new Response('Ungültiges Datumsformat. Erwartet: from=YYYY-MM-DD&to=YYYY-MM-DD', 400);
    }

    $start = strtotime($from . ' 00:00:00');
    $end = strtotime($to . ' 23:59:59');
    if ($start === FALSE || $end === FALSE || $end < $start) {
      return new Response('Ungültiger Zeitraum (von muss vor bis liegen).', 400);
    }
    if (($end - $start) > 90 * 86400) {
      return new Response('Zeitraum zu groß (max. 90 Tage).', 400);
    }

    if (!$this->rateLimit->acquire(AiRateLimit::EVENT_REPORT_PDF)) {
      return new Response((string) AiRateLimit::message(), 429, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    $stats = $this->chatAnalytics->getStatsForRange($from, $to);
    $report = $this->chatAnalytics->generateBusinessReportForRange($from, $to);

    $html = $this->buildPdfHtml($stats, $report, $from, $to);

    try {
      $dompdf = new Dompdf();
      $dompdf->loadHtml($html);
      $dompdf->setPaper('A4', 'portrait');
      $dompdf->render();
      $output = $dompdf->output();
    }
    catch (\Throwable $e) {
      $this->loggerFactory->get('aeo_analytics')->error('PDF generation failed: @msg', ['@msg' => $e->getMessage()]);
      return new Response('PDF-Generierung fehlgeschlagen.', 500);
    }

    $response = new Response($output);
    $response->headers->set('Content-Type', 'application/pdf');
    $response->headers->set('Content-Disposition', 'attachment; filename="aeo-chat-report_' . $from . '_' . $to . '.pdf"');
    $response->headers->set('Cache-Control', 'private');
    return $response;
  }

  /**
   * Builds the PDF HTML content from stats and report data.
   */
  private function buildPdfHtml(array $stats, array $report, string $from, string $to): string {
    $total = (int) ($stats['total_questions'] ?? 0);
    $rate = (float) ($stats['success_rate'] ?? 0);
    $avgLen = (int) ($stats['avg_answer_length'] ?? 0);
    $tokens = (int) ($stats['total_tokens'] ?? 0);
    $cost = (float) ($stats['cost_estimate'] ?? 0);
    $trend = $stats['trend'] ?? [];
    $gaps = $stats['knowledge_gaps'] ?? [];
    $daily = array_slice($stats['daily'] ?? [], -14);

    $data = $report['data'] ?? [];
    $reportType = ($report['report_type'] ?? '') === 'llm' ? 'LLM-Bericht' : 'Statistische Zusammenfassung';
    $now = date('d.m.Y H:i');

    // ── Executive Summary (deterministisch aus Stats + LLM) ──
    $trendText = '—';
    if (!empty($trend['previous']) && (int) $trend['previous'] > 0) {
      $delta = (int) ($trend['current'] ?? 0) - (int) $trend['previous'];
      $trendText = ($delta >= 0 ? '+' : '') . $delta . ' Anfragen vs. Vorperiode';
    }
    $topStem = !empty($stats['top_questions']) ? (string) $stats['top_questions'][0]['stem'] : '—';
    $sentimentText = '';
    if (isset($data['sentiment'])) {
      $sentimentText = ' Stimmung: ' . $this->llmValueToString($data['sentiment']) . '.';
    }
    $summary = 'Im Zeitraum ' . $from . ' bis ' . $to . ' wurden ' . $total . ' Chat-Anfragen gestellt. '
      . ($total > 0 ? number_format($rate, 1, ',', '.') . ' % konnten direkt beantwortet werden (Containment), '
        . count($gaps) . ' wiederkehrende Wissenslücken wurden erkannt. ' : '')
      . 'Häufigstes Thema: „' . $topStem . '". '
      . ($trendText !== '—' ? 'Trend: ' . $trendText . '.' : '')
      . $sentimentText;

    // ── Intent-Kategorien: horizontale Balken mit Farben (dompdf-freundlich) ──
    $intentBars = '';
    $colors = ['#003ecc', '#16a34a', '#f59e0b', '#ef4444', '#94a3b8', '#64748b'];
    if (!empty($data['intent_categories'])) {
      $i = 0;
      foreach ($data['intent_categories'] as $cat) {
        $pct = (float) ($cat['share_pct'] ?? 0);
        $name = htmlspecialchars((string) ($cat['category'] ?? ''));
        $color = $colors[$i % count($colors)];
        $intentBars .= '<div style="margin:5px 0;">'
          . '<div style="font-size:11px;margin-bottom:2px;"><strong>' . $name . '</strong> — ' . number_format($pct, 1, ',', '.') . ' %</div>'
          . '<div style="background:#e5e7eb;height:12px;width:100%;"><div style="background:' . $color . ';height:12px;width:' . min(100, $pct) . '%;display:block;"></div></div>'
          . '</div>';
        $i++;
      }
    }

    // ── Top-Themen (LLM) ──
    $themesHtml = '';
    if (!empty($data['top_themes'])) {
      $items = $this->llmListItems($data['top_themes']);
      $themesHtml = '<h2>Top-Themen</h2><ul>' . $items . '</ul>';
    }

    // ── Produktinteresse (LLM) ──
    $productHtml = '';
    if (isset($data['product_interest']) && $data['product_interest'] !== '') {
      $productHtml = '<h2>Produktinteresse</h2><div class="box">' . htmlspecialchars($this->llmValueToString($data['product_interest'])) . '</div>';
    }

    // ── Sentiment (LLM) ──
    $sentimentHtml = '';
    if (isset($data['sentiment']) && $data['sentiment'] !== '') {
      $sentimentHtml = '<h2>Stimmung</h2><div class="box">' . htmlspecialchars($this->llmValueToString($data['sentiment'])) . '</div>';
    }

    // ── Tägliche Anfragen: Balken-Chart (letzte 14 Tage) ──
    $dailyChart = '';
    if (!empty($daily)) {
      $maxDaily = max(1, max(array_map(static fn (array $d): int => (int) ($d['count'] ?? 0), $daily)));
      $rows = [];
      foreach ($daily as $d) {
        $c = (int) ($d['count'] ?? 0);
        $pct = round(($c / $maxDaily) * 100, 1);
        $rows[] = '<div style="margin:2px 0;font-size:9px;">'
          . '<span style="display:inline-block;width:52px;">' . htmlspecialchars(substr((string) ($d['date'] ?? ''), 5)) . '</span>'
          . '<span style="display:inline-block;background:#003ecc;height:10px;width:' . max(2, $pct) . '%;"></span>'
          . '<span style="margin-left:4px;">' . $c . '</span></div>';
      }
      $dailyChart = '<h2>Tägliche Anfragen (letzte 14 Tage)</h2>' . implode('', $rows);
    }

    // ── Top-Fragen Tabelle ──
    $topRows = '';
    foreach (array_slice($stats['top_questions'] ?? [], 0, 10) as $q) {
      $topRows .= '<tr><td>' . htmlspecialchars((string) ($q['stem'] ?? '')) . '</td>'
        . '<td style="text-align:right;">' . (int) ($q['count'] ?? 0) . '</td>'
        . '<td style="text-align:right;">' . number_format((float) ($q['answered_ok_rate'] ?? 0), 1, ',', '.') . ' %</td></tr>';
    }

    // ── Wissenslücken (LLM mit content_empfehlung, sonst Stats) ──
    $gapItems = '';
    if (!empty($data['knowledge_gaps'])) {
      foreach (array_slice($data['knowledge_gaps'], 0, 10) as $g) {
        if (is_array($g)) {
          $stem = (string) ($g['gap'] ?? $g['stem'] ?? $g['question'] ?? '');
          $rec = (string) ($g['content_empfehlung'] ?? $g['empfehlung'] ?? '');
          $gapItems .= '<li><strong>' . htmlspecialchars($stem !== '' ? $stem : json_encode($g)) . '</strong>'
            . ($rec !== '' ? ' — Empfehlung: ' . htmlspecialchars($rec) : '') . '</li>';
        }
        else {
          $gapItems .= '<li>' . htmlspecialchars((string) $g) . '</li>';
        }
      }
    }
    elseif (!empty($gaps)) {
      foreach (array_slice($gaps, 0, 10) as $g) {
        $gapItems .= '<li>' . htmlspecialchars((string) ($g['stem'] ?? '')) . ' (' . (int) ($g['count'] ?? 0) . '×)</li>';
      }
    }

    // ── Handlungsempfehlungen (LLM) ──
    $recItems = '';
    if (!empty($data['recommendations'])) {
      $recItems = $this->llmListItems($data['recommendations']);
    }

    return '<!DOCTYPE html><html><head><meta charset="utf-8"><style>'
      . 'body{font-family:DejaVu Sans,sans-serif;font-size:12px;color:#1f2937;margin:28px;}'
      . 'h1{color:#003ecc;font-size:20px;margin-bottom:2px;}'
      . 'h2{color:#003ecc;font-size:14px;border-bottom:2px solid #003ecc;padding-bottom:4px;margin-top:18px;}'
      . 'table{width:100%;border-collapse:collapse;margin:8px 0;}'
      . 'th,td{border:1px solid #d1d5db;padding:6px 8px;text-align:left;font-size:11px;}'
      . 'th{background:#f3f4f6;}'
      . '.kpi td{font-size:12px;font-weight:bold;text-align:center;padding:10px;background:#f8fafc;border:1px solid #d1d5db;}'
      . '.summary{background:#f0f5ff;border-left:4px solid #003ecc;padding:10px 12px;font-size:11px;margin:10px 0;}'
      . '.box{background:#f9fafb;border:1px solid #e5e7eb;padding:8px 10px;font-size:11px;margin:6px 0;}'
      . 'ul{margin:6px 0 6px 18px;padding:0;}li{margin-bottom:4px;font-size:11px;}'
      . '.footer{margin-top:28px;font-size:9px;color:#9ca3af;border-top:1px solid #e5e7eb;padding-top:6px;}'
      . '</style></head><body>'
      . '<h1>KI-Chat Business-Bericht</h1>'
      . '<div style="color:#6b7280;font-size:11px;">Watercraft Baits · ' . $reportType . ' · Zeitraum ' . htmlspecialchars($from) . ' bis ' . htmlspecialchars($to) . ' · Generiert ' . $now . '</div>'
      . '<div class="summary"><strong>Executive Summary:</strong> ' . htmlspecialchars($summary) . '</div>'
      . '<table class="kpi"><tr>'
      . '<td>Anfragen<br>' . $total . '</td>'
      . '<td>Beantwortungsquote<br>' . ($total > 0 ? number_format($rate, 1, ',', '.') . ' %' : '—') . '</td>'
      . '<td>Trend<br>' . htmlspecialchars($trendText) . '</td>'
      . '<td>Ø Antwortlänge<br>' . $avgLen . ' Zeichen</td>'
      . '<td>Token / Kosten<br>' . number_format($tokens, 0, ',', '.') . ' / ' . number_format($cost, 2, ',', '.') . ' €</td>'
      . '</tr></table>'
      . ($intentBars !== '' ? '<h2>Intent-Kategorien (Kundenabsichten)</h2>' . $intentBars : '')
      . $themesHtml
      . $productHtml
      . $sentimentHtml
      . $dailyChart
      . '<h2>Top-Fragen</h2><table><tr><th>Frage</th><th>Anzahl</th><th>Beantwortungsquote</th></tr>' . ($topRows ?: '<tr><td colspan="3">Keine Daten</td></tr>') . '</table>'
      . '<h2>Wissenslücken</h2>' . ($gapItems !== '' ? '<ul>' . $gapItems . '</ul>' : '<p>Keine Wissenslücken — alle Fragen beantwortet.</p>')
      . ($recItems !== '' ? '<h2>Handlungsempfehlungen</h2><ul>' . $recItems . '</ul>' : '')
      . '<div class="footer">Anonymisierte aggregierte Kennzahlen — keine personenbezogenen Daten. '
      . 'Chat-Anfragen werden ohne Personenbezug gespeichert und nach 30 Tagen automatisch gelöscht.</div>'
      . '</body></html>';
  }

  /**
   * Converts LLM values (string or array of strings/arrays) into an HTML list. All values htmlspecialchars().
   *
   * @param mixed $value
   *   The value to convert.
   */
  private function llmListItems(mixed $value): string {
    $items = [];
    $flat = is_array($value) ? $value : [$value];
    foreach ($flat as $item) {
      if (is_array($item)) {
        $parts = [];
        foreach ($item as $k => $v) {
          if (is_string($v) || is_int($v) || is_float($v)) {
            $parts[] = (string) $v;
          }
        }
        $text = implode(': ', $parts);
      }
      else {
        $text = (string) $item;
      }
      if ($text !== '') {
        $items[] = htmlspecialchars($text);
      }
    }
    return '<li>' . implode('</li><li>', $items) . '</li>';
  }

  /**
   * LLM value as readable string (string directly, array as list text).
   *
   * Liefert unescapten Text: Aufrufer escapen Schluessel und Werte zusammen.
   *
   * @param mixed $value
   *   The value to convert.
   */
  private function llmValueToString(mixed $value): string {
    if (is_string($value)) {
      return $value;
    }
    if (is_array($value)) {
      $items = [];
      foreach ($value as $item) {
        if (is_string($item)) {
          $items[] = $item;
        }
        elseif (is_array($item)) {
          $parts = [];
          foreach ($item as $k => $v) {
            if (is_string($v)) {
              // Numerische Array-Keys (0,1,2) nicht mit ausgeben.
              $parts[] = is_int($k) ? $v : $k . ': ' . $v;
            }
          }
          $items[] = implode('; ', $parts);
        }
      }
      return implode('. ', $items);
    }
    return '';
  }

}
