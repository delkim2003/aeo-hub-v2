<?php

declare(strict_types=1);

namespace Drupal\aeo_deploy_log\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\ContentEntityDeleteForm;
use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\Routing\DefaultHtmlRouteProvider;
use Drupal\Core\Entity\Sql\SqlContentEntityStorage;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\aeo_deploy_log\DeployPatchListBuilder;

/**
 * Defines the deploy_patch content entity.
 */
#[ContentEntityType(
  id: 'deploy_patch',
  label: new TranslatableMarkup('Deploy-Patch'),
  label_collection: new TranslatableMarkup('Deploy-Patches'),
  base_table: 'aeo_deploy_log',
  admin_permission: 'administer deploy patches',
  handlers: [
    'storage' => SqlContentEntityStorage::class,
    'list_builder' => DeployPatchListBuilder::class,
    'form' => [
      'default' => ContentEntityForm::class,
      'delete' => ContentEntityDeleteForm::class,
    ],
    'route_provider' => [
      'html' => DefaultHtmlRouteProvider::class,
    ],
  ],
  links: [
    'add-form' => '/admin/reports/patch-history/add',
    'canonical' => '/admin/reports/patch-history/{deploy_patch}',
    'edit-form' => '/admin/reports/patch-history/{deploy_patch}/edit',
    'delete-form' => '/admin/reports/patch-history/{deploy_patch}/delete',
    'collection' => '/admin/reports/patch-history',
  ],
  entity_keys: [
    'id' => 'id',
    'label' => 'patch_number',
  ],
)]
class DeployPatch extends ContentEntityBase implements DeployPatchInterface {

  /**
   * Defines the base fields of the deploy_patch entity.
   *
   * @param \Drupal\Core\Entity\EntityTypeInterface $entity_type
   *   The entity type definition.
   *
   * @return array<string, \Drupal\Core\Field\FieldDefinitionInterface>
   *   An array of base field definitions, keyed by field name.
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $definitions = [];

    $definitions['id'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('ID'))
      ->setReadOnly(TRUE);

    $definitions['patch_number'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Patch-Nummer'))
      ->setDescription(t('PATCH-YYYY-MM-DD-NNN'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 64);

    $definitions['deploy_date'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Deploy-Datum'))
      ->setRequired(TRUE);

    $definitions['affected_files'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('Betroffene Dateien'));

    $definitions['status'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Status'))
      ->setRequired(TRUE)
      ->setSetting('allowed_values', [
        'deployed' => 'ausgerollt',
        'rolled_back' => 'zurückgerollt',
        'failed' => 'fehlgeschlagen',
      ]);

    $definitions['changelog'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('Kurzbeschreibung'));

    $definitions['git_commit'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Git-Commit'))
      ->setSetting('max_length', 64);

    $definitions['deployed_by'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Ausgeführt von'))
      ->setSetting('max_length', 64);

    return $definitions;
  }

}
