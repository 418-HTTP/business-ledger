<?php

namespace Drupal\business_ledger;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;
use Drupal\Core\Link;

/**
 * Defines a class to build a listing of Invoice entities.
 *
 * @ingroup business_ledger
 */
class InvoiceListBuilder extends EntityListBuilder {

  /**
   * {@inheritdoc}
   */
  public function render() {
    $build['#attached']['library'][] = 'business_ledger/entity-pages';
    $build['#attached']['library'][] = 'business_ledger/navigation';

    // Add navigation.
    $build['navigation'] = [
      '#theme' => 'business_ledger_navigation',
      '#current_route' => 'entity.bl_invoice.collection',
    ];

    $build['header'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['bl-entity-header']],
    ];

    $build['header']['title'] = [
      '#type' => 'html_tag',
      '#tag' => 'h1',
      '#value' => $this->t('Invoices'),
    ];

    $build['header']['actions'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['bl-entity-header__actions']],
    ];

    $build['header']['actions']['add'] = [
      '#type' => 'link',
      '#title' => $this->t('Create Invoice'),
      '#url' => \Drupal\Core\Url::fromRoute('entity.bl_invoice.add_form'),
      '#attributes' => ['class' => ['bl-button', 'bl-button--primary']],
    ];

    $build['table'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['bl-entity-list']],
    ];

    $build['table']['content'] = parent::render();

    $build['#type'] = 'container';
    $build['#attributes'] = ['class' => ['bl-entity-page']];

    return $build;
  }

  /**
   * {@inheritdoc}
   */
  public function buildHeader() {
    $header['invoice_number'] = $this->t('Invoice #');
    $header['client'] = $this->t('Client');
    $header['invoice_date'] = $this->t('Date');
    $header['due_date'] = $this->t('Due Date');
    $header['status'] = $this->t('Status');
    $header['total'] = $this->t('Total');
    return $header + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity) {
    /** @var \Drupal\business_ledger\Entity\InvoiceInterface $entity */
    $row['invoice_number'] = [
      'data' => Link::createFromRoute(
        $entity->label(),
        'entity.bl_invoice.canonical',
        ['bl_invoice' => $entity->id()]
      ),
      'class' => ['entity-label'],
    ];

    if ($entity->get('client_id')->entity) {
      $row['client'] = $entity->get('client_id')->entity->label();
    }
    else {
      $row['client'] = '-';
    }

    $row['invoice_date'] = $entity->get('invoice_date')->value ?: '-';
    $row['due_date'] = $entity->get('due_date')->value ?: '-';

    $status = $entity->getStatus();
    $row['status'] = [
      'data' => [
        '#type' => 'html_tag',
        '#tag' => 'span',
        '#value' => ucfirst($status),
        '#attributes' => ['class' => ['bl-status-badge', 'bl-status-badge--' . $status]],
      ],
    ];

    $currency = $entity->get('currency')->value ?: 'RSD';
    $row['total'] = number_format($entity->getTotalAmount(), 2, '.', ',') . ' ' . $currency;

    return $row + parent::buildRow($entity);
  }

}
