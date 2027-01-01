<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Entity;

use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\user\EntityOwnerInterface;
use Drupal\user\EntityOwnerTrait;

/**
 * Defines the TeamChallenge content entity.
 *
 * @ContentEntityType(
 *   id = "team_challenge",
 *   label = @Translation("Team Challenge"),
 *   handlers = {
 *     "route_provider" = {
 *       "html" = "Drupal\Core\Entity\Routing\DefaultHtmlRouteProvider",
 *     },
 *     "form" = {
 *       "default" = "Drupal\aeo_challenges\Form\ChallengeForm",
 *       "add" = "Drupal\aeo_challenges\Form\ChallengeForm",
 *       "edit" = "Drupal\aeo_challenges\Form\ChallengeForm",
 *       "delete" = "Drupal\aeo_challenges\Form\ChallengeDeleteForm",
 *     },
 *   },
 *   admin_permission = "administer team challenges",
 *   base_table = "team_challenge",
 *   links = {
 *     "canonical" = "/admin/team-challenges/{team_challenge}",
 *     "add-form" = "/admin/team-challenges/add",
 *     "edit-form" = "/admin/team-challenges/{team_challenge}/edit",
 *     "delete-form" = "/admin/team-challenges/{team_challenge}/delete",
 *
 *   },
 *   entity_keys = {
 *     "id" = "id",
 *     "label" = "title",
 *     "uuid" = "uuid",
 *     "owner" = "created_by",
 *   },
 * )
 */
final class TeamChallenge extends ContentEntityBase implements EntityOwnerInterface {

  /**
   * Nachfrist in Tagen nach Challenge-Ende fuer die spaete Freigabe.
   */
  public const APPROVAL_GRACE_DAYS = 14;

  use EntityChangedTrait;
  use EntityOwnerTrait;

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields += static::ownerBaseFieldDefinitions($entity_type);

