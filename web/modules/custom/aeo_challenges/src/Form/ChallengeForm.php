<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Form;

use Drupal\aeo_challenges\Service\ChallengeProgressService;
use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;

/**
 * Form handler for TeamChallenge entities.
 */
final class ChallengeForm extends ContentEntityForm {

  /**
   * {@inheritdoc}
   */
  public function form(array $form, FormStateInterface $form_state): array {
    $form = parent::form($form, $form_state);

    foreach ([
      'difficulty',
      'is_template',
      'reward_id',
      'unit',
      'completed_at',
      'month',
      'mix_enabled',
      'mix_factor_percent',
      'target_units',
    ] as $hidden_field) {
      if (isset($form[$hidden_field])) {
        $form[$hidden_field]['#access'] = FALSE;
      }
    }

    $metric_options = [];
    foreach (ChallengeProgressService::getMetricDefinitions() as $machine_name => $definition) {
      $metric_options[$machine_name] = $definition['label'] . ' – ' . $definition['description'];
    }
    if (isset($form['metric']['widget'][0]['value'])) {
      $form['metric']['widget'][0]['value']['#type'] = 'select';
      $form['metric']['widget'][0]['value']['#options'] = $metric_options;
      $form['metric']['widget'][0]['value']['#required'] = TRUE;
      $form['metric']['widget'][0]['value']['#description'] = $this->t('Metrik wählen – die Beschreibung zeigt, was gezählt wird.');
      unset($form['metric']['widget'][0]['value']['#size']);
      unset($form['metric']['widget'][0]['value']['#maxlength']);
      unset($form['metric']['widget'][0]['value']['#placeholder']);
    }
    if (isset($form['target']['widget'][0]['value'])) {
      $form['target']['widget'][0]['value']['#description'] = $this->t('Zielwert (z. B. 5 Blog-Posts), muss > 0 sein.');
    }

    if (isset($form['credits']['widget'][0]['value'])) {
      $form['credits']['widget'][0]['value']['#title'] = $this->t('Abschluss-Belohnung (optional)');
      $form['credits']['widget'][0]['value']['#description'] = $this->t('Credits für den Teamer, wenn das Ziel erreicht wird. Leer lassen = „Credits pro Beitrag“ gilt als Belohnung.');
      $form['credits']['widget'][0]['value']['#required'] = FALSE;
    }

    if (isset($form['credits_per_unit']['widget'][0]['value'])) {
      $form['credits_per_unit']['widget'][0]['value']['#description'] = $this->t('Credits, die pro abgeschlossener Einheit (Beitrag) vergeben werden.');
    }

    if (isset($form['bonus_credits']['widget'][0]['value'])) {
      $form['bonus_credits']['widget'][0]['value']['#description'] = $this->t('Einmalige Bonus-Credits bei Abschluss der Challenge. Wird nach Bonus-Modus verteilt.');
    }

    if (isset($form['bonus_mode']['widget'])) {
      $form['bonus_mode']['widget']['#description'] = $this->t('Wie die Bonus-Credits verteilt werden: gleichmäßig auf alle Teilnehmer oder proportional nach Beitragsanteil.');
    }

    if (isset($form['content_types']['widget'][0]['value'])) {
      $form['content_types']['widget'][0]['value']['#description'] = $this->t('Gültige Werte (durch Komma getrennt): autor, blog, event, faq, howto, localbusiness, page, promotion, social (Social-Einreichungen), video (Video-Einreichungen). Beispiel: blog,social — Leer = alle Typen zählen.');
    }

    $form['tabs'] = [
      '#type' => 'vertical_tabs',
      '#weight' => -100,
    ];

    // ── Challenge Details ──────────────────────────────────────────
    $form['group_details'] = [
      '#type' => 'details',
      '#title' => $this->t('Challenge-Details'),
      '#group' => 'tabs',
      '#weight' => -50,
      '#open' => TRUE,
    ];
    $this->moveFieldInto($form, 'title', 'group_details');
    $this->moveFieldInto($form, 'description', 'group_details');
    $this->moveFieldInto($form, 'metric', 'group_details');
    $this->moveFieldInto($form, 'target', 'group_details');
    $this->moveFieldInto($form, 'credits', 'group_details');
    $this->moveFieldInto($form, 'content_types', 'group_details');
    // target_units wird automatisch aus target gesetzt (siehe save()).
    $this->moveFieldInto($form, 'credits_per_unit', 'group_details');
    $this->moveFieldInto($form, 'bonus_credits', 'group_details');
    $this->moveFieldInto($form, 'bonus_mode', 'group_details');

    // ── Settings ───────────────────────────────────────────────────
    $form['group_settings'] = [
      '#type' => 'details',
      '#title' => $this->t('Einstellungen'),
      '#group' => 'tabs',
      '#weight' => -10,
    ];
    $this->moveFieldInto($form, 'start_date', 'group_settings');
    $this->moveFieldInto($form, 'end_date', 'group_settings');
    $this->moveFieldInto($form, 'status', 'group_settings');

    // Move owner field into settings.
    $this->moveFieldInto($form, 'created_by', 'group_settings');

    return $form;
  }

