<?php

namespace Drupal\business_ledger\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\business_ledger\Entity\Invoice;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\Core\Mail\MailManagerInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\business_ledger\Service\InvoicePdfService;

/**
 * Controller for sending invoices via email.
 */
class InvoiceEmailController extends ControllerBase {

  /**
   * The mail manager.
   *
   * @var \Drupal\Core\Mail\MailManagerInterface
   */
  protected $mailManager;

  /**
   * The language manager.
   *
   * @var \Drupal\Core\Language\LanguageManagerInterface
   */
  protected $languageManager;

  /**
   * The invoice PDF service.
   *
   * @var \Drupal\business_ledger\Service\InvoicePdfService
   */
  protected $pdfService;

  /**
   * Constructs an InvoiceEmailController.
   *
   * @param \Drupal\Core\Mail\MailManagerInterface $mail_manager
   *   The mail manager.
   * @param \Drupal\Core\Language\LanguageManagerInterface $language_manager
   *   The language manager.
   * @param \Drupal\business_ledger\Service\InvoicePdfService $pdf_service
   *   The PDF service.
   */
  public function __construct(MailManagerInterface $mail_manager, LanguageManagerInterface $language_manager, InvoicePdfService $pdf_service) {
    $this->mailManager = $mail_manager;
    $this->languageManager = $language_manager;
    $this->pdfService = $pdf_service;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('plugin.manager.mail'),
      $container->get('language_manager'),
      $container->get('business_ledger.invoice_pdf')
    );
  }

  /**
   * Sends an invoice to the client via email.
   *
   * @param \Drupal\business_ledger\Entity\Invoice $bl_invoice
   *   The invoice entity.
   *
   * @return \Symfony\Component\HttpFoundation\RedirectResponse
   *   A redirect response back to the invoice page.
   */
  public function sendToClient(Invoice $bl_invoice) {
    // Get the client.
    $client = $bl_invoice->get('client_id')->entity;

    if (!$client) {
      $this->messenger()->addError($this->t('Cannot send invoice: No client associated with this invoice.'));
      return new RedirectResponse(Url::fromRoute('entity.bl_invoice.canonical', ['bl_invoice' => $bl_invoice->id()])->toString());
    }

    // Get the invoicing email or fall back to main email.
    $to_email = $client->get('invoicing_email')->value ?: $client->get('email')->value;

    if (empty($to_email)) {
      $this->messenger()->addError($this->t('Cannot send invoice: Client has no email address.'));
      return new RedirectResponse(Url::fromRoute('entity.bl_invoice.canonical', ['bl_invoice' => $bl_invoice->id()])->toString());
    }

    // Generate PDF and save to temp file.
    $pdf_filepath = $this->pdfService->savePdfToTemp($bl_invoice);

    if (!$pdf_filepath) {
      $this->messenger()->addError($this->t('Failed to generate PDF. Please try again.'));
      return new RedirectResponse(Url::fromRoute('entity.bl_invoice.canonical', ['bl_invoice' => $bl_invoice->id()])->toString());
    }

    // Prepare email parameters with PDF attachment.
    $params = [
      'invoice' => $bl_invoice,
      'client' => $client,
      'pdf_filepath' => $pdf_filepath,
    ];

    $langcode = $this->languageManager->getDefaultLanguage()->getId();
    $site_config = $this->config('system.site');
    $site_mail = $site_config->get('mail') ?: ini_get('sendmail_from');

    // Send the email.
    $result = $this->mailManager->mail(
      'business_ledger',
      'invoice_notification',
      $to_email,
      $langcode,
      $params,
      $site_mail,
      TRUE
    );

    // Clean up temporary PDF file.
    if (file_exists($pdf_filepath)) {
      @unlink($pdf_filepath);
    }

    if ($result['result'] === TRUE) {
      // Update invoice status to 'sent'.
      $bl_invoice->setStatus('sent');
      $bl_invoice->save();

      $this->messenger()->addStatus($this->t('Invoice @number has been sent to @email with PDF attachment.', [
        '@number' => $bl_invoice->label(),
        '@email' => $to_email,
      ]));
    }
    else {
      $this->messenger()->addError($this->t('Failed to send invoice. Please try again or contact the site administrator.'));
    }

    // Redirect back to the invoice.
    return new RedirectResponse(Url::fromRoute('entity.bl_invoice.canonical', ['bl_invoice' => $bl_invoice->id()])->toString());
  }

}
