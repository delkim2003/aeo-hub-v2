<?php

declare(strict_types=1);

namespace Drupal\aeo_teamer_data\Form;

use Drupal\aeo_teamer_data\TeamerDataStore;
use Drupal\Component\Utility\Html;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Render\Markup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Tabelle der Teamer-Eintraege mit Status-Umschalt-Buttons.
 */
final class TeamerDataTableForm extends FormBase {

  /**
   * Der Teamer-Daten-Store.
   *
   * Bewusst KEIN readonly: FormBase serialisiert ueber die
   * DependencySerializationTrait, die nur protected Properties sieht. Ein
   * readonly Property waere nach dem Unserialisieren nicht wieder
   * beschreibbar und bliebe uninitialisiert.
   *
   * @var \Drupal\aeo_teamer_data\TeamerDataStore
   */
  protected TeamerDataStore $store;

  /**
   * Constructs a TeamerDataTableForm.
   *
   * @param \Drupal\aeo_teamer_data\TeamerDataStore $store
   *   Der Teamer-Daten-Store.
   */
  public function __construct(TeamerDataStore $store) {
    $this->store = $store;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('aeo_teamer_data.store'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'aeo_teamer_data_table_form';
  }

  /**
   * {@inheritdoc}
   *
   * @param array<mixed> $form
   *   Das Formular-Render-Array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   Der Formularzustand.
   *
   * @return array<string, mixed>
   *   Das erweiterte Formular-Render-Array.
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $entries = $this->store->getEntries();
    $error = $this->store->getStatusError();
    if ($error !== NULL) {
      $this->logger('aeo_teamer_data')->error('Statusdatei defekt: @message', ['@message' => $error]);
      $this->messenger()->addError($this->t('Die Statusdatei ist defekt, die Stati sind derzeit unbekannt. Bitte den Administrator verständigen.'));
    }

    $form['retention'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => $this->t('Als abgearbeitet markierte Anmeldungen werden nach @days Tagen endgültig gelöscht.', [
        '@days' => TeamerDataStore::RETENTION_DAYS,
      ]),
    ];

    $form['table'] = [
      '#type' => 'table',
      '#header' => [
        $this->t('Eingegangen'),
        $this->t('Name'),
        $this->t('E-Mail'),
        $this->t('Status'),
        $this->t('Aktion'),
      ],
      '#empty' => $this->t('Noch keine Daten eingegangen.'),
    ];

    foreach ($entries as $index => $entry) {
      $done = $entry['status'] === 'abgearbeitet';
      $label = $done ? 'Abgearbeitet' : 'Offen';
      $class = $done ? 'aeo-status--done' : 'aeo-status--open';
      if ($entry['status'] === 'unbekannt') {
        $label = 'Unbekannt';
        $class = 'aeo-status--unknown';
      }
      $status_markup = Markup::create(
        '<span class="aeo-status ' . $class . '">'
        . Html::escape($label) . '</span>'
      );

      $form['table'][$index]['zeit'] = [
        '#markup' => Html::escape($this->formatZeit($entry['zeit'])),
      ];
      $form['table'][$index]['name'] = [
        '#markup' => Html::escape($entry['name']),
      ];
      $form['table'][$index]['email'] = [
        '#markup' => Html::escape($entry['email']),
      ];
      $form['table'][$index]['status'] = [
        '#markup' => $status_markup,
      ];
      $form['table'][$index]['action'] = [
        '#type' => 'submit',
        '#name' => 'toggle_' . $entry['key'],
        '#value' => $done ? 'Als offen markieren' : 'Als abgearbeitet markieren',
        '#entry_key' => $entry['key'],
        '#zeit' => $entry['zeit'],
        '#email' => $entry['email'],
        '#button_type' => 'secondary',
      ];
    }

    return $form;
  }

  /**
   * {@inheritdoc}
   *
   * @param array<mixed> $form
   *   Das Formular-Render-Array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   Der Formularzustand.
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    // Passt kein Button-Name, nimmt Drupal den ersten Button. Ein Klick aus
    // einem veralteten Tab darf deshalb nichts ausloesen.
    $trigger = $form_state->getTriggeringElement();
    $input = $form_state->getUserInput();
    $name = (string) ($trigger['#name'] ?? '');
    if ($name === '' || !isset($input[$name]) || $input[$name] !== (string) $trigger['#value']) {
      $form_state->setErrorByName('', $this->t('Seite veraltet, bitte neu laden.'));
    }
  }

  /**
   * {@inheritdoc}
   *
   * @param array<mixed> $form
   *   Das Formular-Render-Array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   Der Formularzustand.
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $trigger = $form_state->getTriggeringElement();
    $key = is_array($trigger) ? (string) ($trigger['#entry_key'] ?? '') : '';
    $zeit = is_array($trigger) ? (string) ($trigger['#zeit'] ?? '') : '';
    $email = is_array($trigger) ? (string) ($trigger['#email'] ?? '') : '';
    if ($key === '' || !$this->store->hasEntry($key)) {
      $this->messenger()->addError($this->t('Eintrag nicht gefunden.'));
      $form_state->setRedirect('aeo_teamer_data.overview');
      return;
    }

    try {
      $new_done = $this->store->toggleEntry($zeit, $email);
    }
    catch (\InvalidArgumentException | \RuntimeException $e) {
      $this->logger('aeo_teamer_data')->error('Status nicht gespeichert: @message', ['@message' => $e->getMessage()]);
      $this->messenger()->addError($this->t('Der Status für @email konnte nicht geändert werden. Der bisherige Stand bleibt unverändert.', [
        '@email' => $email,
      ]));
      $form_state->setRedirect('aeo_teamer_data.overview');
      return;
    }
    $this->messenger()->addStatus($this->t('Status für @email auf „@status“ gesetzt.', [
      '@email' => $email,
      '@status' => $new_done ? 'Abgearbeitet' : 'Offen',
    ]));
    $form_state->setRedirect('aeo_teamer_data.overview');
  }

  /**
   * Formatiert einen ISO-Zeitstempel in Wiener Ortszeit.
   *
   * @param string $value
   *   ISO-8601-Zeitstempel.
   *
   * @return string
   *   Formatierter Zeitpunkt oder der Rohwert bei ungueltiger Eingabe.
   */
  private function formatZeit(string $value): string {
    if ($value === '') {
      return '';
    }
    try {
      $dt = new \DateTimeImmutable($value);
      return $dt->setTimezone(new \DateTimeZone('Europe/Vienna'))
        ->format('d.m.Y H:i');
    }
    catch (\Exception) {
      return $value;
    }
  }

}
