<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Entity;

use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\Entity\EntityChangedTrait;

/**
 * Defines the TeamReward content entity.
 *
 * @ContentEntityType(
 *   id = "team_reward",
 *   label = @Translation("Team Reward"),
 *   handlers = {
 *     "route_provider" = {
 *       "html" = "Drupal\Core\Entity\Routing\DefaultHtmlRouteProvider",
 *     },
 *     "form" = {
 *       "default" = "Drupal\aeo_challenges\Form\RewardForm",
 *       "add" = "Drupal\aeo_challenges\Form\RewardForm",
 *       "edit" = "Drupal\aeo_challenges\Form\RewardForm",
 *       "delete" = "Drupal\aeo_challenges\Form\RewardDeleteForm",
 *     },
 *     "list_builder" = "Drupal\aeo_challenges\Entity\TeamRewardListBuilder",
 *   },
 *   admin_permission = "administer team challenges",
 *   base_table = "team_reward",
 *   links = {
 *     "canonical" = "/admin/team-challenges/rewards/{team_reward}",
 *     "add-form" = "/admin/team-challenges/rewards/add",
 *     "edit-form" = "/admin/team-challenges/rewards/{team_reward}/edit",
 *     "delete-form" = "/admin/team-challenges/rewards/{team_reward}/delete",
 *     "collection" = "/admin/team-challenges/rewards",
 *   },
 *   entity_keys = {
 *     "id" = "id",
 *     "label" = "name",
 *     "uuid" = "uuid",
 *   },
 * )
 */
final class TeamReward extends ContentEntityBase {

  use EntityChangedTrait;

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['name'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Name'))
      ->setDescription(t('The reward name.'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 255)
      ->addPropertyConstraints('value', ['Length' => ['max' => 255]])
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => -50,
      ])
      ->setDisplayOptions('view', [
        'type' => 'string',
        'weight' => -50,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['description'] = BaseFieldDefinition::create('text_long')
      ->setLabel(t('Description'))
      ->setDescription(t('A detailed description of the reward.'))
      ->setDisplayOptions('form', [
        'type' => 'text_textarea',
        'weight' => -40,
      ])
      ->setDisplayOptions('view', [
        'type' => 'text_default',
        'weight' => -40,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['description'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('Katalogdetails'))
      ->setDescription(t('Katalogzeile mit EK/Barwert/Rabatt (Plan §8.4), z. B. „EK 10 € | Barwert 10 € | Rabatt 0 %".'))
      ->setTranslatable(FALSE)
      ->setDisplayOptions('form', [
        'type' => 'string_textarea',
        'weight' => -25,
      ])
      ->setDisplayOptions('view', [
        'type' => 'string',
        'weight' => -25,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['credits_cost'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Credits Cost'))
      ->setDescription(t('The number of credits required to redeem this reward.'))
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

    $fields['is_active'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Is Active'))
      ->setDescription(t('Whether this reward is currently available.'))
      ->setDefaultValue(TRUE)
      ->setDisplayOptions('form', [
        'type' => 'boolean_checkbox',
        'weight' => -20,
      ])
      ->setDisplayOptions('view', [
        'type' => 'boolean',
        'weight' => -20,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['sort_weight'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Sort Weight'))
      ->setDescription(t('The sort weight for ordering rewards.'))
      ->setDefaultValue(0)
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
      ->setDescription(t('Timestamp when the reward was created.'));

    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(t('Changed'))
      ->setDescription(t('Timestamp when the reward was last updated.'));

    $fields['valid_from'] = BaseFieldDefinition::create('datetime')
      ->setLabel(t('Gültig ab'))
      ->setDescription(t('Der Reward ist erst ab diesem Datum einlösbar (leer = sofort).'))
      ->setSetting('datetime_type', 'date')
      ->setRequired(FALSE)
      ->setDisplayOptions('form', [
        'type' => 'datetime_default',
        'weight' => 6,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['valid_until'] = BaseFieldDefinition::create('datetime')
      ->setLabel(t('Gültig bis'))
      ->setDescription(t('Der Reward ist nur bis dieses Datum einlösbar (leer = unbefristet).'))
      ->setSetting('datetime_type', 'date')
      ->setRequired(FALSE)
      ->setDisplayOptions('form', [
        'type' => 'datetime_default',
        'weight' => 7,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['reward_type'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Typ'))
      ->setDescription(t('perk = permanenter Vorteil, voucher = Gutschein (Einlösung nur auf Meldung — kein automatischer Code).'))
      ->setSetting('max_length', 16)
      ->setSetting('allowed_values', [
        'perk' => 'Permanenter Vorteil',
        'voucher' => 'Gutschein (auf Meldung)',
      ])
      ->setDefaultValue('perk')
      ->setDisplayOptions('form', [
        'type' => 'options_select',
        'weight' => 5,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    return $fields;
  }

}
