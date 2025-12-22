<?php

namespace Drupal\business_ledger\Entity;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityChangedInterface;
use Drupal\user\EntityOwnerInterface;

/**
 * Provides an interface for defining Invoice entities.
 *
 * @ingroup business_ledger
 */
interface InvoiceInterface extends ContentEntityInterface, EntityChangedInterface, EntityOwnerInterface {

  /**
   * Gets the Invoice number.
   *
   * @return string
   *   Invoice number.
   */
  public function getInvoiceNumber();

  /**
   * Sets the Invoice number.
   *
   * @param string $number
   *   The Invoice number.
   *
   * @return \Drupal\business_ledger\Entity\InvoiceInterface
   *   The called Invoice entity.
   */
  public function setInvoiceNumber($number);

  /**
   * Gets the Invoice status.
   *
   * @return string
   *   Status of the Invoice.
   */
  public function getStatus();

  /**
   * Sets the Invoice status.
   *
   * @param string $status
   *   The Invoice status.
   *
   * @return \Drupal\business_ledger\Entity\InvoiceInterface
   *   The called Invoice entity.
   */
  public function setStatus($status);

  /**
   * Gets the Invoice subtotal.
   *
   * @return float
   *   Subtotal of the Invoice.
   */
  public function getSubtotal();

  /**
   * Gets the Invoice VAT amount.
   *
   * @return float
   *   VAT amount of the Invoice.
   */
  public function getVatAmount();

  /**
   * Gets the Invoice total amount.
   *
   * @return float
   *   Total amount of the Invoice.
   */
  public function getTotalAmount();

  /**
   * Checks if VAT should be applied.
   *
   * @return bool
   *   TRUE if VAT should be applied.
   */
  public function applyVat();

  /**
   * Gets the Invoice creation timestamp.
   *
   * @return int
   *   Creation timestamp of the Invoice.
   */
  public function getCreatedTime();

  /**
   * Sets the Invoice creation timestamp.
   *
   * @param int $timestamp
   *   The Invoice creation timestamp.
   *
   * @return \Drupal\business_ledger\Entity\InvoiceInterface
   *   The called Invoice entity.
   */
  public function setCreatedTime($timestamp);

  /**
   * Returns the Invoice published status indicator.
   *
   * @return bool
   *   TRUE if the Invoice is published.
   */
  public function isPublished();

  /**
   * Sets the published status of an Invoice.
   *
   * @param bool $published
   *   TRUE to set this Invoice to published, FALSE to unpublished.
   *
   * @return \Drupal\business_ledger\Entity\InvoiceInterface
   *   The called Invoice entity.
   */
  public function setPublished($published);

}