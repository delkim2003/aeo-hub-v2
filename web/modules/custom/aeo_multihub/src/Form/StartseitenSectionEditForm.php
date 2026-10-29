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

    $form['#title'] = $this->t('Abschnitt bearbeiten – @label', [
      '@label' => $aeo_hub->label(),
    ]);

    $form['info'] = [
      '#markup' => '<p>' . $this->t('Formular zum Bearbeiten von Abschnitten wird hier implementiert.') . '</p>',
    ];

    $form['paragraph_id'] = [
      '#type' => 'value',
      '#value' => $paragraph_entity->id(),
    ];

    // Actions.
    $form['actions'] = [
      '#type' => 'actions',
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
    // Implementation will be added later.
  }

}
