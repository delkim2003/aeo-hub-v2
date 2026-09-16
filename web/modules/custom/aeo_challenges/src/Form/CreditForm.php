<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Form;

use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Form\FormStateInterface;

/**
 * Form handler for TeamCredit entities.
 */
final class CreditForm extends ContentEntityForm {

  /**
   * {@inheritdoc}
   */
  public function form(array $form, FormStateInterface $form_state): array {
    $form = parent::form($form, $form_state);

    $form['tabs'] = [
      '#type' => 'vertical_tabs',
      '#weight' => -100,
    ];

    $form['group_details'] = [
      '#type' => 'details',
      '#title' => $this->t('Credit Details'),
      '#group' => 'tabs',
      '#weight' => -50,
      '#open' => TRUE,
    ];
    $this->moveFieldInto($form, 'user_id', 'group_details');
    $this->moveFieldInto($form, 'amount', 'group_details');
    $this->moveFieldInto($form, 'source', 'group_details');
    $this->moveFieldInto($form, 'challenge_id', 'group_details');

    $form['group_settings'] = [
      '#type' => 'details',
      '#title' => $this->t('Settings'),
      '#group' => 'tabs',
      '#weight' => -10,
    ];
    $this->moveFieldInto($form, 'expires_at', 'group_settings');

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
  public function save(array $form, FormStateInterface $form_state): int {
    /** @var \Drupal\aeo_challenges\Entity\TeamCredit $entity */
    $entity = $this->getEntity();
    $status = parent::save($form, $form_state);

    $this->messenger()->addStatus($this->t('Credit %label has been saved.', [
      '%label' => $entity->label(),
    ]));

    $form_state->setRedirectUrl($entity->toUrl('collection'));
    return $status;
  }

}
