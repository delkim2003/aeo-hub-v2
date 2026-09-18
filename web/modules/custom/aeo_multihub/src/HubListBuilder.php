<?php

declare(strict_types=1);

namespace Drupal\aeo_multihub;

use Drupal\Core\Entity\EntityListBuilder;
use Drupal\Core\Entity\EntityInterface;

/**
 * Provides a list builder for Hub entities.
 */
final class HubListBuilder extends EntityListBuilder {

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    return [
      'hub_id' => $this->t('Hub ID'),
      'hub_name' => $this->t('Name'),
    ] + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    /** @var \Drupal\Core\Entity\ContentEntityInterface $entity */
    return [
      'hub_id' => $entity->get('hub_id')->value,
      'hub_name' => $entity->label(),
    ] + parent::buildRow($entity);
  }

}
