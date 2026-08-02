<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;

final class PublishNodeForm extends FormBase {

  public function getFormId(): string {
    return 'aeo_analytics_publish_node';
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?NodeInterface $node = NULL): array {
    $form['node_id'] = [
      '#type' => 'value',
      '#value' => $node?->id(),
    ];

    $form['#action'] = Url::fromRoute('aeo_analytics.dashboard_publish', [
      'node' => $node?->id(),
    ])->toString();

    $form['actions'] = [
      '#type' => 'actions',
      'submit' => [
        '#type' => 'submit',
        '#value' => $this->t('Veröffentlichen'),
        '#attributes' => ['class' => ['button', 'button--small']],
      ],
    ];

    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $nid = (int) $form_state->getValue('node_id');
    $node = $this->entityTypeManager()->getStorage('node')->load($nid);

    if (!$node instanceof NodeInterface) {
      $this->messenger->addError($this->t('Inhalt nicht gefunden.'));
      return;
    }

    if (!$node->hasField('moderation_state') || (string) $node->moderation_state->value !== 'needs_review') {
      $this->messenger->addError(
        $this->t('Nur Inhalte im Status "Needs Review" können veröffentlicht werden.')
      );
      return;
    }

    if (!$this->currentUser()->hasPermission('use editorial transition needs_review_published')) {
      $this->messenger->addError($this->t('Keine Berechtigung zum Veröffentlichen.'));
      return;
    }

    $node->set('moderation_state', 'published');
    $node->save();

    $this->messenger->addStatus(
      $this->t('Inhalt "@title" veröffentlicht.', ['@title' => $node->label()])
    );
  }

}