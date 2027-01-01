<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Entity;

use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\Field\FieldStorageDefinitionInterface;

/**
 * Defines the TeamSocialSubmission content entity.
 *
 * @ContentEntityType(
 *   id = "team_social_submission",
 *   label = @Translation("Team Social Submission"),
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
 *   base_table = "team_social_submission",
 *   links = {
 *     "canonical" = "/admin/team-challenges/submissions/{team_social_submission}",
 *     "edit-form" = "/admin/team-challenges/submissions/{team_social_submission}/edit",
 *     "delete-form" = "/admin/team-challenges/submissions/{team_social_submission}/delete",
 *     "collection" = "/admin/team-challenges/submissions",
 *   },
 *   entity_keys = {
 *     "id" = "id",
 *     "label" = "id",
 *     "uuid" = "uuid",
 *   },
 * )
 */
final class TeamSocialSubmission extends ContentEntityBase {

  use EntityChangedTrait;

  /**
   * Marke der Aufbewahrungs-Loeschung: die Credit-Buchung wird nicht storniert.
   */
  public bool $retentionPurge = FALSE;

  /**
   * Die Einreichungstypen.
   */
  public const TYPES = ['social_post' => 'Social-Beitrag', 'video' => 'Video'];

  /**
   * Bildet einen Einreichungstyp auf den Challenge-Content-Typ ab.
   */
  public static function contentTypeFor(string $submission_type): string {
    return $submission_type === 'video' ? 'video' : 'social';
  }

  /**
   * Der gespeicherte Typ, ohne Wert aus der Videodatei abgeleitet.
   */
  public function getSubmissionType(): string {
    $type = (string) $this->get('submission_type')->value;
    if ($type !== '') {
      return $type;
    }
    return $this->get('video')->isEmpty() ? 'social_post' : 'video';
  }

  /**
   * Der Content-Typ fuer Challenge-Matching und Verguetung.
   */
  public function getContentType(): string {
    return self::contentTypeFor($this->getSubmissionType());
  }

  /**
   * Die Bezeichnung des Typs fuer Listen und Exporte.
   */
  public function getTypeLabel(): string {
    return self::TYPES[$this->getSubmissionType()] ?? $this->getSubmissionType();
  }

  /**
   * {@inheritdoc}
   */
  public function preSave(EntityStorageInterface $storage): void {
    parent::preSave($storage);
    $this->set('submission_type', $this->getSubmissionType());
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['challenge_id'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Challenge'))
      ->setDescription(t('The team_challenge entity ID this submission belongs to.'))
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
      ->setDescription(t('The user ID that submitted this content.'))
      ->setSetting('unsigned', TRUE)
      ->setDisplayOptions('form', [
        'type' => 'number',
        'weight' => -45,
      ])
      ->setDisplayOptions('view', [
        'type' => 'number_integer',
        'weight' => -45,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['images'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Images'))
      ->setDescription(t('The submitted images.'))
      ->setSetting('target_type', 'file')
      ->setSetting('handler', 'default')
      ->setCardinality(FieldStorageDefinitionInterface::CARDINALITY_UNLIMITED)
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

    $fields['video'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Video'))
      ->setDescription(t('The submitted video.'))
      ->setSetting('target_type', 'file')
      ->setSetting('handler', 'default')
      ->setCardinality(1)
      ->setDisplayOptions('form', [
        'type' => 'entity_reference_autocomplete',
        'weight' => -35,
        'settings' => [
          'match_operator' => 'CONTAINS',
          'size' => 60,
          'placeholder' => '',
        ],
      ])
      ->setDisplayOptions('view', [
        'type' => 'entity_reference_label',
        'weight' => -35,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['text'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('Text'))
      ->setDescription(t('The submitted text.'))
      ->setDisplayOptions('form', [
        'type' => 'string_textarea',
        'weight' => -30,
      ])
      ->setDisplayOptions('view', [
        'type' => 'string',
        'weight' => -30,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['submission_type'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Einreichungstyp'))
      ->setDescription(t('Social-Beitrag oder Video, vom Teamer gewählt.'))
      ->setSetting('allowed_values', self::TYPES)
      ->setDisplayOptions('view', [
        'type' => 'list_default',
        'weight' => -33,
      ])
      ->setDisplayConfigurable('view', TRUE);

    $fields['status'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Status'))
      ->setDescription(t('The moderation status of this submission.'))
      ->setSetting('max_length', 20)
      ->setSetting('allowed_values', ['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected'])
      ->setDefaultValue('pending')
      ->setDisplayOptions('form', [
        'type' => 'options_select',
        'weight' => -25,
      ])
      ->setDisplayOptions('view', [
        'type' => 'string',
        'weight' => -25,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['admin_note'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('Admin Note'))
      ->setDescription(t('Internal note from the reviewing admin.'))
      ->setDisplayOptions('form', [
        'type' => 'string_textarea',
        'weight' => -20,
      ])
      ->setDisplayConfigurable('form', TRUE);

    $fields['consent_given'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Consent Given'))
      ->setDescription(t('Whether the user gave consent for the use of this submission.'))
      ->setDisplayOptions('form', [
        'type' => 'boolean_checkbox',
        'weight' => -15,
      ])
      ->setDisplayOptions('view', [
        'type' => 'boolean',
        'weight' => -15,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['consent_at'] = BaseFieldDefinition::create('created')
      ->setLabel(t('Consent At'))
      ->setDescription(t('Timestamp when the consent was given.'));

    $fields['terms_version'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Terms Version'))
      ->setDescription(t('The version of the terms the user consented to.'))
      ->setSetting('max_length', 20)
      ->addPropertyConstraints('value', ['Length' => ['max' => 20]])
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => -10,
      ])
      ->setDisplayOptions('view', [
        'type' => 'string',
        'weight' => -10,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(t('Created'))
      ->setDescription(t('Timestamp when the submission was created.'));

    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(t('Changed'))
      ->setDescription(t('Timestamp when the submission was last updated.'));

    $fields['reviewed_at'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Reviewed At'))
      ->setDescription(t('Timestamp when the submission was reviewed.'))
      ->setDisplayOptions('form', [
        'type' => 'datetime_timestamp',
        'weight' => -5,
      ])
      ->setDisplayOptions('view', [
        'type' => 'timestamp',
        'weight' => -5,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['reviewed_by'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Reviewed By'))
      ->setDescription(t('The user ID of the reviewing admin.'))
      ->setSetting('unsigned', TRUE)
      ->setDisplayOptions('form', [
        'type' => 'number',
        'weight' => 0,
      ])
      ->setDisplayOptions('view', [
        'type' => 'number_integer',
        'weight' => 0,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['media_public_path'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('Mediathek-Pfade'))
      ->setDescription(t('Pfade der nach Approve in die öffentliche Mediathek kopierten Dateien (eine Zeile pro Datei).'))
      ->setCardinality(1);

    $fields['used_in'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('Verwendet in'))
      ->setDescription(t('Referenzen, wo das Material verwendet wird (Blog/Shop).'))
      ->setCardinality(1);

    return $fields;
  }

}
