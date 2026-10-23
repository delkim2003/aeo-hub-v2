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

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('entity_type.manager'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'aeo_analytics_publish_node';
  }

  /**
   * {@inheritdoc}
   */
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

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $nid = (int) $form_state->getValue('node_id');
    $node = $this->entityTypeManager->getStorage('node')->load($nid);

    if (!$node instanceof NodeInterface) {
      $this->messenger()->addError($this->t('Inhalt nicht gefunden.'));
      $form_state->setRedirect('aeo_analytics.dashboard');
      return;
    }

    // Guard: needs_review -> published ODER draft -> published (Admin).
    // Die jeweilige Transition-Permission wird als Defense-in-Depth geprüft
    // (die Route prüft ebenfalls).
    $state = $node->hasField('moderation_state') ? (string) $node->moderation_state->value : '';
    $canPublish = ($state === 'needs_review'
        && $this->currentUser()->hasPermission('use editorial transition needs_review_published'))
      || ($state === 'draft'
        && $this->currentUser()->hasPermission('use editorial transition draft_published'));

    if (!$canPublish) {
      $this->messenger()->addError(
        $this->t('Nur Inhalte im Status "Needs Review" oder "Draft" können mit der passenden Berechtigung veröffentlicht werden.')
      );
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
