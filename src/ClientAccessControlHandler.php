<?php

namespace Drupal\business_ledger;

use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Access\AccessResult;

/**
 * Access controller for the Client entity.
 *
 * @see \Drupal\business_ledger\Entity\Client.
 */
class ClientAccessControlHandler extends EntityAccessControlHandler {

  /**
   * {@inheritdoc}
   */
  protected function DocheckAccess(EntityInterface $entity, $operation, AccountInterface $account) {
    /** @var \Drupal\business_ledger\Entity\ClientInterface $entity */
    switch ($operation) {
      case 'view':
        if (!$entity->isPublished()) {
          return AccessResult::allowedIfHasPermission($account, 'view unpublished clients');
        }
        return AccessResult::allowedIfHasPermission($account, 'view published clients');

      case 'update':
        return AccessResult::allowedIfHasPermission($account, 'edit clients');

      case 'delete':
        return AccessResult::allowedIfHasPermission($account, 'delete clients');
    }

    // Unknown operation, no opinion.
    return AccessResult::neutral();
  }

  /**
   * {@inheritdoc}
   */
  protected function checkCreateAccess(AccountInterface $account, array $context, $entity_bundle = NULL) {
    return AccessResult::allowedIfHasPermission($account, 'add clients');
  }

}
