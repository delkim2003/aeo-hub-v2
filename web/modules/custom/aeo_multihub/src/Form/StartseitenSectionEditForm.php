<?php

declare(strict_types=1);

namespace Drupal\aeo_multihub\Form;

use Drupal\Core\Access\AccessException;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\aeo_multihub\Entity\Hub;
use Drupal\paragraphs\ParagraphInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Form for editing a frontpage section.
 */
final class StartseitenSectionEditForm extends FormBase {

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
   * Section types with content selection.
   */
  private const CONTENT_SELECTION_TYPES = [
    'products_cards' => 'product',
    'products_merch' => 'product',
    'products_merch_kompakt' => 'product',
    'blog_list' => 'blog',
    'blog_grid' => 'blog',
    'blog_lead' => 'blog',
  ];

  /**
   * Field visibility per section type.
   * Based on page--front.html.twig (rendered fields per type).
   */
  private const SECTION_FIELDS = [
    'products_cards' => ['title'],
    'products_merch' => ['eyebrow', 'title', 'subtitle', 'note'],
    'products_merch_kompakt' => ['eyebrow', 'title', 'subtitle'],
    'blog_list' => ['title'],
    'blog_grid' => ['eyebrow', 'title'],
    'blog_lead' => ['title', 'subtitle', 'note'],
    'guide' => ['title'],
    'features' => ['title'],
    'promotions' => ['title'],
    'instagram' => [],
  ];

  /**
   * Note field help texts per section type.
   */
  private const NOTE_HELP_TEXTS = [
    'products_merch' => 'Erscheint als kleine Zeile unter dem Preis.',
    'blog_lead' => 'Erscheint als Label auf dem Beitragsbild.',
  ];

  /**
   * Constructs a StartseitenSectionEditForm.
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
    return 'aeo_multihub_startseiten_section_edit_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?Hub $aeo_hub = NULL, ?string $paragraph = NULL): array {
    if (!$aeo_hub) {
      $this->messenger()->addError($this->t('Hub nicht gefunden.'));
      return $form;
    }

    if (!$paragraph) {
      $this->messenger()->addError($this->t('Paragraph nicht gefunden.'));
      return $form;
    }

    // Load paragraph entity.
    $paragraph_storage = $this->entityTypeManager->getStorage('paragraph');
    /** @var \Drupal\paragraphs\ParagraphInterface|null $paragraph_entity */
    $paragraph_entity = $paragraph_storage->load($paragraph);

    if (!$paragraph_entity) {
      throw new AccessException('Paragraph nicht gefunden.');
    }

    // Validate paragraph type.
    if ($paragraph_entity->bundle() !== 'frontpage_section') {
      throw new AccessException('Ungültiger Paragraph-Typ. Erwartet: frontpage_section, erhalten: ' . $paragraph_entity->bundle());
    }

    // Validate parent entity.
    $parent_entity = $paragraph_entity->getParentEntity();
    if (!$parent_entity || $parent_entity->getEntityTypeId() !== 'aeo_hub' || $parent_entity->id() !== $aeo_hub->id()) {
      throw new AccessException('Paragraph gehört nicht zu diesem Hub.');
    }

    $form_state->set('hub', $aeo_hub);
    $form_state->set('paragraph', $paragraph_entity);

    // Get section type.
    $section_type = $paragraph_entity->hasField('field_section_type') 
      ? $paragraph_entity->get('field_section_type')->value 
      : '';

    $type_label = self::SECTION_TYPE_LABELS[$section_type] ?? $section_type;

    $form['#title'] = $this->t('Abschnitt bearbeiten – @label', [
      '@label' => $aeo_hub->label(),
    ]);

    $form['#attached']['library'][] = 'aeo_multihub/baukasten';

    $form['type_info'] = [
      '#markup' => '<p><strong>' . $this->t('Typ:') . '</strong> ' . $type_label . '</p>',
    ];

    $form['paragraph_id'] = [
      '#type' => 'value',
      '#value' => $paragraph_entity->id(),
    ];

