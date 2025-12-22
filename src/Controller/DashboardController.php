<?php

namespace Drupal\business_ledger\Controller;

use Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException;
use Drupal\Component\Plugin\Exception\PluginNotFoundException;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Url;
use Symfony\Component\HttpFoundation\Request;

/**
 * Controller for the Business Ledger dashboard.
 */
class DashboardController extends ControllerBase {

  /**
   * Display the main dashboard.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request object.
   *
   * @return array
   *   A render array.
   */
  public function overview(Request $request): array {
    // Get period filter from query parameters.
    $period = $request->query->get('period', 'current_month');

    // Calculate a date range based on a period.
    $date_range = $this->getDateRange($period);

    // Get statistics.
    $stats = [
      'total_paid' => $this->getTotalPaid($date_range),
      'total_pending' => $this->getTotalPending($date_range),
      'total_overdue' => $this->getTotalOverdue($date_range),
      'total_expected' => $this->getTotalExpected($date_range),
      'invoice_count_paid' => $this->getInvoiceCount('paid', $date_range),
      'invoice_count_sent' => $this->getInvoiceCount('sent', $date_range),
      'invoice_count_overdue' => $this->getInvoiceCount('overdue', $date_range),
      'invoice_count_draft' => $this->getInvoiceCount('draft', $date_range),
      'client_count' => $this->getClientCount(),
      'recent_invoices' => $this->getRecentInvoices(5),
    ];

    // Get compliance data for Serbian regulations.
    $compliance = [
      'independence_test' => $this->getIndependenceTestData(),
      'tax_limits' => $this->getTaxLimitsData(),
    ];

    // Period selector options.
    $period_options = [
      'current_month' => $this->t('Current Month'),
      'last_month' => $this->t('Last Month'),
      'current_year' => $this->t('Current Year'),
      'last_year' => $this->t('Last Year'),
      'all_time' => $this->t('All Time'),
    ];

    return [
      '#theme' => 'business_ledger_dashboard',
      '#stats' => $stats,
      '#compliance' => $compliance,
      '#period' => $period,
      '#period_options' => $period_options,
      '#date_range' => $date_range,
      '#attached' => [
        'library' => [
          'business_ledger/dashboard',
        ],
      ],
    ];
  }

  /**
   * Get a date range based on a period.
   *
   * @param  string  $period
   *   The period identifier.
   *
   * @return array
   *   Array with 'start' and 'end' timestamps.
   */
  protected function getDateRange(string $period): array {
    $now = new DrupalDateTime('now');

    switch ($period) {
      case 'current_month':
        $start = new DrupalDateTime('first day of this month');
        $end = new DrupalDateTime('last day of this month');
        break;

      case 'last_month':
        $start = new DrupalDateTime('first day of last month');
        $end = new DrupalDateTime('last day of last month');
        break;

      case 'current_year':
        $start = new DrupalDateTime('first day of January this year');
        $end = new DrupalDateTime('last day of December this year');
        break;

      case 'last_year':
        $start = new DrupalDateTime('first day of January last year');
        $end = new DrupalDateTime('last day of December last year');
        break;

      case 'all_time':
      default:
        $start = NULL;
        $end = NULL;
        break;
    }

    return [
      'start' => $start?->format('Y-m-d'),
      'end' => $end?->format('Y-m-d'),
      'label' => $this->getDateRangeLabel($period, $start, $end),
    ];
  }

  /**
   * Get a human-readable label for the date range.
   *
   * @param  string  $period
   *   The period identifier.
   * @param  \Drupal\Core\Datetime\DrupalDateTime|null  $start
   *   Start date.
   * @param  \Drupal\Core\Datetime\DrupalDateTime|null  $end
   *   End date.
   *
   * @return string
   *   The label.
   */
  protected function getDateRangeLabel(string $period, ?DrupalDateTime $start, ?DrupalDateTime $end): string {
    if ($period === 'all_time') {
      return $this->t('All Time');
    }

    if ($start && $end) {
      return $this->t('@start to @end', [
        '@start' => $start->format('M d, Y'),
        '@end' => $end->format('M d, Y'),
      ]);
    }

    return '';
  }

