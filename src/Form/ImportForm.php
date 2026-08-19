<?php

declare(strict_types=1);

namespace Drupal\business_ledger\Form;

use Drupal\business_ledger\Service\SyncService;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\file\Entity\File;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Imports Business Ledger content from a JSON file (preview then confirm).
 */
class ImportForm extends FormBase {

  public function __construct(protected SyncService $sync) {}

  public static function create(ContainerInterface $container): static {
    return new static($container->get('business_ledger.sync'));
  }

  public function getFormId(): string {
    return 'business_ledger_import_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    // Step 2: preview available -> show summary + confirm.
    if ($form_state->get('parsed') !== NULL) {
      return $this->buildConfirmStep($form, $form_state);
    }

    // Step 1: upload.
    $form['import_file'] = [
      '#type' => 'managed_file',
      '#title' => $this->t('JSON file'),
      // Drupal 10.2+/11 constraint-plugin validator format.
      '#upload_validators' => ['FileExtension' => ['extensions' => 'json']],
      '#upload_location' => 'temporary://',
      '#required' => TRUE,
    ];
    $form['types'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Data to import'),
      '#options' => [
        'clients' => $this->t('Clients'),
        'invoices' => $this->t('Invoices (with line items)'),
      ],
      '#default_value' => ['clients', 'invoices'],
      '#required' => TRUE,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['preview'] = [
      '#type' => 'submit',
      '#value' => $this->t('Preview import'),
      '#submit' => ['::previewSubmit'],
    ];
    return $form;
  }

  /**
   * Build the confirmation step showing the dry-run summary.
   */
  protected function buildConfirmStep(array $form, FormStateInterface $form_state): array {
    /** @var \Drupal\business_ledger\Service\SyncResult $result */
    $result = $form_state->get('preview');

    $form['summary'] = [
      '#theme' => 'item_list',
      '#title' => $this->t('This import will:'),
      '#items' => [
        $this->t('Clients: @new new, @upd updated', [
          '@new' => $result->clientsCreated,
          '@upd' => $result->clientsUpdated,
        ]),
        $this->t('Invoices: @new new, @upd updated', [
          '@new' => $result->invoicesCreated,
          '@upd' => $result->invoicesUpdated,
        ]),
        $this->t('Skipped: @count', ['@count' => count($result->skipped)]),
      ],
    ];

    if ($result->skipped) {
      $items = [];
      foreach ($result->skipped as $skip) {
        $items[] = $this->t('@type @id — @reason', [
          '@type' => $skip['type'],
          '@id' => $skip['identifier'],
          '@reason' => $skip['reason'],
        ]);
      }
      $form['skipped'] = [
        '#theme' => 'item_list',
        '#title' => $this->t('Skipped records'),
        '#items' => $items,
      ];
    }

    if ($result->errors) {
      $errorItems = [];
      foreach ($result->errors as $error) {
        $errorItems[] = $this->t('@type @id — @reason', [
          '@type' => $error['type'],
          '@id' => $error['identifier'],
          '@reason' => $error['reason'],
        ]);
      }
      $form['errors'] = [
        '#theme' => 'item_list',
        '#title' => $this->t('Errors (these records will be skipped)'),
        '#items' => $errorItems,
      ];
    }

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['confirm'] = [
      '#type' => 'submit',
      '#value' => $this->t('Confirm import'),
      '#submit' => ['::confirmSubmit'],
      '#button_type' => 'primary',
    ];
    $form['actions']['cancel'] = [
      '#type' => 'submit',
      '#value' => $this->t('Cancel'),
      '#submit' => ['::cancelSubmit'],
      '#limit_validation_errors' => [],
    ];
    return $form;
  }

  /**
   * Read + validate the uploaded file, run a dry-run, show the preview.
   */
  public function previewSubmit(array &$form, FormStateInterface $form_state): void {
    $fids = $form_state->getValue('import_file');
    $file = $fids ? File::load(reset($fids)) : NULL;
    if (!$file) {
      $this->messenger()->addError($this->t('Could not read the uploaded file.'));
      return;
    }

    $contents = file_get_contents($file->getFileUri());
    $data = json_decode($contents, TRUE);

    if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
      $this->messenger()->addError($this->t('The file is not valid JSON.'));
      return;
    }
    if (($data['format'] ?? NULL) !== 'business_ledger_sync' || (int) ($data['version'] ?? 0) !== 1) {
      $this->messenger()->addError($this->t('Unrecognised file format or version.'));
      return;
    }

    $types = array_values(array_filter($form_state->getValue('types')));
    $result = $this->sync->import($data, TRUE, $types);

    $form_state->set('parsed', $data);
    $form_state->set('types', $types);
    $form_state->set('preview', $result);
    $form_state->setRebuild(TRUE);
  }

  /**
   * Perform the real import.
   */
  public function confirmSubmit(array &$form, FormStateInterface $form_state): void {
    $data = $form_state->get('parsed');
    $types = $form_state->get('types');
    $result = $this->sync->import($data, FALSE, $types);

    $this->messenger()->addStatus($this->t('Import complete. Clients: @c1 new / @c2 updated. Invoices: @i1 new / @i2 updated. Skipped: @s.', [
      '@c1' => $result->clientsCreated,
      '@c2' => $result->clientsUpdated,
      '@i1' => $result->invoicesCreated,
      '@i2' => $result->invoicesUpdated,
      '@s' => count($result->skipped),
    ]));
    foreach ($result->errors as $error) {
      $this->messenger()->addError($this->t('@type @id failed: @reason', [
        '@type' => $error['type'],
        '@id' => $error['identifier'],
        '@reason' => $error['reason'],
      ]));
    }

    $form_state->set('parsed', NULL);
    $form_state->setRebuild(FALSE);
  }

  /**
   * Discard the preview and return to the upload step.
   */
  public function cancelSubmit(array &$form, FormStateInterface $form_state): void {
    $form_state->set('parsed', NULL);
    $form_state->setRebuild(TRUE);
  }

  /**
   * Required by FormBase; per-step handlers do the work.
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {}

}
