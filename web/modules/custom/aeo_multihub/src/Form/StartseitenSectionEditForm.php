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
   * Submit handler for delete action.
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