  /**
   * Get total amount for paid invoices.
   *
   * @param array $date_range
   *   Date range array.
   *
   * @return array
   *   Array with 'rsd_total' and 'breakdown' by currency.
   */
  protected function getTotalPaid(array $date_range): array {
    try {
      $query = $this->entityTypeManager()
        ->getStorage('bl_invoice')
        ->getQuery()
        ->accessCheck(FALSE)
        ->condition('status', 'paid');

      if ($date_range['start'] && $date_range['end']) {
        $query->condition('payment_date', [$date_range['start'], $date_range['end']], 'BETWEEN');
      }

      $invoice_ids = $query->execute();

      return $this->calculateTotalWithBreakdown($invoice_ids);
    }
    catch (InvalidPluginDefinitionException|PluginNotFoundException $e) {
      $this->getLogger('business_ledger')->error('Failed to query paid invoices: @message', [
        '@message' => $e->getMessage(),
      ]);

      return [
        'rsd_total' => 0,
        'breakdown' => [],
      ];
    }
  }

  /**
   * Get total amount for pending invoices (sent status).
   *
   * @param array $date_range
   *   Date range array.
   *
   * @return array
   *   Array with 'rsd_total' and 'breakdown' by currency.
   */
  protected function getTotalPending(array $date_range): array {
    try {
      $query = $this->entityTypeManager()
        ->getStorage('bl_invoice')
        ->getQuery()
        ->accessCheck(FALSE)
        ->condition('status', 'sent');
    } catch (InvalidPluginDefinitionException|PluginNotFoundException $e) {
      $this->getLogger('business_ledger')->error('Failed to query pending invoices: @message', [$e->getMessage()]);
    }

    if ($date_range['start'] && $date_range['end']) {
      $query->condition('invoice_date', [$date_range['start'], $date_range['end']], 'BETWEEN');
    }

    $invoice_ids = $query->execute();

    return $this->calculateTotalWithBreakdown($invoice_ids);
  }

  /**
   * Get total amount for overdue invoices.
   *
   * @param array $date_range
   *   Date range array.
   *
   * @return array
   *   Array with 'rsd_total' and 'breakdown' by currency.
   */
  protected function getTotalOverdue(array $date_range): array {
    $query = $this->entityTypeManager()
      ->getStorage('bl_invoice')
      ->getQuery()
      ->accessCheck(FALSE)
      ->condition('status', 'overdue');

    if ($date_range['start'] && $date_range['end']) {
      $query->condition('invoice_date', [$date_range['start'], $date_range['end']], 'BETWEEN');
    }

    $invoice_ids = $query->execute();

    return $this->calculateTotalWithBreakdown($invoice_ids);
  }

  /**
   * Get total expected income (pending + overdue).
   *
   * @param array $date_range
   *   Date range array.
   *
   * @return array
   *   Array with 'rsd_total' and 'breakdown' by currency.
   */
  protected function getTotalExpected(array $date_range): array {
    $pending = $this->getTotalPending($date_range);
    $overdue = $this->getTotalOverdue($date_range);

    // Combine RSD totals.
    $rsd_total = $pending['rsd_total'] + $overdue['rsd_total'];

    // Merge currency breakdowns.
    $breakdown = [];
    foreach ([$pending['breakdown'], $overdue['breakdown']] as $curr_breakdown) {
      foreach ($curr_breakdown as $currency => $amount) {
        if (!isset($breakdown[$currency])) {
          $breakdown[$currency] = 0;
        }
        $breakdown[$currency] += $amount;
      }
    }

    return [
      'rsd_total' => $rsd_total,
      'breakdown' => $breakdown,
    ];
  }

  /**
   * Get count of invoices by status.
   *
   * @param string $status
   *   The invoice status.
   * @param array $date_range
   *   Date range array.
   *
   * @return int
   *   Invoice count.
   */
  protected function getInvoiceCount($status, array $date_range): int {
    $query = $this->entityTypeManager()
      ->getStorage('bl_invoice')
      ->getQuery()
      ->accessCheck(FALSE)
      ->condition('status', $status);

    if ($date_range['start'] && $date_range['end']) {
      $date_field = ($status === 'paid') ? 'payment_date' : 'invoice_date';
      $query->condition($date_field, [$date_range['start'], $date_range['end']], 'BETWEEN');
    }

    return $query->count()->execute();
  }

