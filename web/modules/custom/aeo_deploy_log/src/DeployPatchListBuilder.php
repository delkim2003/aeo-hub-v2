<?php

declare(strict_types=1);

namespace Drupal\aeo_deploy_log;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;

/**
 * List builder for deploy_patch entities.
 */
class DeployPatchListBuilder extends EntityListBuilder {

  /**
   * Builds the header row for the entity listing.
   *
   * @return array<string, mixed>
   *   A render array keyed by column machine names with translated labels.
   */
  public function buildHeader(): array {
    $header = [];
    $header['patch_number'] = $this->t('Patch-Nummer');
    $header['deploy_date'] = $this->t('Deploy-Datum');
    $header['status'] = $this->t('Status');
    $header['git_commit'] = $this->t('Git-Commit');
    $header['changelog'] = $this->t('Kurzbeschreibung');
    return $header;
  }

  /**
   * Builds a row for the entity listing.
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The deploy_patch entity for this row.
   *
   * @return array<string, mixed>
   *   A render array of table cells keyed like the header.
   */
  public function buildRow(EntityInterface $entity): array {
    /** @var \Drupal\Core\Entity\ContentEntityInterface $entity */
    $status_labels = [
      'deployed' => 'ausgerollt',
      'rolled_back' => 'zurückgerollt',
      'failed' => 'fehlgeschlagen',
    ];
    $status = $entity->get('status')->value ?? '';

    $row = [];
    $row['patch_number'] = [
      'data' => [
        '#type' => 'link',
        '#title' => $entity->get('patch_number')->value,
        '#url' => $entity->toUrl('canonical'),
      ],
    ];
    $row['deploy_date'] = date('d.m.Y H:i', (int) $entity->get('deploy_date')->value);
    $row['status'] = $status_labels[$status] ?? $status;
    $row['git_commit'] = substr($entity->get('git_commit')->value ?? '', 0, 8);
    $row['changelog'] = mb_substr($entity->get('changelog')->value ?? '', 0, 60);
    return $row;
  }

}
