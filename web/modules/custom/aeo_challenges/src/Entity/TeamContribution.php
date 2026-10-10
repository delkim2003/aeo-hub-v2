<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Entity;

use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;

/**
 * Defines the TeamContribution content entity.
 *
 * @ContentEntityType(
 *   id = "team_contribution",
 *   label = @Translation("Team Contribution"),
 *   handlers = {
 *     "route_provider" = {
 *       "html" = "Drupal\Core\Entity\Routing\DefaultHtmlRouteProvider",
 *     },
 *     "form" = {
 *       "default" = "Drupal\Core\Entity\ContentEntityForm",
 *       "edit" = "Drupal\Core\Entity\ContentEntityForm",
 *       "delete" = "Drupal\Core\Entity\ContentEntityDeleteForm",
 *     },
 *     "view_builder" = "Drupal\Core\Entity\EntityViewBuilder",
 *     "list_builder" = "Drupal\Core\Entity\EntityListBuilder",
 *   },
 *   admin_permission = "administer team challenges",
 *   base_table = "team_contribution",
 *   links = {
 *     "canonical" = "/admin/team-challenges/contributions/{team_contribution}",
 *     "edit-form" = "/admin/team-challenges/contributions/{team_contribution}/edit",
 *     "delete-form" = "/admin/team-challenges/contributions/{team_contribution}/delete",
 *     "collection" = "/admin/team-challenges/contributions",
 *   },
 *   entity_keys = {
 *     "id" = "id",
 *     "label" = "id",
 *     "uuid" = "uuid",
 *   },
 * )
 */
final class TeamContribution extends ContentEntityBase {

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['challenge_id'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Challenge'))
      ->setDescription(t('The team_challenge entity ID this contribution counts towards.'))
      ->setSetting('unsigned', TRUE)
      ->setDisplayOptions('form', [
        'type' => 'number',
        'weight' => -50,
      ])
      ->setDisplayOptions('view', [
        'type' => 'number_integer',
        'weight' => -50,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['user_id'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('User'))
      ->setDescription(t('The user ID that earned this contribution.'))
      ->setSetting('unsigned', TRUE)
      ->setDisplayOptions('form', [
        'type' => 'number',
        'weight' => -40,
      ])
      ->setDisplayOptions('view', [
        'type' => 'number_integer',
        'weight' => -40,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['ref_type'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Reference Type'))
      ->setDescription(t('The referenced object type (e.g. node, comment, product).'))
      ->setSetting('max_length', 20)
      ->setRequired(TRUE)
      ->addPropertyConstraints('value', ['Length' => ['max' => 20]])
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => -30,
      ])
      ->setDisplayOptions('view', [
        'type' => 'string',
        'weight' => -30,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['ref_id'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Reference ID'))
      ->setDescription(t('The ID of the referenced object. Together with ref_type this is unique.'))
      ->setSetting('unsigned', TRUE)
      ->setRequired(TRUE)
      ->setDisplayOptions('form', [
        'type' => 'number',
        'weight' => -20,
      ])
      ->setDisplayOptions('view', [
        'type' => 'number_integer',
        'weight' => -20,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['credits_awarded'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Credits Awarded'))
      ->setDescription(t('The credits awarded for this contribution.'))
      ->setDisplayOptions('form', [
        'type' => 'number',
        'weight' => -10,
      ])
      ->setDisplayOptions('view', [
        'type' => 'number_integer',
        'weight' => -10,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(t('Created'))
      ->setDescription(t('Timestamp when the contribution was created.'));

    return $fields;
  }

}
