<?php

namespace Drupal\business_ledger;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;
use Drupal\Core\Link;

/**
 * Defines a class to build a listing of Line Item entities.
 *
 * @ingroup business_ledger
 */
class LineItemListBuilder extends EntityListBuilder {

  /**
   * {@inheritdoc}
   */
  public function buildHeader() {
    $header['id'] = $this->t('ID');
    $header['description'] = $this->t('Description');
    $header['invoice'] = $this->t('Invoice');
    $header['quantity'] = $this->t('Quantity');
    $header['unit_price'] = $this->t('Unit Price');
    $header['total'] = $this->t('Total');
    return $header + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity) {
    /** @var \Drupal\business_ledger\Entity\LineItemInterface $entity */
    $row['id'] = $entity->id();
    $row['description'] = Link::createFromRoute(
      $entity->label(),
      'entity.bl_line_item.edit_form',
      ['bl_line_item' => $entity->id()]
    );

    if ($entity->get('invoice_id')->entity) {
      $row['invoice'] = $entity->get('invoice_id')->entity->label();
    }
    else {
      $row['invoice'] = '-';
    }

    $row['quantity'] = number_format($entity->getQuantity(), 2);
    $row['unit_price'] = number_format($entity->getUnitPrice(), 2);
    $row['total'] = number_format($entity->getTotal(), 2);

    return $row + parent::buildRow($entity);
  }

}
