# Business Ledger Module - Claude Context

## Overview
The Business Ledger module is a comprehensive invoicing and client management system for Drupal 11, with special features for Serbian tax compliance.

## Key Features

### Core Functionality
- **Client Management**: Track client information including contact details, tax IDs, and invoicing email addresses
- **Invoice Management**: Create, track, and manage invoices with multiple currency support (RSD, EUR, USD)
- **Line Items**: Detailed invoice line items with automatic calculations
- **Multi-Currency Support**: Automatic exchange rate conversion via Serbian National Bank (NBS) API
- **KPO Book**: Tax inspection book (KPO knjiga) for Serbian tax compliance
- **Email Notifications**: Send invoices to clients via email
- **Print Support**: Professional print layouts for invoices and KPO book

### Serbian Tax Compliance
- **Test Samostalnosti (Independence Test)**: Tracks if more than 70% of annual income comes from a single client
- **Pausal Taxing Limit**: Monitors if annual income stays below 6,000,000 RSD for pausal tax system
- **VAT Threshold**: Tracks when annual income exceeds 8,000,000 RSD, requiring VAT registration

### User Interface
- **Dashboard**: Comprehensive overview with stats, compliance tracking, and date range filters
- **Navigation**: Sticky navigation bar for easy access to all sections
- **Modern Design**: Beautiful, responsive UI with gradient styling and consistent theming
- **Mobile Responsive**: Works great on all device sizes

## Technical Architecture

### Entities
1. **Client Entity** (`bl_client`)
   - Name, email, invoicing_email
   - Address fields (address, city, postal_code, country)
   - Phone number with country-based prefix
   - Tax ID (PIB) and Registration Number (MB)
   - Bank account
   - Notes field

2. **Invoice Entity** (`bl_invoice`)
   - Invoice number, dates (invoice_date, due_date, payment_date)
   - Client reference
   - Status (draft, sent, paid, overdue, cancelled)
   - Currency (RSD, EUR, USD)
   - Service period (period_start, period_end)
   - Exchange rate and RSD equivalent (auto-calculated)
   - Payment method and place of issue
   - Apply VAT option
   - Notes field

3. **Line Item Entity** (`bl_line_item`)
   - Description, quantity, unit price
   - Invoice reference
   - Automatic total calculation

### Controllers
- **DashboardController**: Main dashboard with stats and compliance tracking
- **KpoBookController**: KPO book (tax inspection book) with year filtering
- **InvoiceEmailController**: Handles sending invoices via email

### Services
- **KursExchangeRateService**: Fetches exchange rates from Serbian National Bank API
  - URL: `https://kurs.resenje.org/api/v1/currencies/{currency}/day-average?date={date}`
  - Caches rates for 24 hours
  - Returns middle rate for currency conversion
- **SyncService** (`business_ledger.sync`): Exports/imports clients and invoices
  as JSON for cross-environment sync. Matches by UUID then natural key
  (client tax_id/name+email, invoice invoice_number), full overwrite, no
  duplicates. Forms: ExportForm, ImportForm at /admin/business-ledger/export|import.

### Routes
- `/admin/business-ledger` - Dashboard
- `/admin/business-ledger/kpo-book` - KPO Book (Tax Inspection)
- `/admin/content/bl-invoice` - Invoice listing
- `/admin/content/bl-client` - Client listing
- `/admin/business-ledger/invoice/{id}/send-email` - Send invoice via email

### Templates
- `business-ledger-dashboard.html.twig` - Dashboard
- `business-ledger-kpo-book.html.twig` - KPO book
- `business-ledger-navigation.html.twig` - Navigation bar
- `bl-invoice.html.twig` - Invoice detail page
- `bl-client.html.twig` - Client detail page

### CSS Libraries
- `dashboard` - Dashboard styling
- `entity-pages` - Entity list and detail page styling
- `entity-forms` - Form styling
- `navigation` - Navigation bar styling
- `kpo-book` - KPO book and print styling
- `invoice-print` - Invoice print styling
- `country-phone-prefix` - Country-based phone prefix JavaScript
- `invoice-line-items` - Line items management JavaScript

## Important Gotchas

### Date Field Format
- **Critical**: The `invoice_date` field is stored as VARCHAR(20) in Y-m-d format (e.g., "2025-12-14")
- **NOT** Unix timestamps - always use `->format('Y-m-d')` when querying date fields
- Dashboard date queries must use date strings, not timestamps

