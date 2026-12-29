<?php

declare(strict_types=1);

namespace Drupal\aeo_teamer_terms\Form;

use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;

/**
 * Form handler for the TeamerTermin entity (add + edit).
 */
final class TeamerTerminForm extends ContentEntityForm {

  /**
   * {@inheritdoc}
   */
  public function form(array $form, FormStateInterface $form_state): array {
    $form = parent::form($form, $form_state);

    // `teilnehmer` wird nicht im Entity-Formular gepflegt — die Anmeldung
    // laeuft ueber die toggleAnmeldung-Route. Feld-Widget existiert in
    // hook_form_alter noch nicht, daher hier per #access=FALSE ausblenden
    // (FALLE: isset($form['teilnehmer']) ist in hook_form_alter FALSE).
    if (isset($form['teilnehmer'])) {
      $form['teilnehmer']['#access'] = FALSE;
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
  public function validateForm(array &$form, FormStateInterface $form_state): ContentEntityInterface {
    $entity = parent::validateForm($form, $form_state);
    // Speicherwerte sind UTC im Format Y-m-d\TH:i:s, also direkt vergleichbar.
    $start = (string) $entity->get('datum')->value;
    $end = (string) $entity->get('ende')->value;
    if ($start !== '' && $end !== '' && $end <= $start) {
      $form_state->setErrorByName('ende', $this->t('Das Ende muss nach dem Beginn liegen.'));
    }
    return $entity;
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state): int {
    /** @var \Drupal\aeo_teamer_terms\Entity\TeamerTermin $entity */
    $entity = $this->getEntity();
    $status = parent::save($form, $form_state);

    $this->messenger()->addStatus($this->t('Termin %label gespeichert.', [
      '%label' => $entity->label(),
    ]));

    // FALLE: toUrl('collection') crasht ohne collection-Link-Template mit
    // passender Route — Route-Redirect auf aeo_teamer_terms.monatsansicht
    // nehmen (gleicher Pfad /teamer/termine).
    $form_state->setRedirectUrl(Url::fromRoute('aeo_teamer_terms.monatsansicht'));
    return $status;
  }

}
