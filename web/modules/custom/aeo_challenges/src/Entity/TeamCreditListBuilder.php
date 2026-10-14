<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Entity;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;

/**
 * Provides a list builder for TeamCredit entities.
 */
final class TeamCreditListBuilder extends EntityListBuilder {

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    return [
      'user_id' => $this->t('Teamer'),
      'challenge_id' => $this->t('Challenge'),
      'amount' => $this->t('Betrag'),
      'source' => $this->t('Source'),
      'expires_at' => $this->t('Ablauf'),
      'created' => $this->t('Erstellt'),
      'operations' => $this->t('Aktionen'),
    ] + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    if (!$entity instanceof TeamCredit) {
      return parent::buildRow($entity);
    }

    $user_id = (int) ($entity->get('user_id')->target_id ?? 0);
    $account = $user_id ? \Drupal::entityTypeManager()->getStorage('user')->load($user_id) : NULL;
    $teamer = $account ? (string) $account->label() : ($user_id ? 'UID ' . $user_id : '-');

    $challenge_id = (int) ($entity->get('challenge_id')->target_id ?? 0);
    $challenge_items = $entity->get('challenge_id')->referencedEntities();
    $challenge_entity = $challenge_items ? reset($challenge_items) : NULL;
    $challenge = $challenge_entity ? (string) $challenge_entity->label() : ($challenge_id ? 'ID ' . $challenge_id : '-');

    $expires_at = (int) ($entity->get('expires_at')->value ?? 0);

    return [
      'user_id' => $teamer,
      'challenge_id' => $challenge,
      'amount' => sprintf('%+d', (int) ($entity->get('amount')->value ?? 0)),
      'source' => (string) ($entity->get('source')->value ?? ''),
      'expires_at' => $expires_at > 0 ? date('d.m.Y', $expires_at) : '-',
      'created' => date('d.m.Y', (int) ($entity->get('created')->value ?? 0)),
    ] + parent::buildRow($entity);
  }

}
