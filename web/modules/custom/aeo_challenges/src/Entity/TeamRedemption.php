<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Entity;

use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\Entity\EntityChangedTrait;

/**
 * Defines the TeamRedemption content entity.
 *
 * @ContentEntityType(
 *   id = "team_redemption",
 *   label = @Translation("Team Redemption"),
 *   handlers = {
 *     "route_provider" = {
 *       "html" = "Drupal\Core\Entity\Routing\DefaultHtmlRouteProvider",
 *     },
 *     "form" = {
 *       "default" = "Drupal\aeo_challenges\Form\RedemptionForm",
 *       "add" = "Drupal\aeo_challenges\Form\RedemptionForm",
 *       "edit" = "Drupal\aeo_challenges\Form\RedemptionForm",
 *       "delete" = "Drupal\aeo_challenges\Form\RedemptionDeleteForm",
 *     },
 *     "list_builder" = "Drupal\Core\Entity\EntityListBuilder",
 *   },
 *   admin_permission = "administer team challenges",
 *   base_table = "team_redemption",
 *   data_table = "team_redemption_field_data",
 *   links = {
 *     "canonical" = "/admin/team-challenges/redemptions/{team_redemption}",
 *     "add-form" = "/admin/team-challenges/redemptions/add",
 *     "edit-form" = "/admin/team-challenges/redemptions/{team_redemption}/edit",
 *     "delete-form" = "/admin/team-challenges/redemptions/{team_redemption}/delete",
 *     "collection" = "/admin/team-challenges/redemptions",
 *   },
 *   entity_keys = {
 *     "id" = "id",
 *     "label" = "id",
 *     "uuid" = "uuid",
 *   },
 * )
 */
final class TeamRedemption extends ContentEntityBase {

  use EntityChangedTrait;

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['user_id'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('User'))
      ->setDescription(t('The user who redeemed the reward.'))
      ->setSetting('target_type', 'user')
      ->setSetting('handler', 'default')
      ->setRequired(TRUE)
      ->setDisplayOptions('form', [
        'type' => 'entity_reference_autocomplete',
        'weight' => -50,
        'settings' => [
          'match_operator' => 'CONTAINS',
          'size' => 60,
          'placeholder' => '',
        ],
      ])
      ->setDisplayOptions('view', [
        'type' => 'entity_reference_label',
        'weight' => -50,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['reward_id'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Reward'))
      ->setDescription(t('The redeemed reward.'))
      ->setSetting('target_type', 'team_reward')
      ->setSetting('handler', 'default')
      ->setRequired(TRUE)
      ->setDisplayOptions('form', [
        'type' => 'entity_reference_autocomplete',
        'weight' => -40,
        'settings' => [
          'match_operator' => 'CONTAINS',
          'size' => 60,
          'placeholder' => '',
        ],
      ])
      ->setDisplayOptions('view', [
        'type' => 'entity_reference_label',
        'weight' => -40,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['credits_cost'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Credits Cost'))
      ->setDescription(t('The number of credits spent for this redemption.'))
      ->setRequired(TRUE)
      ->setDisplayOptions('form', [
        'type' => 'number',
        'weight' => -30,
      ])
      ->setDisplayOptions('view', [
        'type' => 'number_integer',
        'weight' => -30,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['status'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Status'))
      ->setDescription(t('The redemption status.'))
      ->setSetting('max_length', 50)
      ->setDefaultValue('pending')
      ->setDisplayOptions('form', [
        'type' => 'options_select',
        'weight' => -20,
      ])
      ->setDisplayOptions('view', [
        'type' => 'string',
        'weight' => -20,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['admin_note'] = BaseFieldDefinition::create('text_long')
      ->setLabel(t('Admin Note'))
      ->setDescription(t('An administrative note for this redemption.'))
      ->setDisplayOptions('form', [
        'type' => 'text_textarea',
        'weight' => -10,
      ])
      ->setDisplayOptions('view', [
        'type' => 'text_default',
        'weight' => -10,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(t('Created'))
      ->setDescription(t('Timestamp when the redemption was created.'));

    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(t('Changed'))
      ->setDescription(t('Timestamp when the redemption was last updated.'));

    $fields['resolved_at'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Resolved At'))
      ->setDescription(t('Timestamp when the redemption was resolved.'))
      ->setDisplayOptions('form', [
        'type' => 'datetime_timestamp',
        'weight' => 0,
      ])
      ->setDisplayOptions('view', [
        'type' => 'timestamp',
        'weight' => 0,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    return $fields;
  }

}
