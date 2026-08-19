# Business Ledger Export / Import (data sync) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add JSON export/import of clients, invoices, and line items to the Business Ledger module so data can be synced between environments without duplicating records.

**Architecture:** All logic lives in one injectable service (`SyncService`) plus a small `SyncResult` value object. Two thin admin forms (Export, Import) drive the service. Export streams a JSON download; Import is a two-step preview→confirm form. De-duplication matches on Drupal `uuid` first, then business/natural keys, and does a full overwrite on match. The service is exercised by Kernel tests; the forms are verified manually.

**Tech Stack:** Drupal 10/11 content entities, PHP 8.x, PHPUnit Kernel tests, Docksal (`fin`) for running commands.

---

## Conventions for this plan

- **Commits — Sloba's standing preference:** do **not** run `git commit` automatically. Each task ends with a `git add` staging step and the *intended* commit message. Stage the work and let Sloba commit when he chooses. The `git commit` line is shown for reference only.
- **Working directory:** all paths are relative to the module root
  `web/modules/custom/business_ledger/` unless noted. The module is its own git
  repo (branch `main`).
- **Running tests (Docksal Kernel test):**

  ```bash
  fin exec "SIMPLETEST_DB=mysql://user:user@db/default vendor/bin/phpunit -c web/core web/modules/custom/business_ledger/tests/src/Kernel/SyncServiceTest.php"
  ```

  Run this from the Drupal project root (`/mnt/extra_ssd/server/http418/www/blog`). If the DB credentials differ, adjust the `SIMPLETEST_DB` DSN (Docksal default DB service host is `db`).
- **Clearing caches after YAML/route changes:** `fin drush cr`.

---

## File structure

**Create:**

- `src/Service/SyncResult.php` — value object holding import counters + skipped/errors.
- `src/Service/SyncService.php` — export() and import() logic.
- `src/Form/ExportForm.php` — type selection → JSON download.
- `src/Form/ImportForm.php` — two-step upload → preview → confirm.
- `tests/src/Kernel/SyncServiceTest.php` — service tests.

**Modify:**

- `business_ledger.services.yml` — register `business_ledger.sync`.
- `business_ledger.permissions.yml` — add `import export business ledger data`.
- `business_ledger.routing.yml` — add export + import routes.
- `business_ledger.links.menu.yml` — add Export + Import menu links.
- `business_ledger.info.yml` — add `drupal:file` dependency (for managed_file upload).

---

## Task 1: Foundation — SyncResult, service skeleton, wiring

**Files:**
- Create: `src/Service/SyncResult.php`
- Create: `src/Service/SyncService.php`
- Modify: `business_ledger.services.yml`
- Modify: `business_ledger.permissions.yml`
- Modify: `business_ledger.info.yml`

- [ ] **Step 1: Create the `SyncResult` value object**

Create `src/Service/SyncResult.php`:

```php
<?php

declare(strict_types=1);

namespace Drupal\business_ledger\Service;

/**
 * Tally of what an import did (or would do, in dry-run mode).
 */
final class SyncResult {

  public int $clientsCreated = 0;
  public int $clientsUpdated = 0;
  public int $invoicesCreated = 0;
  public int $invoicesUpdated = 0;

  /**
   * Records that were intentionally not imported.
   *
   * @var array<int, array{type: string, identifier: string, reason: string}>
   */
  public array $skipped = [];

  /**
   * Records that failed with an exception.
   *
   * @var array<int, array{type: string, identifier: string, reason: string}>
   */
  public array $errors = [];

  public function skip(string $type, string $identifier, string $reason): void {
    $this->skipped[] = [
      'type' => $type,
      'identifier' => $identifier,
      'reason' => $reason,
    ];
  }

  public function error(string $type, string $identifier, string $reason): void {
    $this->errors[] = [
      'type' => $type,
      'identifier' => $identifier,
      'reason' => $reason,
    ];
  }

}
```

- [ ] **Step 2: Create the `SyncService` skeleton**

Create `src/Service/SyncService.php` with the constructor and empty public
methods (filled in later tasks):

```php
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
   * Boolean fields per entity type (cast to real bool on export).
   *
   * NOTE: Client `status` is a boolean field, but Invoice `status` is a
   * list_string (draft/sent/paid/...). Keep these lists per-type so an
   * invoice status is never cast to bool.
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
    // Implemented in Task 2.
    return [];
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
    // Implemented in Tasks 3-5.
    return new SyncResult();
  }

}
```

