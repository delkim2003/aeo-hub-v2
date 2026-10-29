<?php

declare(strict_types=1);

namespace Drupal\aeo_multihub\Form;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\aeo_multihub\Entity\Hub;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Form for adding a new frontpage section.
 */
final class StartseitenSectionAddForm extends FormBase {

  /**
   * Section type labels.
   */
  private const SECTION_TYPE_LABELS = [
    'products_cards' => 'Produkte – Karten',
    'products_merch' => 'Produkte – Raster',
    'products_merch_kompakt' => 'Produkte – Raster kompakt',
    'blog_list' => 'Blog – Liste',
    'blog_grid' => 'Blog – Raster',
    'blog_lead' => 'Blog – Leitartikel + Raster',
    'guide' => 'Köder-Guide',
    'features' => 'Vorteile',
    'promotions' => 'Aktionen',
    'instagram' => 'Instagram',
  ];

  /**
   * Section type descriptions.
   */
  private const SECTION_TYPE_DESCRIPTIONS = [
    'products_cards' => 'Produktkarten mit Bild, Preis und DETAILS-Button.',
    'products_merch' => 'Produkte als Raster mit Bild, Preis und Zusatzzeile.',
    'products_merch_kompakt' => 'Kompaktes Produkt-Raster mit kleiner Zeile unter dem Titel.',
    'blog_list' => 'Liste der neuesten Beiträge.',
    'blog_grid' => 'Beiträge als Karten mit Überzeile.',
    'blog_lead' => 'Großer Leitartikel mit Bild-Label, darunter weitere Beiträge.',
    'guide' => 'Köder-Guide mit Themen-Chips.',
    'features' => 'Vorteils-Kacheln (Warum Watercraft?).',
    'promotions' => 'Aktionen-Slider.',
    'instagram' => 'Instagram-Block (wird automatisch eingebunden).',
  ];

  /**
   * Constructs a StartseitenSectionAddForm.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('entity_type.manager'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'aeo_multihub_startseiten_section_add_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?Hub $aeo_hub = NULL): array {
    if (!$aeo_hub) {
      $this->messenger()->addError($this->t('Hub nicht gefunden.'));
      return $form;
    }

    $form_state->set('hub', $aeo_hub);

    $form['#title'] = $this->t('Abschnitt hinzufügen – @label', [
      '@label' => $aeo_hub->label(),
    ]);

    $form['description'] = [
      '#markup' => '<p>' . $this->t('Wähle den Typ des Abschnitts, den du hinzufügen möchtest.') . '</p>',
    ];

    // Type selection as individual radios with descriptions.
    $form['type_selection'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['section-type-selection']],
    ];

    foreach (self::SECTION_TYPE_LABELS as $key => $label) {
      $form['type_selection'][$key] = [
        '#type' => 'radio',
        '#title' => $label,
        '#description' => self::SECTION_TYPE_DESCRIPTIONS[$key],
        '#return_value' => $key,
        '#parents' => ['type'],
      ];
    }

    // Actions.
    $form['actions'] = [
      '#type' => 'actions',
    ];

    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Abschnitt anlegen'),
      '#button_type' => 'primary',
    ];

    $form['actions']['cancel'] = [
      '#type' => 'link',
      '#title' => $this->t('Abbrechen'),
      '#url' => Url::fromRoute('entity.aeo_hub.startseite_builder', [
        'aeo_hub' => $aeo_hub->id(),
      ]),
      '#attributes' => ['class' => ['button']],
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    $type = $form_state->getValue('type');
    if (empty($type)) {
      $form_state->setErrorByName('type', $this->t('Bitte wähle einen Abschnittstyp aus.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    /** @var \Drupal\aeo_multihub\Entity\Hub $hub */
    $hub = $form_state->get('hub');
    $type = $form_state->getValue('type');

    if (!$hub || !$type) {
      $this->messenger()->addError($this->t('Hub oder Typ nicht gefunden.'));
      return;
    }

    // Create new paragraph.
    $paragraph_storage = $this->entityTypeManager->getStorage('paragraph');
    /** @var \Drupal\paragraphs\ParagraphInterface $paragraph */
    $paragraph = $paragraph_storage->create([
      'type' => 'frontpage_section',
      'field_section_type' => $type,
    ]);
    $paragraph->save();

    // Append to field_frontpage_sections.
    if ($hub->hasField('field_frontpage_sections')) {
      $current_sections = $hub->get('field_frontpage_sections')->getValue();
      $current_sections[] = [
        'target_id' => $paragraph->id(),
        'target_revision_id' => $paragraph->getRevisionId(),
      ];
      $hub->set('field_frontpage_sections', $current_sections);
      $hub->save();
    }

    $this->messenger()->addStatus($this->t('Abschnitt wurde angelegt.'));

    // Redirect to edit form.
    $form_state->setRedirect('entity.aeo_hub.startseite_section_edit', [
      'aeo_hub' => $hub->id(),
      'paragraph' => $paragraph->id(),
    ]);
  }

}
