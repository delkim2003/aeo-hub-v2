<?php

declare(strict_types=1);

namespace Drupal\aeo_multihub\Entity;

use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;

/**
 * Defines the Hub content entity.
 *
 * @ContentEntityType(
 *   id = "aeo_hub",
 *   label = @Translation("Hub"),
 *   handlers = {
 *     "list_builder" = "Drupal\aeo_multihub\HubListBuilder",
 *     "form" = {
 *       "default" = "Drupal\aeo_multihub\Form\HubForm",
 *       "delete" = "Drupal\aeo_multihub\Form\HubDeleteForm",
 *     },
 *   },
 *   admin_permission = "administer site configuration",
 *   base_table = "aeo_hub",
 *   data_table = "aeo_hub_field_data",
 *   links = {
 *     "canonical" = "/admin/aeo/hubs/{aeo_hub}",
 *     "edit-form" = "/admin/aeo/hubs/{aeo_hub}/edit",
 *     "delete-form" = "/admin/aeo/hubs/{aeo_hub}/delete",
 *     "collection" = "/admin/aeo/hubs",
 *   },
 *   entity_keys = {},
 * )
 */
final class Hub extends ContentEntityBase {

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    return [];
  }

}