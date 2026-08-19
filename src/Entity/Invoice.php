<?php

namespace Drupal\business_ledger\Entity;

use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\user\UserInterface;

/**
 * Defines the Invoice entity.
 *
 * @ingroup business_ledger
 *
 * @ContentEntityType(
 *   id = "bl_invoice",
 *   label = @Translation("Invoice"),
 *   label_collection = @Translation("Invoices"),
 *   label_singular = @Translation("invoice"),
 *   label_plural = @Translation("invoices"),
 *   label_count = @PluralTranslation(
 *     singular = "@count invoice",
 *     plural = "@count invoices",
 *   ),
 *   handlers = {
 *     "view_builder" = "Drupal\Core\Entity\EntityViewBuilder",
 *     "list_builder" = "Drupal\business_ledger\InvoiceListBuilder",
 *     "views_data" = "Drupal\business_ledger\Entity\InvoiceViewsData",
 *     "form" = {
 *       "default" = "Drupal\business_ledger\Form\InvoiceForm",
 *       "add" = "Drupal\business_ledger\Form\InvoiceForm",
 *       "edit" = "Drupal\business_ledger\Form\InvoiceForm",
 *       "delete" = "Drupal\business_ledger\Form\InvoiceDeleteForm",
 *     },
 *     "access" = "Drupal\business_ledger\InvoiceAccessControlHandler",
 *     "route_provider" = {
 *       "html" = "Drupal\Core\Entity\Routing\AdminHtmlRouteProvider",
 *     },
 *   },
 *   base_table = "bl_invoice",
 *   admin_permission = "administer invoices",
 *   entity_keys = {
 *     "id" = "id",
 *     "label" = "invoice_number",
 *     "uuid" = "uuid",
 *     "uid" = "user_id",
 *     "status" = "published",
 *   },
 *   links = {
 *     "canonical" = "/admin/business-ledger/invoice/{bl_invoice}",
 *     "add-form" = "/admin/business-ledger/invoice/add",
 *     "edit-form" = "/admin/business-ledger/invoice/{bl_invoice}/edit",
 *     "delete-form" = "/admin/business-ledger/invoice/{bl_invoice}/delete",
 *     "collection" = "/admin/business-ledger/invoices",
 *   },
 *   field_ui_base_route = "entity.bl_invoice.settings"
 * )
 */
class Invoice extends ContentEntityBase implements InvoiceInterface {

  use EntityChangedTrait;

  /**
   * {@inheritdoc}
   */
  public static function preCreate(EntityStorageInterface $storage_controller, array &$values) {
    parent::preCreate($storage_controller, $values);
    $values += [
      'user_id' => \Drupal::currentUser()->id(),
    ];

    // Generate invoice number if not provided.
    if (empty($values['invoice_number'])) {
      $values['invoice_number'] = static::generateInvoiceNumber();
    }
  }

  /**
   * {@inheritdoc}
   */
  public function preSave(EntityStorageInterface $storage) {
    parent::preSave($storage);

    // During an import/sync the incoming RSD equivalent and exchange rate are
    // authoritative. Skip recalculation, which would otherwise (a) zero a newly
    // created invoice because its line items don't exist yet at save time, and
    // (b) call the external NBS exchange-rate API once per invoice.
    if (!$this->isSyncing()) {
      $this->calculateRsdEquivalent();
    }
  }

  /**
   * Calculate and store the RSD equivalent amount.
   */
  protected function calculateRsdEquivalent() {
    $currency = $this->get('currency')->value;
    $total_amount = $this->getTotalAmount();

    if ($currency === 'RSD') {
      // No conversion needed.
      $this->set('rsd_equivalent', $total_amount);
      $this->set('exchange_rate', 1.0);
    }
    else {
      // Fetch exchange rate for the invoice date.
      $invoice_date = $this->get('invoice_date')->value;
      if (!$invoice_date) {
        // Use today if no invoice date set yet.
        $invoice_date = date('Y-m-d');
      }

      $exchange_rate_service = \Drupal::service('business_ledger.exchange_rate');
      $rate = $exchange_rate_service->getExchangeRate($currency, $invoice_date);

      if ($rate !== NULL) {
        $rsd_amount = $total_amount * $rate;
        $this->set('rsd_equivalent', $rsd_amount);
        $this->set('exchange_rate', $rate);
      }
      else {
        // Could not fetch rate, log warning and set to 0.
        \Drupal::logger('business_ledger')->warning('Could not fetch exchange rate for @currency on @date for invoice @number', [
          '@currency' => $currency,
          '@date' => $invoice_date,
          '@number' => $this->getInvoiceNumber(),
        ]);
        $this->set('rsd_equivalent', 0);
        $this->set('exchange_rate', NULL);
      }
    }
  }

