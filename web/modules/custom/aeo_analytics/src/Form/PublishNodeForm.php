<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Form;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Confirmation form to publish a single node via the editorial workflow.
 *
 * Only nodes currently in the "needs_review" state can be published
 * (the editorial workflow has no draft -> published transition).
 */
final class PublishNodeForm extends FormBase {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('entity_type.manager'),
    );
  }

  public function getFormId(): string {
    return 'aeo_analytics_publish_node';
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?NodeInterface $node = NULL): array {
    $form['intro'] = [
      '#markup' => $this->t('Diesen Inhalt wirklich veröffentlichen?'),
    ];

    if ($node instanceof NodeInterface) {
      $form['title'] = [
        '#markup' => '<p><strong>' . $this->t('@title', ['@title' => $node->label()]) . '</strong></p>',
      ];
    }

    $form['node_id'] = [
      '#type' => 'value',
      '#value' => $node?->id(),
    ];

    $form['actions'] = [
      '#type' => 'actions',
      'submit' => [
        '#type' => 'submit',
        '#value' => $this->t('Veröffentlichen'),
        '#attributes' => ['class' => ['button', 'button--primary']],
      ],
      'cancel' => [
        '#type' => 'link',
        '#title' => $this->t('Abbrechen'),
        '#url' => Url::fromRoute('aeo_analytics.dashboard'),
        '#attributes' => ['class' => ['button']],
      ],
    ];

    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $nid = (int) $form_state->getValue('node_id');
    $node = $this->entityTypeManager->getStorage('node')->load($nid);

    if (!$node instanceof NodeInterface) {
      $this->messenger()->addError($this->t('Inhalt nicht gefunden.'));
      $form_state->setRedirect('aeo_analytics.dashboard');
      return;
    }

    // Guard: nur needs_review -> published (draft -> published existiert NICHT).
    if (!$node->hasField('moderation_state') || (string) $node->moderation_state->value !== 'needs_review') {
      $this->messenger()->addError(
        $this->t('Nur Inhalte im Status "Needs Review" können veröffentlicht werden.')
      );
      $form_state->setRedirect('aeo_analytics.dashboard');
      return;
    }

    // Guard: Permission (Defense-in-Depth, Route prüft bereits).
    if (!$this->currentUser()->hasPermission('use editorial transition needs_review_published')) {
      $this->messenger()->addError($this->t('Keine Berechtigung zum Veröffentlichen.'));
      $form_state->setRedirect('aeo_analytics.dashboard');
      return;
    }

    $node->set('moderation_state', 'published');
    $node->save();

    $this->messenger()->addStatus(
      $this->t('Inhalt "@title" veröffentlicht.', ['@title' => $node->label()])
    );
    $form_state->setRedirect('aeo_analytics.dashboard');
  }

}