- [ ] **Step 3: Register the service**

In `business_ledger.services.yml`, add under `services:`:

```yaml
  business_ledger.sync:
    class: Drupal\business_ledger\Service\SyncService
    arguments:
      - '@entity_type.manager'
      - '@entity.repository'
      - '@current_user'
      - '@logger.factory'
```

- [ ] **Step 4: Add the permission**

In `business_ledger.permissions.yml`, add:

```yaml
import export business ledger data:
  title: 'Import and export Business Ledger data'
  description: 'Allows users to export and import clients and invoices as JSON.'
  restrict access: true
```

- [ ] **Step 5: Add the `file` dependency**

In `business_ledger.info.yml`, under `dependencies:` add the line:

```yaml
  - drupal:file
```

(The file module powers the `managed_file` upload used by the Import form.)

- [ ] **Step 6: Rebuild caches and confirm the service resolves**

Run from the project root:

```bash
fin drush cr
fin drush php:eval "var_dump(\Drupal::hasService('business_ledger.sync'));"
```

Expected: `bool(true)`.

- [ ] **Step 7: Stage (commit only when asked)**

```bash
git add src/Service/SyncResult.php src/Service/SyncService.php \
  business_ledger.services.yml business_ledger.permissions.yml business_ledger.info.yml
# Intended commit message:
# feat(sync): scaffold SyncService, SyncResult, permission and service wiring
```

---

## Task 2: Export

**Files:**
- Modify: `src/Service/SyncService.php`
- Create: `tests/src/Kernel/SyncServiceTest.php`

- [ ] **Step 1: Write the failing test (export shape)**

Create `tests/src/Kernel/SyncServiceTest.php`:

```php
<?php

declare(strict_types=1);

namespace Drupal\Tests\business_ledger\Kernel;

use Drupal\business_ledger\Entity\Client;
use Drupal\business_ledger\Entity\Invoice;
use Drupal\business_ledger\Entity\LineItem;
use Drupal\business_ledger\Service\SyncService;
use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\User;

/**
 * @coversDefaultClass \Drupal\business_ledger\Service\SyncService
 * @group business_ledger
 */
class SyncServiceTest extends KernelTestBase {

  protected static $modules = [
    'system', 'user', 'field', 'filter', 'text', 'options', 'datetime',
    'telephone', 'views', 'business_ledger',
  ];

  protected SyncService $sync;

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('bl_client');
    $this->installEntitySchema('bl_invoice');
    $this->installEntitySchema('bl_line_item');

    // A user to act as the importing/current user.
    $account = User::create(['name' => 'importer']);
    $account->save();
    $this->container->get('current_user')->setAccount($account);

    $this->sync = $this->container->get('business_ledger.sync');
  }

  /**
   * Helper: create a client.
   */
  protected function makeClient(array $values = []): Client {
    $client = Client::create($values + [
      'name' => 'Acme d.o.o.',
      'email' => 'acme@example.com',
      'tax_id' => '111111111',
    ]);
    $client->save();
    return $client;
  }

  /**
   * Helper: create an invoice with one line item.
   */
  protected function makeInvoice(Client $client, array $values = []): Invoice {
    $invoice = Invoice::create($values + [
      'invoice_number' => 'PA-2026/001',
      'client_id' => $client->id(),
      'currency' => 'EUR',
      'status' => 'sent',
    ]);
    $invoice->save();
    $item = LineItem::create([
      'invoice_id' => $invoice->id(),
      'description' => 'Consulting',
      'quantity' => '1.00',
      'unit_price' => '100.00',
      'weight' => 0,
    ]);
    $item->save();
    return $invoice;
  }

  /**
   * @covers ::export
   */
  public function testExportShape(): void {
    $client = $this->makeClient();
    $this->makeInvoice($client);

    $data = $this->sync->export(['clients', 'invoices']);

    $this->assertSame('business_ledger_sync', $data['format']);
    $this->assertSame(1, $data['version']);
    $this->assertArrayHasKey('exported', $data);

    // Client section.
    $this->assertCount(1, $data['clients']);
    $exportedClient = $data['clients'][0];
    $this->assertSame($client->uuid(), $exportedClient['uuid']);
    $this->assertSame('Acme d.o.o.', $exportedClient['name']);
    $this->assertArrayNotHasKey('id', $exportedClient);
    $this->assertArrayNotHasKey('user_id', $exportedClient);
    $this->assertArrayHasKey('created', $exportedClient);
    $this->assertIsBool($exportedClient['status']);

    // Invoice section.
    $this->assertCount(1, $data['invoices']);
    $exportedInvoice = $data['invoices'][0];
    $this->assertSame('PA-2026/001', $exportedInvoice['invoice_number']);
    // Invoice status is a list_string, not a boolean — must survive as a string.
    $this->assertSame('sent', $exportedInvoice['status']);
    $this->assertArrayNotHasKey('client_id', $exportedInvoice);
    $this->assertSame($client->uuid(), $exportedInvoice['client']['uuid']);
    $this->assertSame('111111111', $exportedInvoice['client']['tax_id']);
    $this->assertCount(1, $exportedInvoice['line_items']);
    $this->assertSame('Consulting', $exportedInvoice['line_items'][0]['description']);
  }

}
```

