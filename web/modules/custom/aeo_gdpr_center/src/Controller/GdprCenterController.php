<?php

declare(strict_types=1);

namespace Drupal\aeo_gdpr_center\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\user\UserInterface;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\MarkdownConverter;

/**
 * Cockpit für DSGVO-Anfragen (Art. 15-17 DSGVO).
 */
final class GdprCenterController extends ControllerBase {

  /**
   * Status offener Anfragen; 'processed' und 'closed' sind erledigt.
   */
  public const OPEN_STATUSES = ['requested', 'building', 'reviewing'];

  /**
   * Übersicht: Kennzahlen, offene Anfragen, Fristen, Quick-Links, Audit-Log.
   *
   * @return array<mixed>
   *   Render-Array.
   */
  public function overview(): array {
    $storage = $this->entityTypeManager()->getStorage('gdpr_task');
    $now = \Drupal::time()->getRequestTime();
    $ids = $storage->getQuery()->accessCheck(FALSE)
      ->condition('status', self::OPEN_STATUSES, 'IN')
      ->sort('created', 'ASC')
      ->range(0, 50)
      ->execute();
    $rows = [];
    $overdue = 0;
    $soon = 0;
    /** @var \Drupal\Core\Entity\ContentEntityInterface[] $tasks */
    $tasks = $storage->loadMultiple($ids);
    foreach ($tasks as $task) {
      $created = (int) $task->get('created')->value;
      $due = $created + 30 * 86400;
      $days_left = (int) floor(($due - $now) / 86400);
      if ($days_left < 0) {
        $overdue++;
      }
      elseif ($days_left <= 10) {
        $soon++;
      }
      $account = $task->get('user_id')->entity;
      $name = '-';
      if ($account instanceof UserInterface) {
        $name = $account->getAccountName();
      }
      $rows[] = [
        $task->id(),
        $name,
        $this->statusLabel((string) $task->get('status')->value),
        date('d.m.Y', $created),
        date('d.m.Y', $due) . ' (' . $days_left . ')',
      ];
    }
    $build = [];
    $build['intro'] = [
      '#markup' => '<p>Cockpit für DSGVO-Auskunfts- und Löschanfragen. Frist: 30 Tage ab Eingang (Art. 12 Abs. 3 DSGVO).</p>',
    ];
    $build['stats'] = [
      '#markup' => '<p><strong>Offene Anfragen: ' . count($rows) . '</strong> — davon überfällig: ' . $overdue . ', in den nächsten 10 Tagen fällig: ' . $soon . '</p>',
    ];
    if ($overdue > 0) {
      $build['warn'] = [
        '#markup' => '<p style="color:#b00"><strong>Warnung:</strong> ' . $overdue . ' Anfrage(n) überschreiten die 30-Tage-Frist.</p>',
      ];
    }
    $build['tasks'] = [
      '#type' => 'table',
      '#header' => ['ID', 'Betroffener', 'Status', 'Eingegangen', 'Frist (Tage)'],
      '#rows' => $rows,
      '#empty' => 'Keine offenen Anfragen.',
    ];
    $link_defs = [
      ['Anfragen verwalten', '/admin/config/gdpr/summary'],
      ['DSGVO-Einstellungen', '/admin/config/gdpr'],
      ['DSGVO-Felder', '/admin/reports/fields/gdpr-fields'],
      ['Patchhistorie', '/admin/reports/patch-history'],
    ];
    $items = [];
    foreach ($link_defs as [$title, $path]) {
      $items[] = [
        '#type' => 'link',
        '#title' => $title,
        '#url' => Url::fromUri('internal:' . $path),
      ];
    }
    $build['links_title'] = ['#markup' => '<h2>Quick-Links</h2>'];
    $build['links'] = [
      '#theme' => 'item_list',
      '#items' => $items,
    ];
    $result = \Drupal::database()->query(
      'SELECT type, message, timestamp FROM {watchdog} WHERE type LIKE :t ORDER BY timestamp DESC LIMIT 10',
      [':t' => 'gdpr%']
    );
    $log_rows = [];
    foreach ($result as $record) {
      $log_rows[] = [
        date('d.m.Y H:i', (int) $record->timestamp),
        $record->type,
        mb_substr($record->message, 0, 120),
      ];
    }
    $build['log_title'] = ['#markup' => '<h2>Letzte Aktivitäten</h2>'];
    $build['log'] = [
      '#type' => 'table',
      '#header' => ['Zeit', 'Typ', 'Meldung'],
      '#rows' => $log_rows,
      '#empty' => 'Noch keine Aktivitäten im Protokoll.',
    ];
    return $build;
  }

  /**
   * Art.-30-Verzeichnis (Verzeichnis von Verarbeitungstätigkeiten) rendern.
   *
   * Liest die Markdown-Quelle des Moduls (art30.md) und stellt sie als HTML
   * dar — Single Source, kein HTML-Doppel.
   *
   * @return array<mixed>
   *   Render-Array.
   */
  public function art30(): array {
    $path = dirname(__DIR__, 2) . '/art30.md';
    if (!is_readable($path)) {
      return ['#markup' => '<p>Art.-30-Quelldatei nicht gefunden.</p>'];
    }
    $markdown = file_get_contents($path);
    if ($markdown === FALSE) {
      return ['#markup' => '<p>Art.-30-Quelldatei nicht lesbar.</p>'];
    }
    $env = new Environment([]);
    $env->addExtension(new CommonMarkCoreExtension());
    $env->addExtension(new TableExtension());
    $converter = new MarkdownConverter($env);
    $html = $converter->convert($markdown)->getContent();
    return ['#markup' => $html];
  }

  /**
   * Status-Label auf Deutsch.
   *
   * @param string $status
   *   Maschinenlesbarer Status der gdpr_task-Entität.
   *
   * @return string
   *   Anzeige-Label.
   */
  private function statusLabel(string $status): string {
    $map = [
      'requested' => 'Eingegangen',
      'building' => 'Daten werden erstellt',
      'reviewing' => 'Prüfung nötig',
      'processed' => 'Erledigt',
      'closed' => 'Abgeschlossen',
    ];
    return $map[$status] ?? $status;
  }

}
