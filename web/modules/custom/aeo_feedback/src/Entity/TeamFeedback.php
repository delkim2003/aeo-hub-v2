<?php

declare(strict_types=1);

namespace Drupal\aeo_feedback\Entity;

use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;

/**
 * Defines the TeamFeedback content entity.
 *
 * @ContentEntityType(
 *   id = "team_feedback",
 *   label = @Translation("Team-Feedback"),
 *   handlers = {
 *     "route_provider" = {
 *       "html" = "Drupal\Core\Entity\Routing\DefaultHtmlRouteProvider",
 *     },
 *     "list_builder" = "Drupal\aeo_feedback\Entity\TeamFeedbackListBuilder",
 *     "form" = {
 *       "default" = "Drupal\aeo_feedback\Form\TeamFeedbackForm",
 *       "edit" = "Drupal\aeo_feedback\Form\TeamFeedbackForm",
 *       "delete" = "Drupal\aeo_feedback\Form\TeamFeedbackDeleteForm",
 *     },
 *   },
 *   admin_permission = "administer team feedback",
 *   base_table = "team_feedback",
 *   links = {
 *     "canonical" = "/admin/team-feedback/{team_feedback}",
 *     "edit-form" = "/admin/team-feedback/{team_feedback}/edit",
 *     "delete-form" = "/admin/team-feedback/{team_feedback}/delete",
 *   },
 *   entity_keys = {
 *     "id" = "id",
 *     "uuid" = "uuid",
 *   },
 * )
 */
final class TeamFeedback extends ContentEntityBase {

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['uid'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Ersteller'))
      ->setDescription(t('Der Teamer, der dieses Feedback eingereicht hat.'))
      ->setSetting('target_type', 'user')
      ->setSetting('handler', 'default')
      ->setDisplayOptions('form', [
        'type' => 'entity_reference_autocomplete',
        'weight' => -50,
      ])
      ->setDisplayOptions('view', [
        'type' => 'author',
        'weight' => -50,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['category'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Kategorie'))
      ->setDescription(t('Art des Feedbacks.'))
      ->setSetting('allowed_values', [
        'anregung' => 'Anregung/Idee',
        'bug' => 'Bug gefunden',
        'produkt' => 'Produktproblem',
        'frage' => 'Frage',
      ])
      ->setRequired(TRUE)
      ->setDisplayOptions('form', [
        'type' => 'options_select',
        'weight' => -40,
      ])
      ->setDisplayOptions('view', [
        'type' => 'list_default',
        'weight' => -40,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['subject'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Betreff'))
      ->setDescription(t('Kurze Zusammenfassung des Feedbacks.'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 255)
      ->addPropertyConstraints('value', ['Length' => ['max' => 255]])
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => -35,
      ])
      ->setDisplayOptions('view', [
        'type' => 'string',
        'weight' => -35,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['message'] = BaseFieldDefinition::create('text_long')
      ->setLabel(t('Nachricht'))
      ->setDescription(t('Ausführliche Beschreibung des Feedbacks.'))
      ->setRequired(TRUE)
      ->setDisplayOptions('form', [
        'type' => 'text_textarea',
        'weight' => -30,
      ])
      ->setDisplayOptions('view', [
        'type' => 'text_default',
        'weight' => -30,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['status'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Status'))
      ->setDescription(t('Bearbeitungsstatus des Feedbacks.'))
      ->setSetting('allowed_values', [
        'open' => 'Offen',
        'resolved' => 'Erledigt',
      ])
      ->setDefaultValue('open')
      ->setDisplayOptions('form', [
        'type' => 'options_select',
        'weight' => -20,
      ])
      ->setDisplayOptions('view', [
        'type' => 'list_default',
        'weight' => -20,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(t('Erstellt'))
      ->setDescription(t('Zeitpunkt der Einreichung.'));

    $fields['resolved'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Erledigt am'))
      ->setDescription(t('Zeitpunkt, zu dem das Feedback als erledigt markiert wurde.'))
      ->setDisplayOptions('view', [
        'type' => 'timestamp',
        'weight' => -5,
      ])
      ->setDisplayConfigurable('view', TRUE);

    return $fields;
  }

}
