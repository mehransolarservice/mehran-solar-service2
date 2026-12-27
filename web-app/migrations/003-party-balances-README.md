# Migration 003 — customer and supplier control accounts

This is an additive development-branch migration. It is NOT applied to the live Hostinger database and is not run by deployment.

## Dependency order
1. Back up a separate test database.
2. Apply Migration 001 (suppliers and stock movement foundation).
3. Apply Migration 002 (double-entry ledger and allocation base).
4. Apply Migration 003 (party dimensions, invoices, supplier bills and allocation links).

## What it adds
- Customer and supplier dimensions on journal lines.
- Supplier linkage on payment records.
- Sales invoices and invoice line snapshots.
- Supplier bills and bill line snapshots.
- Links from payment allocations to invoices and supplier bills.

## Accounting behaviour required in the application
- A quotation is an estimate, not an accounts-receivable invoice. Create an invoice only after the repair/service/product is actually supplied.
- Customer invoice: debit Accounts Receivable (1200) tagged with customer; credit the appropriate income account(s).
- Customer receipt: debit cash/bank/wallet; credit Accounts Receivable (1200) tagged with customer. Allocation links the receipt to one or more invoices; allocation itself must not post a second journal.
- Supplier bill: debit Inventory (1300) for stock items and/or the appropriate expense account; credit Accounts Payable (2100) tagged with supplier.
- Supplier payment: debit Accounts Payable (2100) tagged with supplier; credit cash/bank/wallet. Allocation links it to one or more bills.
- Supplier inventory receipts must update the part quantity and add a stock movement in the same database transaction as the bill and journal.
- Validate that allocations do not exceed the payment amount or the invoice/bill outstanding amount. Use row locks and idempotency.
- Keep invoice/bill voids and corrections auditable; do not delete posted journal entries. Use reversal entries.

## Important limitations
- This migration does not import historical customer balances, supplier balances, payments, expenses, or opening stock.
- Existing legacy cashbook payments are not automatically converted to ledger entries.
- No SQL has been run against the production database. Test foreign keys and MySQL compatibility on a database copy first.