  /**
   * Get total client count.
   *
   * @return int
   *   Client count.
   */
  protected function getClientCount(): int {
    return $this->entityTypeManager()
      ->getStorage('bl_client')
      ->getQuery()
      ->accessCheck(FALSE)
      ->count()
      ->execute();
  }

  /**
   * Get recent invoices.
   *
   * @param int $limit
   *   Number of invoices to retrieve.
   *
   * @return array
   *   Array of invoice data.
   */
  protected function getRecentInvoices($limit = 5): array {
    $invoice_ids = $this->entityTypeManager()
      ->getStorage('bl_invoice')
      ->getQuery()
      ->accessCheck(FALSE)
      ->sort('created', 'DESC')
      ->range(0, $limit)
      ->execute();

    if (empty($invoice_ids)) {
      return [];
    }

    $invoices = $this->entityTypeManager()
      ->getStorage('bl_invoice')
      ->loadMultiple($invoice_ids);

    $recent = [];
    foreach ($invoices as $invoice) {
      $client = $invoice->get('client_id')->entity;
      $recent[] = [
        'id' => $invoice->id(),
        'number' => $invoice->getInvoiceNumber(),
        'client' => $client ? $client->label() : $this->t('N/A'),
        'date' => $invoice->get('invoice_date')->value,
        'status' => $invoice->getStatus(),
        'total' => $invoice->getTotalAmount(),
        'currency' => $invoice->get('currency')->value,
        'url' => Url::fromRoute('entity.bl_invoice.canonical', ['bl_invoice' => $invoice->id()]),
      ];
    }

    return $recent;
  }

  /**
   * Calculate total amount for a set of invoices.
   *
   * @param array $invoice_ids
   *   Array of invoice IDs.
   *
   * @return float
   *   Total amount.
   */
  protected function calculateTotalForInvoices(array $invoice_ids): float|int {
    if (empty($invoice_ids)) {
      return 0;
    }

    $invoices = $this->entityTypeManager()
      ->getStorage('bl_invoice')
      ->loadMultiple($invoice_ids);

    $total = 0;
    foreach ($invoices as $invoice) {
      $total += $invoice->getTotalAmount();
    }

    return $total;
  }

  /**
   * Calculate total with currency breakdown for a set of invoices.
   *
   * Returns RSD total and breakdown by original currency.
   *
   * @param array $invoice_ids
   *   Array of invoice IDs.
   *
   * @return array
   *   Array with 'rsd_total' and 'breakdown' by currency.
   */
  protected function calculateTotalWithBreakdown(array $invoice_ids): array {
    if (empty($invoice_ids)) {
      return [
        'rsd_total' => 0,
        'breakdown' => [],
      ];
    }

    $invoices = $this->entityTypeManager()
      ->getStorage('bl_invoice')
      ->loadMultiple($invoice_ids);

    $rsd_total = 0;
    $breakdown = [];

    foreach ($invoices as $invoice) {
      $currency = $invoice->get('currency')->value;
      $amount = $invoice->getTotalAmount();
      $rsd_equivalent = $invoice->get('rsd_equivalent')->value ?: 0;

      // Sum RSD equivalents for accurate total.
      $rsd_total += $rsd_equivalent;

      // Track original currency amounts for breakdown.
      if (!isset($breakdown[$currency])) {
        $breakdown[$currency] = 0;
      }
      $breakdown[$currency] += $amount;
    }

    return [
      'rsd_total' => $rsd_total,
      'breakdown' => $breakdown,
    ];
  }

