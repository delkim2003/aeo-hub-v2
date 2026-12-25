<?php

declare(strict_types=1);

namespace Drupal\aeo_teamer_terms\Entity;

use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\datetime\Plugin\Field\FieldType\DateTimeItemInterface;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\user\EntityOwnerInterface;
use Drupal\user\EntityOwnerTrait;

/**
 * Defines the TeamerTermin content entity.
 *
 * @ContentEntityType(
 *   id = "teamer_termin",
 *   label = @Translation("Teamer-Termin"),
 *   label_collection = @Translation("Teamer-Termine"),
 *   label_singular = @Translation("Teamer-Termin"),
 *   label_plural = @Translation("Teamer-Termine"),
 *   handlers = {
 *     "route_provider" = {
 *       "html" = "Drupal\Core\Entity\Routing\DefaultHtmlRouteProvider",
 *     },
 *     "form" = {
 *       "default" = "Drupal\aeo_teamer_terms\Form\TeamerTerminForm",
 *       "add" = "Drupal\aeo_teamer_terms\Form\TeamerTerminForm",
 *       "edit" = "Drupal\aeo_teamer_terms\Form\TeamerTerminForm",
 *       "delete" = "Drupal\aeo_teamer_terms\Form\TeamerTerminDeleteForm",
 *     },
 *     "access" = "Drupal\aeo_teamer_terms\TeamerTerminAccessControlHandler",
 *     "views_data" = "Drupal\views\EntityViewsData",
 *   },
 *   admin_permission = "administer teamer terms",
 *   base_table = "teamer_termin",
 *   translatable = FALSE,
 *   revisionable = FALSE,
 *   entity_keys = {
 *     "id" = "id",
 *     "label" = "title",
 *     "uuid" = "uuid",
 *     "owner" = "uid",
 *   },
 *   links = {
 *     "add-form" = "/teamer/termine/add",
 *     "canonical" = "/teamer/termine/{teamer_termin}",
 *     "edit-form" = "/teamer/termine/{teamer_termin}/edit",
 *     "delete-form" = "/teamer/termine/{teamer_termin}/delete",
 *     "collection" = "/teamer/termine",
 *   },
 * )
 */
final class TeamerTermin extends ContentEntityBase implements TeamerTerminInterface, EntityOwnerInterface {

  use EntityChangedTrait;
  use EntityOwnerTrait;

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields += static::ownerBaseFieldDefinitions($entity_type);

