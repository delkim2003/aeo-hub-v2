<?php

declare(strict_types=1);

namespace Drupal\aeo_teamer_data\Controller;

use Drupal\aeo_teamer_data\Form\TeamerDataTableForm;
use Drupal\aeo_teamer_data\TeamerDataStore;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Controller fuer die Teamer-Daten-Adminseite und den CSV-Export.
 */
final class TeamerDataController extends ControllerBase {

  /**
   * Constructs a TeamerDataController.
   *
   * @param \Drupal\aeo_teamer_data\TeamerDataStore $store
   *   Der Teamer-Daten-Store.
   */
  public function __construct(
    private readonly TeamerDataStore $store,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('aeo_teamer_data.store'),
    );
  }

  /**
   * Uebersicht mit Zaehlern, Tabelle und Umschalt-Buttons.
   *
   * @return array<string, mixed>
   *   Render-Array der Seite.
   */
  public function dashboard(): array {
    $counts = $this->store->getCounts();

    $build = [
      '#type' => 'container',
      '#attributes' => ['class' => ['aeo-teamer-data']],
    ];
    $build['summary'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#attributes' => ['class' => ['aeo-teamer-data-summary']],
      '#value' => $this->t('Gesamt-Einträge: @gesamt · Offen: @offen · Abgearbeitet: @abgearbeitet', [
        '@gesamt' => $counts['gesamt'],
        '@offen' => $counts['offen'],
        '@abgearbeitet' => $counts['abgearbeitet'],
      ]),
    ];
    $build['export'] = [
      '#type' => 'link',
      '#title' => $this->t('CSV exportieren'),
      '#url' => Url::fromRoute('aeo_teamer_data.export'),
      '#attributes' => ['class' => ['aeo-teamer-data-export']],
    ];
    $build['table'] = $this->formBuilder()->getForm(
      TeamerDataTableForm::class
    );

    return $build;
  }

  /**
   * Exportiert alle Eintraege als CSV (Semikolon-getrennt).
   *
   * @return \Symfony\Component\HttpFoundation\Response
   *   CSV-Antwort als Download.
   */
  public function export(): Response {
    $handle = fopen('php://temp', 'r+');
    if ($handle === FALSE) {
      throw new \RuntimeException('CSV-Zwischenspeicher nicht verfuegbar.');
    }
    // BOM, damit Excel die Umlaute als UTF-8 liest.
    fwrite($handle, "\xEF\xBB\xBF");
    fputcsv($handle, ['zeit', 'name', 'email', 'status'], ';', '"', '');
    foreach ($this->store->getEntries() as $entry) {
      fputcsv($handle, array_map($this->escapeCsvCell(...), [
        $entry['zeit'],
        $entry['name'],
        $entry['email'],
        $entry['status'],
      ]), ';', '"', '');
    }
    rewind($handle);
    $csv = (string) stream_get_contents($handle);
    fclose($handle);

    return new Response($csv, 200, [
      'Content-Type' => 'text/csv; charset=UTF-8',
      'Content-Disposition' => 'attachment; filename="teamer-daten.csv"',
    ]);
  }

  /**
   * Entschaerft eine CSV-Zelle gegen Formel-Ausfuehrung (OWASP).
   *
   * Werte mit fuehrendem =, +, -, @, TAB oder CR bekommen ein Hochkomma
   * vorangestellt. Der Inhalt bleibt vollstaendig erhalten.
   *
   * @param string $cell
   *   Der rohe Zellwert.
   *
   * @return string
   *   Der Wert, den Excel und LibreOffice als Text behandeln.
   */
  private function escapeCsvCell(string $cell): string {
    if ($cell !== '' && str_contains("=+-@\t\r", $cell[0])) {
      return "'" . $cell;
    }
    return $cell;
  }

}
