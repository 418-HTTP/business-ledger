<?php

namespace Drupal\business_ledger\Entity;

use Drupal\views\EntityViewsData;

/**
 * Provides Views data for Invoice entities.
 */
class InvoiceViewsData extends EntityViewsData {

  /**
   * {@inheritdoc}
   */
  public function getViewsData() {
    $data = parent::getViewsData();

    // Additional Views data customizations can be added here if needed.
    return $data;
  }

}