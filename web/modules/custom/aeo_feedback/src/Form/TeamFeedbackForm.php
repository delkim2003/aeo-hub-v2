<?php

declare(strict_types=1);

namespace Drupal\aeo_feedback\Form;

use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;

/**
 * Form handler for editing TeamFeedback entities.
 */
final class TeamFeedbackForm extends ContentEntityForm {

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state): int {
    /** @var \Drupal\aeo_feedback\Entity\TeamFeedback $entity */
    $entity = $this->getEntity();

    // Set resolved timestamp when transitioning to resolved.
    if ($entity->get('status')->value === 'resolved' && empty($entity->get('resolved')->value)) {
      $entity->set('resolved', \Drupal::time()->getRequestTime());
    }

    $status = parent::save($form, $form_state);

    $this->messenger()->addStatus($this->t('Feedback #@id gespeichert.', [
      '@id' => $entity->id(),
    ]));

    $form_state->setRedirectUrl(Url::fromRoute('aeo_feedback.admin_overview'));
    return $status;
  }

}
