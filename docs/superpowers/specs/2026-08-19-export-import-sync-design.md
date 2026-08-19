# Business Ledger — Export / Import (data sync) design

**Date:** 2026-08-19
**Module:** `business_ledger` (Drupal 10/11 content-entity module)
**Status:** Approved design, ready for implementation planning

## Goal

Provide export and import of business data (clients, invoices, and their line
items) as a single JSON file, so records can be synced between environments
(local, prod, stage). Import must **not duplicate** data: if a client or invoice
already exists it is **updated**, not re-created. The user can choose which
entity types to sync (clients only, invoices only, or both).

## Scope

**In scope**

- Export clients and invoices (invoices include their nested line items) to JSON.
- Import the same JSON, with de-duplication and update-in-place.
- Selective sync: choose which entity types to include on both export and import.
- Admin UI (forms) as the trigger. No Drush command in this iteration.
- Dry-run preview with a confirm step before any write.

**Out of scope**

- Module settings / config (company info, bank accounts, invoice-number
  prefixes). These are Drupal config and are synced via the normal config
  export/import workflow.
- Drush/CLI commands (may be added later; the service is designed to make this
  trivial).
- Deletion sync (import never deletes records that are absent from the file).

## Data model (existing)

Three content entities, each with a `uuid` entity key:

- **Client** (`bl_client`) — standalone. Business fields: `name`, `email`,
  `invoicing_email`, `address`, `city`, `postal_code`, `country`, `phone`,
  `tax_id` (PIB), `registration_number`, `notes`, `status`, plus `created` /
  `changed`. Author: `user_id`.
- **Invoice** (`bl_invoice`) — references a client via `client_id`. Fields:
  `invoice_number`, `invoice_date`, `due_date`, `status`, `currency`,
  `apply_vat`, `place_of_issue`, `payment_date`, `period_start`, `period_end`,
  `payment_method`, `notes`, `rsd_equivalent`, `exchange_rate`, `published`,
  plus `created` / `changed`. Author: `user_id`. Label key: `invoice_number`.
- **LineItem** (`bl_line_item`) — references its invoice via `invoice_id`.
  Fields: `description`, `quantity`, `unit_price`, `weight`, plus
  `created` / `changed`. No independent natural key — a child of its invoice.

Relationships: Client 1—* Invoice 1—* LineItem.

## Architecture

### Service — `SyncService`

New service `business_ledger.sync`, class
`Drupal\business_ledger\Service\SyncService` in `src/Service/SyncService.php`.
All logic lives here; the forms are thin. Follows the existing service pattern
(`InvoicePdfService`, `ExchangeRateService`).

Dependencies (injected): `entity_type.manager`, `current_user`,
`logger.factory` (channel `business_ledger`).

Public API:

```php
// Build the JSON-able structure for the selected types.
// $types is a subset of ['clients', 'invoices'].
public function export(array $types): array;

// Match, then write (or simulate when $dryRun is TRUE).
// Returns a SyncResult summary.
public function import(array $data, bool $dryRun, array $types): SyncResult;
```

`SyncResult` is a small value object (plain class in
`src/Service/SyncResult.php`) carrying per-type counters and messages:

- `clientsCreated`, `clientsUpdated`, `invoicesCreated`, `invoicesUpdated`
- `skipped` — list of `{type, identifier, reason}`
- `errors` — list of `{type, identifier, reason}`

### Forms and routes

- `src/Form/ExportForm.php` — checkboxes for **Clients** / **Invoices**
  (default both checked). Submit calls `SyncService::export()` and returns a
  streamed JSON download response
  (`business-ledger-export-YYYYMMDD.json`, `application/json`).
- `src/Form/ImportForm.php` — a `managed_file` upload (`.json` only) plus the
  same type checkboxes. Two-step:
  1. On upload submit: read + `json_decode` the file, validate `format` and
     `version`, run `import(dryRun = TRUE, ...)`, stash the parsed data in the
     private tempstore (`business_ledger.import`), and rebuild the form showing
     the preview summary and a **Confirm import** button.
  2. On confirm: pull parsed data from tempstore, run
     `import(dryRun = FALSE, ...)`, clear the tempstore, show the result summary
     via messenger.

Routes (`business_ledger.routing.yml`):

- `business_ledger.export` → `/admin/business-ledger/export`
- `business_ledger.import` → `/admin/business-ledger/import`

Both require the new permission `import export business ledger data`
(`_permission` requirement).

Wiring:

- `business_ledger.permissions.yml` — add `import export business ledger data`
  with `restrict access: true`.
- `business_ledger.links.menu.yml` — add **Export** and **Import** links under
  the `business_ledger.admin` menu (weights after Settings).

## JSON format

Single file. Numeric entity IDs are **never** exported (env-specific).

```json
{
  "format": "business_ledger_sync",
  "version": 1,
  "exported": "2026-08-19T10:00:00+00:00",
  "clients": [
    {
      "uuid": "…",
      "name": "…",
      "email": "…",
      "invoicing_email": "…",
      "address": "…",
      "city": "…",
      "postal_code": "…",
      "country": "…",
      "phone": "…",
      "tax_id": "…",
      "registration_number": "…",
      "notes": "…",
      "status": true,
      "created": 1699999999,
      "changed": 1699999999
    }
  ],
  "invoices": [
    {
      "uuid": "…",
      "invoice_number": "PA-2026/001",
      "client": { "uuid": "…", "tax_id": "…", "name": "…" },
      "invoice_date": "…",
      "due_date": "…",
      "status": "…",
      "currency": "…",
      "apply_vat": true,
      "place_of_issue": "…",
      "payment_date": "…",
      "period_start": "…",
      "period_end": "…",
      "payment_method": "…",
      "notes": "…",
      "rsd_equivalent": "…",
      "exchange_rate": "…",
      "published": true,
      "created": 1699999999,
      "changed": 1699999999,
      "line_items": [
        {
          "uuid": "…",
          "description": "…",
          "quantity": "1.00",
          "unit_price": "100.00",
          "weight": 0
        }
      ]
    }
  ]
}
```

