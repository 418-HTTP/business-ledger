<?php

namespace Drupal\business_ledger\Entity;

use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityTypeInterface;

/**
 * Defines the Line Item entity.
 *
 * @ingroup business_ledger
 *
 * @ContentEntityType(
 *   id = "bl_line_item",
 *   label = @Translation("Line Item"),
 *   label_collection = @Translation("Line Items"),
 *   label_singular = @Translation("line item"),
 *   label_plural = @Translation("line items"),
 *   label_count = @PluralTranslation(
 *     singular = "@count line item",
 *     plural = "@count line items",
 *   ),
 *   handlers = {
 *     "view_builder" = "Drupal\Core\Entity\EntityViewBuilder",
 *     "list_builder" = "Drupal\business_ledger\LineItemListBuilder",
 *     "views_data" = "Drupal\business_ledger\Entity\LineItemViewsData",
 *     "form" = {
 *       "default" = "Drupal\business_ledger\Form\LineItemForm",
 *       "add" = "Drupal\business_ledger\Form\LineItemForm",
 *       "edit" = "Drupal\business_ledger\Form\LineItemForm",
 *       "delete" = "Drupal\business_ledger\Form\LineItemDeleteForm",
 *     },
 *     "access" = "Drupal\business_ledger\LineItemAccessControlHandler",
 *     "route_provider" = {
 *       "html" = "Drupal\Core\Entity\Routing\AdminHtmlRouteProvider",
 *     },
 *   },
 *   base_table = "bl_line_item",
 *   admin_permission = "administer line items",
 *   entity_keys = {
 *     "id" = "id",
 *     "label" = "description",
 *     "uuid" = "uuid",
 *   },
 *   links = {
 *     "canonical" = "/admin/business-ledger/line-item/{bl_line_item}",
 *     "add-form" = "/admin/business-ledger/line-item/add",
 *     "edit-form" = "/admin/business-ledger/line-item/{bl_line_item}/edit",
 *     "delete-form" = "/admin/business-ledger/line-item/{bl_line_item}/delete",
 *     "collection" = "/admin/business-ledger/line-items",
 *   },
 *   field_ui_base_route = "entity.bl_line_item.settings"
 * )
 */
class LineItem extends ContentEntityBase implements LineItemInterface {

  use EntityChangedTrait;

  /**
   * {@inheritdoc}
   */
  public function getDescription() {
    return $this->get('description')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function setDescription($description) {
    $this->set('description', $description);
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getQuantity() {
    return $this->get('quantity')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function setQuantity($quantity) {
    $this->set('quantity', $quantity);
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getUnitPrice() {
    return $this->get('unit_price')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function setUnitPrice($unit_price) {
    $this->set('unit_price', $unit_price);
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getTotal() {
    return $this->getQuantity() * $this->getUnitPrice();
  }

  /**
   * {@inheritdoc}
   */
  public function getCreatedTime() {
    return $this->get('created')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function setCreatedTime($timestamp) {
    $this->set('created', $timestamp);
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type) {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['invoice_id'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Invoice'))
      ->setDescription(t('The invoice this line item belongs to.'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'bl_invoice')
      ->setSetting('handler', 'default')
      ->setDisplayOptions('view', [
        'label' => 'hidden',
        'type' => 'entity_reference_label',
        'weight' => 0,
      ])
      ->setDisplayOptions('form', [
        'type' => 'entity_reference_autocomplete',
        'weight' => -10,
        'settings' => [
          'match_operator' => 'CONTAINS',
          'size' => '60',
          'placeholder' => '',
        ],
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['description'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('Description'))
      ->setDescription(t('Description of the item or service.'))
      ->setRequired(TRUE)
      ->setSettings([
        'max_length' => 500,
      ])
      ->setDefaultValue('')
      ->setDisplayOptions('view', [
        'label' => 'above',
        'type' => 'basic_string',
        'weight' => -4,
      ])
      ->setDisplayOptions('form', [
        'type' => 'string_textarea',
        'weight' => -4,
        'settings' => [
          'rows' => 2,
        ],
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['quantity'] = BaseFieldDefinition::create('decimal')
      ->setLabel(t('Quantity'))
      ->setDescription(t('Quantity of items.'))
      ->setRequired(TRUE)
      ->setSettings([
        'precision' => 10,
        'scale' => 2,
        'min' => 0,
      ])
      ->setDefaultValue(1)
      ->setDisplayOptions('view', [
        'label' => 'inline',
        'type' => 'number_decimal',
        'weight' => -3,
      ])
      ->setDisplayOptions('form', [
        'type' => 'number',
        'weight' => -3,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['unit_price'] = BaseFieldDefinition::create('decimal')
      ->setLabel(t('Unit Price'))
      ->setDescription(t('Price per unit.'))
      ->setRequired(TRUE)
      ->setSettings([
        'precision' => 10,
        'scale' => 2,
        'min' => 0,
      ])
      ->setDefaultValue(0)
      ->setDisplayOptions('view', [
        'label' => 'inline',
        'type' => 'number_decimal',
        'weight' => -2,
      ])
      ->setDisplayOptions('form', [
        'type' => 'number',
        'weight' => -2,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['weight'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Weight'))
      ->setDescription(t('Weight for ordering line items.'))
      ->setDefaultValue(0)
      ->setDisplayOptions('form', [
        'type' => 'number',
        'weight' => 10,
      ])
      ->setDisplayConfigurable('form', TRUE);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(t('Created'))
      ->setDescription(t('The time that the entity was created.'));

    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(t('Changed'))
      ->setDescription(t('The time that the entity was last edited.'));

    return $fields;
  }

}