### Invoice Creation
- Invoices must have an ID before loading line items
- `Invoice::getSubtotal()` checks `$this->isNew()` to prevent errors on new invoices
- RSD equivalent is calculated automatically on preSave

### Currency Handling
- All dashboard stats return `['rsd_total' => X, 'breakdown' => ['EUR' => Y, 'RSD' => Z]]`
- Always display both RSD total and currency breakdown for accuracy
- Exchange rates are cached for 24 hours per date

### Email Functionality
- Invoicing email field takes precedence over main email
- Invoice status automatically updates to "sent" after successful email
- hook_mail implements the email template

## Database Updates

### Update Hooks (in order)
- **9001**: Install Invoice and LineItem entity schemas
- **9003**: Add rsd_equivalent and exchange_rate fields to Invoice
- **9004**: Populate RSD equivalent for existing invoices
- **9005**: Re-populate RSD values with updated Kurs API
- **9006**: Add period_start and period_end fields to Invoice
- **9007**: Add invoicing_email field to Client

### Running Updates
```bash
fin drush updb -y  # Run all pending updates
fin drush cr       # Clear cache
```

## Development Workflow

### After Making Changes
1. If you modified entity definitions: `fin drush updb -y`
2. Always clear cache: `fin drush cr`
3. If you added/modified routes or libraries: cache clear is required

### Adding New Fields
1. Update entity's `baseFieldDefinitions()` method
2. Create update hook in `business_ledger.install`
3. Run `fin drush updb -y`
4. Update templates if needed

### Adding New Features
1. Plan the architecture (controller vs service)
2. Create routes in `business_ledger.routing.yml`
3. Create templates if needed
4. Register theme hooks in `business_ledger_theme()`
5. Create CSS libraries in `business_ledger.libraries.yml`
6. Clear cache

## Common Tasks

### Adding a New Status to Invoices
- Edit `Invoice::baseFieldDefinitions()` and update allowed_values for status field
- No database update needed for list_string fields

### Modifying Dashboard Stats
- Edit `DashboardController` methods
- Remember to return both `rsd_total` and `breakdown` arrays
- Update template to display new stats

### Creating Printable Pages
1. Add print CSS library
2. Use `@media print` for print-specific styles
3. Add `.no-print` class to elements that shouldn't print
4. Add `.print-only` class to elements only visible when printing
5. Include `<button onclick="window.print()">` for print button

### Sending Emails
- Implement hook_mail in `.module` file
- Create controller method to trigger email
- Add route for the controller
- Use MailManager service to send email

## Testing Checklist

### After Major Changes
- [ ] Test invoice creation with and without client
- [ ] Test invoice with multiple currencies
- [ ] Verify dashboard stats show correct RSD totals and currency breakdown
- [ ] Test KPO book with different years
- [ ] Test print functionality for invoices and KPO book
- [ ] Verify email sending with invoicing_email and fallback email
- [ ] Check that invoice status updates to "sent" after email
- [ ] Test navigation on all pages
- [ ] Verify compliance tracking shows correct values
- [ ] Test mobile responsive design

## API Integration

### Kurs API (Serbian National Bank Exchange Rates)
- **Endpoint**: `https://kurs.resenje.org/api/v1/currencies/{currency}/day-average?date={date}`
- **Format**: `{currency}` = EUR, USD, etc. | `{date}` = YYYY-MM-DD
- **Response**: `{"date": "YYYY-MM-DD", "value": 123.4567}`
- **Caching**: 24 hours per date
- **Rate Used**: Middle rate (Srednji kurs)

## Permissions
- `access business ledger` - View dashboard and reports
- `view published clients` - View client list and details
- `add clients` - Create new clients
- `edit clients` - Edit existing clients
- `delete clients` - Delete clients
- `administer clients` - Full client administration
- Similar permissions for invoices and line items

## Future Enhancements
- PDF invoice generation
- Bulk invoice operations
- Advanced reporting and analytics
- Client portal for viewing invoices
- Payment gateway integration
- Recurring invoices
- Invoice templates with custom branding

## Notes for Future Claude Sessions
- Always read this file first when working on Business Ledger module
- Date fields are strings, not timestamps
- Dashboard stats need both RSD total and currency breakdown
- Exchange rates are cached, so changes may not appear immediately
- The "sent" status already exists, no need to add it
- KPO book is for Serbian tax compliance, shows all invoices in calendar year
- Navigation is sticky and should appear on all Business Ledger pages
