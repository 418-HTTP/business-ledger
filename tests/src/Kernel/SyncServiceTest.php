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

  protected $entityTypeManager;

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
    $this->entityTypeManager = $this->container->get('entity_type.manager');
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
    // Drupal core casts entity IDs to string after insert (see
    // SqlContentEntityStorage::doSaveFieldItems()), so both sides are cast
    // to int here for a meaningful comparison.
    $this->assertSame((int) $client->id(), (int) $invoice->get('client_id')->target_id);

    $items = $this->entityTypeManager->getStorage('bl_line_item')
      ->loadByProperties(['invoice_id' => $invoice->id()]);
    $this->assertCount(1, $items);
  }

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

  /**
   * @covers ::import
   */
  public function testImportPreservesInvoiceAmounts(): void {
    // Import into an empty site (create path) — the invoice is new, so without
    // the syncing guard its rsd_equivalent would be recomputed from a zero
    // subtotal (no line items yet at save time). Assert the exported values
    // survive verbatim.
    $this->sync->import($this->sampleData(), FALSE, ['clients', 'invoices']);

    $invoices = $this->entityTypeManager->getStorage('bl_invoice')->loadMultiple();
    $this->assertCount(1, $invoices);
    $invoice = reset($invoices);
    $this->assertEquals(11700.0, (float) $invoice->get('rsd_equivalent')->value);
    $this->assertEquals(117.0, (float) $invoice->get('exchange_rate')->value);
  }

  /**
   * @covers ::import
   */
  public function testMalformedRowsAreReportedNotFatal(): void {
    $data = $this->sampleData();
    $data['clients'][] = 'not-an-object';
    $data['invoices'][] = 'also-bad';

    // Must not throw; malformed rows are recorded as errors and skipped.
    $result = $this->sync->import($data, FALSE, ['clients', 'invoices']);

    $this->assertGreaterThanOrEqual(2, count($result->errors));
    // The valid records still import.
    $this->assertSame(1, $result->clientsCreated);
    $this->assertSame(1, $result->invoicesCreated);
    $this->assertCount(1, $this->entityTypeManager->getStorage('bl_client')->loadMultiple());
    $this->assertCount(1, $this->entityTypeManager->getStorage('bl_invoice')->loadMultiple());
  }

}