  /**
   * Moves a field widget into a vertical tab group.
   */
  private function moveFieldInto(array &$form, string $field_name, string $group): void {
    if (isset($form[$field_name])) {
      $form[$group][$field_name] = $form[$field_name];
      unset($form[$field_name]);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): ContentEntityInterface {
    parent::validateForm($form, $form_state);

    $start = self::normalizeDateValue($form_state->getValue('start_date'));
    $end = self::normalizeDateValue($form_state->getValue('end_date'));

    if ($start && $end && strtotime($end) < strtotime($start)) {
      $form_state->setErrorByName('end_date', $this->t('Das End-Datum darf nicht vor dem Start-Datum liegen.'));
    }

    // Validate target_units must be > 0.
    $target = $form_state->getValue('target');
    $target_value = is_array($target) ? ($target[0]['value'] ?? '') : $target;
    if ($target_value === '' || (int) $target_value <= 0) {
      $form_state->setErrorByName('target', $this->t('Zieleinheiten müssen größer als 0 sein.'));
    }

    // Validate credits_per_unit must be >= 0 (non-negative).
    $credits_per_unit = $form_state->getValue('credits_per_unit');
    if ($credits_per_unit !== NULL && $credits_per_unit !== '') {
      $cpu_value = is_array($credits_per_unit) ? ($credits_per_unit[0]['value'] ?? '') : $credits_per_unit;
      if ($cpu_value !== '' && (int) $cpu_value < 0) {
        $form_state->setErrorByName('credits_per_unit', $this->t('Credits pro Einheit dürfen nicht negativ sein.'));
      }
    }

    return $this->entity;
  }

  /**
   * Normalisiert den Form-Wert eines datetime-Feldes (Widget liefert Arrays).
   *
   * @param mixed $raw
   *   Der Form-Wert: Array ['value' => ['date' => ..., 'time' => ...]] oder String.
   *
   * @return string
   *   Datums-String fuer strtotime() (leer, wenn unvollstaendig).
   */
  private static function normalizeDateValue($raw): string {
    if (!is_array($raw)) {
      return trim((string) $raw);
    }
    $value = $raw['value'] ?? $raw;
    if (is_array($value)) {
      $date = isset($value['date']) && is_scalar($value['date']) ? (string) $value['date'] : '';
      $time = isset($value['time']) && is_scalar($value['time']) ? (string) $value['time'] : '';
      return trim($date . ' ' . $time);
    }
    return is_scalar($value) ? trim((string) $value) : '';
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state): int {
    /** @var \Drupal\aeo_challenges\Entity\TeamChallenge $entity */
    $entity = $this->getEntity();
    $status = parent::save($form, $form_state);

    $this->messenger()->addStatus($this->t('Challenge %label gespeichert.', [
      '%label' => $entity->label(),
    ]));

    // TeamChallenge has no 'collection' link template (overview route is
    // aeo_challenges.admin_overview), so redirect by route name.
    $form_state->setRedirectUrl(Url::fromRoute('aeo_challenges.admin_overview'));
    return $status;
  }

}
