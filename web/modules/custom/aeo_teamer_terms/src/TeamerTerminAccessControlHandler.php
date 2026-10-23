<?php

declare(strict_types=1);

namespace Drupal\aeo_teamer_terms;

use Drupal\aeo_teamer_terms\Entity\TeamerTermin;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityHandlerInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Access\AccessResult;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Access control handler fuer das TeamerTermin entity.
 *
 * - view:        erlaubt fuer alle mit 'view teamer terms'
 * - create:      erlaubt fuer alle mit 'create teamer terms'
 * - update:      erlaubt fuer Owner mit 'edit own teamer terms' ODER Admins
 * - delete:      erlaubt fuer Owner mit 'delete own teamer terms' ODER Admins.
 */
final class TeamerTerminAccessControlHandler extends EntityAccessControlHandler implements EntityHandlerInterface {

  /**
   * {@inheritdoc}
   */
  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type) {
    return new static($entity_type);
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess($entity, $operation, AccountInterface $account) {
    if (!$entity instanceof TeamerTermin) {
      return AccessResult::neutral();
    }

    // Admins duerfen alles.
    if ($account->hasPermission('administer teamer terms')) {
      return AccessResult::allowed()->addCacheContexts(['user.permissions']);
    }

    switch ($operation) {
      case 'view':
        return AccessResult::allowedIfHasPermission($account, 'view teamer terms');

      case 'update':
        if ($account->hasPermission('edit own teamer terms')) {
          $owner_id = (int) $entity->get('uid')->target_id;
          if ($owner_id > 0 && $owner_id === (int) $account->id()) {
            return AccessResult::allowed()->addCacheContexts(['user']);
          }
        }
        return AccessResult::neutral();

      case 'delete':
        if ($account->hasPermission('delete own teamer terms')) {
          $owner_id = (int) $entity->get('uid')->target_id;
          if ($owner_id > 0 && $owner_id === (int) $account->id()) {
            return AccessResult::allowed()->addCacheContexts(['user']);
          }
        }
        return AccessResult::neutral();
    }

    return AccessResult::neutral();
  }

  /**
   * {@inheritdoc}
   */
  protected function checkCreateAccess(AccountInterface $account, array $context, $entity_bundle = NULL) {
    return AccessResult::allowedIfHasPermission($account, 'create teamer terms')
      ->orIf(AccessResult::allowedIfHasPermission($account, 'administer teamer terms'));
  }

}
