<?php

namespace Drupal\business_ledger;

use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Access\AccessResult;

/**
 * Access controller for the Line Item entity.
 *
 * @see \Drupal\business_ledger\Entity\LineItem.
 */
class LineItemAccessControlHandler extends EntityAccessControlHandler {

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account) {
    switch ($operation) {
      case 'view':
        return AccessResult::allowedIfHasPermission($account, 'view line items');

      case 'update':
        return AccessResult::allowedIfHasPermission($account, 'edit line items');

      case 'delete':
        return AccessResult::allowedIfHasPermission($account, 'delete line items');
    }

    return AccessResult::neutral();
  }

  /**
   * {@inheritdoc}
   */
  protected function checkCreateAccess(AccountInterface $account, array $context, $entity_bundle = NULL) {
    return AccessResult::allowedIfHasPermission($account, 'add line items');
  }

}