- [ ] **Step 2: Run the test to verify it fails**

```bash
fin exec "SIMPLETEST_DB=mysql://user:user@db/default vendor/bin/phpunit -c web/core web/modules/custom/business_ledger/tests/src/Kernel/SyncServiceTest.php --filter testExportShape"
```

Expected: FAIL (export returns `[]`, missing `format` key).

- [ ] **Step 3: Implement `export()` and its helpers**

In `src/Service/SyncService.php`, replace the `export()` stub with:

```php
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
          // Line items have no boolean fields.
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
   * Read a single field as a scalar, casting the listed fields to bool.
   *
   * @param string[] $boolean_fields
   *   Field names (for this entity type) that should be returned as bool.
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
```

- [ ] **Step 4: Run the test to verify it passes**

```bash
fin exec "SIMPLETEST_DB=mysql://user:user@db/default vendor/bin/phpunit -c web/core web/modules/custom/business_ledger/tests/src/Kernel/SyncServiceTest.php --filter testExportShape"
```

Expected: PASS.

- [ ] **Step 5: Stage (commit only when asked)**

```bash
git add src/Service/SyncService.php tests/src/Kernel/SyncServiceTest.php
# Intended commit message:
# feat(sync): implement export() for clients and invoices
```

---

## Task 3: Import — create path

**Files:**
- Modify: `src/Service/SyncService.php`
- Modify: `tests/src/Kernel/SyncServiceTest.php`

- [ ] **Step 1: Write the failing test (create from empty site)**

Add these methods to `SyncServiceTest`:

```php
  /**
   * Build a valid export array for one client + one invoice with a line item.
   */
  protected function sampleData(): array {
    return [
      'format' => 'business_ledger_sync',
      'version' => 1,
      'exported' => gmdate('c'),
      'clients' => [
        [
          'uuid' => '11111111-1111-1111-1111-111111111111',
          'name' => 'Acme d.o.o.',
          'email' => 'acme@example.com',
          'invoicing_email' => '',
          'address' => 'Main 1',
          'city' => 'Belgrade',
          'postal_code' => '11000',
          'country' => 'Serbia',
          'phone' => '',
          'tax_id' => '111111111',
          'registration_number' => '22222222',
          'notes' => '',
          'status' => TRUE,
          'created' => 1600000000,
          'changed' => 1600000000,
        ],
      ],
      'invoices' => [
        [
          'uuid' => '22222222-2222-2222-2222-222222222222',
          'invoice_number' => 'PA-2026/001',
          'client' => [
            'uuid' => '11111111-1111-1111-1111-111111111111',
            'tax_id' => '111111111',
            'name' => 'Acme d.o.o.',
          ],
          'invoice_date' => '2026-01-15',
          'due_date' => '2026-01-30',
          'status' => 'sent',
          'currency' => 'EUR',
          'apply_vat' => FALSE,
          'place_of_issue' => 'Belgrade',
          'payment_date' => '',
          'period_start' => '',
          'period_end' => '',
          'payment_method' => 'bank',
          'notes' => '',
          'rsd_equivalent' => '11700.00',
          'exchange_rate' => '117.0000',
          'published' => TRUE,
          'created' => 1600000000,
          'changed' => 1600000000,
          'line_items' => [
            [
              'uuid' => '33333333-3333-3333-3333-333333333333',
              'description' => 'Consulting',
              'quantity' => '1.00',
              'unit_price' => '100.00',
              'weight' => 0,
            ],
          ],
        ],
      ],
    ];
  }

  /**
   * @covers ::import
   */
  public function testImportCreates(): void {
    $result = $this->sync->import($this->sampleData(), FALSE, ['clients', 'invoices']);

    $this->assertSame(1, $result->clientsCreated);
    $this->assertSame(1, $result->invoicesCreated);
    $this->assertSame([], $result->skipped);
    $this->assertSame([], $result->errors);

    $clients = $this->entityTypeManager->getStorage('bl_client')->loadMultiple();
    $this->assertCount(1, $clients);
    $client = reset($clients);
    // UUID from the file is preserved.
    $this->assertSame('11111111-1111-1111-1111-111111111111', $client->uuid());
    // Author reassigned to current user; created preserved.
    $this->assertSame((int) $this->container->get('current_user')->id(), (int) $client->get('user_id')->target_id);
    $this->assertSame(1600000000, (int) $client->get('created')->value);
    $this->assertSame(1600000000, (int) $client->get('changed')->value);

    $invoices = $this->entityTypeManager->getStorage('bl_invoice')->loadMultiple();
    $this->assertCount(1, $invoices);
    $invoice = reset($invoices);
    // Entity IDs are strings after save in Drupal; cast both sides.
    $this->assertSame((int) $client->id(), (int) $invoice->get('client_id')->target_id);

    $items = $this->entityTypeManager->getStorage('bl_line_item')
      ->loadByProperties(['invoice_id' => $invoice->id()]);
    $this->assertCount(1, $items);
  }
```

Add an `$entityTypeManager` shortcut in `setUp()` after building `$this->sync`:

```php
    $this->entityTypeManager = $this->container->get('entity_type.manager');
```

And declare the property near the top of the class:

```php
  protected $entityTypeManager;
```

- [ ] **Step 2: Run the test to verify it fails**

```bash
fin exec "SIMPLETEST_DB=mysql://user:user@db/default vendor/bin/phpunit -c web/core web/modules/custom/business_ledger/tests/src/Kernel/SyncServiceTest.php --filter testImportCreates"
```

Expected: FAIL (`clientsCreated` is 0; nothing written).

- [ ] **Step 3: Implement `import()` create path + matching stubs**

In `src/Service/SyncService.php`, replace the `import()` stub with the code
below. This task implements creation; matching helpers `findClient()` /
`findInvoice()` return NULL for now (real matching added in Task 4), and the
skip-unknown-client + dry-run branches are added in Task 5. The structure is put
in place now so later tasks only fill specific branches.

```php
  public function import(array $data, bool $dry_run, array $types): SyncResult {
    $result = new SyncResult();
    // Map of file-UUID => created/loaded client entity for reference resolution.
    $clientsByUuid = [];

    if (in_array('clients', $types, TRUE)) {
      foreach ($data['clients'] ?? [] as $row) {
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
   * Find an existing client for a data row. Real logic in Task 4.
   */
  protected function findClient(array $row) {
    return NULL;
  }

  /**
   * Find an existing invoice for a data row. Real logic in Task 4.
   */
  protected function findInvoice(array $row) {
    return NULL;
  }
```

- [ ] **Step 4: Run the test to verify it passes**

```bash
fin exec "SIMPLETEST_DB=mysql://user:user@db/default vendor/bin/phpunit -c web/core web/modules/custom/business_ledger/tests/src/Kernel/SyncServiceTest.php --filter testImportCreates"
```

Expected: PASS.

- [ ] **Step 5: Stage (commit only when asked)**

```bash
git add src/Service/SyncService.php tests/src/Kernel/SyncServiceTest.php
# Intended commit message:
# feat(sync): implement import() create path with client-reference resolution
```

---

## Task 4: Import — matching, update, de-duplication

**Files:**
- Modify: `src/Service/SyncService.php`
- Modify: `tests/src/Kernel/SyncServiceTest.php`

- [ ] **Step 1: Write the failing tests (update by UUID, by natural key, idempotency, line-item replacement)**

Add to `SyncServiceTest`:

```php
  /**
   * @covers ::import
   */
  public function testImportUpdatesByUuid(): void {
    $this->sync->import($this->sampleData(), FALSE, ['clients', 'invoices']);

    $data = $this->sampleData();
    // Same UUID, changed name.
    $data['clients'][0]['name'] = 'Acme International d.o.o.';

    $result = $this->sync->import($data, FALSE, ['clients', 'invoices']);
    $this->assertSame(0, $result->clientsCreated);
    $this->assertSame(1, $result->clientsUpdated);

    $clients = $this->entityTypeManager->getStorage('bl_client')->loadMultiple();
    $this->assertCount(1, $clients);
    $this->assertSame('Acme International d.o.o.', reset($clients)->get('name')->value);
  }

  /**
   * @covers ::import
   */
  public function testImportUpdatesByNaturalKey(): void {
    $this->sync->import($this->sampleData(), FALSE, ['clients', 'invoices']);

    $data = $this->sampleData();
    // Different UUIDs but same tax_id (client) and invoice_number (invoice).
    $data['clients'][0]['uuid'] = '99999999-9999-9999-9999-999999999999';
    $data['clients'][0]['name'] = 'Renamed via natural key';
    $data['invoices'][0]['uuid'] = '88888888-8888-8888-8888-888888888888';
    $data['invoices'][0]['client']['uuid'] = '99999999-9999-9999-9999-999999999999';
    $data['invoices'][0]['status'] = 'paid';

    $result = $this->sync->import($data, FALSE, ['clients', 'invoices']);
    $this->assertSame(0, $result->clientsCreated);
    $this->assertSame(1, $result->clientsUpdated);
    $this->assertSame(0, $result->invoicesCreated);
    $this->assertSame(1, $result->invoicesUpdated);

    $this->assertCount(1, $this->entityTypeManager->getStorage('bl_client')->loadMultiple());
    $this->assertCount(1, $this->entityTypeManager->getStorage('bl_invoice')->loadMultiple());
  }

  /**
   * @covers ::import
   */
  public function testImportIsIdempotent(): void {
    $this->sync->import($this->sampleData(), FALSE, ['clients', 'invoices']);
    $result = $this->sync->import($this->sampleData(), FALSE, ['clients', 'invoices']);

    // The second import must update in place (not error-and-skip) — assert the
    // result, not just the counts, so a swallowed exception can't pass silently.
    $this->assertSame(0, $result->clientsCreated);
    $this->assertSame(1, $result->clientsUpdated);
    $this->assertSame(0, $result->invoicesCreated);
    $this->assertSame(1, $result->invoicesUpdated);
    $this->assertSame([], $result->errors);

    $this->assertCount(1, $this->entityTypeManager->getStorage('bl_client')->loadMultiple());
    $this->assertCount(1, $this->entityTypeManager->getStorage('bl_invoice')->loadMultiple());
    $this->assertCount(1, $this->entityTypeManager->getStorage('bl_line_item')->loadMultiple());
  }

  /**
   * @covers ::import
   */
  public function testLineItemsAreReplacedNotAppended(): void {
    $this->sync->import($this->sampleData(), FALSE, ['clients', 'invoices']);

    $data = $this->sampleData();
    // Replace the single line item with two different ones.
    $data['invoices'][0]['line_items'] = [
      [
        'uuid' => '44444444-4444-4444-4444-444444444444',
        'description' => 'Design',
        'quantity' => '2.00',
        'unit_price' => '50.00',
        'weight' => 0,
      ],
      [
        'uuid' => '55555555-5555-5555-5555-555555555555',
        'description' => 'Hosting',
        'quantity' => '1.00',
        'unit_price' => '20.00',
        'weight' => 1,
      ],
    ];

    $this->sync->import($data, FALSE, ['clients', 'invoices']);

    $items = $this->entityTypeManager->getStorage('bl_line_item')->loadMultiple();
    $this->assertCount(2, $items);
    $descriptions = array_map(fn($i) => $i->get('description')->value, $items);
    sort($descriptions);
    $this->assertSame(['Design', 'Hosting'], $descriptions);
  }
```

- [ ] **Step 2: Run the tests to verify they fail**

```bash
fin exec "SIMPLETEST_DB=mysql://user:user@db/default vendor/bin/phpunit -c web/core web/modules/custom/business_ledger/tests/src/Kernel/SyncServiceTest.php --filter 'testImportUpdatesByUuid|testImportUpdatesByNaturalKey|testImportIsIdempotent|testLineItemsAreReplacedNotAppended'"
```