  /**
   * Get independence test data (Test samostalnosti).
   *
   * Checks two key criteria:
   * 1. No single client should exceed 70% of yearly income
   * 2. No client engagement should exceed 130 days per year
   *
   * @return array
   *   Independence test data with warnings and suggestions.
   */
  protected function getIndependenceTestData(): array {
    $current_year = date('Y');
    $year_start = $current_year . '-01-01';
    $year_end = $current_year . '-12-31';

    // Get all non-draft invoices for current year (sent, paid, overdue, cancelled).
    $query = $this->entityTypeManager()
      ->getStorage('bl_invoice')
      ->getQuery()
      ->accessCheck(FALSE)
      ->condition('status', 'draft', '<>')
      ->condition('invoice_date', [$year_start, $year_end], 'BETWEEN');

    $invoice_ids = $query->execute();

    if (empty($invoice_ids)) {
      return [
        'status' => 'no_data',
        'message' => $this->t('No issued invoices for current year.'),
        'clients' => [],
      ];
    }

    $invoices = $this->entityTypeManager()
      ->getStorage('bl_invoice')
      ->loadMultiple($invoice_ids);

    // Calculate per-client data.
    $client_data = [];
    $total_income = 0;

    foreach ($invoices as $invoice) {
      $client_id = $invoice->get('client_id')->target_id;
      // Use RSD equivalent for all calculations.
      $amount = $invoice->get('rsd_equivalent')->value ?: 0;
      $invoice_date = $invoice->get('invoice_date')->value;

      if (!isset($client_data[$client_id])) {
        $client = $invoice->get('client_id')->entity;
        $client_data[$client_id] = [
          'name' => $client ? $client->label() : $this->t('Unknown'),
          'total' => 0,
          'invoice_dates' => [],
          'url' => $client ? Url::fromRoute('entity.bl_client.canonical', ['bl_client' => $client_id]) : NULL,
        ];
      }

      $client_data[$client_id]['total'] += $amount;
      $client_data[$client_id]['invoice_dates'][] = $invoice_date;
      $total_income += $amount;
    }

    // Calculate percentages and engagement days.
    $at_risk_clients = [];
    $warnings = [];

    foreach ($client_data as $client_id => &$data) {
      $data['percentage'] = $total_income > 0 ? ($data['total'] / $total_income) * 100 : 0;

      // Estimate engagement days (count unique invoice dates as approximation).
      $unique_dates = array_unique($data['invoice_dates']);
      $data['engagement_days'] = count($unique_dates);

      // Check thresholds.
      $data['exceeds_income_threshold'] = $data['percentage'] > 70;
      $data['exceeds_days_threshold'] = $data['engagement_days'] > 130;

      if ($data['exceeds_income_threshold'] || $data['exceeds_days_threshold']) {
        $at_risk_clients[$client_id] = $data;

        if ($data['exceeds_income_threshold']) {
          $warnings[] = $this->t('@client represents @percent% of your yearly income (threshold: 70%)', [
            '@client' => $data['name'],
            '@percent' => number_format($data['percentage'], 1),
          ]);
        }

        if ($data['exceeds_days_threshold']) {
          $warnings[] = $this->t('@client has @days invoice dates this year (threshold: 130 days)', [
            '@client' => $data['name'],
            '@days' => $data['engagement_days'],
          ]);
        }
      }
    }

    // Generate suggestions.
    $suggestions = [];
    foreach ($at_risk_clients as $client_id => $data) {
      if ($data['exceeds_income_threshold']) {
        $target_amount = $total_income * 0.69; // Target 69% to be safe.
        $excess = $data['total'] - $target_amount;
        $needed_other_income = $excess / 0.69;

        $suggestions[] = [
          'type' => 'income',
          'client' => $data['name'],
          'message' => $this->t('To stay under 70% threshold with @client, you need to earn approximately @amount RSD more from other clients this year.', [
            '@client' => $data['name'],
            '@amount' => number_format($needed_other_income, 2, '.', ','),
          ]),
        ];
      }
    }

    $status = empty($at_risk_clients) ? 'compliant' : 'warning';

    return [
      'status' => $status,
      'total_income' => $total_income,
      'client_data' => $client_data,
      'at_risk_clients' => $at_risk_clients,
      'warnings' => $warnings,
      'suggestions' => $suggestions,
    ];
  }

