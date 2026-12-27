# Migration 003 — Customer and supplier balances

## Order
1. Back up the database and create a separate test copy.
2. Apply migration 001 (suppliers and stock movement foundation).
3. Apply migration 002 (double-entry ledger and payment allocation base).
4. Apply migration 003 on the test copy, using the same MySQL version as Hostinger.

This migration is additive. It is not called by the app and has not been applied to any database.

## What it adds
- Customer and supplier dimensions on journal lines, safely adding them if the existing PHP-created ledger tables do not have them.
- Supplier association on existing payments.
- Customer sales invoices and invoice item snapshots.
- Supplier bills and supplier bill item snapshots.
- Links from payment allocations to invoices and supplier bills.

## Accounting rules in the application
- A quotation is an estimate, not a receivable. Issue an invoice only after the repair, installation or product has actually been supplied.
- Customer invoice: Dr Accounts Receivable (1200, tagged with customer); Cr the selected income account.
- Customer receipt: Dr cash/bank/wallet; Cr Accounts Receivable (1200, tagged with customer).
- Supplier bill for parts: Dr Inventory (1300); supplier bill for non-stock expense: Dr General Operating Expenses (5900); both credit Accounts Payable (2100, tagged with supplier).
- Supplier payment: Dr Accounts Payable (2100, tagged with supplier); Cr cash/bank/wallet.
- Allocate receipts/payments to the matching invoices/bills. Allocation does not create a second journal entry and must not exceed the available payment or outstanding bill/invoice balance.
- When a supplier bill contains a selected inventory part, update part stock and create a stock movement in the same database transaction as the bill and journal.
- Use transactions, row locks and source idempotency. Posted journals must be corrected by reversal, not edited/deleted.

## Limitations
- No historic cashbook, expense, customer balance, supplier balance or opening stock data is imported.
- The old cashbook form is not automatically converted to this double-entry ledger.
- No SQL has been run against production. Test the migration and application on a database copy before any deployment.
