<?php

declare(strict_types=1);

namespace Drupal\aeo_multihub\Form;

use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Form\FormStateInterface;

/**
 * Form handler for Hub entities.
 */
final class HubForm extends ContentEntityForm {

  /**
   * {@inheritdoc}
   */
  public function form(array $form, FormStateInterface $form_state): array {
    $form = parent::form($form, $form_state);
    if (isset($form['shopify_api_secret']['widget'][0]['value'])) {
      $form['shopify_api_secret']['widget'][0]['value']['#type'] = 'password';
      $form['shopify_api_secret']['widget'][0]['value']['#attributes']['autocomplete'] = 'off';
      $form['shopify_api_secret']['widget'][0]['value']['#description'] = $this->t('Leer lassen, um das bestehende Secret zu behalten.');
    }
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state): int {
    /** @var \Drupal\aeo_multihub\Entity\Hub $entity */
    $entity = $this->getEntity();
    $status = parent::save($form, $form_state);

    $this->messenger()->addStatus($this->t('Hub %label wurde gespeichert.', [
      '%label' => $entity->label(),
    ]));

    $form_state->setRedirectUrl($entity->toUrl('collection'));
    return $status;
  }

}