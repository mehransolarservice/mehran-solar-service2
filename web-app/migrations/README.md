# Migration 001 — secure operational data foundation

This migration adds isolated tables for suppliers, stock movement history, job status history, audit events, quotation line items, and migration tracking.

## Safety
- Additive only: it does not alter or delete existing tables or records.
- It is **not applied** by the application or deployment.
- Back up the target database first and test against a separate copy.
- Confirm the MySQL version supports JSON columns and that the existing tables use compatible InnoDB integer keys before applying.
- Foreign keys intentionally reference the existing `parts`, `jobs`, `quotations`, and `users` tables.

## Still required in application code
1. Enforce server-side roles and record ownership on every route.
2. Add CSRF tokens to every state-changing form and validate them server-side.
3. Write stock movements and job-status history in the same DB transaction as each corresponding change.
4. Write audit events for sensitive changes; never log passwords, session IDs, or secrets.
5. Calculate stock from a controlled movement ledger and reconcile with the legacy `parts.stock` field before switching reads.
6. Add supplier and quotation CRUD, immutable quotation snapshots, PDF generation, and customer approval.
7. Add double-entry accounting (accounts, journal entries, journal lines, period locking and reports). The current cashbook is not a general ledger.

Do not enable customer or technician access until authentication, authorization, CSRF, session rotation, and record-level access tests pass.
