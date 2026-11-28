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
 * Form for managing hub frontpage sections.
 */
final class StartseitenBuilderForm extends FormBase {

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

  /* Services nach dem Unserialisieren wiederherstellen. */
  use DependencySerializationTrait;

  /**
   * Constructs a StartseitenBuilderForm.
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
    return 'aeo_multihub_startseiten_builder_form';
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

    $form['#title'] = $this->t('Startseite gestalten – @label', [
      '@label' => $aeo_hub->label(),
    ]);

    // Attach baukasten library.
    $form['#attached']['library'][] = 'aeo_multihub/baukasten';

    // Grid-Container für Builder + Vorschau.
    $form['#attributes']['class'][] = 'baukasten-builder';

    // Linke Spalte: Sektionsliste.
    $form['left'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['baukasten-builder__left']],
    ];

    $form['left']['description'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['form-description']],
    ];
    $form['left']['description']['title'] = [
      '#markup' => '<strong>' . $this->t('Abschnitte deiner Startseite') . '</strong>',
    ];
    $form['left']['description']['text'] = [
      '#markup' => '<p>' . $this->t('Reihenfolge ändern per Ziehen am Griff, danach speichern.') . '</p>',
    ];

    // Add section button.
    $form['left']['add_section'] = [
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
    $form['left']['sections'] = [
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

      $form['left']['sections'][$paragraph_id]['#attributes']['class'][] = 'draggable';
      $form['left']['sections'][$paragraph_id]['#weight'] = $weight;

      // Drag handle.
      $form['left']['sections'][$paragraph_id]['drag'] = [
        '#plain_text' => '',
      ];

      // Type.
      $form['left']['sections'][$paragraph_id]['type'] = [
        '#plain_text' => (string) $type_label,
      ];

      // Title.
      $form['left']['sections'][$paragraph_id]['title'] = [
        '#plain_text' => (string) $title_display,
      ];

      // Items count.
      $form['left']['sections'][$paragraph_id]['items'] = [
        '#markup' => (string) $items_label,
      ];

      // Edit link.
      $form['left']['sections'][$paragraph_id]['actions'] = [
        '#type' => 'link',
        '#title' => $this->t('Bearbeiten'),
        '#url' => Url::fromRoute('entity.aeo_hub.startseite_section_edit', [
          'aeo_hub' => $aeo_hub->id(),
          'paragraph' => $paragraph_id,
        ]),
      ];

      // Remove checkbox.
      $form['left']['sections'][$paragraph_id]['remove'] = [
        '#type' => 'checkbox',
        '#title' => $this->t('Entfernen'),
        '#title_display' => 'invisible',
      ];

      // Weight.
      $form['left']['sections'][$paragraph_id]['weight'] = [
        '#type' => 'weight',
        '#title' => $this->t('Gewichtung'),
        '#title_display' => 'invisible',
        '#default_value' => $weight,
        '#attributes' => ['class' => ['section-weight']],
      ];

      $weight++;
    }

    // Actions.
    $form['left']['actions'] = [
      '#type' => 'actions',
    ];

    $form['left']['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Reihenfolge speichern'),
      '#button_type' => 'primary',
    ];

    $form['left']['actions']['remove_selected'] = [
      '#type' => 'submit',
      '#value' => $this->t('Ausgewählte entfernen'),
      '#submit' => ['::removeSelected'],
    ];

    // Rechte Spalte: Vorschau-Panel.
    $form['right'] = $this->buildPreviewPanel($aeo_hub);

    return $form;
  }

  /**
   * Builds the preview panel for the hub frontpage.
   *
   * @param \Drupal\aeo_multihub\Entity\Hub $aeo_hub
   *   The hub entity.
   *
   * @return array<string,mixed>
   *   Render array for the preview panel.
   */
  private function buildPreviewPanel(Hub $aeo_hub): array {
    // Determine preview URL.
    $language = \Drupal::languageManager()->getCurrentLanguage()->getId();
    $preview_url = '/' . $language;

    $panel = [
      '#type' => 'container',
      '#attributes' => ['class' => ['baukasten-frontpreview']],
    ];

    // Header: Titel + Device-Toggle.
    $panel['header'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['baukasten-frontpreview__header']],
    ];

    $panel['header']['title'] = [
      '#type' => 'html_tag',
      '#tag' => 'h3',
      '#value' => $this->t('Vorschau'),
      '#attributes' => ['class' => ['baukasten-frontpreview__title']],
    ];

    // Device-Toggle: Desktop | Handy.
    $toggle_buttons = '<div class="baukasten-frontpreview__toggle">'
      . '<button type="button" class="baukasten-frontpreview__toggle-btn is-active" data-device="desktop">'
      . $this->t('Desktop')
      . '</button>'
      . '<button type="button" class="baukasten-frontpreview__toggle-btn" data-device="mobile">'
      . $this->t('Handy')
      . '</button>'
      . '</div>';

    $panel['header']['toggle'] = [
      '#markup' => Markup::create($toggle_buttons),
    ];

    // Browser-Rahmen mit Chrome (3 Punkte).
    $panel['browser'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['baukasten-frontpreview__browser']],
    ];

    $browser_chrome = '<div class="baukasten-frontpreview__browser-chrome">'
      . '<span class="baukasten-frontpreview__browser-dot"></span>'
      . '<span class="baukasten-frontpreview__browser-dot"></span>'
      . '<span class="baukasten-frontpreview__browser-dot"></span>'
      . '</div>';

    $panel['browser']['chrome'] = [
      '#markup' => Markup::create($browser_chrome),
    ];

    // iframe-Wrapper (mit .is-mobile per JS).
    $iframe_markup = '<div class="baukasten-frontpreview__iframe-wrapper">'
      . '<iframe class="baukasten-frontpreview__iframe" src="' . htmlspecialchars($preview_url, ENT_QUOTES, 'UTF-8') . '"></iframe>'
      . '</div>';

    $panel['browser']['iframe'] = [
      '#markup' => Markup::create($iframe_markup),
    ];

    // Hinweiszeile unten.
    $hint_text = $this->t('Vorschau zeigt den gespeicherten Stand — bei Änderungen zuerst speichern.')
      . ' '
      . '<a href="' . htmlspecialchars($preview_url, ENT_QUOTES, 'UTF-8') . '" target="_blank" class="baukasten-frontpreview__hint-link">'
      . $this->t('Vorschau in neuem Tab öffnen')
      . '</a>';

    $panel['hint'] = [
      '#type' => 'html_tag',
      '#tag' => 'div',
      '#value' => Markup::create($hint_text),
      '#attributes' => ['class' => ['baukasten-frontpreview__hint']],
    ];

    return $panel;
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

    if (!$hub || !$hub->hasField('field_frontpage_sections')) {
      $this->messenger()->addError($this->t('Hub oder Feld nicht gefunden.'));
      return;
    }

    // ACHTUNG: Container ohne #tree = FLACHE Werte: 'sections', nicht ['left','sections'].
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
      /** @var \Drupal\paragraphs\ParagraphInterface|null $paragraph */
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
   *
   * @param array<string,mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function removeSelected(array &$form, FormStateInterface $form_state): void {
    /** @var \Drupal\aeo_multihub\Entity\Hub $hub */
    $hub = $form_state->get('hub');

    if (!$hub || !$hub->hasField('field_frontpage_sections')) {
      $this->messenger()->addError($this->t('Hub oder Feld nicht gefunden.'));
      return;
    }

    // ACHTUNG: Container ohne #tree = FLACHE Werte: 'sections', nicht ['left','sections'].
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
