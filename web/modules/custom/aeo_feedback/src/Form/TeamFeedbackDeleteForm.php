<?php

declare(strict_types=1);

namespace Drupal\aeo_feedback\Form;

use Drupal\Core\Entity\ContentEntityDeleteForm;
use Drupal\Core\Url;

/**
 * Delete form handler for TeamFeedback entities.
 */
final class TeamFeedbackDeleteForm extends ContentEntityDeleteForm {

  /**
   * {@inheritdoc}
   */
  public function getRedirectUrl(): Url {
    return Url::fromRoute('aeo_feedback.admin_overview');
  }

}