  /**
   * Get tax limits tracking data.
   *
   * Tracks two important thresholds:
   * 1. Pausal taxing limit: 6,000,000 RSD per calendar year
   * 2. VAT registration: 8,000,000 RSD in last 365 days (Serbian clients)
   *
   * @return array
   *   Tax limits data with warnings.
   */
  protected function getTaxLimitsData(): array {
    // 1. Pausal taxing limit - current calendar year.
    // Track ALL issued invoices (excluding drafts), based on invoice date.
    $current_year = date('Y');
    $year_start = $current_year . '-01-01';
    $year_end = $current_year . '-12-31';

    $query = $this->entityTypeManager()
      ->getStorage('bl_invoice')
      ->getQuery()
      ->accessCheck(FALSE)
      ->condition('status', 'draft', '<>')
      ->condition('invoice_date', [$year_start, $year_end], 'BETWEEN');

    $year_invoice_ids = $query->execute();
    $yearly_total = $this->calculateRsdTotalForInvoices($year_invoice_ids);

    $pausal_limit = 6000000;
    $pausal_percentage = ($yearly_total / $pausal_limit) * 100;
    $pausal_remaining = $pausal_limit - $yearly_total;

    // 2. VAT threshold - last 365 days from Serbian clients.
    // Track ALL issued invoices (excluding drafts), based on invoice date.
    $date_365_ago = date('Y-m-d', strtotime('-365 days'));
    $today = date('Y-m-d');

    // Get Serbian client IDs.
    $serbian_client_ids = $this->entityTypeManager()
      ->getStorage('bl_client')
      ->getQuery()
      ->accessCheck(FALSE)
      ->condition('country', 'Serbia')
      ->execute();

    $vat_total = 0;
    if (!empty($serbian_client_ids)) {
      $query = $this->entityTypeManager()
        ->getStorage('bl_invoice')
        ->getQuery()
        ->accessCheck(FALSE)
        ->condition('status', 'draft', '<>')
        ->condition('client_id', $serbian_client_ids, 'IN')
        ->condition('invoice_date', [$date_365_ago, $today], 'BETWEEN');

      $vat_invoice_ids = $query->execute();
      $vat_total = $this->calculateRsdTotalForInvoices($vat_invoice_ids);
    }

    $vat_limit = 8000000;
    $vat_percentage = ($vat_total / $vat_limit) * 100;
    $vat_remaining = $vat_limit - $vat_total;

    // Generate warnings.
    $warnings = [];

    if ($pausal_percentage >= 90) {
      $warnings[] = [
        'type' => 'critical',
        'threshold' => 'pausal',
        'message' => $this->t('You have reached @percent% of the pausal taxing limit!', [
          '@percent' => number_format($pausal_percentage, 1),
        ]),
      ];
    }
    elseif ($pausal_percentage >= 75) {
      $warnings[] = [
        'type' => 'warning',
        'threshold' => 'pausal',
        'message' => $this->t('You have used @percent% of the pausal taxing limit.', [
          '@percent' => number_format($pausal_percentage, 1),
        ]),
      ];
    }

    if ($vat_percentage >= 90) {
      $warnings[] = [
        'type' => 'critical',
        'threshold' => 'vat',
        'message' => $this->t('You have reached @percent% of the VAT registration threshold!', [
          '@percent' => number_format($vat_percentage, 1),
        ]),
      ];
    }
    elseif ($vat_percentage >= 75) {
      $warnings[] = [
        'type' => 'warning',
        'threshold' => 'vat',
        'message' => $this->t('You have used @percent% of the VAT registration threshold.', [
          '@percent' => number_format($vat_percentage, 1),
        ]),
      ];
    }

    return [
      'pausal' => [
        'limit' => $pausal_limit,
        'current' => $yearly_total,
        'percentage' => $pausal_percentage,
        'remaining' => $pausal_remaining,
        'period' => $this->t('Current Year (@year)', ['@year' => date('Y')]),
      ],
      'vat' => [
        'limit' => $vat_limit,
        'current' => $vat_total,
        'percentage' => $vat_percentage,
        'remaining' => $vat_remaining,
        'period' => $this->t('Last 365 Days (Serbian clients only)'),
      ],
      'warnings' => $warnings,
    ];
  }

  /**
   * Calculate total RSD equivalent for a set of invoices.
   *
   * @param array $invoice_ids
   *   Array of invoice IDs.
   *
   * @return float
   *   Total RSD amount.
   */
  protected function calculateRsdTotalForInvoices(array $invoice_ids): float|int {
    if (empty($invoice_ids)) {
      return 0;
    }

    $invoices = $this->entityTypeManager()
      ->getStorage('bl_invoice')
      ->loadMultiple($invoice_ids);

    $total = 0;
    foreach ($invoices as $invoice) {
      $total += $invoice->get('rsd_equivalent')->value ?: 0;
    }

    return $total;
  }

}
