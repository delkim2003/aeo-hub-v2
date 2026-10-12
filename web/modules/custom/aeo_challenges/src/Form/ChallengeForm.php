<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Form;

use Drupal\Core\Entity\ContentEntityForm;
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

    foreach (['metric', 'target', 'credits', 'difficulty', 'is_template', 'reward_id', 'unit', 'completed_at', 'month'] as $hidden_field) {
      if (isset($form[$hidden_field])) {
        $form[$hidden_field]['#access'] = FALSE;
      }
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
    $this->moveFieldInto($form, 'content_types', 'group_details');
    $this->moveFieldInto($form, 'target_units', 'group_details');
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
    $this->moveFieldInto($form, 'mix_enabled', 'group_settings');
    $this->moveFieldInto($form, 'mix_factor_percent', 'group_settings');
    $form['group_settings']['mix_factor_percent']['#states'] = [
      'visible' => [
        ':input[name="mix_enabled"]' => ['checked' => TRUE],
      ],
    ];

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
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);

    $start = $form_state->getValue('start_date');
    $end = $form_state->getValue('end_date');

    if ($start && $end && (int) $end < (int) $start) {
      $form_state->setErrorByName('end_date', $this->t('Das End-Datum darf nicht vor dem Start-Datum liegen.'));
    }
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