    // Get visible fields for this type.
    $visible_fields = self::SECTION_FIELDS[$section_type] ?? ['title'];

    // Show only fields that are used by this section type in the template.
    if (in_array('eyebrow', $visible_fields)) {
      $form['field_section_eyebrow'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Überzeile'),
        '#description' => $this->t('Erscheint klein über der Überschrift.'),
        '#default_value' => $paragraph_entity->hasField('field_section_eyebrow') 
          ? $paragraph_entity->get('field_section_eyebrow')->value 
          : '',
        '#maxlength' => 255,
      ];
    }

    if (in_array('title', $visible_fields)) {
      $form['field_section_title'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Überschrift'),
        '#default_value' => $paragraph_entity->hasField('field_section_title') 
          ? $paragraph_entity->get('field_section_title')->value 
          : '',
        '#maxlength' => 255,
        '#required' => TRUE,
      ];
    }

    if (in_array('subtitle', $visible_fields)) {
      $form['field_section_subtitle'] = [
        '#type' => 'textarea',
        '#title' => $this->t('Untertitel'),
        '#description' => $this->t('Text unter der Überschrift.'),
        '#default_value' => $paragraph_entity->hasField('field_section_subtitle') 
          ? $paragraph_entity->get('field_section_subtitle')->value 
          : '',
        '#rows' => 3,
      ];
    }

    if (in_array('note', $visible_fields)) {
      $note_help = self::NOTE_HELP_TEXTS[$section_type] ?? $this->t('Zusatzzeile für den Abschnitt.');
      $form['field_section_note'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Zusatzzeile'),
        '#description' => $note_help,
        '#default_value' => $paragraph_entity->hasField('field_section_note') 
          ? $paragraph_entity->get('field_section_note')->value 
          : '',
        '#maxlength' => 255,
      ];
    }

    // Content selection for product/blog sections.
    if (isset(self::CONTENT_SELECTION_TYPES[$section_type])) {
      $target_bundle = self::CONTENT_SELECTION_TYPES[$section_type];
      $bundle_label = $target_bundle === 'product' ? 'Produkt' : 'Beitrag';
      
      $form['content_selection'] = [
        '#type' => 'fieldset',
        '#title' => $this->t('Inhalt'),
        '#description' => $this->t('Welche Inhalte sollen erscheinen? Ohne Auswahl greift automatisch die Featured-Logik.'),
      ];

      // Get current items.
      $current_items = [];
      if ($paragraph_entity->hasField('field_section_items')) {
        foreach ($paragraph_entity->get('field_section_items')->referencedEntities() as $node) {
          $current_items[] = $node;
        }
      }

      // Store items in form_state for rebuild.
      $stored_items = $form_state->get('content_items');
      if ($stored_items === NULL) {
        $form_state->set('content_items', $current_items);
      } else {
        $current_items = $stored_items;
      }

      // Build draggable table.
      $form['content_selection']['items_table'] = [
        '#type' => 'table',
        '#header' => [
          $this->t('Titel'),
          $this->t('Typ'),
          $this->t('Entfernen'),
          $this->t('Reihenfolge'),
        ],
        '#empty' => $this->t('Noch keine Inhalte ausgewählt.'),
        '#tabledrag' => [
          [
            'action' => 'order',
            'relationship' => 'sibling',
            'group' => 'item-weight',
          ],
        ],
        '#attributes' => ['id' => 'items-table'],
      ];

      foreach ($current_items as $delta => $node) {
        $form['content_selection']['items_table'][$delta] = [
          '#attributes' => ['class' => ['draggable']],
          'title' => [
            '#plain_text' => $node->label(),
          ],
          'bundle' => [
            '#plain_text' => $bundle_label,
          ],
          'remove' => [
            '#type' => 'checkbox',
            '#title' => $this->t('Entfernen'),
            '#title_display' => 'invisible',
          ],
          'weight' => [
            '#type' => 'weight',
            '#title' => $this->t('Reihenfolge'),
            '#title_display' => 'invisible',
            '#default_value' => $delta,
            '#attributes' => ['class' => ['item-weight']],
          ],
          'nid' => [
            '#type' => 'value',
            '#value' => $node->id(),
          ],
        ];
      }

      // Add new items autocomplete.
      $form['content_selection']['add_items'] = [
        '#type' => 'entity_autocomplete',
        '#target_type' => 'node',
        '#selection_settings' => [
          'target_bundles' => [$target_bundle],
        ],
        '#tags' => TRUE,
        '#title' => $this->t('Hinzufügen'),
        '#description' => $this->t('Geben Sie Titel ein, um Inhalte zu suchen.'),
      ];

      $form['content_selection']['add_button'] = [
        '#type' => 'submit',
        '#value' => $this->t('Hinzufügen'),
        '#submit' => ['::addItemSubmit'],
        '#validate' => ['::validateAddItem'],
        '#ajax' => [
          'callback' => '::ajaxRebuildForm',
          'wrapper' => 'aeo-multihub-startseiten-section-edit-form-wrapper',
        ],
      ];
    }