  /**
   * Generates the next invoice number based on configuration.
   *
   * @return string
   *   The generated invoice number.
   */
  public static function generateInvoiceNumber() {
    $config = \Drupal::config('business_ledger.settings');
    $prefix = $config->get('invoice_prefix') ?: 'INV';
    $current_year = date('Y');

    // Get the last invoice number for this year.
    $query = \Drupal::entityQuery('bl_invoice')
      ->accessCheck(FALSE)
      ->condition('invoice_number', $prefix . '-' . $current_year . '/%', 'LIKE')
      ->sort('id', 'DESC')
      ->range(0, 1);

    $ids = $query->execute();

    if (!empty($ids)) {
      $last_invoice = \Drupal::entityTypeManager()
        ->getStorage('bl_invoice')
        ->load(reset($ids));

      if ($last_invoice) {
        $last_number = $last_invoice->getInvoiceNumber();
        // Extract the sequential number from format: PREFIX-YYYY/NNN
        if (preg_match('/' . preg_quote($prefix, '/') . '-' . $current_year . '\/(\d+)/', $last_number, $matches)) {
          $next_number = intval($matches[1]) + 1;
        }
        else {
          $next_number = 1;
        }
      }
      else {
        $next_number = 1;
      }
    }
    else {
      $next_number = 1;
    }

    return sprintf('%s-%s/%03d', $prefix, $current_year, $next_number);
  }

