# Vivek Enterprises — Billing & GST Management System (Version 2.0)

Responsive PHP + MySQL application for invoicing, customer accounts, receipts, WhatsApp sharing and monthly GST/sales reporting.

## Requirements
- PHP 8.1+ with PDO MySQL enabled
- MySQL 5.7+ / MariaDB 10.3+
- Apache (XAMPP / WAMP / LAMP)

## Fresh installation
1. Extract this folder into `C:\xampp\htdocs\vivek-tax-invoice`.
2. Start Apache and MySQL.
3. Open phpMyAdmin and import `database.sql`.
4. Configure `config/database.php` with your database credentials.
5. Open `http://localhost/vivek-tax-invoice/`.

`database.sql` creates the schema and seeds company settings for Vivek Enterprises. It is intended for a fresh database. **Back up an existing database before replacing it.** If upgrading your existing v1 database, take a backup and run `upgrade_from_v1.sql` instead of importing the fresh schema.

## Modules
- Create, edit and delete invoices with dynamic line items.
- Invoice number generated in a transaction from a locked MySQL sequence; unique index prevents duplicates.
- Company profile settings for business name, GSTIN, address, phone, dealer line, state code, invoice prefix and public URL.
- WhatsApp message sharing from the invoice page. For a customer-specific chat, add the customer's mobile number including country code (India: 91). The link shares invoice URL and amount; it does not attach a PDF automatically.
- Date-filtered sales and GST reports with CSV export and monthly sales bars.
- Customer records, opening balances, invoice ledger and payment receipts.
- Payments can be allocated to an invoice or recorded as on-account receipts. Invoice deletion is blocked when payments are allocated to it, preventing accidental loss of accounting history.

## GST calculation
- Exclusive mode adds tax to item amounts; inclusive mode extracts tax from entered amounts.
- Intra-state supply calculates CGST + SGST; interstate supply calculates IGST.
- Rounding supports upward-to-rupee, nearest rupee, or exact paise.
- This is a configurable billing aid, not a substitute for professional GST compliance review. Validate place of supply, HSN/SAC, tax rates, invoice disclosures and rounding with your accountant.

## Upgrade from v1
The v2 schema adds customers, payments, settings, invoice sequence and invoice tax-type fields. The included `database.sql` is a fresh-install schema. To preserve v1 records, back up your v1 database and run a reviewed migration: add the new tables and columns, populate `customers` from existing `invoices`, associate `customer_id`, initialize the sequence above the largest existing invoice number, and retain existing invoice/item rows. Do not import the fresh schema over a live production database.

## Production checklist
- Add authentication and role-based access before publishing to the internet.
- Use HTTPS, CSRF protection, server-side authorization, regular backups and audit logs.
- Restrict invoice edits/deletions after filing or payment as required by your accounting process.
- Set the Public website base URL in Settings to the actual public URL for WhatsApp sharing. `localhost` URLs cannot be opened by customers.
- WhatsApp sharing uses click-to-chat (`wa.me`) and requires the customer to send the prepared message. It does not send messages automatically.

## Self Cleaning Tank accessories (stand / assembly kit)

Before deploying this version, run `migrations/2026_12_23_invoice_accessory_type.sql` once against the application database. This adds `invoice_items.item_type`, allowing accessory stock lines to be tracked separately from billable invoice lines. The accessory stock endpoint searches active products whose names contain `stand` or `assembly`; make sure the stand and assembly-kit product records and purchase batches exist in Product Purchases.

When editing an invoice, saved accessory allocations are restored to the corresponding Self Cleaning Tank row. Accessory quantities follow the tank quantity. Their invoice line rate is retained at the selected batch purchase rate for inventory traceability, while line amount is zero and the printed invoice omits rate and amount for accessory lines. Profit & Loss queries exclude accessory lines.


## Quotation / Estimate Management (added 2026-12-24)
- Run `migrations/2026_12_24_create_quotations.sql` once after backing up the database.
- Open `quotations.php` to create, edit, search, view and print estimates.
- Quotations use separate `quotations`, `quotation_items` and `quotation_sequences` tables.
- Saving a quotation does not reserve or deduct stock. Convert it to an invoice to use the existing invoice and stock workflow.
- The uploaded project archive did not include the local `config/database.php`; retain the working configuration from your installation.


## Database Backup module (added 2026-12-25)
- Open **Settings → Database backup** or visit `backup.php` after signing in.
- Click **Download database backup** to stream a `.sql` export of all base-table structures and records, plus database views.
- The export is generated on demand and is not retained on the web server.
- The download endpoint requires an authenticated session and a per-session CSRF token.
- Store downloaded backups in a secure location. Restore only into the intended database after taking a separate backup of any existing data.
- The SQL export does not include MySQL users/grants, stored procedures, functions, scheduled events or triggers. It backs up the application's table data and views.

## Yes! The database backup module in your uploaded ZIP fetches all records from all tables in the currently selected MySQL database, not just invoices or quotations.

I checked api/download_database_backup.php in your project.
## What gets included in the backup?

Database component	            Backup
All database tables	            Yes
All records in every table	    Yes
Table structures and columns	Yes
Primary keys and indexes	    Yes
Auto-increment definitions	    Yes
Foreign key definitions	        Yes
Database views	                Yes
Binary data (BLOB)	            Yes
It discovers tables automatically using SHOW FULL TABLES, then exports their structures an
