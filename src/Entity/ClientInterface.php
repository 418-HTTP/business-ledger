<?php

namespace Drupal\business_ledger\Entity;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityChangedInterface;
use Drupal\user\EntityOwnerInterface;

/**
 * Provides an interface for defining Client entities.
 *
 * @ingroup business_ledger
 */
interface ClientInterface extends ContentEntityInterface, EntityChangedInterface, EntityOwnerInterface {

  /**
   * Gets the Client name.
   *
   * @return string
   *   Name of the Client.
   */
  public function getName();

  /**
   * Sets the Client name.
   *
   * @param string $name
   *   The Client name.
   *
   * @return \Drupal\business_ledger\Entity\ClientInterface
   *   The called Client entity.
   */
  public function setName($name);

  /**
   * Gets the Client creation timestamp.
   *
   * @return int
   *   Creation timestamp of the Client.
   */
  public function getCreatedTime();

  /**
   * Sets the Client creation timestamp.
   *
   * @param int $timestamp
   *   The Client creation timestamp.
   *
   * @return \Drupal\business_ledger\Entity\ClientInterface
   *   The called Client entity.
   */
  public function setCreatedTime($timestamp);

  /**
   * Returns the Client published status indicator.
   *
   * @return bool
   *   TRUE if the Client is published.
   */
  public function isPublished();

  /**
   * Sets the published status of a Client.
   *
   * @param bool $published
   *   TRUE to set this Client to published, FALSE to unpublished.
   *
   * @return \Drupal\business_ledger\Entity\ClientInterface
   *   The called Client entity.
   */
  public function setPublished($published);

}