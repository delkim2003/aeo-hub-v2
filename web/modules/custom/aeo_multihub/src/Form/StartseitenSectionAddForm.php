<?php

declare(strict_types=1);

namespace Drupal\aeo_multihub\Form;

use Drupal\Core\Render\Markup;
use Drupal\Core\DependencyInjection\DependencySerializationTrait;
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
   * SVG sketches for section types.
   */
  private const SKETCHES = [
    'products_cards' => '<svg viewBox="0 0 140 90" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><rect x="4" y="8" width="38" height="74" rx="2" fill="none" stroke="#CBD5E1" stroke-width="1"/><rect x="8" y="12" width="30" height="30" rx="1" fill="#94A3B8"/><line x1="10" y1="48" x2="36" y2="48" stroke="#CBD5E1" stroke-width="1.5"/><line x1="10" y1="54" x2="28" y2="54" stroke="#CBD5E1" stroke-width="1"/><rect x="51" y="8" width="38" height="74" rx="2" fill="none" stroke="#CBD5E1" stroke-width="1"/><rect x="55" y="12" width="30" height="30" rx="1" fill="#94A3B8"/><line x1="57" y1="48" x2="83" y2="48" stroke="#CBD5E1" stroke-width="1.5"/><line x1="57" y1="54" x2="75" y2="54" stroke="#CBD5E1" stroke-width="1"/><rect x="98" y="8" width="38" height="74" rx="2" fill="none" stroke="#CBD5E1" stroke-width="1"/><rect x="102" y="12" width="30" height="30" rx="1" fill="#94A3B8"/><line x1="104" y1="48" x2="130" y2="48" stroke="#CBD5E1" stroke-width="1.5"/><line x1="104" y1="54" x2="122" y2="54" stroke="#CBD5E1" stroke-width="1"/></svg>',
    'products_merch' => '<svg viewBox="0 0 140 90" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><rect x="6" y="10" width="28" height="32" rx="1" fill="#94A3B8"/><line x1="8" y1="46" x2="32" y2="46" stroke="#CBD5E1" stroke-width="1.5"/><line x1="8" y1="51" x2="26" y2="51" stroke="#CBD5E1" stroke-width="1"/><rect x="40" y="10" width="28" height="32" rx="1" fill="#94A3B8"/><line x1="42" y1="46" x2="66" y2="46" stroke="#CBD5E1" stroke-width="1.5"/><line x1="42" y1="51" x2="60" y2="51" stroke="#CBD5E1" stroke-width="1"/><rect x="74" y="10" width="28" height="32" rx="1" fill="#94A3B8"/><line x1="76" y1="46" x2="100" y2="46" stroke="#CBD5E1" stroke-width="1.5"/><line x1="76" y1="51" x2="94" y2="51" stroke="#CBD5E1" stroke-width="1"/><rect x="108" y="10" width="28" height="32" rx="1" fill="#94A3B8"/><line x1="110" y1="46" x2="134" y2="46" stroke="#CBD5E1" stroke-width="1.5"/><line x1="110" y1="51" x2="128" y2="51" stroke="#CBD5E1" stroke-width="1"/></svg>',
    'products_merch_kompakt' => '<svg viewBox="0 0 140 90" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><rect x="6" y="12" width="28" height="28" rx="1" fill="#94A3B8"/><line x1="8" y1="44" x2="32" y2="44" stroke="#CBD5E1" stroke-width="1"/><rect x="40" y="12" width="28" height="28" rx="1" fill="#94A3B8"/><line x1="42" y1="44" x2="66" y2="44" stroke="#CBD5E1" stroke-width="1"/><rect x="74" y="12" width="28" height="28" rx="1" fill="#94A3B8"/><line x1="76" y1="44" x2="100" y2="44" stroke="#CBD5E1" stroke-width="1"/><rect x="108" y="12" width="28" height="28" rx="1" fill="#94A3B8"/><line x1="110" y1="44" x2="134" y2="44" stroke="#CBD5E1" stroke-width="1"/><rect x="6" y="54" width="28" height="28" rx="1" fill="#94A3B8"/><line x1="8" y1="86" x2="32" y2="86" stroke="#CBD5E1" stroke-width="1"/><rect x="40" y="54" width="28" height="28" rx="1" fill="#94A3B8"/><line x1="42" y1="86" x2="66" y2="86" stroke="#CBD5E1" stroke-width="1"/><rect x="74" y="54" width="28" height="28" rx="1" fill="#94A3B8"/><line x1="76" y1="86" x2="100" y2="86" stroke="#CBD5E1" stroke-width="1"/><rect x="108" y="54" width="28" height="28" rx="1" fill="#94A3B8"/><line x1="110" y1="86" x2="134" y2="86" stroke="#CBD5E1" stroke-width="1"/></svg>',
    'blog_list' => '<svg viewBox="0 0 140 90" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><rect x="8" y="12" width="24" height="18" rx="1" fill="#94A3B8"/><line x1="38" y1="16" x2="132" y2="16" stroke="#CBD5E1" stroke-width="1.5"/><line x1="38" y1="22" x2="120" y2="22" stroke="#CBD5E1" stroke-width="1"/><rect x="8" y="38" width="24" height="18" rx="1" fill="#94A3B8"/><line x1="38" y1="42" x2="132" y2="42" stroke="#CBD5E1" stroke-width="1.5"/><line x1="38" y1="48" x2="120" y2="48" stroke="#CBD5E1" stroke-width="1"/><rect x="8" y="64" width="24" height="18" rx="1" fill="#94A3B8"/><line x1="38" y1="68" x2="132" y2="68" stroke="#CBD5E1" stroke-width="1.5"/><line x1="38" y1="74" x2="120" y2="74" stroke="#CBD5E1" stroke-width="1"/></svg>',
    'blog_grid' => '<svg viewBox="0 0 140 90" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><rect x="8" y="10" width="36" height="70" rx="2" fill="none" stroke="#CBD5E1" stroke-width="1"/><rect x="12" y="14" width="28" height="28" rx="1" fill="#94A3B8"/><line x1="14" y1="48" x2="38" y2="48" stroke="#CBD5E1" stroke-width="1"/><line x1="14" y1="54" x2="38" y2="54" stroke="#CBD5E1" stroke-width="1.5"/><rect x="52" y="10" width="36" height="70" rx="2" fill="none" stroke="#CBD5E1" stroke-width="1"/><rect x="56" y="14" width="28" height="28" rx="1" fill="#94A3B8"/><line x1="58" y1="48" x2="82" y2="48" stroke="#CBD5E1" stroke-width="1"/><line x1="58" y1="54" x2="82" y2="54" stroke="#CBD5E1" stroke-width="1.5"/><rect x="96" y="10" width="36" height="70" rx="2" fill="none" stroke="#CBD5E1" stroke-width="1"/><rect x="100" y="14" width="28" height="28" rx="1" fill="#94A3B8"/><line x1="102" y1="48" x2="126" y2="48" stroke="#CBD5E1" stroke-width="1"/><line x1="102" y1="54" x2="126" y2="54" stroke="#CBD5E1" stroke-width="1.5"/></svg>',
    'blog_lead' => '<svg viewBox="0 0 140 90" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><rect x="8" y="8" width="124" height="40" rx="2" fill="none" stroke="#CBD5E1" stroke-width="1"/><rect x="12" y="12" width="36" height="32" rx="1" fill="#94A3B8"/><line x1="54" y1="18" x2="124" y2="18" stroke="#CBD5E1" stroke-width="1.5"/><line x1="54" y1="26" x2="118" y2="26" stroke="#CBD5E1" stroke-width="1"/><line x1="54" y1="32" x2="108" y2="32" stroke="#CBD5E1" stroke-width="1"/><rect x="8" y="56" width="38" height="26" rx="1" fill="none" stroke="#CBD5E1" stroke-width="1"/><rect x="12" y="60" width="30" height="14" rx="0.5" fill="#94A3B8"/><line x1="14" y1="78" x2="40" y2="78" stroke="#CBD5E1" stroke-width="1"/><rect x="51" y="56" width="38" height="26" rx="1" fill="none" stroke="#CBD5E1" stroke-width="1"/><rect x="55" y="60" width="30" height="14" rx="0.5" fill="#94A3B8"/><line x1="57" y1="78" x2="83" y2="78" stroke="#CBD5E1" stroke-width="1"/><rect x="94" y="56" width="38" height="26" rx="1" fill="none" stroke="#CBD5E1" stroke-width="1"/><rect x="98" y="60" width="30" height="14" rx="0.5" fill="#94A3B8"/><line x1="100" y1="78" x2="126" y2="78" stroke="#CBD5E1" stroke-width="1"/></svg>',
    'guide' => '<svg viewBox="0 0 140 90" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><line x1="10" y1="20" x2="130" y2="20" stroke="#CBD5E1" stroke-width="2"/><rect x="10" y="34" width="36" height="16" rx="8" fill="none" stroke="#CBD5E1" stroke-width="1"/><circle cx="20" cy="42" r="3" fill="#94A3B8"/><rect x="52" y="34" width="36" height="16" rx="8" fill="none" stroke="#CBD5E1" stroke-width="1"/><circle cx="62" cy="42" r="3" fill="#94A3B8"/><rect x="94" y="34" width="36" height="16" rx="8" fill="none" stroke="#CBD5E1" stroke-width="1"/><circle cx="104" cy="42" r="3" fill="#94A3B8"/><rect x="10" y="58" width="36" height="16" rx="8" fill="none" stroke="#CBD5E1" stroke-width="1"/><circle cx="20" cy="66" r="3" fill="#94A3B8"/><rect x="52" y="58" width="36" height="16" rx="8" fill="none" stroke="#CBD5E1" stroke-width="1"/><circle cx="62" cy="66" r="3" fill="#94A3B8"/><rect x="94" y="58" width="36" height="16" rx="8" fill="none" stroke="#CBD5E1" stroke-width="1"/><circle cx="104" cy="66" r="3" fill="#94A3B8"/></svg>',
    'features' => '<svg viewBox="0 0 140 90" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><rect x="8" y="10" width="36" height="70" rx="2" fill="none" stroke="#CBD5E1" stroke-width="1"/><circle cx="26" cy="30" r="8" fill="none" stroke="#94A3B8" stroke-width="1.5"/><line x1="14" y1="48" x2="38" y2="48" stroke="#CBD5E1" stroke-width="1.5"/><line x1="14" y1="54" x2="36" y2="54" stroke="#CBD5E1" stroke-width="1"/><line x1="14" y1="60" x2="32" y2="60" stroke="#CBD5E1" stroke-width="1"/><rect x="52" y="10" width="36" height="70" rx="2" fill="none" stroke="#CBD5E1" stroke-width="1"/><circle cx="70" cy="30" r="8" fill="none" stroke="#94A3B8" stroke-width="1.5"/><line x1="58" y1="48" x2="82" y2="48" stroke="#CBD5E1" stroke-width="1.5"/><line x1="58" y1="54" x2="80" y2="54" stroke="#CBD5E1" stroke-width="1"/><line x1="58" y1="60" x2="76" y2="60" stroke="#CBD5E1" stroke-width="1"/><rect x="96" y="10" width="36" height="70" rx="2" fill="none" stroke="#CBD5E1" stroke-width="1"/><circle cx="114" cy="30" r="8" fill="none" stroke="#94A3B8" stroke-width="1.5"/><line x1="102" y1="48" x2="126" y2="48" stroke="#CBD5E1" stroke-width="1.5"/><line x1="102" y1="54" x2="124" y2="54" stroke="#CBD5E1" stroke-width="1"/><line x1="102" y1="60" x2="120" y2="60" stroke="#CBD5E1" stroke-width="1"/></svg>',
    'promotions' => '<svg viewBox="0 0 140 90" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><rect x="8" y="12" width="124" height="66" rx="3" fill="none" stroke="#CBD5E1" stroke-width="1.5"/><rect x="16" y="24" width="80" height="42" rx="2" fill="#94A3B8"/><rect x="104" y="36" width="20" height="18" rx="2" fill="none" stroke="#CBD5E1" stroke-width="1"/><line x1="108" y1="42" x2="120" y2="42" stroke="#CBD5E1" stroke-width="1.5"/><line x1="108" y1="48" x2="116" y2="48" stroke="#CBD5E1" stroke-width="1"/></svg>',
    'instagram' => '<svg viewBox="0 0 140 90" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><rect x="8" y="10" width="36" height="36" rx="2" fill="#94A3B8"/><rect x="52" y="10" width="36" height="36" rx="2" fill="#94A3B8"/><rect x="96" y="10" width="36" height="36" rx="2" fill="#94A3B8"/><rect x="8" y="52" width="36" height="36" rx="2" fill="#94A3B8"/><rect x="52" y="52" width="36" height="36" rx="2" fill="#94A3B8"/><rect x="96" y="52" width="36" height="36" rx="2" fill="#94A3B8"/></svg>',
  ];

  /* Services nach dem Unserialisieren wiederherstellen. */
  use DependencySerializationTrait;

  /**
   * Constructs a StartseitenSectionAddForm.
   */
  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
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
   *
   * @param array<string,mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param \Drupal\aeo_multihub\Entity\Hub|null $aeo_hub
   *   The hub entity.
   *
   * @return array<string,mixed>
   *   The form array.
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

    $form['#attached']['library'][] = 'aeo_multihub/baukasten';

    $form['description'] = [
      '#markup' => '<p>' . $this->t('Wähle den Typ des Abschnitts, den du hinzufügen möchtest.') . '</p>',
    ];

    // Type selection as card grid.
    $form['type_selection'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['section-type-selection']],
    ];

    foreach (self::SECTION_TYPE_LABELS as $key => $label) {
      $sketch_svg = self::SKETCHES[$key] ?? '';
      $description = self::SECTION_TYPE_DESCRIPTIONS[$key] ?? '';

      $form['type_selection'][$key] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['section-type-card']],
      ];

      $form['type_selection'][$key]['radio'] = [
        '#type' => 'radio',
        '#title' => '',
        '#title_display' => 'invisible',
        '#return_value' => $key,
        '#parents' => ['type'],
        '#attributes' => ['class' => ['section-type-card__radio']],
      ];

      $form['type_selection'][$key]['sketch'] = [
        '#markup' => Markup::create('<div class="section-type-card__sketch">' . $sketch_svg . '</div>'),
      ];

      $form['type_selection'][$key]['label'] = [
        '#type' => 'markup',
        '#markup' => '<div class="section-type-card__label">' . $label . '</div>',
      ];

      $form['type_selection'][$key]['description'] = [
        '#type' => 'markup',
        '#markup' => '<div class="section-type-card__description">' . $description . '</div>',
      ];
    }

    $form['hint'] = [
      '#type' => 'markup',
      '#markup' => '<p class="section-type-selection-hint">' . $this->t('Danach kannst du Texte und Inhalte anpassen.') . '</p>',
    ];

    // Actions.
    $form['actions'] = [
      '#type' => 'actions',
    ];

    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Abschnitt einfügen'),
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
   *
   * @param array<string,mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $type = $form_state->getValue('type');
    if (empty($type)) {
      $form_state->setErrorByName('type', $this->t('Bitte wähle einen Abschnittstyp aus.'));
    }
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string,mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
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