    // Actions.
    $form['actions'] = [
      '#type' => 'actions',
    ];

    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Speichern'),
      '#button_type' => 'primary',
    ];

    $form['actions']['delete'] = [
      '#type' => 'submit',
      '#value' => $this->t('Löschen'),
      '#submit' => ['::deleteSubmit'],
    ];

    $form['actions']['cancel'] = [
      '#type' => 'link',
      '#title' => $this->t('Abbrechen'),
      '#url' => Url::fromRoute('entity.aeo_hub.startseite_builder', [
        'aeo_hub' => $aeo_hub->id(),
      ]),
      '#attributes' => ['class' => ['button']],
    ];

    $form['#prefix'] = '<div id="aeo-multihub-startseiten-section-edit-form-wrapper">';
    $form['#suffix'] = '</div>';

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    /** @var \Drupal\paragraphs\ParagraphInterface $paragraph */
    $paragraph = $form_state->get('paragraph');
    /** @var \Drupal\aeo_multihub\Entity\Hub $hub */
    $hub = $form_state->get('hub');

    if (!$paragraph || !$hub) {
      $this->messenger()->addError($this->t('Paragraph oder Hub nicht gefunden.'));
      return;
    }

    // Get section type to determine which fields to save.
    $section_type = $paragraph->hasField('field_section_type') 
      ? $paragraph->get('field_section_type')->value 
      : '';
    $visible_fields = self::SECTION_FIELDS[$section_type] ?? ['title'];

    // Update only visible fields.
    if (in_array('eyebrow', $visible_fields) && $paragraph->hasField('field_section_eyebrow')) {
      $paragraph->set('field_section_eyebrow', $form_state->getValue('field_section_eyebrow'));
    }
    if (in_array('title', $visible_fields) && $paragraph->hasField('field_section_title')) {
      $paragraph->set('field_section_title', $form_state->getValue('field_section_title'));
    }
    if (in_array('subtitle', $visible_fields) && $paragraph->hasField('field_section_subtitle')) {
      $paragraph->set('field_section_subtitle', $form_state->getValue('field_section_subtitle'));
    }
    if (in_array('note', $visible_fields) && $paragraph->hasField('field_section_note')) {
      $paragraph->set('field_section_note', $form_state->getValue('field_section_note'));
    }

    // Process content selection if applicable.
    if (isset(self::CONTENT_SELECTION_TYPES[$section_type]) && $paragraph->hasField('field_section_items')) {
      // ACHTUNG: Container ohne #tree = flache Werte (getValue('items_table')).
      $items_table = $form_state->getValue('items_table') ?: [];
      
      // Sort by weight.
      uasort($items_table, function ($a, $b) {
        return ($a['weight'] ?? 0) <=> ($b['weight'] ?? 0);
      });

      // Build final items list (exclude removed items).
      $final_items = [];
      foreach ($items_table as $row) {
        $remove = $row['remove'] ?? FALSE;
        $nid = $row['nid'] ?? NULL;
        
        if (!$remove && $nid) {
          $final_items[] = ['target_id' => $nid];
        }
      }

      $paragraph->set('field_section_items', $final_items);
    }

    $paragraph->save();

    // Update hub reference with fresh revision ID.
    if ($hub->hasField('field_frontpage_sections')) {
      $sections = $hub->get('field_frontpage_sections')->getValue();
      foreach ($sections as $delta => $item) {
        if ($item['target_id'] == $paragraph->id()) {
          $sections[$delta]['target_revision_id'] = $paragraph->getRevisionId();
        }
      }
      $hub->set('field_frontpage_sections', $sections);
      $hub->save();
    }

    $this->messenger()->addStatus($this->t('Abschnitt gespeichert.'));

    // Redirect back to builder.
    $form_state->setRedirect('entity.aeo_hub.startseite_builder', [
      'aeo_hub' => $hub->id(),
    ]);
  }

  /**
   * Validate add item.
   */
  public function validateAddItem(array &$form, FormStateInterface $form_state) {
    $new_items = $form_state->getValue('add_items');
    if (empty($new_items)) {
      return;
    }

    /** @var \Drupal\paragraphs\ParagraphInterface $paragraph */
    $paragraph = $form_state->get('paragraph');
    $section_type = $paragraph->hasField('field_section_type') 
      ? $paragraph->get('field_section_type')->value 
      : '';
    
    $target_bundle = self::CONTENT_SELECTION_TYPES[$section_type] ?? NULL;
    if (!$target_bundle) {
      return;
    }

    // Validate each node.
    foreach ($new_items as $item) {
      $nid = $item['target_id'] ?? NULL;
      if (!$nid) {
        continue;
      }

      $node = $this->entityTypeManager->getStorage('node')->load($nid);
      if (!$node || $node->bundle() !== $target_bundle) {
        $form_state->setErrorByName('add_items', $this->t('Bitte nur passende Inhalte auswählen.'));
        return;
      }
    }
  }

  /**
   * Submit handler for add item.
   */
  public function addItemSubmit(array &$form, FormStateInterface $form_state) {
    $new_items = $form_state->getValue('add_items');
    if (empty($new_items)) {
      $form_state->setRebuild();
      return;
    }

    $current_items = $form_state->get('content_items') ?: [];
    
    // Add new items to the end.
    foreach ($new_items as $item) {
      $nid = $item['target_id'] ?? NULL;
      if ($nid) {
        $node = $this->entityTypeManager->getStorage('node')->load($nid);
        if ($node) {
          $current_items[] = $node;
        }
      }
    }

    $form_state->set('content_items', $current_items);
    $form_state->setValue('add_items', NULL);
    $form_state->setRebuild();
  }

  /**
   * AJAX callback for form rebuild.
   */
  public function ajaxRebuildForm(array &$form, FormStateInterface $form_state) {
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function deleteSubmit(array &$form, FormStateInterface $form_state) {
    /** @var \Drupal\paragraphs\ParagraphInterface $paragraph */
    $paragraph = $form_state->get('paragraph');
    /** @var \Drupal\aeo_multihub\Entity\Hub $hub */
    $hub = $form_state->get('hub');

    if (!$paragraph || !$hub) {
      $this->messenger()->addError($this->t('Paragraph oder Hub nicht gefunden.'));
      return;
    }

    // Remove from field_frontpage_sections.
    if ($hub->hasField('field_frontpage_sections')) {
      $sections = $hub->get('field_frontpage_sections')->getValue();
      $new_sections = [];
      foreach ($sections as $item) {
        if ($item['target_id'] != $paragraph->id()) {
          $new_sections[] = $item;
        }
      }
      $hub->set('field_frontpage_sections', $new_sections);
      $hub->save();
    }

    // Delete paragraph entity.
    $paragraph->delete();

    $this->messenger()->addStatus($this->t('Abschnitt wurde gelöscht.'));

    // Redirect back to builder.
    $form_state->setRedirect('entity.aeo_hub.startseite_builder', [
      'aeo_hub' => $hub->id(),
    ]);
  }

}
