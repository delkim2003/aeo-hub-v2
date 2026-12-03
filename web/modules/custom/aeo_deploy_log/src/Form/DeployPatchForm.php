<?php

declare(strict_types=1);

namespace Drupal\aeo_deploy_log\Form;

use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Form\FormStateInterface;

/**
 * Form handler for deploy_patch entities.
 */
class DeployPatchForm extends ContentEntityForm {

  /**
   * Builds the entity form.
   *
   * @param array<mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   *
   * @return array<mixed>
   *   The built form array.
   */
  public function form(array $form, FormStateInterface $form_state): array {
    $form = parent::form($form, $form_state);
    if ($this->entity->isNew()) {
      $form['deploy_date']['widget'][0]['value']['#default_value'] = date('Y-m-d\TH:i:s');
    }
    return $form;
  }

  /**
   * Validates the entity form.
   *
   * @param array<mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   *
   * @return \Drupal\Core\Entity\ContentEntityInterface
   *   The built entity.
   */
  public function validateForm(array &$form, FormStateInterface $form_state): ContentEntityInterface {
    parent::validateForm($form, $form_state);
    $patch_number = $form_state->getValue(['patch_number', 0, 'value']);
    if (is_string($patch_number) && $patch_number !== '') {
      $query = \Drupal::entityTypeManager()->getStorage('deploy_patch')->getQuery();
      $query->condition('patch_number', $patch_number);
      if (!$this->entity->isNew()) {
        $query->condition('id', $this->entity->id(), '<>');
      }
      if ($query->range(0, 1)->count()->execute() > 0) {
        $form_state->setErrorByName('patch_number', $this->t('Diese Patch-Nummer existiert bereits.'));
      }
    }
    return $this->entity;
  }

  /**
   * Saves the entity form.
   *
   * @param array<mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   *
   * @return int
   *   The save result code.
   */
  public function save(array $form, FormStateInterface $form_state): int {
    $result = parent::save($form, $form_state);
    $label = $this->entity->label();
    $this->messenger()->addStatus($this->t('Deploy-Patch %label wurde gespeichert.', ['%label' => $label]));
    $form_state->setRedirectUrl($this->entity->toUrl('collection'));
    return $result;
  }

}
