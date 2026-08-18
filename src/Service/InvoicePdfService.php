<?php

namespace Drupal\business_ledger\Service;

use Drupal\business_ledger\Entity\Invoice;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Theme\ThemeManagerInterface;
use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Service for generating PDF invoices.
 */
class InvoicePdfService {

  /**
   * The renderer service.
   *
   * @var \Drupal\Core\Render\RendererInterface
   */
  protected $renderer;

  /**
   * The theme manager.
   *
   * @var \Drupal\Core\Theme\ThemeManagerInterface
   */
  protected $themeManager;

  /**
   * The config factory.
   *
   * @var \Drupal\Core\Config\ConfigFactoryInterface
   */
  protected $configFactory;

  /**
   * Constructs an InvoicePdfService.
   *
   * @param \Drupal\Core\Render\RendererInterface $renderer
   *   The renderer service.
   * @param \Drupal\Core\Theme\ThemeManagerInterface $theme_manager
   *   The theme manager.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The config factory.
   */
  public function __construct(RendererInterface $renderer, ThemeManagerInterface $theme_manager, ConfigFactoryInterface $config_factory) {
    $this->renderer = $renderer;
    $this->themeManager = $theme_manager;
    $this->configFactory = $config_factory;
  }

  /**
   * Generates a PDF for an invoice.
   *
   * @param \Drupal\business_ledger\Entity\Invoice $invoice
   *   The invoice entity.
   *
   * @return string
   *   The PDF content as a string.
   */
  public function generatePdf(Invoice $invoice) {
    // Get company settings.
    $config = $this->configFactory->get('business_ledger.settings');

    // Load line items for the invoice.
    $line_items = [];
    if (!$invoice->isNew()) {
      $line_item_storage = \Drupal::entityTypeManager()->getStorage('bl_line_item');
      $line_item_ids = $line_item_storage->getQuery()
        ->accessCheck(TRUE)
        ->condition('invoice_id', $invoice->id())
        ->execute();
      $line_items = $line_item_storage->loadMultiple($line_item_ids);
    }

    // Prepare variables for the template.
    $variables = [
      'invoice' => $invoice,
      'company' => [
        'name' => $config->get('company_name'),
        'address' => $config->get('company_address'),
        'city' => $config->get('company_city'),
        'postal_code' => $config->get('company_postal_code'),
        'country' => $config->get('company_country'),
        'tax_id' => $config->get('company_tax_id'),
        'registration_number' => $config->get('company_registration_number'),
        'bank_account' => $config->get('company_bank_account'),
        'eur_intermediary_bank' => $config->get('company_eur_intermediary_bank'),
        'eur_intermediary_swift' => $config->get('company_eur_intermediary_swift'),
        'eur_bank' => $config->get('company_eur_bank'),
        'eur_swift' => $config->get('company_eur_swift'),
        'eur_iban' => $config->get('company_eur_iban'),
        'email' => $config->get('company_email'),
        'phone' => $config->get('company_phone'),
        'website' => $config->get('company_website'),
      ],
      'footer_text' => $config->get('invoice_footer_text'),
      'line_items' => $line_items,
    ];

    // Render the template.
    $build = [
      '#theme' => 'business_ledger_invoice_pdf',
      '#invoice' => $invoice,
      '#company' => $variables['company'],
      '#footer_text' => $variables['footer_text'],
      '#line_items' => $line_items,
    ];

    $html = $this->renderer->renderPlain($build);

    // Configure Dompdf.
    $options = new Options();
    $options->set('isHtml5ParserEnabled', TRUE);
    $options->set('isRemoteEnabled', TRUE);
    $options->set('defaultFont', 'DejaVu Sans');
    $options->set('isFontSubsettingEnabled', TRUE);

    // Create Dompdf instance.
    $dompdf = new Dompdf($options);
    $dompdf->loadHtml($html);
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();

    return $dompdf->output();
  }

  /**
   * Saves a PDF to a temporary file.
   *
   * @param \Drupal\business_ledger\Entity\Invoice $invoice
   *   The invoice entity.
   *
   * @return string|false
   *   The temporary file path or FALSE on failure.
   */
  public function savePdfToTemp(Invoice $invoice) {
    $pdf_content = $this->generatePdf($invoice);

    $temp_dir = \Drupal::service('file_system')->getTempDirectory();

    // Sanitize invoice number for use in filename (replace slashes and invalid chars).
    $invoice_number = $invoice->get('invoice_number')->value;
    $safe_invoice_number = preg_replace('/[^a-zA-Z0-9_-]/', '_', $invoice_number);

    $filename = 'invoice-' . $safe_invoice_number . '-' . time() . '.pdf';
    $filepath = $temp_dir . '/' . $filename;

    if (file_put_contents($filepath, $pdf_content)) {
      return $filepath;
    }

    return FALSE;
  }

}