Rules:

- **`user_id` (author) is not exported.** On import, author is set to the
  importing (current) user.
- **`created` / `changed` are exported and preserved** on import, so KPO-book
  dates and history stay correct.
- The invoice→client link is a nested `{uuid, tax_id, name}` reference resolved
  at import time — never a numeric id.
- Line items are nested inside their invoice.
- When a type is not selected for export, its top-level array is omitted.

## Matching / de-duplication

Strategy: **UUID first, then natural-key fallback. Full overwrite on match.**

Import order is always **clients first, then invoices**, so an invoice can
reference a client created earlier in the same run.

### Client

1. Match by `uuid`.
2. Else match by `tax_id` (only when non-empty).
3. Else match by `name` + `email`.
4. Found → load that entity and overwrite all business fields (full overwrite).
5. Not found → create a new client, **reusing the file's `uuid`** so
   environments converge on the same UUID.

### Invoice

1. Match by `uuid`.
2. Else match by `invoice_number`.
3. Resolve the referenced client by `uuid` → `tax_id` → `name`, looking at both
   the target site and clients created earlier in this same import run.
   - If no client is found → **skip the invoice**, record
     `{invoice_number, "client not found"}` in `skipped`. (Confirmed: do not
     import client-less invoices.)
4. Found → overwrite all invoice fields.
5. Not found → create a new invoice, reusing the file's `uuid`.
6. In both cases, **line items are deleted and recreated** from the file
   (full overwrite of children).

### LineItem

Never matched independently — always replaced wholesale as part of its invoice.

## Flow

**Export**

1. User opens `/admin/business-ledger/export`, selects types, submits.
2. `SyncService::export($types)` builds the array.
3. Form returns a streamed JSON download.

**Import**

1. User opens `/admin/business-ledger/import`, uploads a `.json`, selects types.
2. Form validates `format` (`"business_ledger_sync"`) and `version` (`1`).
   Invalid → form error, nothing written.
3. `SyncService::import($data, dryRun = TRUE, $types)` runs the full match
   logic without persisting (see "Dry-run implementation" below) and produces a
   `SyncResult`. Parsed data is stashed in the private tempstore.
4. Form re-renders with the preview summary (e.g. "Clients: 3 new, 2 updated ·
   Invoices: 5 updated · Skipped: 1 (INV PA-2026/007 — client not found)") and a
   **Confirm import** button.
5. On confirm, `SyncService::import($data, dryRun = FALSE, $types)` performs the
   writes; tempstore is cleared; result summary is shown.

Dry-run implementation: `import()` performs the same matching and field-mapping
work but, when `$dryRun` is TRUE, does not call `save()` / `delete()` — it only
tallies what would happen. This keeps preview and real import perfectly in sync
because they share one code path.

## Error handling

- Invalid JSON, missing/incorrect `format`, or unsupported `version` → form
  validation error; no changes.
- Each record is written in a try/catch. A per-record failure is caught, logged
  to the `business_ledger` logger channel, added to `SyncResult.errors`, and the
  import continues with the next record (no whole-run abort).
- Missing required natural keys (e.g. a client with neither `uuid`, `tax_id`,
  nor `name`) → skipped with a reason.
- The final messenger summary reports created/updated/skipped/errored counts and
  lists skipped/errored identifiers with reasons.

## Derived values on import (data integrity)

Invoices carry two derived fields, `rsd_equivalent` and `exchange_rate`, which
`Invoice::preSave()` normally recomputes from line items (and, for non-RSD
currencies, the external NBS exchange-rate API). On import this recomputation is
wrong for two reasons: a newly created invoice is saved before its line items
exist (so the subtotal — and thus the RSD figure — would be zero), and a sync
must not depend on a live third-party FX endpoint.

Therefore import treats the exported `rsd_equivalent`/`exchange_rate` as
authoritative: `SyncService` marks each invoice with `setSyncing(TRUE)` before
saving, and `Invoice::preSave()` skips recalculation while `isSyncing()` is true.
The values captured on the source environment are preserved verbatim.

Import also guards against malformed input: non-array rows in `clients` /
`invoices` are recorded as errors and skipped rather than causing a fatal, and
the preview step lists both skipped and errored records before the user confirms.

## Testing

A Kernel test (`tests/src/Kernel/SyncServiceTest.php`) covering the risky logic:

- **Export shape** — export produces the documented structure; numeric ids and
  `user_id` are absent; `created`/`changed` and nested `line_items` are present.
- **Create** — importing into an empty site creates clients and invoices with
  the file's UUIDs.
- **Update by UUID** — re-importing a changed record updates the existing entity
  (same id), does not duplicate.
- **Update by natural key** — a record whose UUID differs but `tax_id` /
  `invoice_number` matches updates the existing entity.
- **No duplication** — importing the same file twice is idempotent (counts show
  updates, entity totals unchanged).
- **Line-item replacement** — importing an invoice with a changed line-item set
  replaces the children rather than appending.
- **Skip unknown client** — an invoice whose client is absent is skipped and
  reported; no client-less invoice is created.
- **Author reassignment** — imported records are authored by the current user;
  `created`/`changed` are preserved.
- **Round-trip** — export → import into a fresh site reproduces the same data.

## Open items

None. Author reassignment and skip-unknown-client behavior confirmed with the
user.
