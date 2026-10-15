<?php

declare(strict_types=1);

namespace Drupal\aeo_feedback\Entity;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;

/**
 * Provides a list builder for TeamFeedback entities.
 */
final class TeamFeedbackListBuilder extends EntityListBuilder {

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    return [
      'id' => $this->t('ID'),
      'uid' => $this->t('Ersteller'),
      'category' => $this->t('Kategorie'),
      'subject' => $this->t('Betreff'),
      'status' => $this->t('Status'),
      'created' => $this->t('Erstellt'),
    ] + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    if (!$entity instanceof TeamFeedback) {
      return parent::buildRow($entity);
    }

    $category_labels = [
      'anregung' => 'Anregung/Idee',
      'bug' => 'Bug gefunden',
      'produkt' => 'Produktproblem',
      'frage' => 'Frage',
    ];
    $cat = (string) ($entity->get('category')->value ?? '');
    $category_label = isset($category_labels[$cat]) ? $category_labels[$cat] : $cat;

    $status_labels = [
      'open' => 'Offen',
      'resolved' => 'Erledigt',
    ];
    $st = (string) ($entity->get('status')->value ?? '');
    $status_label = isset($status_labels[$st]) ? $status_labels[$st] : $st;

    $user_id = (int) ($entity->get('uid')->target_id ?? 0);
    $account = $user_id ? \Drupal::entityTypeManager()->getStorage('user')->load($user_id) : NULL;
    $teamer = $account ? (string) $account->label() : ($user_id ? 'UID ' . $user_id : '-');

    return [
      'id' => (int) $entity->id(),
      'uid' => $teamer,
      'category' => $category_label,
      'subject' => (string) ($entity->get('subject')->value ?? ''),
      'status' => $status_label,
      'created' => date('d.m.Y H:i', (int) ($entity->get('created')->value ?? 0)),
    ] + parent::buildRow($entity);
  }

  /**
   * {@inheritdoc}
   */
  protected function getEntityIds(): array {
    $query = $this->getStorage()->getQuery()
      ->accessCheck(TRUE)
      ->sort('created', 'DESC');

    // Only add pager if the table sort header wants it.
    if ($this->limit) {
      $query->pager($this->limit);
    }

    return $query->execute();
  }

}