<?php

declare(strict_types=1);

namespace Drupal\aeo_teamer_terms\Form;

use Drupal\Core\Entity\ContentEntityDeleteForm;
use Drupal\Core\Url;

/**
 * Delete form handler for the TeamerTermin entity.
 */
final class TeamerTerminDeleteForm extends ContentEntityDeleteForm {

  /**
   * {@inheritdoc}
   */
  public function getCancelUrl() {
    // Kein collection-Route-Redirect hier — auf die Monatsansicht.
    return Url::fromRoute('aeo_teamer_terms.monatsansicht');
  }

  /**
   * {@inheritdoc}
   */
  protected function getRedirectUrl() {
    // ContentEntityDeleteForm::submitForm() leitet via getRedirectUrl() um
    // (NICHT getCancelUrl()). Core faellt ohne collection-Link-Template auf
    // <front> zurueck — wir wollen die Monatsansicht.
    return Url::fromRoute('aeo_teamer_terms.monatsansicht');
  }

}
