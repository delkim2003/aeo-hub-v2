<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Entity;

use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\Entity\EntityChangedTrait;

/**
 * Defines the TeamCredit content entity.
 *
 * @ContentEntityType(
 *   id = "team_credit",
 *   label = @Translation("Team Credit"),
 *   handlers = {
 *     "route_provider" = {
 *       "html" = "Drupal\Core\Entity\Routing\DefaultHtmlRouteProvider",
 *     },
 *     "form" = {
 *       "default" = "Drupal\aeo_challenges\Form\CreditForm",
 *       "add" = "Drupal\aeo_challenges\Form\CreditForm",
 *       "edit" = "Drupal\aeo_challenges\Form\CreditForm",
 *       "delete" = "Drupal\aeo_challenges\Form\CreditDeleteForm",
 *     },
 *     "list_builder" = "Drupal\aeo_challenges\Entity\TeamCreditListBuilder",
 *   },
 *   admin_permission = "administer team challenges",
 *   base_table = "team_credit",
 *   data_table = "team_credit_field_data",
 *   links = {
 *     "canonical" = "/admin/team-challenges/credits/{team_credit}",
 *     "add-form" = "/admin/team-challenges/credits/add",
 *     "edit-form" = "/admin/team-challenges/credits/{team_credit}/edit",
 *     "delete-form" = "/admin/team-challenges/credits/{team_credit}/delete",
 *     "collection" = "/admin/team-challenges/credits",
 *   },
 *   entity_keys = {
 *     "id" = "id",
 *     "label" = "id",
 *     "uuid" = "uuid",
 *   },
 * )
 */
final class TeamCredit extends ContentEntityBase {

  use EntityChangedTrait;

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['user_id'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('User'))
      ->setDescription(t('The user this credit belongs to.'))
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

    $fields['amount'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Amount'))
      ->setDescription(t('The credit amount. Positive for earned, negative for redeemed.'))
      ->setRequired(TRUE)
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

    $fields['source'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Source'))
      ->setDescription(t('The source of this credit (e.g. challenge:5, bonus:streak, redeem:3, admin:manual).'))
      ->setSetting('max_length', 255)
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

    $fields['challenge_id'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Challenge'))
      ->setDescription(t('The associated challenge, if any.'))
      ->setSetting('target_type', 'team_challenge')
      ->setSetting('handler', 'default')
      ->setDisplayOptions('form', [
        'type' => 'entity_reference_autocomplete',
        'weight' => -20,
        'settings' => [
          'match_operator' => 'CONTAINS',
          'size' => 60,
          'placeholder' => '',
        ],
      ])
      ->setDisplayOptions('view', [
        'type' => 'entity_reference_label',
        'weight' => -20,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['redemption_id'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Redemption'))
      ->setDescription(t('The redemption this booking belongs to (only redeem_debit/redeem_refund rows).'))
      ->setSetting('target_type', 'team_redemption')
      ->setSetting('handler', 'default')
      ->setDisplayOptions('form', [
        'type' => 'entity_reference_autocomplete',
        'weight' => -15,
        'settings' => [
          'match_operator' => 'CONTAINS',
          'size' => 60,
          'placeholder' => '',
        ],
      ])
      ->setDisplayOptions('view', [
        'type' => 'entity_reference_label',
        'weight' => -15,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['reverses_id'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Reverses'))
      ->setDescription(t('The credit booking this expiry_debit reverses (only expiry_debit rows).'))
      ->setSetting('target_type', 'team_credit')
      ->setSetting('handler', 'default')
      ->setDisplayOptions('form', [
        'type' => 'entity_reference_autocomplete',
        'weight' => -14,
        'settings' => [
          'match_operator' => 'CONTAINS',
          'size' => 60,
          'placeholder' => '',
        ],
      ])
      ->setDisplayOptions('view', [
        'type' => 'entity_reference_label',
        'weight' => -14,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['expires_at'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Expires At'))
      ->setDescription(t('Timestamp when this credit expires.'))
      ->setDisplayOptions('form', [
        'type' => 'datetime_timestamp',
        'weight' => -10,
      ])
      ->setDisplayOptions('view', [
        'type' => 'timestamp',
        'weight' => -10,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(t('Created'))
      ->setDescription(t('Timestamp when the credit was created.'));

    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(t('Changed'))
      ->setDescription(t('Timestamp when the credit was last updated.'));

    $fields['expiry_warning_sent'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Expiry Warning Sent'))
      ->setDescription(t('Flag whether the credit expiry warning mail has been sent (1 = sent).'))
      ->setDefaultValue(0);

    return $fields;
  }

}
