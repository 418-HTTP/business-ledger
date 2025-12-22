<?php

namespace Drupal\business_ledger\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Controller for KPO Book (KPO knjiga - Tax Inspection Book).
 */
class KpoBookController extends ControllerBase {

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The request stack.
   *
   * @var \Symfony\Component\HttpFoundation\RequestStack
   */
  protected $requestStack;

  /**
   * Constructs a KpoBookController.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   * @param \Symfony\Component\HttpFoundation\RequestStack $request_stack
   *   The request stack.
   */
  public function __construct(EntityTypeManagerInterface $entity_type_manager, RequestStack $request_stack) {
    $this->entityTypeManager = $entity_type_manager;
    $this->requestStack = $request_stack;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('request_stack')
    );
  }

  /**
   * Displays the KPO Book (tax inspection book).
   *
   * @return array
   *   A render array for the KPO Book page.
   */
  public function overview() {
    $request = $this->requestStack->getCurrentRequest();
    $year = $request->query->get('year');

    // Default to current year if not specified.
    if (!$year || !is_numeric($year)) {
      $year = date('Y');
    }

    // Get all invoices for the selected year.
    $invoice_storage = $this->entityTypeManager->getStorage('bl_invoice');

    $start_date = $year . '-01-01';
    $end_date = $year . '-12-31';

    $query = $invoice_storage->getQuery()
      ->accessCheck(TRUE)
      ->condition('invoice_date', $start_date, '>=')
      ->condition('invoice_date', $end_date, '<=')
      ->sort('invoice_date', 'ASC')
      ->sort('invoice_number', 'ASC');

    $invoice_ids = $query->execute();
    $invoices = $invoice_storage->loadMultiple($invoice_ids);

    // Build the invoice rows.
    $rows = [];
    $row_number = 1;
    $total_services = 0;

    foreach ($invoices as $invoice) {
      $invoice_date = $invoice->get('invoice_date')->value;
      $invoice_number = $invoice->get('invoice_number')->value;

      // Column 4: Income from services (in RSD).
      $amount_rsd = $invoice->get('rsd_equivalent')->value ?: 0;

      // Column 3: Income from products (always 0 for service-based business).
      $products = 0;

      // Column 5: Total (sum of columns 3 and 4).
      $total = $products + $amount_rsd;

      $total_services += $amount_rsd;

      $rows[] = [
        'number' => $row_number++,
        'date' => $invoice_date,
        'invoice_number' => $invoice_number,
        'products' => $products,
        'services' => $amount_rsd,
        'total' => $total,
        'invoice_id' => $invoice->id(),
      ];
    }

    // Generate year options for the filter (last 5 years + next 2 years).
    $current_year = date('Y');
    $year_options = [];
    for ($y = $current_year - 5; $y <= $current_year + 2; $y++) {
      $year_options[$y] = $y;
    }

    $build = [
      '#theme' => 'business_ledger_kpo_book',
      '#rows' => $rows,
      '#year' => $year,
      '#year_options' => $year_options,
      '#total_services' => $total_services,
      '#total_products' => 0,
      '#grand_total' => $total_services,
      '#attached' => [
        'library' => [
          'business_ledger/kpo-book',
        ],
      ],
    ];

    return $build;
  }

}
