<?php

declare(strict_types=1);

namespace Drupal\business_ledger\Form;

use Drupal\business_ledger\Service\SyncService;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exports Business Ledger content as a JSON download.
 */
class ExportForm extends FormBase {

  public function __construct(protected SyncService $sync) {}

  public static function create(ContainerInterface $container): static {
    return new static($container->get('business_ledger.sync'));
  }

  public function getFormId(): string {
    return 'business_ledger_export_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['types'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Data to export'),
      '#options' => [
        'clients' => $this->t('Clients'),
        'invoices' => $this->t('Invoices (with line items)'),
      ],
      '#default_value' => ['clients', 'invoices'],
      '#required' => TRUE,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Download JSON'),
    ];
    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $types = array_values(array_filter($form_state->getValue('types')));
    $data = $this->sync->export($types);
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($json === FALSE) {
      $this->messenger()->addError($this->t('Failed to encode export data.'));
      return;
    }

    $filename = 'business-ledger-export-' . gmdate('Ymd') . '.json';
    $response = new Response($json);
    $response->headers->set('Content-Type', 'application/json');
    $response->headers->set('Content-Disposition', 'attachment; filename="' . $filename . '"');
    $form_state->setResponse($response);
  }

}
