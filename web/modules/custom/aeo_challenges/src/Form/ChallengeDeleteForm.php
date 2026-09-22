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
    // the cancel link falls back to the canonical route. Send the user to the
    // challenge overview instead.
    return Url::fromRoute('aeo_challenges.admin_overview');
  }

  /**
   * {@inheritdoc}
   */
  protected function getRedirectUrl() {
    // ContentEntityDeleteForm::submitForm() redirects via getRedirectUrl()
    // (NOT getCancelUrl()). Core falls back to <front> when no 'collection'
    // link template exists; we want the challenge overview.
    return Url::fromRoute('aeo_challenges.admin_overview');
  }

}