  /**
   * {@inheritdoc}
   */
  public function getInvoiceNumber() {
    return $this->get('invoice_number')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function setInvoiceNumber($number) {
    $this->set('invoice_number', $number);
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getStatus() {
    return $this->get('status')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function setStatus($status) {
    $this->set('status', $status);
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getSubtotal() {
    // Return 0 for new invoices that don't have an ID yet.
    if ($this->isNew()) {
      return 0;
    }

    // Calculate from line items.
    $line_items = \Drupal::entityTypeManager()
      ->getStorage('bl_line_item')
      ->loadByProperties(['invoice_id' => $this->id()]);

    $subtotal = 0;
    foreach ($line_items as $item) {
      $subtotal += $item->getTotal();
    }

    return $subtotal;
  }

  /**
   * {@inheritdoc}
   */
  public function getVatAmount() {
    if (!$this->applyVat()) {
      return 0;
    }

    $config = \Drupal::config('business_ledger.settings');
    $vat_rate = $config->get('vat_rate') ?: 20;

    return ($this->getSubtotal() * $vat_rate) / 100;
  }

  /**
   * {@inheritdoc}
   */
  public function getTotalAmount() {
    return $this->getSubtotal() + $this->getVatAmount();
  }

  /**
   * {@inheritdoc}
   */
  public function applyVat() {
    return (bool) $this->get('apply_vat')->value;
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
  public function getOwner() {
    return $this->get('user_id')->entity;
  }

  /**
   * {@inheritdoc}
   */
  public function getOwnerId() {
    return $this->get('user_id')->target_id;
  }

  /**
   * {@inheritdoc}
   */
  public function setOwnerId($uid) {
    $this->set('user_id', $uid);
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function setOwner(UserInterface $account) {
    $this->set('user_id', $account->id());
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function isPublished() {
    return (bool) $this->getEntityKey('status');
  }

  /**
   * {@inheritdoc}
   */
  public function setPublished($published = TRUE) {
    $this->set('published', $published ? TRUE : FALSE);
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type) {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['user_id'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Authored by'))
      ->setDescription(t('The user ID of author of the Invoice entity.'))
      ->setRevisionable(TRUE)
      ->setSetting('target_type', 'user')
      ->setSetting('handler', 'default')
      ->setDisplayOptions('view', [
        'label' => 'hidden',
        'type' => 'author',
        'weight' => 0,
      ])
      ->setDisplayOptions('form', [
        'type' => 'entity_reference_autocomplete',
        'weight' => 100,
        'settings' => [
          'match_operator' => 'CONTAINS',
          'size' => '60',
          'autocomplete_type' => 'tags',
          'placeholder' => '',
        ],
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['invoice_number'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Invoice Number'))
      ->setDescription(t('The invoice number (auto-generated).'))
      ->setRequired(TRUE)
      ->setSettings([
        'max_length' => 50,
        'text_processing' => 0,
      ])
      ->setDefaultValue('')
      ->setDisplayOptions('view', [
        'label' => 'above',
        'type' => 'string',
        'weight' => -10,
      ])
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => -10,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['client_id'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Client'))
      ->setDescription(t('The client this invoice is for.'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'bl_client')
      ->setSetting('handler', 'default')
      ->setDisplayOptions('view', [
        'label' => 'inline',
        'type' => 'entity_reference_label',
        'weight' => -9,
      ])
      ->setDisplayOptions('form', [
        'type' => 'entity_reference_autocomplete',
        'weight' => -9,
        'settings' => [
          'match_operator' => 'CONTAINS',
          'size' => '60',
          'placeholder' => '',
        ],
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['invoice_date'] = BaseFieldDefinition::create('datetime')
      ->setLabel(t('Invoice Date'))
      ->setDescription(t('The date of the invoice.'))
      ->setRequired(TRUE)
      ->setSettings([
        'datetime_type' => 'date',
      ])
      ->setDefaultValue('')
      ->setDisplayOptions('view', [
        'label' => 'inline',
        'type' => 'datetime_default',
        'weight' => -8,
      ])
      ->setDisplayOptions('form', [
        'type' => 'datetime_default',
        'weight' => -8,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['due_date'] = BaseFieldDefinition::create('datetime')
      ->setLabel(t('Due Date'))
      ->setDescription(t('The due date for payment.'))
      ->setSettings([
        'datetime_type' => 'date',
      ])
      ->setDefaultValue('')
      ->setDisplayOptions('view', [
        'label' => 'inline',
        'type' => 'datetime_default',
        'weight' => -7,
      ])
      ->setDisplayOptions('form', [
        'type' => 'datetime_default',
        'weight' => -7,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['status'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Status'))
      ->setDescription(t('The status of the invoice.'))
      ->setRequired(TRUE)
      ->setSettings([
        'allowed_values' => [
          'draft' => 'Draft',
          'sent' => 'Sent',
          'paid' => 'Paid',
          'overdue' => 'Overdue',
          'cancelled' => 'Cancelled',
        ],
      ])
      ->setDefaultValue('draft')
      ->setDisplayOptions('view', [
        'label' => 'inline',
        'type' => 'list_default',
        'weight' => -6,
      ])
      ->setDisplayOptions('form', [
        'type' => 'options_select',
        'weight' => -6,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['currency'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Currency'))
      ->setDescription(t('The currency for this invoice.'))
      ->setRequired(TRUE)
      ->setSettings([
        'allowed_values' => [
          'RSD' => 'RSD (Serbian Dinar)',
          'EUR' => 'EUR (Euro)',
          'USD' => 'USD (US Dollar)',
        ],
      ])
      ->setDefaultValue('RSD')
      ->setDisplayOptions('view', [
        'label' => 'inline',
        'type' => 'list_default',
        'weight' => -5,
      ])
      ->setDisplayOptions('form', [
        'type' => 'options_select',
        'weight' => -5,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['apply_vat'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Apply VAT'))
      ->setDescription(t('Check this to apply VAT to the invoice total.'))
      ->setDefaultValue(FALSE)
      ->setDisplayOptions('view', [
        'label' => 'inline',
        'type' => 'boolean',
        'weight' => -4,
      ])
      ->setDisplayOptions('form', [
        'type' => 'boolean_checkbox',
        'weight' => -4,
        'settings' => [
          'display_label' => TRUE,
        ],
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['place_of_issue'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Place of Issue'))
      ->setDescription(t('The place where the invoice was issued (Mesto izdavanja).'))
      ->setSettings([
        'max_length' => 100,
        'text_processing' => 0,
      ])
      ->setDefaultValue('Belgrade')
      ->setDisplayOptions('view', [
        'label' => 'inline',
        'type' => 'string',
        'weight' => -3,
      ])
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => -3,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['payment_date'] = BaseFieldDefinition::create('datetime')
      ->setLabel(t('Payment Date'))
      ->setDescription(t('The date the invoice was paid.'))
      ->setSettings([
        'datetime_type' => 'date',
      ])
      ->setDefaultValue('')
      ->setDisplayOptions('view', [
        'label' => 'inline',
        'type' => 'datetime_default',
        'weight' => -2,
      ])
      ->setDisplayOptions('form', [
        'type' => 'datetime_default',
        'weight' => -2,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['period_start'] = BaseFieldDefinition::create('datetime')
      ->setLabel(t('Service Period Start'))
      ->setDescription(t('The start date of the service period this invoice covers.'))
      ->setSettings([
        'datetime_type' => 'date',
      ])
      ->setDefaultValue('')
      ->setDisplayOptions('view', [
        'label' => 'inline',
        'type' => 'datetime_default',
        'weight' => -1,
      ])
      ->setDisplayOptions('form', [
        'type' => 'datetime_default',
        'weight' => -1,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['period_end'] = BaseFieldDefinition::create('datetime')
      ->setLabel(t('Service Period End'))
      ->setDescription(t('The end date of the service period this invoice covers.'))
      ->setSettings([
        'datetime_type' => 'date',
      ])
      ->setDefaultValue('')
      ->setDisplayOptions('view', [
        'label' => 'inline',
        'type' => 'datetime_default',
        'weight' => 0,
      ])
      ->setDisplayOptions('form', [
        'type' => 'datetime_default',
        'weight' => 0,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['payment_method'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Payment Method'))
      ->setDescription(t('How the invoice was paid.'))
      ->setSettings([
        'allowed_values' => [
          'bank_transfer' => 'Bank Transfer',
          'cash' => 'Cash',
          'card' => 'Card',
          'other' => 'Other',
        ],
      ])
      ->setDefaultValue('')
      ->setDisplayOptions('view', [
        'label' => 'inline',
        'type' => 'list_default',
        'weight' => 1,
      ])
      ->setDisplayOptions('form', [
        'type' => 'options_select',
        'weight' => 1,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['notes'] = BaseFieldDefinition::create('text_long')
      ->setLabel(t('Notes/Terms'))
      ->setDescription(t('Additional notes or payment terms for this invoice.'))
      ->setDisplayOptions('view', [
        'label' => 'above',
        'type' => 'text_default',
        'weight' => 0,
      ])
      ->setDisplayOptions('form', [
        'type' => 'text_textarea',
        'weight' => 0,
        'settings' => [
          'rows' => 4,
        ],
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['rsd_equivalent'] = BaseFieldDefinition::create('decimal')
      ->setLabel(t('RSD Equivalent'))
      ->setDescription(t('The total amount converted to RSD (Serbian Dinar) using the exchange rate on the invoice date. Auto-calculated.'))
      ->setSettings([
        'precision' => 12,
        'scale' => 2,
      ])
      ->setDefaultValue(0)
      ->setDisplayOptions('view', [
        'label' => 'inline',
        'type' => 'number_decimal',
        'weight' => 1,
      ])
      ->setDisplayConfigurable('view', TRUE);

    $fields['exchange_rate'] = BaseFieldDefinition::create('decimal')
      ->setLabel(t('Exchange Rate'))
      ->setDescription(t('The exchange rate used to convert to RSD (for non-RSD currencies). Auto-fetched from NBS API.'))
      ->setSettings([
        'precision' => 10,
        'scale' => 6,
      ])
      ->setDefaultValue(NULL)
      ->setDisplayOptions('view', [
        'label' => 'inline',
        'type' => 'number_decimal',
        'weight' => 2,
      ])
      ->setDisplayConfigurable('view', TRUE);

    $fields['published'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Published'))
      ->setDescription(t('A boolean indicating whether the Invoice is published.'))
      ->setDefaultValue(TRUE)
      ->setDisplayOptions('form', [
        'type' => 'boolean_checkbox',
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