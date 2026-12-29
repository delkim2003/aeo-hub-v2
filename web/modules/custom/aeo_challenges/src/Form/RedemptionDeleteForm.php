<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Form;

use Drupal\Core\Entity\ContentEntityDeleteForm;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;

/**
 * Delete form handler for TeamRedemption entities.
 */
final class RedemptionDeleteForm extends ContentEntityDeleteForm {

  /**
   * {@inheritdoc}
   */
  public function getConfirmText(): TranslatableMarkup {
    return $this->t('Delete this redemption');
  }

  /**
   * {@inheritdoc}
   */
  public function getCancelUrl(): Url {
    return Url::fromRoute('entity.team_redemption.collection');
  }

  /**
   * {@inheritdoc}
   *
   * Eine offene Einloesung hat eine Abbuchung ohne Entscheidung. Loeschen
   * storniert nichts (R2), deshalb ist vorher eine Entscheidung noetig.
   *
   * @param array<mixed> $form
   *   Das Formular-Render-Array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   Der Formularzustand.
   *
   * @return \Drupal\Core\Entity\ContentEntityInterface
   *   Die gepruefte Einloesung.
   */
  public function validateForm(array &$form, FormStateInterface $form_state): ContentEntityInterface {
    $entity = parent::validateForm($form, $form_state);

    /** @var \Drupal\aeo_challenges\Entity\TeamRedemption|null $stored */
    $stored = $this->entityTypeManager->getStorage('team_redemption')
      ->loadUnchanged($this->getEntity()->id());
    if ($stored !== NULL && $stored->get('status')->value === 'pending') {
      $form_state->setErrorByName('', $this->t('Offene Einlösungen können nicht gelöscht werden. Bitte zuerst bestätigen oder ablehnen (Ablehnen bucht die Credits zurück).'));
    }

    return $entity;
  }

}
