<?php

declare(strict_types=1);

namespace Drupal\aeo_multihub\Plugin\Field\FieldWidget;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Field\Attribute\FieldWidget;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\WidgetBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\TypedData\ListInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Produkt-Picker: Produkliste mit Sofort-Filter statt Autocomplete.
 *
 * Zeigt alle Shop-Produkte als antippbare Checkbox-Liste (Name · Typ · Preis)
 * mit Clientseitigem Suchfilter und Chip-Uebersicht der Auswahl. Die Auswahl
 * funktioniert ohne AJAX (kein Nachladen, das haengenbleibt) und ohne
 * Komma-Syntax; ohne JavaScript bleibt die reine Checkbox-Liste nutzbar.
 */
#[FieldWidget(
  id: 'wc_product_picker',
  label: new TranslatableMarkup('Produkt-Picker (Liste + Suche)'),
  description: new TranslatableMarkup('Produkte aus einer Liste antippen: Suchfeld, Haekchen, Chips - ohne Komma-Syntax und ohne AJAX.'),
  field_types: ['entity_reference'],
  multiple_values: TRUE,
)]
final class ProductPickerWidget extends WidgetBase {

  /**
   * Der Entity-Type-Manager zum Laden der Shop-Produkte.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  private EntityTypeManagerInterface $entityTypeManager;

  /**
   * Konstruiert den Widget-Plugin.
   *
   * @param mixed $plugin_id
   *   Die Plugin-ID.
   * @param mixed $plugin_definition
   *   Die Plugin-Definition.
   * @param \Drupal\Core\Field\FieldDefinitionInterface $field_definition
   *   Die Feld-Definition.
   * @param array<string, mixed> $settings
   *   Die Widget-Einstellungen.
   * @param array<string, mixed> $third_party_settings
   *   Drittanbieter-Einstellungen.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Der Entity-Type-Manager.
   */
  public function __construct(
    mixed $plugin_id,
    mixed $plugin_definition,
    FieldDefinitionInterface $field_definition,
    array $settings,
    array $third_party_settings,
    EntityTypeManagerInterface $entityTypeManager,
  ) {
    parent::__construct($plugin_id, $plugin_definition, $field_definition, $settings, $third_party_settings);
    $this->entityTypeManager = $entityTypeManager;
  }

  /**
   * {@inheritdoc}
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   Der Service-Container.
   * @param array<mixed, mixed> $configuration
   *   Die Plugin-Konfiguration.
   * @param mixed $plugin_id
   *   Die Plugin-ID.
   * @param mixed $plugin_definition
   *   Die Plugin-Definition.
   *
   * @return static
   *   Die Widget-Instanz.
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      $plugin_id,
      $plugin_definition,
      $configuration['field_definition'],
      $configuration['settings'],
      $configuration['third_party_settings'],
      $container->get('entity_type.manager'),
    );
  }

  /**
   * {@inheritdoc}
   *
   * Nur fuer entity_reference-Felder auf Produkt-Nodes (Bundle 'product').
   */
  public static function isApplicable(FieldDefinitionInterface $field_definition): bool {
    if ($field_definition->getType() !== 'entity_reference') {
      return FALSE;
    }
    $handler_settings = $field_definition->getSetting('handler_settings');
    $bundles = $handler_settings['target_bundles'] ?? [];
    return array_keys($bundles) === ['product'];
  }

