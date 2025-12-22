<?php

namespace Drupal\business_ledger\Form;

use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Form\FormStateInterface;

/**
 * Form controller for Line Item edit forms.
 *
 * @ingroup business_ledger
 */
class LineItemForm extends ContentEntityForm {

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $form = parent::buildForm($form, $form_state);

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state) {
    $entity = $this->entity;

    $status = parent::save($form, $form_state);

    switch ($status) {
      case SAVED_NEW:
        $this->messenger()->addMessage($this->t('Created line item %label.', [
          '%label' => $entity->label(),
        ]));
        break;

      default:
        $this->messenger()->addMessage($this->t('Saved line item %label.', [
          '%label' => $entity->label(),
        ]));
    }

    // Redirect back to the parent invoice if available.
    if ($entity->get('invoice_id')->target_id) {
      $form_state->setRedirect('entity.bl_invoice.canonical', [
        'bl_invoice' => $entity->get('invoice_id')->target_id,
      ]);
    }
    else {
      $form_state->setRedirect('entity.bl_line_item.collection');
    }

    return $status;
  }

}