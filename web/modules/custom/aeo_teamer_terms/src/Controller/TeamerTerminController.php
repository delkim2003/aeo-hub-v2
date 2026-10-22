<?php

declare(strict_types=1);

namespace Drupal\aeo_teamer_terms\Controller;

use Drupal\aeo_teamer_terms\Entity\TeamerTermin;
use Drupal\Core\Access\CsrfTokenGenerator;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Controller fuer die Teamer-Termine Monatsansicht + Teilnehmer-Anmeldung.
 */
final class TeamerTerminController extends ControllerBase implements ContainerInjectionInterface {

  /**
   * The CSRF token generator.
   */
  private readonly CsrfTokenGenerator $csrfToken;

  /**
   * The time service.
   */
  private readonly TimeInterface $time;

  /**
   * Constructs a TeamerTerminController.
   */
  public function __construct(
    CsrfTokenGenerator $csrf_token,
    TimeInterface $time,
  ) {
    $this->csrfToken = $csrf_token;
    $this->time = $time;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('csrf_token'),
      $container->get('datetime.time'),
    );
  }

  /**
   * Monatsansicht der Teamer-Termine.
   *
   * Termine EINMAL holen (datum BETWEEN Monatsstart..Ende,
   * accessCheck(FALSE), sort datum ASC), in Tages-Buckets splitten.
   */
  public function monatsansicht(): array {
    $request = \Drupal::request();
    $monat = (string) ($request->query->get('monat') ?? '');
    if (!preg_match('/^\d{4}-\d{2}$/', $monat)) {
      $monat = date('Y-m', $this->time->getRequestTime());
    }
    [$year_str, $month_str] = explode('-', $monat);
    $year = (int) $year_str;
    $month = (int) $month_str;

    // Monatsanfang / Monatsende (ISO 8601, Drupal datetime storage format).
    $days_in_month = (int) date('t', mktime(0, 0, 0, $month, 1, $year));
    $month_start = sprintf('%04d-%02d-01T00:00:00', $year, $month);
    $month_end = sprintf('%04d-%02d-%02dT23:59:59', $year, $month, $days_in_month);

    // Termine EINMAL holen (accessCheck(FALSE) — View-Permission regelt der
    // Route-Requirement, nicht die Entity-Query).
    $storage = $this->entityTypeManager()->getStorage('teamer_termin');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('datum', [$month_start, $month_end], 'BETWEEN')
      ->sort('datum', 'ASC')
      ->execute();
    $termine = $storage->loadMultiple($ids);

    // Tages-Buckets (key = Tag im Monat, value = array von TeamerTermin).
    $buckets = [];
    foreach ($termine as $termin) {
      $datum = (string) ($termin->get('datum')->value ?? '');
      if ($datum === '') {
        continue;
      }
      $day = (int) date('j', strtotime($datum));
      $buckets[$day][] = $termin;
    }

    // Monatsraster (Grid 7 Spalten Mo-So, Heute hervorgehoben).
    $first_weekday = (int) date('N', mktime(0, 0, 0, $month, 1, $year));
    $today_str = date('Y-m-d', $this->time->getRequestTime());

    $grid_cells = [];
    for ($i = 1; $i < $first_weekday; $i++) {
      $grid_cells[] = ['empty' => TRUE];
    }
    for ($day = 1; $day <= $days_in_month; $day++) {
      $date_str = sprintf('%04d-%02d-%02d', $year, $month, $day);
      $day_termine = $buckets[$day] ?? [];
      $dots = [];
      foreach ($day_termine as $termin) {
        $typ = $termin->getTyp() ?? 'meeting';
        $dots[] = ['typ' => $typ];
      }
      $grid_cells[] = [
        'empty' => FALSE,
        'day' => $day,
        'is_today' => $date_str === $today_str,
        'dots' => $dots,
      ];
    }

    // Navigation „‹ Voriger / Monat Jahr / Nächster ›".
    $prev_month = date('Y-m', mktime(0, 0, 0, $month - 1, 1, $year));
    $next_month = date('Y-m', mktime(0, 0, 0, $month + 1, 1, $year));
    $monatsnamen = [1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
    $month_label = $monatsnamen[(int) $month] . ' ' . $year;
    $prev_url = Url::fromRoute('aeo_teamer_terms.monatsansicht', ['monat' => $prev_month])->toString();
    $next_url = Url::fromRoute('aeo_teamer_terms.monatsansicht', ['monat' => $next_month])->toString();

    // Tagesliste des Monats als Tabelle (Zellen mit data-label — Mobile-Cards
    // Utility des Themes greift automatisch).
    $day_list_table = $this->buildDayListTable($buckets, $monat);

    return [
      '#theme' => 'teamer_termine_monat',
      '#month_label' => $month_label,
      '#prev_url' => $prev_url,
      '#next_url' => $next_url,
      '#weekdays' => ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'],
      '#grid_cells' => $grid_cells,
      '#day_list' => $day_list_table,
      '#attached' => [
        'library' => ['aeo_teamer_terms/monatsansicht'],
      ],
      '#cache' => [
        'contexts' => ['user', 'url.query_args:monat'],
        'tags' => ['teamer_termin:list'],
      ],
    ];
  }

  /**
   * Baut die Tageslisten-Tabelle fuer die Monatsansicht.
   *
   * Zellen mit data-label (Mobile-Cards Utility des Themes).
   */
  private function buildDayListTable(array $buckets, string $monat): array {
    $uid = (int) $this->currentUser()->id();
    $is_admin = $this->currentUser()->hasPermission('administer teamer terms');

    $rows = [];
    foreach ($buckets as $day => $day_termine) {
      foreach ($day_termine as $termin) {
        $rows[] = $this->buildTerminRow($termin, $uid, $is_admin, $monat);
      }
    }

    return [
      '#theme' => 'table',
      '#header' => [
        (string) $this->t('Datum'),
        (string) $this->t('Typ'),
        (string) $this->t('Titel'),
        (string) $this->t('Ort'),
        (string) $this->t('Uhrzeit'),
        (string) $this->t('Beschreibung'),
        (string) $this->t('Aktionen'),
      ],
      '#rows' => $rows,
      '#empty' => (string) $this->t('Keine Termine in diesem Monat.'),
      '#attributes' => ['class' => ['teamer-termine-day-list']],
    ];
  }

  /**
   * Baut eine Tabellen-Zeile fuer einen Termin (mit Anmelde-Button + Edit).
   */
  private function buildTerminRow(TeamerTermin $termin, int $uid, bool $is_admin, string $monat): array {
    $datum = (string) ($termin->get('datum')->value ?? '');
    $ende = (string) ($termin->get('ende')->value ?? '');
    $ort = (string) ($termin->get('ort')->value ?? '');
    $beschreibung = (string) ($termin->get('beschreibung')->value ?? '');
    $typ = $termin->getTyp() ?? 'meeting';

    $datum_display = $datum !== '' ? date('d.m.Y', strtotime($datum)) : '-';
    $uhrzeit = $datum !== '' ? date('H:i', strtotime($datum)) : '-';
    if ($ende !== '') {
      $uhrzeit .= ' - ' . date('H:i', strtotime($ende));
    }
    $beschreibung_kurz = mb_strlen($beschreibung) > 80
      ? mb_substr(strip_tags($beschreibung), 0, 80) . '…'
      : strip_tags($beschreibung);

    $typ_labels = ['meeting' => 'Meeting', 'event' => 'Event', 'deadline' => 'Deadline'];
    $typ_label = $typ_labels[$typ] ?? ucfirst($typ);

    // Anmelde-Button + Teilnehmer-Zaehler.
    $anmelde_html = $this->buildAnmeldeButton($termin, $uid, $monat);

    // Edit-Link nur fuer eigene Termine (oder Admins).
    $edit_html = '';
    $owner_id = (int) $termin->get('uid')->target_id;
    if ($is_admin || $owner_id === $uid) {
      $edit_url = Url::fromRoute('entity.teamer_termin.edit_form', ['teamer_termin' => $termin->id()]);
      $edit_html = '<a href="' . $edit_url->toString() . '" class="teamer-termin-edit-link">' . $this->t('Bearbeiten') . '</a>';
    }

    $aktionen_markup = $anmelde_html . ($edit_html !== '' ? ' ' . $edit_html : '');

    return [
      ['data' => $datum_display, 'data-label' => (string) $this->t('Datum')],
      ['data' => ['#markup' => '<span class="teamer-termin-typ-chip typ-' . $typ . '">' . $typ_label . '</span>'], 'data-label' => (string) $this->t('Typ')],
      ['data' => (string) $termin->label(), 'data-label' => (string) $this->t('Titel')],
      ['data' => $ort !== '' ? $ort : '-', 'data-label' => (string) $this->t('Ort')],
      ['data' => $uhrzeit, 'data-label' => (string) $this->t('Uhrzeit')],
      ['data' => $beschreibung_kurz !== '' ? $beschreibung_kurz : '-', 'data-label' => (string) $this->t('Beschreibung')],
      ['data' => ['#markup' => Markup::create($aktionen_markup)], 'data-label' => (string) $this->t('Aktionen')],
    ];
  }

  /**
   * Baut den Anmelde-Button (POST-Form mit CSRF-Token) + Teilnehmer-Zaehler.
   *
   * Link mit csrf-Token via Url::fromRoute(...)->toString() — Form-Action
   * enthaelt den Token als Query-Parameter.
   */
  private function buildAnmeldeButton(TeamerTermin $termin, int $uid, string $monat): string {
    if ($uid <= 0) {
      $count = $termin->teilnehmerCount();
      return '<span class="teamer-termin-teilnehmer-count">' . $count . ' Teamer kommen</span>';
    }

    $is_registered = $termin->hasTeilnehmer($uid);
    $count = $termin->teilnehmerCount();

    $token_value = 'aeo_teamer_terms.anmelden:' . $termin->id();
    $token = $this->csrfToken->get($token_value);
    $url = Url::fromRoute('aeo_teamer_terms.anmelden', [
      'teamer_termin' => $termin->id(),
      'token' => $token,
      'monat' => $monat,
    ]);
    $action = $url->toString();

    $button_label = $is_registered ? 'Abmelden' : 'Ich komme';
    $active_class = $is_registered ? ' active' : '';

    $html = '<form method="post" action="' . $action . '" class="teamer-termin-anmelden-form">';
    $html .= '<button type="submit" class="teamer-termin-anmelden-button' . $active_class . '">' . $button_label . '</button>';
    $html .= '</form>';
    $html .= '<span class="teamer-termin-teilnehmer-count">' . $count . ' Teamer kommen</span>';
    return $html;
  }

  /**
   * Toggle Teilnehmer-Anmeldung fuer den aktuellen User.
   *
   * Route: aeo_teamer_terms.anmelden (POST, permission: create teamer terms).
   * Prueft ob aktueller User in `teilnehmer` — ja: entfernen (Abmelden),
   * nein: hinzufuegen (Anmelden). Redirect zurueck auf Monatsansicht.
   */
  public function toggleAnmeldung($teamer_termin, Request $request): RedirectResponse {
    if (!$teamer_termin instanceof TeamerTermin) {
      throw new AccessDeniedHttpException();
    }

    // CSRF-Token aus Query-Parameter validieren (Form-Action enthielt den
    // Token via Url::fromRoute(...)->toString()).
    $token = (string) ($request->query->get('token') ?? '');
    $token_value = 'aeo_teamer_terms.anmelden:' . $teamer_termin->id();
    if (!$this->csrfToken->validate($token, $token_value)) {
      $this->messenger()->addError($this->t('Ungueltiges Sicherheitstoken.'));
      return new RedirectResponse(Url::fromRoute('aeo_teamer_terms.monatsansicht')->toString());
    }

    $uid = (int) $this->currentUser()->id();
    if ($uid <= 0) {
      throw new AccessDeniedHttpException();
    }

    if ($teamer_termin->hasTeilnehmer($uid)) {
      $teamer_termin->removeTeilnehmer($uid);
      $teamer_termin->save();
      $this->messenger()->addStatus($this->t('Du hast dich fuer %title abgemeldet.', ['%title' => $teamer_termin->label()]));
    }
    else {
      $teamer_termin->addTeilnehmer($uid);
      $teamer_termin->save();
      $this->messenger()->addStatus($this->t('Du hast dich fuer %title angemeldet.', ['%title' => $teamer_termin->label()]));
    }

    // Redirect zurueck auf Monatsansicht (?monat= uebernehmen).
    $monat = (string) ($request->query->get('monat') ?? '');
    $url = Url::fromRoute('aeo_teamer_terms.monatsansicht');
    if (preg_match('/^\d{4}-\d{2}$/', $monat)) {
      $url->setOption('query', ['monat' => $monat]);
    }
    return new RedirectResponse($url->toString());
  }

}