Expected: FAIL (matching returns NULL, so records are duplicated — counts and entity totals wrong).

- [ ] **Step 3: Implement real matching**

In `src/Service/SyncService.php`, replace the two stub methods `findClient()`
and `findInvoice()` with:

```php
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
```

- [ ] **Step 4: Run the tests to verify they pass**

```bash
fin exec "SIMPLETEST_DB=mysql://user:user@db/default vendor/bin/phpunit -c web/core web/modules/custom/business_ledger/tests/src/Kernel/SyncServiceTest.php --filter 'testImportUpdatesByUuid|testImportUpdatesByNaturalKey|testImportIsIdempotent|testLineItemsAreReplacedNotAppended'"
```

Expected: PASS. Also re-run the whole file to confirm no regressions:

```bash
fin exec "SIMPLETEST_DB=mysql://user:user@db/default vendor/bin/phpunit -c web/core web/modules/custom/business_ledger/tests/src/Kernel/SyncServiceTest.php"
```

Expected: all PASS.

- [ ] **Step 5: Stage (commit only when asked)**

```bash
git add src/Service/SyncService.php tests/src/Kernel/SyncServiceTest.php
# Intended commit message:
# feat(sync): match by uuid then natural key; update in place without duplicating
```

---

## Task 5: Import — skip unknown client, dry-run, round-trip

**Files:**
- Modify: `tests/src/Kernel/SyncServiceTest.php`

(No new production code is required — the `import()` skeleton already handles the
skip and dry-run branches. This task proves those behaviors and the export→import
round-trip with tests. If a test fails, fix the corresponding branch in
`import()` / `importInvoice()`.)

- [ ] **Step 1: Write the tests (skip unknown client, dry-run writes nothing, round-trip)**

Add to `SyncServiceTest`:

```php
  /**
   * @covers ::import
   */
  public function testInvoiceWithUnknownClientIsSkipped(): void {
    $data = $this->sampleData();
    // Import only invoices; the referenced client does not exist anywhere.
    $result = $this->sync->import($data, FALSE, ['invoices']);

    $this->assertSame(0, $result->invoicesCreated);
    $this->assertCount(1, $result->skipped);
    $this->assertSame('client not found', $result->skipped[0]['reason']);
    $this->assertCount(0, $this->entityTypeManager->getStorage('bl_invoice')->loadMultiple());
  }

  /**
   * @covers ::import
   */
  public function testDryRunWritesNothingButTallies(): void {
    $result = $this->sync->import($this->sampleData(), TRUE, ['clients', 'invoices']);

    // Tallies reflect what would happen.
    $this->assertSame(1, $result->clientsCreated);
    $this->assertSame(1, $result->invoicesCreated);

    // But nothing was persisted.
    $this->assertCount(0, $this->entityTypeManager->getStorage('bl_client')->loadMultiple());
    $this->assertCount(0, $this->entityTypeManager->getStorage('bl_invoice')->loadMultiple());
    $this->assertCount(0, $this->entityTypeManager->getStorage('bl_line_item')->loadMultiple());
  }

  /**
   * @covers ::export
   * @covers ::import
   */
  public function testExportImportRoundTrip(): void {
    $client = $this->makeClient();
    $this->makeInvoice($client);

    $exported = $this->sync->export(['clients', 'invoices']);

    // Wipe everything.
    $storage = $this->entityTypeManager->getStorage('bl_line_item');
    $storage->delete($storage->loadMultiple());
    $storage = $this->entityTypeManager->getStorage('bl_invoice');
    $storage->delete($storage->loadMultiple());
    $storage = $this->entityTypeManager->getStorage('bl_client');
    $storage->delete($storage->loadMultiple());

    $result = $this->sync->import($exported, FALSE, ['clients', 'invoices']);
    $this->assertSame(1, $result->clientsCreated);
    $this->assertSame(1, $result->invoicesCreated);
    $this->assertSame([], $result->skipped);

    $reimportedClients = $this->entityTypeManager->getStorage('bl_client')->loadMultiple();
    $reimportedClient = reset($reimportedClients);
    $this->assertSame($client->uuid(), $reimportedClient->uuid());
    $this->assertSame('Acme d.o.o.', $reimportedClient->get('name')->value);
  }
```

