<?php

declare(strict_types=1);

namespace Drupal\business_ledger\Service;

use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Session\AccountProxyInterface;

/**
 * Exports and imports Business Ledger content (clients, invoices, line items).
 */
class SyncService {

  /**
   * Business fields copied verbatim for each entity type.
   *
   * Author (user_id), numeric id, and uuid are handled specially.
   */
  protected const CLIENT_FIELDS = [
    'name', 'email', 'invoicing_email', 'address', 'city', 'postal_code',
    'country', 'phone', 'tax_id', 'registration_number', 'notes', 'status',
  ];

  protected const INVOICE_FIELDS = [
    'invoice_number', 'invoice_date', 'due_date', 'status', 'currency',
    'apply_vat', 'place_of_issue', 'payment_date', 'period_start', 'period_end',
    'payment_method', 'notes', 'rsd_equivalent', 'exchange_rate', 'published',
  ];

  protected const LINE_ITEM_FIELDS = [
    'description', 'quantity', 'unit_price', 'weight',
  ];

  /**
   * Fields that must be cast to bool on export.
   */
  protected const CLIENT_BOOLEAN_FIELDS = ['status'];
  protected const INVOICE_BOOLEAN_FIELDS = ['apply_vat', 'published'];

  protected LoggerChannelInterface $logger;

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected EntityRepositoryInterface $entityRepository,
    protected AccountProxyInterface $currentUser,
    LoggerChannelFactoryInterface $loggerFactory,
  ) {
    $this->logger = $loggerFactory->get('business_ledger');
  }

  /**
   * Build the export data structure for the selected types.
   *
   * @param string[] $types
   *   Subset of ['clients', 'invoices'].
   *
   * @return array
   *   JSON-encodable export structure.
   */
  public function export(array $types): array {
    $data = [
      'format' => 'business_ledger_sync',
      'version' => 1,
      'exported' => gmdate('c'),
    ];

    if (in_array('clients', $types, TRUE)) {
      $data['clients'] = $this->exportClients();
    }
    if (in_array('invoices', $types, TRUE)) {
      $data['invoices'] = $this->exportInvoices();
    }

    return $data;
  }

  /**
   * @return array<int, array<string, mixed>>
   */
  protected function exportClients(): array {
    $out = [];
    $storage = $this->entityTypeManager->getStorage('bl_client');
    foreach ($storage->loadMultiple() as $client) {
      $row = ['uuid' => $client->uuid()];
      foreach (self::CLIENT_FIELDS as $field) {
        $row[$field] = $this->readScalar($client, $field, self::CLIENT_BOOLEAN_FIELDS);
      }
      $row['created'] = (int) $client->get('created')->value;
      $row['changed'] = (int) $client->get('changed')->value;
      $out[] = $row;
    }
    return $out;
  }

  /**
   * @return array<int, array<string, mixed>>
   */
  protected function exportInvoices(): array {
    $out = [];
    $storage = $this->entityTypeManager->getStorage('bl_invoice');
    $itemStorage = $this->entityTypeManager->getStorage('bl_line_item');

    foreach ($storage->loadMultiple() as $invoice) {
      $row = ['uuid' => $invoice->uuid()];
      foreach (self::INVOICE_FIELDS as $field) {
        $row[$field] = $this->readScalar($invoice, $field, self::INVOICE_BOOLEAN_FIELDS);
      }
      $row['client'] = $this->referenceClient($invoice);
      $row['created'] = (int) $invoice->get('created')->value;
      $row['changed'] = (int) $invoice->get('changed')->value;

      $items = $itemStorage->loadByProperties(['invoice_id' => $invoice->id()]);
      $lineItems = [];
      foreach ($items as $item) {
        $itemRow = ['uuid' => $item->uuid()];
        foreach (self::LINE_ITEM_FIELDS as $field) {
          $itemRow[$field] = $this->readScalar($item, $field, []);
        }
        $lineItems[] = $itemRow;
      }
      // Keep a stable order by weight.
      usort($lineItems, fn($a, $b) => (int) $a['weight'] <=> (int) $b['weight']);
      $row['line_items'] = $lineItems;

      $out[] = $row;
    }
    return $out;
  }

  /**
   * Read a single field as a scalar, casting booleans.
   */
  protected function readScalar($entity, string $field, array $boolean_fields): mixed {
    $value = $entity->get($field)->value;
    if (in_array($field, $boolean_fields, TRUE)) {
      return (bool) $value;
    }
    return $value;
  }

  /**
   * Build the natural-key reference to an invoice's client.
   *
   * @return array{uuid: ?string, tax_id: ?string, name: ?string}
   */
  protected function referenceClient($invoice): array {
    $client = $invoice->get('client_id')->entity;
    if ($client === NULL) {
      return ['uuid' => NULL, 'tax_id' => NULL, 'name' => NULL];
    }
    return [
      'uuid' => $client->uuid(),
      'tax_id' => $client->get('tax_id')->value,
      'name' => $client->get('name')->value,
    ];
  }

  /**
   * Import (or, when $dry_run, simulate) the given data.
   *
   * @param array $data
   *   Decoded export structure.
   * @param bool $dry_run
   *   When TRUE, no entities are written; the result only tallies what would
   *   happen.
   * @param string[] $types
   *   Subset of ['clients', 'invoices'] to import.
   */
  public function import(array $data, bool $dry_run, array $types): SyncResult {
    $result = new SyncResult();
    // Map of file-UUID => created/loaded client entity for reference resolution.
    $clientsByUuid = [];

    if (in_array('clients', $types, TRUE)) {
      foreach ($data['clients'] ?? [] as $row) {
        if (!is_array($row)) {
          $result->error('client', '?', 'malformed row (expected an object)');
          continue;
        }
        try {
          $client = $this->importClient($row, $dry_run, $result);
          if ($client !== NULL && !empty($row['uuid'])) {
            $clientsByUuid[$row['uuid']] = $client;
          }
        }
        catch (\Throwable $e) {
          $this->logger->error('Client import failed: @msg', ['@msg' => $e->getMessage()]);
          $result->error('client', $row['name'] ?? ($row['uuid'] ?? '?'), $e->getMessage());
        }
      }
    }

    if (in_array('invoices', $types, TRUE)) {
      foreach ($data['invoices'] ?? [] as $row) {
        if (!is_array($row)) {
          $result->error('invoice', '?', 'malformed row (expected an object)');
          continue;
        }
        try {
          $this->importInvoice($row, $dry_run, $result, $clientsByUuid);
        }
        catch (\Throwable $e) {
          $this->logger->error('Invoice import failed: @msg', ['@msg' => $e->getMessage()]);
          $result->error('invoice', $row['invoice_number'] ?? ($row['uuid'] ?? '?'), $e->getMessage());
        }
      }
    }

    return $result;
  }

  /**
   * Create or update one client. Returns the entity (unsaved copy in dry-run).
   */
  protected function importClient(array $row, bool $dry_run, SyncResult $result) {
    $storage = $this->entityTypeManager->getStorage('bl_client');
    $existing = $this->findClient($row);

    if ($existing !== NULL) {
      $this->applyFields($existing, $row, self::CLIENT_FIELDS);
      $this->applyMeta($existing, $row);
      if (!$dry_run) {
        $existing->save();
      }
      $result->clientsUpdated++;
      return $existing;
    }

    $values = ['uuid' => $row['uuid'] ?? NULL];
    $client = $storage->create(array_filter($values, fn($v) => $v !== NULL));
    $this->applyFields($client, $row, self::CLIENT_FIELDS);
    $this->applyMeta($client, $row);
    if (!$dry_run) {
      $client->save();
    }
    $result->clientsCreated++;
    return $client;
  }

  /**
   * Create or update one invoice and replace its line items.
   */
  protected function importInvoice(array $row, bool $dry_run, SyncResult $result, array $clientsByUuid): void {
    $storage = $this->entityTypeManager->getStorage('bl_invoice');

    $client = $this->resolveClient($row['client'] ?? [], $clientsByUuid);
    if ($client === NULL) {
      $result->skip('invoice', $row['invoice_number'] ?? ($row['uuid'] ?? '?'), 'client not found');
      return;
    }

    $existing = $this->findInvoice($row);
    if ($existing !== NULL) {
      $invoice = $existing;
      $result->invoicesUpdated++;
    }
    else {
      $values = ['uuid' => $row['uuid'] ?? NULL];
      $invoice = $storage->create(array_filter($values, fn($v) => $v !== NULL));
      $result->invoicesCreated++;
    }

    $this->applyFields($invoice, $row, self::INVOICE_FIELDS);
    $invoice->set('client_id', $client->id());
    $this->applyMeta($invoice, $row);

    if (!$dry_run) {
      // Preserve the exported RSD equivalent / exchange rate verbatim and avoid
      // the FX API + new-invoice zeroing (see Invoice::preSave()).
      $invoice->setSyncing(TRUE);
      $invoice->save();
      $this->replaceLineItems($invoice, $row['line_items'] ?? []);
    }
  }

  /**
   * Copy the listed scalar fields from a data row onto an entity.
   */
  protected function applyFields($entity, array $row, array $fields): void {
    foreach ($fields as $field) {
      if (array_key_exists($field, $row)) {
        $entity->set($field, $row[$field]);
      }
    }
  }

  /**
   * Set author to the current user and preserve created/changed.
   *
   * `changed` is set last: the ChangedItem field type keeps an explicitly-set
   * value instead of stamping the current request time.
   */
  protected function applyMeta($entity, array $row): void {
    if ($entity->hasField('user_id')) {
      $entity->set('user_id', $this->currentUser->id());
    }
    if (!empty($row['created'])) {
      $entity->set('created', (int) $row['created']);
    }
    if (!empty($row['changed'])) {
      $entity->set('changed', (int) $row['changed']);
    }
  }

  /**
   * Delete all line items of an invoice and recreate from data rows.
   */
  protected function replaceLineItems($invoice, array $rows): void {
    $itemStorage = $this->entityTypeManager->getStorage('bl_line_item');
    $existing = $itemStorage->loadByProperties(['invoice_id' => $invoice->id()]);
    if ($existing) {
      $itemStorage->delete($existing);
    }
    foreach ($rows as $row) {
      $values = ['invoice_id' => $invoice->id()];
      if (!empty($row['uuid'])) {
        $values['uuid'] = $row['uuid'];
      }
      $item = $itemStorage->create($values);
      $this->applyFields($item, $row, self::LINE_ITEM_FIELDS);
      $item->save();
    }
  }

  /**
   * Resolve an invoice's client reference (uuid -> tax_id -> name), including
   * clients created earlier in this same import run.
   */
  protected function resolveClient(array $ref, array $clientsByUuid) {
    if (!empty($ref['uuid']) && isset($clientsByUuid[$ref['uuid']])) {
      return $clientsByUuid[$ref['uuid']];
    }
    if (!empty($ref['uuid'])) {
      $client = $this->entityRepository->loadEntityByUuid('bl_client', $ref['uuid']);
      if ($client) {
        return $client;
      }
    }
    $storage = $this->entityTypeManager->getStorage('bl_client');
    if (!empty($ref['tax_id'])) {
      $matches = $storage->loadByProperties(['tax_id' => $ref['tax_id']]);
      if ($matches) {
        return reset($matches);
      }
    }
    if (!empty($ref['name'])) {
      $matches = $storage->loadByProperties(['name' => $ref['name']]);
      if ($matches) {
        return reset($matches);
      }
    }
    return NULL;
  }

  /**
   * Match an existing client: uuid -> tax_id -> name+email.
   */
  protected function findClient(array $row) {
    $storage = $this->entityTypeManager->getStorage('bl_client');

    if (!empty($row['uuid'])) {
      $client = $this->entityRepository->loadEntityByUuid('bl_client', $row['uuid']);
      if ($client) {
        return $client;
      }
    }
    if (!empty($row['tax_id'])) {
      $matches = $storage->loadByProperties(['tax_id' => $row['tax_id']]);
      if ($matches) {
        return reset($matches);
      }
    }
    if (!empty($row['name']) && !empty($row['email'])) {
      $matches = $storage->loadByProperties([
        'name' => $row['name'],
        'email' => $row['email'],
      ]);
      if ($matches) {
        return reset($matches);
      }
    }
    return NULL;
  }

  /**
   * Match an existing invoice: uuid -> invoice_number.
   */
  protected function findInvoice(array $row) {
    $storage = $this->entityTypeManager->getStorage('bl_invoice');

    if (!empty($row['uuid'])) {
      $invoice = $this->entityRepository->loadEntityByUuid('bl_invoice', $row['uuid']);
      if ($invoice) {
        return $invoice;
      }
    }
    if (!empty($row['invoice_number'])) {
      $matches = $storage->loadByProperties(['invoice_number' => $row['invoice_number']]);
      if ($matches) {
        return reset($matches);
      }
    }
    return NULL;
  }

}
