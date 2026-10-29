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
 * Form for managing hub frontpage sections.
 */
final class StartseitenBuilderForm extends FormBase {

  /**
   * Section type labels.
   */
  private const SECTION_TYPE_LABELS = [
    'products_cards' => 'Produkte – Karten',
    'products_grid' => 'Produkte – Raster',
    'products_grid_compact' => 'Produkte – Raster kompakt',
    'products_merch' => 'Produkte – Merch',
    'blog_list' => 'Blog – Liste',
    'blog_grid' => 'Blog – Raster',
    'blog_lead' => 'Blog – Leitartikel',
    'features' => 'Warum Watercraft? – Vorteile',
    'guides' => 'Köder-Guide',
    'ctas' => 'Aktionen-Banner',
  ];

  /**
   * Constructs a StartseitenBuilderForm.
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
    return 'aeo_multihub_startseiten_builder_form';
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

    $form['#title'] = $this->t('Startseite gestalten – @label', [
      '@label' => $aeo_hub->label(),
    ]);

    $form['description'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['form-description']],
    ];
    $form['description']['title'] = [
      '#markup' => '<strong>' . $this->t('Abschnitte deiner Startseite') . '</strong>',
    ];
    $form['description']['text'] = [
      '#markup' => '<p>' . $this->t('Reihenfolge ändern per Ziehen am Griff, danach speichern.') . '</p>',
    ];

    // Add section button.
    $form['add_section'] = [
      '#type' => 'link',
      '#title' => $this->t('+ Abschnitt hinzufügen'),
      '#url' => Url::fromRoute('entity.aeo_hub.startseite_section_add', [
        'aeo_hub' => $aeo_hub->id(),
      ]),
      '#attributes' => [
        'class' => ['button', 'button--primary'],
      ],
    ];

    // Get sections from field_frontpage_sections.
    $sections = [];
    if ($aeo_hub->hasField('field_frontpage_sections') && !$aeo_hub->get('field_frontpage_sections')->isEmpty()) {
      $sections = $aeo_hub->get('field_frontpage_sections')->referencedEntities();
    }

    // Build table.
    $form['sections'] = [
      '#type' => 'table',
      '#header' => [
        '',
        $this->t('Typ'),
        $this->t('Titel'),
        $this->t('Enthält'),
        $this->t('Aktionen'),
        $this->t('Entfernen'),
        $this->t('Gewichtung'),
      ],
      '#empty' => $this->t('Noch keine Abschnitte vorhanden.'),
      '#attributes' => ['id' => 'sections-table'],
      '#tabledrag' => [
        [
          'action' => 'order',
          'relationship' => 'sibling',
          'group' => 'section-weight',
          'source' => 'section-weight',
          'hidden' => TRUE,
        ],
      ],
    ];

    $weight = 0;
    foreach ($sections as $delta => $section) {
      $paragraph_id = $section->id();
      $section_type = $section->hasField('field_section_type') ? $section->get('field_section_type')->value : '';
      $section_title = $section->hasField('field_section_title') ? $section->get('field_section_title')->value : '';
      
      // Count items.
      $items_count = 0;
      $items_label = '';
      if ($section->hasField('field_section_items') && !$section->get('field_section_items')->isEmpty()) {
        $items_count = $section->get('field_section_items')->count();
        
        // Determine type from section items.
        $referenced_items = $section->get('field_section_items')->referencedEntities();
        if (!empty($referenced_items)) {
          $first_item = reset($referenced_items);
          $bundle = $first_item->bundle();
          if ($bundle === 'product') {
            $items_label = $this->formatPlural($items_count, '@count Produkt', '@count Produkte', ['@count' => $items_count]);
          }
          elseif (in_array($bundle, ['blog', 'article'])) {
            $items_label = $this->formatPlural($items_count, '@count Beitrag', '@count Beiträge', ['@count' => $items_count]);
          }
          else {
            $items_label = (string) $items_count;
          }
        }
      }
      else {
        $items_label = $this->t('automatisch (Featured)');
      }

      $type_label = self::SECTION_TYPE_LABELS[$section_type] ?? $section_type;
      $title_display = $section_title ?: $this->t('Ohne Titel');

      $form['sections'][$paragraph_id]['#attributes']['class'][] = 'draggable';
      $form['sections'][$paragraph_id]['#weight'] = $weight;

      // Drag handle.
      $form['sections'][$paragraph_id]['drag'] = [
        '#plain_text' => '',
      ];

      // Type.
      $form['sections'][$paragraph_id]['type'] = [
        '#plain_text' => (string) $type_label,
      ];

      // Title.
      $form['sections'][$paragraph_id]['title'] = [
        '#plain_text' => (string) $title_display,
      ];

      // Items count.
      $form['sections'][$paragraph_id]['items'] = [
        '#markup' => (string) $items_label,
      ];

      // Edit link.
      $form['sections'][$paragraph_id]['actions'] = [
        '#type' => 'link',
        '#title' => $this->t('Bearbeiten'),
        '#url' => Url::fromRoute('entity.aeo_hub.startseite_section_edit', [
          'aeo_hub' => $aeo_hub->id(),
          'paragraph' => $paragraph_id,
        ]),
      ];

      // Remove checkbox.
      $form['sections'][$paragraph_id]['remove'] = [
        '#type' => 'checkbox',
        '#title' => $this->t('Entfernen'),
        '#title_display' => 'invisible',
      ];

      // Weight.
      $form['sections'][$paragraph_id]['weight'] = [
        '#type' => 'weight',
        '#title' => $this->t('Gewichtung'),
        '#title_display' => 'invisible',
        '#default_value' => $weight,
        '#attributes' => ['class' => ['section-weight']],
      ];

      $weight++;
    }

    // Actions.
    $form['actions'] = [
      '#type' => 'actions',
    ];

    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Reihenfolge speichern'),
      '#button_type' => 'primary',
    ];

    $form['actions']['remove_selected'] = [
      '#type' => 'submit',
      '#value' => $this->t('Ausgewählte entfernen'),
      '#submit' => ['::removeSelected'],
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    /** @var \Drupal\aeo_multihub\Entity\Hub $hub */
    $hub = $form_state->get('hub');
    
