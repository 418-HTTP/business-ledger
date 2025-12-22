<?php

namespace Drupal\business_ledger\Form;

use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Form\FormStateInterface;
use Drupal\business_ledger\Entity\LineItem;

/**
 * Form controller for Invoice edit forms.
 *
 * @ingroup business_ledger
 */
class InvoiceForm extends ContentEntityForm {

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $form = parent::buildForm($form, $form_state);
    $invoice = $this->entity;

    // Add line items section.
    $form['line_items_section'] = [
      '#type' => 'details',
      '#title' => $this->t('Line Items'),
      '#open' => TRUE,
      '#weight' => 10,
      '#tree' => TRUE,
    ];

    // Load existing line items for this invoice.
    $line_items = [];
    if (!$invoice->isNew()) {
      $line_item_storage = \Drupal::entityTypeManager()->getStorage('bl_line_item');
      $line_items = $line_item_storage->loadByProperties(['invoice_id' => $invoice->id()]);
    }

    // Get the number of line items from form state or use existing count.
    $num_items = $form_state->get('num_line_items');
    if ($num_items === NULL) {
      $num_items = !empty($line_items) ? count($line_items) : 1;
      $form_state->set('num_line_items', $num_items);
    }

    // Store existing line items in form state.
    if (!$form_state->has('existing_line_items')) {
      $form_state->set('existing_line_items', array_values($line_items));
    }
    $existing_line_items = $form_state->get('existing_line_items');

    // Build line items table.
    $form['line_items_section']['items'] = [
      '#type' => 'table',
      '#header' => [
        $this->t('Description'),
        $this->t('Quantity'),
        $this->t('Unit Price'),
        $this->t('Total'),
      ],
      '#prefix' => '<div id="line-items-wrapper">',
      '#suffix' => '</div>',
    ];

    for ($i = 0; $i < $num_items; $i++) {
      $line_item = NULL;
      if (isset($existing_line_items[$i])) {
        $line_item = $existing_line_items[$i];
      }

      $form['line_items_section']['items'][$i]['description'] = [
        '#type' => 'textarea',
        '#rows' => 2,
        '#default_value' => $line_item ? $line_item->getDescription() : '',
        '#required' => $i === 0,
      ];

      $form['line_items_section']['items'][$i]['quantity'] = [
        '#type' => 'number',
        '#step' => 0.01,
        '#min' => 0,
        '#default_value' => $line_item ? $line_item->getQuantity() : 1,
        '#size' => 10,
      ];

      $form['line_items_section']['items'][$i]['unit_price'] = [
        '#type' => 'number',
        '#step' => 0.01,
        '#min' => 0,
        '#default_value' => $line_item ? $line_item->getUnitPrice() : 0,
        '#size' => 10,
      ];

      $form['line_items_section']['items'][$i]['total'] = [
        '#type' => 'item',
        '#markup' => '<span class="line-item-total">0.00</span>',
      ];

      // Store line item ID if editing.
      if ($line_item) {
        $form['line_items_section']['items'][$i]['id'] = [
          '#type' => 'hidden',
          '#value' => $line_item->id(),
        ];
      }
    }

    // Add more button.
    $form['line_items_section']['add_item'] = [
      '#type' => 'submit',
      '#value' => $this->t('Add another line item'),
      '#submit' => ['::addLineItem'],
      '#ajax' => [
        'callback' => '::addLineItemCallback',
        'wrapper' => 'line-items-wrapper',
      ],
      '#limit_validation_errors' => [],
    ];

    // Attach JavaScript for auto-calculation.
    $form['#attached']['library'][] = 'business_ledger/invoice-line-items';

    return $form;
  }

  /**
   * Submit handler for "Add another line item" button.
   */
  public function addLineItem(array &$form, FormStateInterface $form_state) {
    $num_items = $form_state->get('num_line_items');
    $form_state->set('num_line_items', $num_items + 1);
    $form_state->setRebuild();
  }

  /**
   * Ajax callback for "Add another line item" button.
   */
  public function addLineItemCallback(array &$form, FormStateInterface $form_state) {
    return $form['line_items_section']['items'];
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state) {
    $entity = $this->entity;

    // Save the invoice first.
    $status = parent::save($form, $form_state);

    // Save line items.
    $line_items_data = $form_state->getValue('line_items_section')['items'] ?? [];
    $line_item_storage = \Drupal::entityTypeManager()->getStorage('bl_line_item');

    foreach ($line_items_data as $index => $item_data) {
      // Skip empty line items.
      if (empty($item_data['description'])) {
        continue;
      }

      // Update existing or create new line item.
      if (!empty($item_data['id'])) {
        $line_item = $line_item_storage->load($item_data['id']);
      }
      else {
        $line_item = LineItem::create([
          'invoice_id' => $entity->id(),
        ]);
      }

      if ($line_item) {
        $line_item->setDescription($item_data['description']);
        $line_item->setQuantity($item_data['quantity']);
        $line_item->setUnitPrice($item_data['unit_price']);
        $line_item->set('weight', $index);
        $line_item->save();
      }
    }

    switch ($status) {
      case SAVED_NEW:
        $this->messenger()->addMessage($this->t('Created invoice %label.', [
          '%label' => $entity->label(),
        ]));
        break;

      default:
        $this->messenger()->addMessage($this->t('Saved invoice %label.', [
          '%label' => $entity->label(),
        ]));
    }

    $form_state->setRedirect('entity.bl_invoice.canonical', ['bl_invoice' => $entity->id()]);

    return $status;
  }

}