- [ ] **Step 2: Run the tests to verify current behavior**

```bash
fin exec "SIMPLETEST_DB=mysql://user:user@db/default vendor/bin/phpunit -c web/core web/modules/custom/business_ledger/tests/src/Kernel/SyncServiceTest.php --filter 'testInvoiceWithUnknownClientIsSkipped|testDryRunWritesNothingButTallies|testExportImportRoundTrip'"
```

Expected: PASS (the skip and dry-run branches were built in Task 3). If any fail,
fix the matching branch in `import()` / `importInvoice()`, then re-run.

- [ ] **Step 3: Run the full test file**

```bash
fin exec "SIMPLETEST_DB=mysql://user:user@db/default vendor/bin/phpunit -c web/core web/modules/custom/business_ledger/tests/src/Kernel/SyncServiceTest.php"
```

Expected: all tests PASS.

- [ ] **Step 4: Stage (commit only when asked)**

```bash
git add tests/src/Kernel/SyncServiceTest.php
# Intended commit message:
# test(sync): cover skip-unknown-client, dry-run, and export/import round-trip
```

---

## Task 6: Export form + route + menu link

**Files:**
- Create: `src/Form/ExportForm.php`
- Modify: `business_ledger.routing.yml`
- Modify: `business_ledger.links.menu.yml`

- [ ] **Step 1: Create the Export form**

Create `src/Form/ExportForm.php`:

```php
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

    $filename = 'business-ledger-export-' . gmdate('Ymd') . '.json';
    $response = new Response($json);
    $response->headers->set('Content-Type', 'application/json');
    $response->headers->set('Content-Disposition', 'attachment; filename="' . $filename . '"');
    $form_state->setResponse($response);
  }

}
```

- [ ] **Step 2: Add the route**

In `business_ledger.routing.yml`, append:

```yaml
business_ledger.export:
  path: '/admin/business-ledger/export'
  defaults:
    _form: '\Drupal\business_ledger\Form\ExportForm'
    _title: 'Export data'
  requirements:
    _permission: 'import export business ledger data'
  options:
    _admin_route: TRUE
```

- [ ] **Step 3: Add the menu link**

In `business_ledger.links.menu.yml`, append:

```yaml
business_ledger.export:
  title: 'Export'
  route_name: business_ledger.export
  parent: business_ledger.admin
  weight: 20
```

- [ ] **Step 4: Rebuild caches and verify the download**

```bash
fin drush cr
```

Then in the browser (logged in as a user with the permission), visit
`/admin/business-ledger/export`, keep both boxes checked, click **Download
JSON**, and confirm a `business-ledger-export-YYYYMMDD.json` file downloads and
opens as valid JSON with `format: "business_ledger_sync"`.

- [ ] **Step 5: Stage (commit only when asked)**

```bash
git add src/Form/ExportForm.php business_ledger.routing.yml business_ledger.links.menu.yml
# Intended commit message:
# feat(sync): add Export admin form, route, and menu link
```

---

## Task 7: Import form (upload → preview → confirm) + route + menu link

**Files:**
- Create: `src/Form/ImportForm.php`
- Modify: `business_ledger.routing.yml`
- Modify: `business_ledger.links.menu.yml`

**Design note:** the multi-step state is carried in `$form_state` storage with
`setRebuild(TRUE)` (the idiomatic Drupal multistep pattern), which keeps the
parsed data server-side between the preview and confirm steps.

- [ ] **Step 1: Create the Import form**

Create `src/Form/ImportForm.php`:

```php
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
```

- [ ] **Step 2: Add the route**

In `business_ledger.routing.yml`, append:

```yaml
business_ledger.import:
  path: '/admin/business-ledger/import'
  defaults:
    _form: '\Drupal\business_ledger\Form\ImportForm'
    _title: 'Import data'
  requirements:
    _permission: 'import export business ledger data'
  options:
    _admin_route: TRUE
```

- [ ] **Step 3: Add the menu link**

In `business_ledger.links.menu.yml`, append:

```yaml
business_ledger.import:
  title: 'Import'
  route_name: business_ledger.import
  parent: business_ledger.admin
  weight: 21
```

- [ ] **Step 4: Rebuild caches and verify the round-trip in the browser**

