<?php

declare(strict_types=1);

namespace Drupal\aeo_multihub\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\aeo_multihub\Entity\Hub;

/**
 * Form for adding a new frontpage section.
 */
final class StartseitenSectionAddForm extends FormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'aeo_multihub_startseiten_section_add_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?Hub $aeo_hub = NULL): array {
    if (!$aeo_hub) {
      $this->messenger()->addError($this->t('Hub nicht gefunden.'));
      return $form;
    }

    $form_state->set('hub', $aeo_hub);

    $form['#title'] = $this->t('Abschnitt hinzufügen – @label', [
      '@label' => $aeo_hub->label(),
    ]);

    $form['info'] = [
      '#markup' => '<p>' . $this->t('Formular zum Hinzufügen von Abschnitten wird hier implementiert.') . '</p>',
    ];

    // Actions.
    $form['actions'] = [
      '#type' => 'actions',
    ];

    $form['actions']['cancel'] = [
      '#type' => 'link',
      '#title' => $this->t('Abbrechen'),
      '#url' => Url::fromRoute('entity.aeo_hub.startseite_builder', [
        'aeo_hub' => $aeo_hub->id(),
      ]),
      '#attributes' => ['class' => ['button']],
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    // Implementation will be added later.
  }

}