  /**
   * {@inheritdoc}
   *
   * @param \Drupal\Core\TypedData\ListInterface<int, \Drupal\Core\Field\FieldItemInterface> $items
   *   Die Feldwerte des aktuellen Elements.
   * @param int $delta
   *   Der Delta-Wert (der Picker verwaltet alle Werte selbst).
   * @param array<mixed, mixed> $element
   *   Das Feld-Element mit Titel und Beschreibung.
   * @param array<mixed, mixed> $form
   *   Das uebergeordnete Formular.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   Der Formularzustand.
   *
   * @return array<string, mixed>
   *   Das Form-Element mit Filter, Chips und Checkbox-Liste.
   */
  public function formElement(ListInterface $items, $delta, array $element, array &$form, FormStateInterface $form_state): array {
    $options = $this->buildProductOptions();

    // Bereits gewaehlte Ziel-IDs als vorausgewaehlte Checkboxen.
    $selected = [];
    /** @var array<int, array<string, mixed>> $raw_items */
    $raw_items = (array) $items->getValue();
    foreach (array_column($raw_items, 'target_id') as $target_id) {
      if ($target_id !== NULL && $target_id !== '') {
        $selected[] = (string) $target_id;
      }
    }

    // Filter-Feld traegt den Feldtitel (erste sichtbare Eingabe).
    $filter = [
      '#type' => 'textfield',
      '#title' => $element['#title'] ?? new TranslatableMarkup('Produkte'),
      '#description' => $element['#description'] ?? NULL,
      '#required' => FALSE,
      '#weight' => -10,
      '#attributes' => [
        'class' => ['wc-product-picker__filter'],
        'type' => 'search',
        'placeholder' => $this->t('Produktname oder Kategorie tippen …'),
        'autocomplete' => 'off',
      ],
    ];

    // Auswahl-Chips (wird per JavaScript befuellt, ohne JS unsichtbar).
    $chips = [
      '#type' => 'container',
      '#weight' => -5,
      '#attributes' => [
        'class' => ['wc-product-picker__chips'],
        'aria-live' => 'polite',
      ],
    ];

    $list = [
      '#type' => 'checkboxes',
      '#options' => $options,
      '#default_value' => $selected,
      '#required' => $element['#required'] ?? FALSE,
      '#weight' => 0,
      '#attributes' => [
        'class' => ['wc-product-picker__list'],
      ],
    ];

    if ($options === []) {
      $list['#options'] = [];
      $chips['empty'] = [
        '#markup' => '<p class="wc-product-picker__empty">' . $this->t('Keine Produkte gefunden.') . '</p>',
      ];
    }

    return [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['wc-product-picker'],
        'data-wc-product-count' => (string) count($options),
      ],
      '#attached' => [
        'library' => ['aeo_multihub/product_picker'],
      ],
      // Feld-Framework-Schluessel bleiben am Element erhalten.
      '#field_parents' => $element['#field_parents'] ?? [],
      '#delta' => $element['#delta'] ?? $delta,
      'filter' => $filter,
      'chips' => $chips,
      'target_id' => $list,
    ];
  }

  /**
   * {@inheritdoc}
   *
   * @param array<mixed, mixed> $values
   *   Die eingereichten Werte inklusive 'target_id'-Checkboxen.
   * @param array<mixed, mixed> $form
   *   Das uebergeordnete Formular.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   Der Formularzustand.
   *
   * @return array<int, array<string, mixed>>
   *   Die Feldwerte als Liste von Ziel-IDs.
   */
  public function massageFormValues(array $values, array $form, FormStateInterface $form_state): array {
    $result = [];
    $checkboxes = $values['target_id'] ?? [];
    if (is_array($checkboxes)) {
      foreach ($checkboxes as $checked) {
        if ($checked !== NULL && $checked !== '' && $checked !== 0 && $checked !== '0') {
          $result[] = ['target_id' => $checked];
        }
      }
    }
    return $result;
  }

  /**
   * Baut die Auswahloptionen aller veroeffentlichten Shop-Produkte.
   *
   * @return array<string, string>
   *   Produkt-NID als Schluessel, Label „Name · Typ · Preis“ als Wert.
   */
  private function buildProductOptions(): array {
    $storage = $this->entityTypeManager->getStorage('node');
    $nids = $storage->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', 'product')
      ->condition('status', 1)
      ->sort('title')
      ->execute();

    $options = [];
    /** @var array<int, \Drupal\node\NodeInterface> $nodes */
    $nodes = $storage->loadMultiple($nids);
    foreach ($nodes as $node) {
      $options[(string) $node->id()] = $this->buildProductLabel($node);
    }
    return $options;
  }

  /**
   * Baut das Label eines Produkts: Name · Typ · Preis.
   *
   * @param \Drupal\node\NodeInterface $node
   *   Der Produkt-Node.
   *
   * @return string
   *   Das Label fuer die Auswahloption.
   */
  private function buildProductLabel(NodeInterface $node): string {
    $parts = [(string) $node->label()];

    $type = $this->readFieldValue($node, 'field_shopify_product_type');
    if ($type !== '') {
      $parts[] = $type;
    }

    $price = $this->readFieldValue($node, 'field_shopify_price');
    if ($price !== '') {
      $parts[] = is_numeric($price) ? number_format((float) $price, 2, ',', '.') . ' €' : $price;
    }

    return implode(' · ', $parts);
  }

  /**
   * Liest den ersten Wert eines Feldes als String.
   *
   * @param \Drupal\node\NodeInterface $node
   *   Der Node.
   * @param string $field_name
   *   Der Feldname.
   *
   * @return string
   *   Der Feldwert (leer, wenn nicht belegt).
   */
  private function readFieldValue(NodeInterface $node, string $field_name): string {
    if (!$node->hasField($field_name)) {
      return '';
    }
    /** @var array<int, array<string, mixed>> $raw */
    $raw = (array) $node->get($field_name)->getValue();
    $value = $raw[0]['value'] ?? '';
    return is_scalar($value) ? (string) $value : '';
  }

}
