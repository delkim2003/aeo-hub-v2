<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Controller;

use Drupal\aeo_analytics\Service\ChatAnalyticsServiceInterface;
use Drupal\Core\Controller\ControllerBase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Generiert den KI-Chat-Business-Report als PDF (dompdf) fuer einen
 * Datumsbereich. Der Live-Bericht im Dashboard bleibt unveraendert.
 */
final class ChatReportPdfController extends ControllerBase {

  public function __construct(
    private readonly ChatAnalyticsServiceInterface $chatAnalytics,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('aeo_analytics.chat_analytics'),
    );
  }

  public function generate(Request $request): Response {
    $from = (string) $request->query->get('from', '');
    $to = (string) $request->query->get('to', '');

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

    $stats = $this->chatAnalytics->getStatsForRange($from, $to);
    $report = $this->chatAnalytics->generateBusinessReportForRange($from, $to);

    $html = $this->buildPdfHtml($stats, $report, $from, $to);

    try {
      $dompdf = new \Dompdf\Dompdf();
      $dompdf->loadHtml($html);
      $dompdf->setPaper('A4', 'portrait');
      $dompdf->render();
      $output = $dompdf->output();
    }
    catch (\Throwable $e) {
      \Drupal::logger('aeo_analytics')->error('PDF generation failed: @msg', ['@msg' => $e->getMessage()]);
      return new Response('PDF-Generierung fehlgeschlagen.', 500);
    }

    $response = new Response($output);
    $response->headers->set('Content-Type', 'application/pdf');
    $response->headers->set('Content-Disposition', 'attachment; filename="aeo-chat-report_' . $from . '_' . $to . '.pdf"');
    $response->headers->set('Cache-Control', 'private');
    return $response;
  }

  private function buildPdfHtml(array $stats, array $report, string $from, string $to): string {
    $total = (int) ($stats['total_questions'] ?? 0);
    $rate = (float) ($stats['success_rate'] ?? 0);
    $avgLen = (int) ($stats['avg_answer_length'] ?? 0);
    $tokens = (int) ($stats['total_tokens'] ?? 0);
    $cost = (float) ($stats['cost_estimate'] ?? 0);
    $trend = $stats['trend'] ?? [];

    $data = $report['data'] ?? [];

    // Intent-Kategorien als horizontale Balken (dompdf-freundlich, kein SVG).
    $intentBars = '';
    if (!empty($data['intent_categories'])) {
      foreach ($data['intent_categories'] as $cat) {
        $pct = (float) ($cat['share_pct'] ?? 0);
        $name = htmlspecialchars((string) ($cat['category'] ?? ''));
        $intentBars .= '<div style="margin:4px 0;"><span style="font-size:11px;">' . $name . ' — ' . number_format($pct, 1, ',', '.') . '%</span>'
          . '<div style="background:#eee;height:8px;width:100%;"><div style="background:#003ecc;height:8px;width:' . min(100, $pct) . '%;"></div></div></div>';
      }
    }

    // Top-Fragen Tabelle.
    $topRows = '';
    foreach (array_slice($stats['top_questions'] ?? [], 0, 10) as $q) {
      $topRows .= '<tr><td>' . htmlspecialchars((string) ($q['stem'] ?? '')) . '</td>'
        . '<td style="text-align:right;">' . (int) ($q['count'] ?? 0) . '</td>'
        . '<td style="text-align:right;">' . number_format((float) ($q['answered_ok_rate'] ?? 0), 1, ',', '.') . ' %</td></tr>';
    }

    // Wissenslücken.
    $gapItems = '';
    foreach (array_slice($stats['knowledge_gaps'] ?? [], 0, 10) as $g) {
      $gapItems .= '<li>' . htmlspecialchars((string) ($g['stem'] ?? '')) . ' (' . (int) ($g['count'] ?? 0) . '×)</li>';
    }

    // Empfehlungen.
    $recItems = '';
    foreach (($data['recommendations'] ?? []) as $rec) {
      $text = is_string($rec) ? $rec : (is_array($rec) ? implode(': ', array_filter(array_map('strval', $rec))) : '');
      if ($text !== '') {
        $recItems .= '<li>' . htmlspecialchars($text) . '</li>';
      }
    }

    $trendText = '—';
    if (!empty($trend['previous']) && (int) $trend['previous'] > 0) {
      $delta = (int) ($trend['current'] ?? 0) - (int) $trend['previous'];
      $trendText = ($delta >= 0 ? '+' : '') . $delta . ' vs. Vorperiode';
    }

    $now = date('d.m.Y H:i');
    $reportType = ($report['report_type'] ?? '') === 'llm' ? 'LLM-Bericht' : 'Statistische Zusammenfassung';

    return '<!DOCTYPE html><html><head><meta charset="utf-8"><style>'
      . 'body{font-family:DejaVu Sans,sans-serif;font-size:12px;color:#1f2937;margin:24px;}'
      . 'h1{color:#003ecc;font-size:20px;margin-bottom:2px;}'
      . 'h2{color:#003ecc;font-size:15px;border-bottom:2px solid #003ecc;padding-bottom:4px;margin-top:20px;}'
      . 'h3{font-size:12px;margin:12px 0 4px;}'
      . 'table{width:100%;border-collapse:collapse;margin:8px 0;}'
      . 'th,td{border:1px solid #d1d5db;padding:6px 8px;text-align:left;font-size:11px;}'
      . 'th{background:#f3f4f6;}'
      . '.kpi td{font-size:13px;font-weight:bold;text-align:center;padding:10px;background:#f8fafc;}'
      . '.footer{margin-top:28px;font-size:9px;color:#9ca3af;border-top:1px solid #e5e7eb;padding-top:6px;}'
      . 'ul{margin:6px 0 6px 18px;padding:0;}li{margin-bottom:4px;font-size:11px;}'
      . '</style></head><body>'
      . '<h1>KI-Chat Business-Bericht</h1>'
      . '<div style="color:#6b7280;font-size:11px;">Watercraft Baits · Zeitraum ' . htmlspecialchars($from) . ' bis ' . htmlspecialchars($to) . ' · Generiert ' . $now . ' · ' . $reportType . '</div>'
      . '<table class="kpi"><tr>'
      . '<td>Anfragen<br>' . $total . '</td>'
      . '<td>Beantwortungsquote<br>' . ($total > 0 ? number_format($rate, 1, ',', '.') . ' %' : '—') . '</td>'
      . '<td>Trend<br>' . $trendText . '</td>'
      . '<td>Ø Antwortlänge<br>' . $avgLen . ' Zeichen</td>'
      . '<td>Token / Kosten<br>' . number_format($tokens, 0, ',', '.') . ' / ' . number_format($cost, 2, ',', '.') . ' €</td>'
      . '</tr></table>'
      . ($intentBars !== '' ? '<h2>Intent-Kategorien</h2>' . $intentBars : '')
      . '<h2>Top-Fragen</h2><table><tr><th>Frage</th><th>Anzahl</th><th>Beantwortungsquote</th></tr>' . ($topRows ?: '<tr><td colspan="3">Keine Daten</td></tr>') . '</table>'
      . '<h2>Wissenslücken</h2>' . ($gapItems !== '' ? '<ul>' . $gapItems . '</ul>' : '<p>Keine Wissenslücken — alle Fragen beantwortet.</p>')
      . ($recItems !== '' ? '<h2>Handlungsempfehlungen</h2><ul>' . $recItems . '</ul>' : '')
      . '<div class="footer">Anonymisierte aggregierte Kennzahlen — keine personenbezogenen Daten. '
      . 'Chat-Anfragen werden ohne Personenbezug gespeichert und nach 30 Tagen automatisch gelöscht.</div>'
      . '</body></html>';
  }

}
