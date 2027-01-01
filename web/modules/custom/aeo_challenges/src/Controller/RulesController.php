<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Controller;

use Drupal\aeo_challenges\Entity\TeamReward;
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
        '#tag' => 'p',
        '#value' => $this->t('Videos & Reels: Videos müssen 30–60 Sekunden lang sein, um als Reels verarbeitet werden zu können. Kürzere oder längere Videos kannst du einreichen (das System warnt dich), sie eignen sich aber nicht als Reels. Ein Video reichst du mit der Art „Video“ ein, Bilder kannst du zusätzlich mitgeben. In einer Challenge gilt deren Satz, ohne Challenge erhältst du 100 Credits.'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'h2',
        '#value' => $this->t('Credits'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Pro anerkanntem Beitrag erhältst du die in der Challenge festgelegten Credits (credits_per_unit). Dein Guthaben berechnet sich aus allen Gutschriften abzüglich aller Einlösungen. Ein negatives Guthaben ist ausgeschlossen. Der Kurs ist wertstabil: 10 Credits = 1 EUR.'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Ohne passende Challenge gilt die Standardvergütung: Social-Beitrag 50 Credits, Video 100 Credits, Blog-Post 200 Credits. Sie wird gutgeschrieben, sobald der Beitrag veröffentlicht bzw. die Einreichung freigegeben ist.'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Beispiel: Challenge X vergibt 10 Credits pro Beitrag. Du reichst 3 Beiträge ein (30 Credits) und löst 12 Credits ein – dein Guthaben beträgt 18 Credits.'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'h2',
        '#value' => $this->t('Vergütung'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Diese Sätze gelten pro anerkanntem Beitrag. Der Kurs ist wertstabil: 10 Credits = 1 EUR.'),
      ],
      [
        '#theme' => 'table',
        '#header' => [
          $this->t('Kategorie'),
          $this->t('Kurzbeschreibung'),
          $this->t('Zeitaufwand'),
          $this->t('Credits'),
          $this->t('EUR'),
        ],
        '#rows' => [
          [
            $this->t('Social Media Post (alle Kanäle)'),
            $this->t('2 Bilder unbearbeitet + 3 Zeilen'),
            $this->t('5 Min'),
            $this->t('50'),
            $this->t('5'),
          ],
          [
            $this->t('Social Media Video (alle Kanäle)'),
            $this->t('30–60 Sek., Untertitel'),
            $this->t('30 Min'),
            $this->t('100'),
            $this->t('10'),
          ],
          [
            $this->t('Blogbeitrag (einer unserer Hubs)'),
            $this->t('lt. Vorgabe Philipp Hubsystem'),
            $this->t('60 Min'),
            $this->t('200'),
            $this->t('20'),
          ],
        ],
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Beiträge und Einreichungen kannst du auch ohne Challenge abgeben. Dann erhältst du die Standardvergütung laut Regelblatt – ohne Challenge-Bonus.'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Beispiel pro Monat: 5 Social Media Posts (250 Credits) + 2 Social Media Videos (200 Credits) + 2 Blogbeiträge (400 Credits) + Ausschüttungen aus 2 Challenges (500 Credits) = 1.350 Credits = 135 EUR.'),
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
        '#value' => $this->t('Die Abbuchung der Credits erfolgt sofort bei Klick auf "Einlösen". Bei Ablehnung werden die Credits automatisch zurückgebucht.'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Beispiel: Du löst eine Prämie für 50 Credits ein. Nach 1 Tag lehnt der Admin ab – du erhältst 50 Credits sofort zurück.'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'h2',
        '#value' => $this->t('Prüfung & SLA'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Freigabe, Ablehnung und Einlösung erfolgen binnen 2 Werktagen. Offene Einlösungen zeigen dir an, seit wie vielen Tagen sie offen sind ("seit X Tagen").'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'h2',
        '#value' => $this->t('Wertstabilität'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Preisänderungen an Belohnungen (Rewards) werden nur mit einer Ankündigung von mindestens 7 Tagen umgesetzt.'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'h2',
        '#value' => $this->t('Credit-Ablauf'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Gutschriften verfallen 24 Monate nach der Gutschrift. Es verfallen nur positive Quellen (Debits verfallen nie). Das Ablaufdatum ist im Guthaben sichtbar. Eine E-Mail erinnert dich 14 Tage vorher.'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'h2',
        '#value' => $this->t('Social-Einreichung'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Beim Einreichen wählst du die Art: „Social-Beitrag“ (Bild oder Text, ohne Video) oder „Video“ (mit Videodatei). Ohne Challenge gelten 50 bzw. 100 Credits, in einer Challenge deren Satz. Beim Nachbessern kannst du die Art ändern. Eine Rechte- und Fairness-Erklärung ist Pflicht. Doppelte Uploads (gleicher Datei-Hash) werden abgelehnt. Die Prüfung erfolgt binnen 2 Werktagen.'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Beispiel: Du lädst ein Foto hoch – der Datei-Hash wird gespeichert. Versuchst du, dieselbe Datei erneut hochzuladen, wird der Upload mit einem Hinweis auf den Doppel-Upload abgelehnt.'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'h2',
        '#value' => $this->t('Profil-Bonus'),
      ],
      [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Für ein vollständiges Autoren-Profil erhältst du einmalig 100 Credits, solange die Challenge „Autoren-Profil“ läuft. Pflicht sind: Biografie (mindestens 100 Zeichen), Profilbild, mindestens ein Social-Kanal und mindestens ein Sortiments-Schwerpunkt. Das Profil muss nicht veröffentlicht sein. Er zählt in der Rangliste als Beitrag. Der Bonus zählt nicht für den Mix-Bonus.'),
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

  /**
   * Renders the reward catalog page.
   *
   * @return array
   *   A render array.
   */
  public function catalog(): array {
    $storage = $this->entityTypeManager()->getStorage('team_reward');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('is_active', 1)
      ->sort('sort_weight', 'ASC')
      ->sort('name', 'ASC')
      ->execute();

    $rows = [];
    foreach ($storage->loadMultiple($ids) as $reward) {
      if (!$reward instanceof TeamReward) {
        continue;
      }
      $description = trim(strip_tags((string) ($reward->get('description')->value ?? '')));
      // Gueltigkeitsfenster (Plan §15) + Typ (§6.5: Gutscheine nur auf Meldung).
      $valid_from = (string) ($reward->get('valid_from')->value ?? '');
      $valid_until = (string) ($reward->get('valid_until')->value ?? '');
      if ($valid_from !== '' && $valid_until !== '') {
        $validity = (string) $this->t('@from – @until', ['@from' => $valid_from, '@until' => $valid_until]);
      }
      elseif ($valid_from !== '') {
        $validity = (string) $this->t('ab @from', ['@from' => $valid_from]);
      }
      elseif ($valid_until !== '') {
        $validity = (string) $this->t('bis @until', ['@until' => $valid_until]);
      }
      else {
        $validity = (string) $this->t('unbefristet');
      }
      $type = (string) ($reward->get('reward_type')->value ?? 'perk');
      if ($type === 'voucher') {
        $validity .= ' — ' . (string) $this->t('Einlösung nur auf Meldung (kein automatischer Code)');
      }
      $rows[] = [
        ['data' => (string) $reward->label()],
        ['data' => $description],
        ['data' => $this->t('@credits Credits', [
          '@credits' => number_format((int) ($reward->get('credits_cost')->value ?? 0), 0, ',', '.'),
        ])],
        ['data' => $validity],
      ];
    }

    return [
      'rewards_heading' => [
        '#type' => 'html_tag',
        '#tag' => 'h2',
        '#value' => $this->t('Belohnungen'),
      ],
      'rewards_table' => [
        '#theme' => 'table',
        '#header' => [
          $this->t('Titel'),
          $this->t('Beschreibung'),
          $this->t('Credits'),
          $this->t('Gültigkeit'),
        ],
        '#rows' => $rows,
        '#empty' => $this->t('Zurzeit sind keine Belohnungen verfügbar.'),
      ],
      'start_heading' => [
        '#type' => 'html_tag',
        '#tag' => 'h2',
        '#value' => $this->t('Startwerte (anpassbar)'),
      ],
      'start_text' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Social Media Post 50 · Social Media Video 100 · Blogbeitrag 200 Credits; Boni (Gesamttopf je Challenge) 600 / 450 / 750 Credits.'),
      ],
      'vouchers_heading' => [
        '#type' => 'html_tag',
        '#tag' => 'h2',
        '#value' => $this->t('Gutscheine'),
      ],
      'vouchers_list' => [
        '#theme' => 'item_list',
        '#items' => [
          $this->t('10 EUR = 100 Credits'),
          $this->t('20 EUR = 200 Credits'),
        ],
      ],
      'example_heading' => [
        '#type' => 'html_tag',
        '#tag' => 'h2',
        '#value' => $this->t('Beispielrechnung Story'),
      ],
      'example_text' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Social Media Post 50 Credits/Post, 4 anerkannte Posts = 200 Credits; Bonus-Topf 450 Credits, 3 Mitwirkende (equal) = je 150; Gesamt 350 Credits (= 35 EUR; 10 Credits = 1 EUR).'),
      ],
      'hint' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Hinweis: Faustformel Bonus >= 20-30 % des Durchschnittsverdienstes.'),
      ],
    ];
  }

}