    $fields['title'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Titel'))
      ->setDescription(t('Der Titel des Termins.'))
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

    $fields['datum'] = BaseFieldDefinition::create('datetime')
      ->setLabel(t('Datum'))
      ->setDescription(t('Startdatum und -uhrzeit des Termins.'))
      ->setRequired(TRUE)
      ->setSetting('datetime_type', 'datetime')
      ->setDisplayOptions('form', [
        'type' => 'datetime_default',
        'weight' => -45,
      ])
      ->setDisplayOptions('view', [
        'type' => 'datetime_default',
        'settings' => ['format_type' => 'medium'],
        'weight' => -45,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['ende'] = BaseFieldDefinition::create('datetime')
      ->setLabel(t('Ende (optional)'))
      ->setDescription(t('Enddatum und -uhrzeit des Termins.'))
      ->setRequired(FALSE)
      ->setSetting('datetime_type', 'datetime')
      ->setDisplayOptions('form', [
        'type' => 'datetime_default',
        'weight' => -40,
      ])
      ->setDisplayOptions('view', [
        'type' => 'datetime_default',
        'settings' => ['format_type' => 'medium'],
        'weight' => -40,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['ort'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Ort (optional)'))
      ->setDescription(t('Der Ort des Termins.'))
      ->setRequired(FALSE)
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

    $fields['beschreibung'] = BaseFieldDefinition::create('text_long')
      ->setLabel(t('Beschreibung (optional)'))
      ->setDescription(t('Eine ausfuehrliche Beschreibung des Termins.'))
      ->setRequired(FALSE)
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

    $fields['typ'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Typ'))
      ->setDescription(t('Art des Termins: Meeting, Event oder Deadline.'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 255)
      ->setSetting('allowed_values', [
        'meeting' => 'Meeting',
        'event' => 'Event',
        'deadline' => 'Deadline',
      ])
      ->setDefaultValue('meeting')
      ->setDisplayOptions('form', [
        'type' => 'options_select',
        'weight' => -25,
      ])
      ->setDisplayOptions('view', [
        'type' => 'list_default',
        'weight' => -25,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    // `uid` wird durch ownerBaseFieldDefinitions() als entity_reference user
    // angelegt und hat Default-Wert = aktueller User (EntityOwnerTrait).
    // Display-Optionen nachziehen, damit es im Formular sichtbar ist.
    if (isset($fields['uid'])) {
      $fields['uid']
        ->setLabel(t('Autor'))
        ->setDescription(t('Der Besitzer des Termins.'))
        ->setDisplayOptions('form', [
          'type' => 'entity_reference_autocomplete',
          'weight' => 10,
          'settings' => [
            'match_operator' => 'CONTAINS',
            'size' => 60,
            'placeholder' => '',
          ],
        ])
        ->setDisplayOptions('view', [
          'type' => 'author',
          'weight' => 10,
        ])
        ->setDisplayConfigurable('form', TRUE)
        ->setDisplayConfigurable('view', TRUE);
    }

    // `teilnehmer`: entity_reference user, cardinality UNLIMITED. Wird per
    // hook_update_N (installFieldStorageDefinition) auf dem bereits
    // installierten Entity-Typ nachgezogen, damit der initiale
    // Entity-Install die Basis-Tabelle sauber anlegt. translatable FALSE.
    $fields['teilnehmer'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Teilnehmer'))
      ->setDescription(t('Angemeldete Teamer fuer diesen Termin.'))
      ->setSetting('target_type', 'user')
      ->setSetting('handler', 'default')
      ->setCardinality(BaseFieldDefinition::CARDINALITY_UNLIMITED)
      ->setTranslatable(FALSE)
      ->setRequired(FALSE)
      ->setDisplayOptions('form', [
        'type' => 'entity_reference_autocomplete',
        'weight' => 20,
        'settings' => [
          'match_operator' => 'CONTAINS',
          'size' => 60,
          'placeholder' => '',
        ],
      ])
      ->setDisplayOptions('view', [
        'type' => 'entity_reference_label',
        'weight' => 20,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(t('Erstellt'))
      ->setDescription(t('Zeitstempel der Erstellung.'))
      ->setDisplayOptions('view', [
        'type' => 'timestamp',
        'weight' => 0,
      ])
      ->setDisplayConfigurable('view', TRUE);

    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(t('Geaendert'))
      ->setDescription(t('Zeitstempel der letzten Aenderung.'))
      ->setDisplayOptions('view', [
        'type' => 'timestamp',
        'weight' => 0,
      ])
      ->setDisplayConfigurable('view', TRUE);

    return $fields;
  }

  /**
   * {@inheritdoc}
   */
  public function preSave(EntityStorageInterface $storage): void {
    parent::preSave($storage);
    // Uid default = aktueller User, falls nicht gesetzt (z.B. Drush-Create).
    $uid_item = $this->get('uid')->first();
    if ($uid_item === NULL || $uid_item->get('target_id')->getValue() === NULL) {
      $current = \Drupal::currentUser();
      if ($current->id() > 0) {
        $this->set('uid', $current->id());
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function getTyp(): ?string {
    $value = $this->get('typ')->value;
    return $value !== NULL ? (string) $value : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function hasTeilnehmer(int $uid): bool {
    if ($uid <= 0) {
      return FALSE;
    }
    foreach ($this->get('teilnehmer') as $item) {
      if ((int) $item->target_id === $uid) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function addTeilnehmer(int $uid): static {
    if ($uid <= 0 || $this->hasTeilnehmer($uid)) {
      return $this;
    }
    $this->get('teilnehmer')->appendItem(['target_id' => $uid]);
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function removeTeilnehmer(int $uid): static {
    if ($uid <= 0) {
      return $this;
    }
    $delta = 0;
    foreach ($this->get('teilnehmer') as $item) {
      if ((int) $item->target_id === $uid) {
        $this->get('teilnehmer')->removeItem($delta);
        break;
      }
      $delta++;
    }
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function formatLocal(string $field, string $format, string $empty = ''): string {
    $value = (string) $this->get($field)->value;
    if ($value === '') {
      return $empty;
    }
    return (new \DateTimeImmutable($value, new \DateTimeZone(DateTimeItemInterface::STORAGE_TIMEZONE)))
      ->setTimezone(new \DateTimeZone(date_default_timezone_get()))
      ->format($format);
  }

  /**
   * {@inheritdoc}
   */
  public function teilnehmerCount(): int {
    return $this->get('teilnehmer')->count();
  }

}