```bash
fin drush cr
```

Then:
1. Visit `/admin/business-ledger/export`, download a JSON file.
2. Visit `/admin/business-ledger/import`, upload that file, click **Preview
   import**. Confirm the summary shows the expected new/updated counts.
3. Click **Confirm import**. Confirm the status message reports the counts and no
   duplicate clients/invoices were created (check the Clients and Invoices
   collection pages).
4. Import the same file again and confirm counts show updates (not new) and
   totals are unchanged.

- [ ] **Step 5: Stage (commit only when asked)**

```bash
git add src/Form/ImportForm.php business_ledger.routing.yml business_ledger.links.menu.yml
# Intended commit message:
# feat(sync): add Import admin form with preview/confirm, route, and menu link
```

---

## Task 8: Docs

**Files:**
- Modify: `README.md`
- Modify: `Claude.md`

- [ ] **Step 1: Document the feature in README.md**

Add a section to `README.md` describing Export/Import:

```markdown
## Export / Import (data sync)

Sync clients and invoices between environments (local, prod, stage) as JSON.

- **Export:** `/admin/business-ledger/export` — choose Clients and/or Invoices,
  download a `business-ledger-export-YYYYMMDD.json` file.
- **Import:** `/admin/business-ledger/import` — upload a JSON file, preview the
  changes (new / updated / skipped), then confirm.

Import never duplicates: records are matched by Drupal UUID first, then by
business keys (client `tax_id` or `name`+`email`; invoice `invoice_number`).
A matched record is fully overwritten and an invoice's line items are replaced.
Invoices whose client cannot be found are skipped. Imported records are authored
by the importing user; `created`/`changed` dates are preserved. Requires the
*Import and export Business Ledger data* permission.
```

- [ ] **Step 2: Add a note to Claude.md**

Under the Services list in `Claude.md`, add:

```markdown
- **SyncService** (`business_ledger.sync`): Exports/imports clients and invoices
  as JSON for cross-environment sync. Matches by UUID then natural key
  (client tax_id/name+email, invoice invoice_number), full overwrite, no
  duplicates. Forms: ExportForm, ImportForm at /admin/business-ledger/export|import.
```

- [ ] **Step 3: Stage (commit only when asked)**

```bash
git add README.md Claude.md
# Intended commit message:
# docs(sync): document export/import feature
```

---

## Task 9: Post-review fixes (data integrity + robustness)

A final holistic review found that `Invoice::preSave()` recomputes
`rsd_equivalent`/`exchange_rate` from line items, which zeroes a newly imported
invoice (saved before its line items exist) and calls the external FX API per
invoice. Fixes applied:

- **`src/Entity/Invoice.php`** — `preSave()` wraps `calculateRsdEquivalent()` in
  `if (!$this->isSyncing())` so import preserves exported derived values.
- **`src/Service/SyncService.php`** — `importInvoice()` calls
  `$invoice->setSyncing(TRUE)` before `save()`; `import()` guards non-array rows
  in both loops (`$result->error(...); continue;`).
- **`src/Form/ImportForm.php`** — `buildConfirmStep()` also renders
  `$result->errors` (not just skipped) so failures are visible before confirming.
- **`src/Form/ExportForm.php`** — `submitForm()` guards a `json_encode` failure.
- **`tests/src/Kernel/SyncServiceTest.php`** — added
  `testImportPreservesInvoiceAmounts` (asserts rsd_equivalent/exchange_rate
  survive a create-path import) and `testMalformedRowsAreReportedNotFatal`.

Result: 11 Kernel tests pass; create-path RSD preservation confirmed on live data.

Deferred follow-ups (non-blocking, from the same review): `text_long` `notes`
filter-format is not round-tripped (only the text value is); `resolveClient`
uses name-only while `findClient` uses name+email (idempotency edge for a client
with no uuid/tax_id/email in a hand-authored file).

## Final verification

- [ ] Run the full Kernel test suite one more time; expect all green:

```bash
fin exec "SIMPLETEST_DB=mysql://user:user@db/default vendor/bin/phpunit -c web/core web/modules/custom/business_ledger/tests/src/Kernel/SyncServiceTest.php"
```

- [ ] Manual UI round-trip (export → import → re-import) confirms no duplicates
  and correct update counts.
- [ ] `fin drush cr` runs clean with no route/menu errors.
