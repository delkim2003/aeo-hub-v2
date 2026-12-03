<?php

declare(strict_types=1);

namespace Drupal\aeo_deploy_log\Form;

use Drupal\Core\Entity\ContentEntityDeleteForm;
use Drupal\Core\Url;

/**
 * Delete form for deploy_patch entities.
 */
class DeployPatchDeleteForm extends ContentEntityDeleteForm {

  /**
   * Returns the URL to redirect to after successful deletion.
   *
   * @return \Drupal\Core\Url
   *   The URL of the deploy_patch collection route.
   */
  public function getRedirectUrl(): Url {
    return Url::fromRoute('entity.deploy_patch.collection');
  }

}