    if (!$hub || !$hub->hasField('field_frontpage_sections')) {
      $this->messenger()->addError($this->t('Hub oder Feld nicht gefunden.'));
      return;
    }

    $sections_values = $form_state->getValue('sections', []);
    
    // Sort by weight.
    uasort($sections_values, function ($a, $b) {
      return ($a['weight'] ?? 0) <=> ($b['weight'] ?? 0);
    });

    // Rebuild field_frontpage_sections with new order.
    // entity_reference_revisions erfordert target_revision_id — ohne wird das
    // Item beim Save still verworfen (Datenverlust!).
    $paragraph_storage = $this->entityTypeManager->getStorage('paragraph');
    $new_order = [];
    foreach (array_keys($sections_values) as $paragraph_id) {
      $paragraph = $paragraph_storage->load($paragraph_id);
      if ($paragraph) {
        $new_order[] = [
          'target_id' => $paragraph_id,
          'target_revision_id' => $paragraph->getRevisionId(),
        ];
      }
    }

    $hub->set('field_frontpage_sections', $new_order);
    $hub->save();

    $this->messenger()->addStatus($this->t('Reihenfolge gespeichert.'));
  }

  /**
   * Submit handler for removing selected sections.
   */
  public function removeSelected(array &$form, FormStateInterface $form_state) {
    /** @var \Drupal\aeo_multihub\Entity\Hub $hub */
    $hub = $form_state->get('hub');
    
    if (!$hub || !$hub->hasField('field_frontpage_sections')) {
      $this->messenger()->addError($this->t('Hub oder Feld nicht gefunden.'));
      return;
    }

    $sections_values = $form_state->getValue('sections', []);
    $to_remove = [];

    // Collect paragraphs to delete.
    foreach ($sections_values as $paragraph_id => $values) {
      if (!empty($values['remove'])) {
        $to_remove[] = $paragraph_id;
      }
    }

    if (empty($to_remove)) {
      $this->messenger()->addWarning($this->t('Keine Abschnitte zum Entfernen ausgewählt.'));
      return;
    }

    // Remove from field and delete paragraphs.
    $current_sections = $hub->get('field_frontpage_sections')->getValue();
    $new_sections = [];

    foreach ($current_sections as $item) {
      if (!in_array($item['target_id'], $to_remove)) {
        $new_sections[] = $item;
      }
    }

    $hub->set('field_frontpage_sections', $new_sections);
    $hub->save();

    // Delete paragraph entities.
    $paragraph_storage = $this->entityTypeManager->getStorage('paragraph');
    $paragraphs = $paragraph_storage->loadMultiple($to_remove);
    $paragraph_storage->delete($paragraphs);

    $count = count($to_remove);
    $this->messenger()->addStatus($this->formatPlural(
      $count,
      '1 Abschnitt wurde entfernt.',
      '@count Abschnitte wurden entfernt.'
    ));

    $form_state->setRebuild();
  }

}
