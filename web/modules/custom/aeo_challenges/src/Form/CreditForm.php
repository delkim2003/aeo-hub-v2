<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Form;

use Drupal\aeo_challenges\Service\CreditServiceInterface;
use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Entity\EntityInterface;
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
    $form['group_settings']['expires_hint'] = [
      '#type' => 'item',
      '#markup' => $this->t('Ablaufdatum leer lassen: Die Buchung verfaellt dann @months Monate nach der Anlage.', [
        '@months' => (int) round($this->creditService()->getCreditExpirySeconds() / (30 * 86400)),
      ]),
      '#weight' => 100,
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   *
   * Core setzt ein leeres Zeitstempel-Feld auf "jetzt"; die Buchung waere
   * damit beim naechsten Cron verfallen. Leer heisst: Standard-Laufzeit.
   *
   * @param array<mixed> $form
   *   Das Formular-Render-Array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   Der Formularzustand.
   */
  public function buildEntity(array $form, FormStateInterface $form_state): EntityInterface {
    /** @var \Drupal\aeo_challenges\Entity\TeamCredit $entity */
    $entity = parent::buildEntity($form, $form_state);
    $input = $form_state->getUserInput()['expires_at'][0]['value'] ?? NULL;
    if (is_array($input) && trim((string) ($input['date'] ?? '')) === '' && trim((string) ($input['time'] ?? '')) === '') {
      $created = (int) $entity->get('created')->value;
      $entity->set('expires_at', $created + $this->creditService()->getCreditExpirySeconds());
    }
    return $entity;
  }

  /**
   * Returns the credit service.
   */
  private function creditService(): CreditServiceInterface {
    return \Drupal::service('aeo_challenges.credit_service');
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
