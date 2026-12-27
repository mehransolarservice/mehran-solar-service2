# Migration 002 — double-entry accounting foundation

This additive schema draft is committed to the development branch only. It is NOT executed by the app, GitHub workflow, or Hostinger deployment.

## Included
- Accounting periods with open/closed status.
- Chart of accounts with stable codes and account classes.
- Journal entries and journal lines with customer/supplier dimensions.
- Payment-to-job/quotation allocation records.
- Accounting settings and starter accounts for cash, bank, receivables, inventory, payables, customer advances, equity, income and expenses.
- Database triggers blocking edits/deletes to posted entries and edits to posted journal lines. Corrections require a reversing entry.

## Application posting contract still required
Post each journal entry inside one database transaction. Lock the draft entry and period; verify the period is open and the entry date falls inside it; require at least two lines; require each line to contain exactly one positive side (debit or credit); verify total debits equal total credits; verify accounts are active; then mark the entry posted. Reject duplicate source posting. Posted entries are immutable; correct them with a separate reversing entry.

## Reports and controls still to implement
1. Trial balance from posted journal lines only.
2. Profit & loss by date range and balance sheet as-of date.
3. General ledger and account activity.
4. Customer receivable and supplier payable statements using party dimensions.
5. Cash and bank book, payment allocation and reconciliation.
6. Period close/reopen workflow with owner-only permissions and audit history.
7. Opening balances and historical cashbook conversion only after reconciliation.
8. Automated posting for receipts, expenses, supplier purchases, inventory consumption, quotation conversion and customer refunds.
9. Server-side role checks, CSRF, audit trail, idempotency and integration tests for all posting routes.

## Safety
- Back up the database and test against a separate copy first.
- Confirm the Hostinger MySQL version supports SIGNAL in triggers and the chosen SQL client can execute DELIMITER blocks.
- Apply Migration 001 first because this schema references the suppliers table.
- Review foreign-key compatibility and ensure referenced tables use InnoDB with matching integer types.
- Do not run against the live database yet. Existing payment, expense, stock and customer records are not modified by this migration.