    $fields['title'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Title'))
      ->setDescription(t('Der Titel der Challenge.'))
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
      ->setLabel(t('Beschreibung'))
      ->setDescription(t('Eine ausführliche Beschreibung der Challenge.'))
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

    $fields['target'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Target'))
      ->setDescription(t('Der Zielwert, um die Challenge abzuschließen.'))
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

    $fields['month'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Monat (optional)'))
      ->setDescription(t('Der Monat, für den diese Challenge aktiv ist.'))
      ->setSetting('max_length', 7)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => 10,
      ])
      ->setDisplayOptions('view', [
        'type' => 'string',
        'weight' => 10,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['start_date'] = BaseFieldDefinition::create('datetime')
      ->setLabel(t('Start (optional)'))
      ->setDescription(t('Startdatum der Challenge.'))
      ->setSetting('datetime_type', 'date')
      ->setDisplayOptions('form', [
        'type' => 'datetime_default',
        'weight' => 9,
      ])
      ->setDisplayOptions('view', [
        'type' => 'datetime_default',
        'settings' => ['format_type' => 'medium'],
        'weight' => 9,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['end_date'] = BaseFieldDefinition::create('datetime')
      ->setLabel(t('Ende (optional)'))
      ->setDescription(t('Enddatum der Challenge.'))
      ->setSetting('datetime_type', 'date')
      ->setDisplayOptions('form', [
        'type' => 'datetime_default',
        'weight' => 9.5,
      ])
      ->setDisplayOptions('view', [
        'type' => 'datetime_default',
        'settings' => ['format_type' => 'medium'],
        'weight' => 9.5,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['status'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Status'))
      ->setDescription(t('Status der Challenge.'))
      ->setSetting('max_length', 50)
      ->setSetting('allowed_values', [
        'draft' => 'Entwurf',
        'active' => 'Aktiv',
        'frozen' => 'Eingefroren',
        'completed' => 'Abgeschlossen',
        'archived' => 'Archiviert',
      ])
      ->setDefaultValue('draft')
      ->setDisplayOptions('form', [
        'type' => 'options_select',
        'weight' => 20,
      ])
      ->setDisplayOptions('view', [
        'type' => 'string',
        'weight' => 20,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(t('Created'))
      ->setDescription(t('Timestamp when the challenge was created.'));

    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(t('Changed'))
      ->setDescription(t('Timestamp when the challenge was last updated.'));

    $fields['credits_per_unit'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Credits pro Beitrag'))
      ->setDescription(t('Credits, die pro abgeschlossener Einheit vergeben werden.'))
      ->setRequired(TRUE)
      ->setSetting('min', 1)
      ->setDefaultValue(200)
      ->setDisplayOptions('form', [
        'type' => 'number',
        'weight' => 7,
      ])
      ->setDisplayConfigurable('form', TRUE);

    $fields['bonus_credits'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Bonus-Credits (Gesamttopf)'))
      ->setDescription(t('Einmalige Bonus-Credits bei Abschluss der Challenge.'))
      ->setDefaultValue(0)
      ->setDisplayOptions('form', [
        'type' => 'number',
        'weight' => 8,
      ])
      ->setDisplayConfigurable('form', TRUE);

    $fields['target_units'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Ziel (Beiträge)'))
      ->setDescription(t('Anzahl der Einheiten, die zum Abschluss der Challenge erforderlich sind.'))
      ->setSetting('min', 1)
      ->setDefaultValue(1)
      ->setDisplayOptions('form', [
        'type' => 'number',
        'weight' => 6,
      ])
      ->setDisplayConfigurable('form', TRUE);

    $fields['bonus_mode'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Bonus-Modus'))
      ->setDescription(t('Wie die Bonus-Credits verteilt werden.'))
      ->setSetting('max_length', 16)
      ->setSetting('allowed_values', [
        'equal' => 'Gleichmäßig (Topf geteilt)',
        'proportional' => 'Proportional nach Anteil',
      ])
      ->setDefaultValue('equal')
      ->setDisplayOptions('form', [
        'type' => 'options_select',
        'weight' => 9,
      ])
      ->setDisplayConfigurable('form', TRUE);

    $fields['content_types'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('Content-Typen'))
      ->setDescription(t('Gültige Werte (durch Komma getrennt): blog, event, faq, howto, localbusiness, page, promotion, social (Social-Einreichungen), video (Video-Einreichungen), profile (einmaliger Profil-Bonus — nur allein verwenden). Beispiel: blog,social — Leer = alle Typen zählen.'))
      ->setDisplayOptions('form', [
        'type' => 'string_textarea',
        'weight' => 5,
      ])
      ->setDisplayConfigurable('form', TRUE);

    $fields['completed_at'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Completed at'))
      ->setDescription(t('Timestamp when the challenge was completed.'));

    $fields['mix_enabled'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Mix-Bonus aktivieren'))
      ->setDescription(t('Ob der Credit-Mix-Modus aktiviert ist.'))
      ->setDefaultValue(FALSE)
      ->setDisplayOptions('form', [
        'type' => 'boolean_checkbox',
        'weight' => 30,
      ])
      ->setDisplayConfigurable('form', TRUE);

    $fields['mix_factor_percent'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Mix-Faktor in %'))
      ->setDescription(t('Der Mix-Faktor in Prozent.'))
      ->setDefaultValue(30)
      ->setDisplayOptions('form', [
        'type' => 'number',
        'weight' => 31,
      ])
      ->setDisplayConfigurable('form', TRUE);

    $fields['total_credits'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Verbleibende Credits'))
      ->setDescription(t('Verbleibendes Credit-Budget der Challenge (Zähler). Wird beim Freeze auf <= 0 gesetzt.'));

    $fields['frozen_at'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('Eingefroren am'))
      ->setDescription(t('Timestamp when the challenge was frozen.'));

    return $fields;
  }

  /**
   * {@inheritdoc}
   */
  public function preSave(EntityStorageInterface $storage): void {
    parent::preSave($storage);
    // target_units wird automatisch aus target gesetzt
    // (robuster als form save — deckt API/Import/Formular ab).
    $target = $this->get('target')->value;
    if ($target !== NULL && $target !== '') {
      $this->set('target_units', (int) $target);
    }
  }

  /**
   * Prueft, ob ein Beitrag nach den Fristen eine Gutschrift bekommt.
   *
   * Es zaehlt die Einreichung (Start bis Ende 23:59:59). Freigabe bzw.
   * Veroeffentlichung darf bis APPROVAL_GRACE_DAYS Tage nach Ende erfolgen.
   *
   * @param int $submitted
   *   Zeitpunkt der Einreichung.
   * @param int $approved
   *   Zeitpunkt der Freigabe oder Veroeffentlichung.
   */
  public function isCreditEligible(int $submitted, int $approved): bool {
    if (!$this->hasStarted($submitted) || $this->hasEnded($submitted)) {
      return FALSE;
    }
    $end = $this->dayBoundary('end_date', '23:59:59');
    if ($end === NULL) {
      return TRUE;
    }
    // Kalendertage in der Site-Zeitzone (Sommerzeit-fest).
    $deadline = (new \DateTimeImmutable('@' . $end))
      ->setTimezone($this->siteTimezone())
      ->modify('+' . self::APPROVAL_GRACE_DAYS . ' days');
    return $approved <= $deadline->getTimestamp();
  }

  /**
   * Prueft, ob die Challenge gerade laeuft und Beitraege annimmt.
   *
   * @param int $now
   *   Der Zeitpunkt der Pruefung.
   */
  public function isRunning(int $now): bool {
    return $this->get('status')->value === 'active' && $this->hasStarted($now) && !$this->hasEnded($now);
  }

  /**
   * Prueft, ob der Starttag erreicht ist (ohne Startdatum immer).
   *
   * @param int $now
   *   Der Zeitpunkt der Pruefung.
   */
  public function hasStarted(int $now): bool {
    $start = $this->dayBoundary('start_date', '00:00:00');
    return $start === NULL || $now >= $start;
  }

  /**
   * Prueft, ob der letzte Tag vorbei ist (ohne Enddatum nie).
   *
   * Der Endtag zaehlt bis 23:59:59 Uhr mit.
   *
   * @param int $now
   *   Der Zeitpunkt der Pruefung.
   */
  public function hasEnded(int $now): bool {
    $end = $this->dayBoundary('end_date', '23:59:59');
    return $end !== NULL && $now > $end;
  }

  /**
   * Prueft, ob ein Content-Typ zaehlt (ohne Angabe zaehlen alle).
   *
   * @param string $type
   *   Der Content-Typ, zum Beispiel 'blog'.
   */
  public function acceptsContentType(string $type): bool {
    $types = self::parseContentTypes((string) $this->get('content_types')->value);
    return $types === [] || in_array(mb_strtolower($type), $types, TRUE);
  }

  /**
   * Zerlegt die kommagetrennte Liste aus content_types.
   *
   * @param string $value
   *   Der Feldwert, zum Beispiel ' Blog, social,'.
   *
   * @return string[]
   *   Kleingeschrieben, ohne Leereintraege und Doppelte.
   */
  public static function parseContentTypes(string $value): array {
    $types = array_map('trim', explode(',', mb_strtolower($value)));
    return array_values(array_unique(array_filter($types, static fn (string $type): bool => $type !== '')));
  }

  /**
   * Rechnet ein Datumsfeld in einen Zeitstempel um.
   *
   * Die Felder enthalten reine Tage (JJJJ-MM-TT). Sie gelten in der Zeitzone
   * der Website, damit fuer alle Teamer und den Cron derselbe Tag gilt.
   */
  private function dayBoundary(string $field, string $time): ?int {
    $value = (string) $this->get($field)->value;
    if ($value === '') {
      return NULL;
    }
    // Altbestand: Zeitstempel statt Datum.
    if (is_numeric($value)) {
      return (int) $value;
    }
    $date = new \DateTimeImmutable(substr($value, 0, 10) . ' ' . $time, $this->siteTimezone());
    return $date->getTimestamp();
  }

  /**
   * Liefert die Zeitzone der Website.
   */
  private function siteTimezone(): \DateTimeZone {
    $timezone = (string) \Drupal::config('system.date')->get('timezone.default');
    return new \DateTimeZone($timezone !== '' ? $timezone : date_default_timezone_get());
  }

  /**
   * {@inheritdoc}
   */
  public function getOwnerId(): ?int {
    /** @var \Drupal\Core\Field\Plugin\Field\FieldType\EntityReferenceItem $item */
    $item = $this->get('created_by')->first();
    return $item ? $item->get('target_id')->getValue() : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function setOwnerId($id): static {
    $this->set('created_by', $id);
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getOwner() {
    /** @var \Drupal\Core\Field\Plugin\Field\FieldType\EntityReferenceItem $item */
    $item = $this->get('created_by')->first();
    return $item ? $item->get('entity')->getValue() : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function setOwner($account): static {
    $this->set('created_by', $account->id());
    return $this;
  }

}
