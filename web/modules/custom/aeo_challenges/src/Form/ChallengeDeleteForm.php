<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Form;

use Drupal\Core\Entity\ContentEntityDeleteForm;
use Drupal\Core\Url;

/**
 * Delete form handler for TeamChallenge entities.
 */
final class ChallengeDeleteForm extends ContentEntityDeleteForm {

  /**
   * {@inheritdoc}
   */
  public function getCancelUrl() {
    // TeamChallenge has no 'collection' link template. Without this override
    // the post-delete redirect falls back to the canonical route of the
    // deleted entity (404). Send the user to the challenge overview instead.
    return Url::fromRoute('aeo_challenges.admin_overview');
  }

}
