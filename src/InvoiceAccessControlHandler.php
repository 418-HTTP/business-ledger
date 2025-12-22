<?php

namespace Drupal\business_ledger;

use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Access\AccessResult;

/**
 * Access controller for the Invoice entity.
 *
 * @see \Drupal\business_ledger\Entity\Invoice.
 */
class InvoiceAccessControlHandler extends EntityAccessControlHandler {

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account) {
    /** @var \Drupal\business_ledger\Entity\InvoiceInterface $entity */
    switch ($operation) {
      case 'view':
        if (!$entity->isPublished()) {
          return AccessResult::allowedIfHasPermission($account, 'view unpublished invoices');
        }
        return AccessResult::allowedIfHasPermission($account, 'view published invoices');

      case 'update':
        return AccessResult::allowedIfHasPermission($account, 'edit invoices');

      case 'delete':
        return AccessResult::allowedIfHasPermission($account, 'delete invoices');
    }

    return AccessResult::neutral();
  }

  /**
   * {@inheritdoc}
   */
  protected function checkCreateAccess(AccountInterface $account, array $context, $entity_bundle = NULL) {
    return AccessResult::allowedIfHasPermission($account, 'add invoices');
  }

}