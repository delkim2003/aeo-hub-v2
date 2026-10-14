<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Entity;

use Drupal\Component\Utility\Html;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;

/**
 * Provides a list builder for TeamReward entities.
 */
final class TeamRewardListBuilder extends EntityListBuilder {

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    return [
      'name' => $this->t('Name'),
      'description' => $this->t('Beschreibung'),
      'credits_cost' => $this->t('Kosten (Credits)'),
      'is_active' => $this->t('Aktiv'),
      'sort_weight' => $this->t('Sortierung'),
      'created' => $this->t('Erstellt'),
      'operations' => $this->t('Aktionen'),
    ] + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    if (!$entity instanceof TeamReward) {
      return parent::buildRow($entity);
    }

    $description = mb_substr(strip_tags((string) ($entity->get('description')->value ?? '')), 0, 80);

    return [
      'name' => (string) $entity->label(),
      'description' => ['data' => ['#markup' => Html::escape($description)]],
      'credits_cost' => (int) ($entity->get('credits_cost')->value ?? 0),
      'is_active' => $entity->get('is_active')->value ? $this->t('Ja') : $this->t('Nein'),
      'sort_weight' => (int) ($entity->get('sort_weight')->value ?? 0),
      'created' => date('d.m.Y', (int) ($entity->get('created')->value ?? 0)),
    ] + parent::buildRow($entity);
  }

}
