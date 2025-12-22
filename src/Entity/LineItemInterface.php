<?php

namespace Drupal\business_ledger\Entity;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityChangedInterface;

/**
 * Provides an interface for defining Line Item entities.
 *
 * @ingroup business_ledger
 */
interface LineItemInterface extends ContentEntityInterface, EntityChangedInterface {

  /**
   * Gets the Line Item description.
   *
   * @return string
   *   Description of the Line Item.
   */
  public function getDescription();

  /**
   * Sets the Line Item description.
   *
   * @param string $description
   *   The Line Item description.
   *
   * @return \Drupal\business_ledger\Entity\LineItemInterface
   *   The called Line Item entity.
   */
  public function setDescription($description);

  /**
   * Gets the Line Item quantity.
   *
   * @return float
   *   Quantity of the Line Item.
   */
  public function getQuantity();

  /**
   * Sets the Line Item quantity.
   *
   * @param float $quantity
   *   The Line Item quantity.
   *
   * @return \Drupal\business_ledger\Entity\LineItemInterface
   *   The called Line Item entity.
   */
  public function setQuantity($quantity);

  /**
   * Gets the Line Item unit price.
   *
   * @return float
   *   Unit price of the Line Item.
   */
  public function getUnitPrice();

  /**
   * Sets the Line Item unit price.
   *
   * @param float $unit_price
   *   The Line Item unit price.
   *
   * @return \Drupal\business_ledger\Entity\LineItemInterface
   *   The called Line Item entity.
   */
  public function setUnitPrice($unit_price);

  /**
   * Gets the Line Item total.
   *
   * @return float
   *   Total of the Line Item (quantity * unit_price).
   */
  public function getTotal();

  /**
   * Gets the Line Item creation timestamp.
   *
   * @return int
   *   Creation timestamp of the Line Item.
   */
  public function getCreatedTime();

  /**
   * Sets the Line Item creation timestamp.
   *
   * @param int $timestamp
   *   The Line Item creation timestamp.
   *
   * @return \Drupal\business_ledger\Entity\LineItemInterface
   *   The called Line Item entity.
   */
  public function setCreatedTime($timestamp);

}