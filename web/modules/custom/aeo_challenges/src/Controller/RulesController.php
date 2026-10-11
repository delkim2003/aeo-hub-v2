<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Controller for the teamer rules page.
 */
final class RulesController extends ControllerBase implements ContainerInjectionInterface {

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self();
  }

  /**
   * Renders the rulebook page.
   *
   * @return array
   *   A render array.
   */
  public function rules(): array {
    $sections = [
      [
        '#type' => 'html_tag',
        '#tag' => 'h2',
        '#value' => $this->t('Was zählt / was zählt nicht'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Ein Beitrag zählt, wenn er neu erstellt und erstmalig veröffentlicht wird. Nicht: Bearbeitung bestehender Beiträge, erneute Veröffentlichung (Re-Publish), Übersetzungen oder Entwürfe. Zulässige Inhaltstypen: Blog, Product, Promotion, Event.'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Beispiel: Du schreibst einen neuen Blog-Artikel und veröffentlichst ihn – das zählt. Du änderst später das Datum und publizierst neu – das zählt nicht.'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'h2',
        '#value' => $this->t('Credits'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Pro anerkanntem Beitrag erhältst du die in der Challenge festgelegten Credits (credits_per_unit). Dein Guthaben berechnet sich aus allen Gutschriften abzüglich aller Einlösungen. Ein negatives Guthaben ist ausgeschlossen.'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Beispiel: Challenge X vergibt 10 Credits pro Beitrag. Du reichst 3 Beiträge ein (30 Credits) und löst 12 Credits ein – dein Guthaben beträgt 18 Credits.'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'h2',
        '#value' => $this->t('Bonus (Gesamttopf)'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Der bonus_credits einer Challenge wird bei Abschluss an alle Mitwirkenden verteilt. Der Verteilungsmodus ist entweder equal (alle erhalten gleich viele Credits) oder proportional (Verteilung nach Anzahl eingereichter Beiträge). Verbleibende Rest-Credits werden reihum verteilt, sodass die Summe exakt dem Topf entspricht. Sind 0 Mitwirkende vorhanden, entfällt der Bonus.'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Beispiel equal: Topf 100 Credits, 4 Mitwirkende → jeder erhält 25 Credits. Beispiel proportional: Topf 100 Credits, Beiträge 5/3/2 → 50/30/20 Credits. Rest (z. B. 1 Credit bei ungerader Teilung) geht reihum an die ersten in der Rangliste.'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'h2',
        '#value' => $this->t('Einlösen'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Die Abbuchung der Credits erfolgt sofort bei Klick auf "Einlösen". Die Freigabe oder Ablehnung durch den Admin erfolgt binnen 2 Werktagen. Bei Ablehnung werden die Credits automatisch zurückgebucht. Preisänderungen an Belohnungen werden mindestens 7 Tage vorher angekündigt.'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Beispiel: Du löst eine Prämie für 50 Credits ein. Nach 1 Tag lehnt der Admin ab – du erhältst 50 Credits sofort zurück.'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'h2',
        '#value' => $this->t('Social-Einreichung'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Pro Datei-Upload kannst du Beiträge einreichen. Eine Rechte- und Fairness-Erklärung ist Pflicht. Doppelte Uploads (gleicher Datei-Hash) werden abgelehnt. Die Prüfung erfolgt binnen 2 Werktagen.'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Beispiel: Du lädst ein Foto hoch – der Datei-Hash wird gespeichert. Versuchst du, dieselbe Datei erneut hochzuladen, wird der Upload mit einem Hinweis auf den Doppel-Upload abgelehnt.'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'h2',
        '#value' => $this->t('Abwesenheit'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Wenn du einen Zeitraum absehen kannst, in dem du nicht teilnehmen kannst, melde dich vorher per E-Mail bei Philipp ab. Die Abwesenheit wird dann in der Rangliste nicht negativ berücksichtigt.'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Beispiel: Du bist zwei Wochen im Urlaub. Du schreibst vorher eine kurze E-Mail an Philipp – deine Ranglisten-Position bleibt in dieser Zeit eingefroren.'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'h2',
        '#value' => $this->t('Zeiten'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Die Challenge-Wochen laufen von Montag 00:00 bis Sonntag 23:59 (Europe/Berlin).'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Beispiel: Die aktuelle Woche beginnt am Montag um 00:00 Uhr und endet am darauffolgenden Sonntag um 23:59 Uhr MEZ/MESZ.'),
      ],
    ];

    $sections[] = [
      '#type' => 'html_tag',
      '#tag' => 'blockquote',
      '#value' => $this->t('Regelblatt gilt ab Veränderung; Veränderungen werden angekündigt.'),
    ];

    return $sections;
  }

}