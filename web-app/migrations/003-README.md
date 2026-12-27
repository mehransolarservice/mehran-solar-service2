# Migration 003 — Customer / supplier sub-ledgers and purchases

## Order
1. Back up the target database.
2. Apply migration 001.
3. Apply migration 002.
4. Test migration 003 on a separate database copy with the same MySQL version as Hostinger.

This migration is additive. It is not called by the app and has not been applied to any database.

## What it adds
- Supplier association and optional journal link on existing payment records.
- Customer/supplier dimensions and purchase association on payment allocations.
- Supplier purchase headers and item snapshots.
- A unique link from each received purchase item to its stock movement, preventing duplicate stock receipt for that item.

## Required application rules before enabling the screens
- Use transactions and row locks when receiving purchases or allocating payments.
- Never allow total allocations to exceed the source payment amount.
- Validate allocation party matches the payment kind and selected customer/supplier.
- A purchase can be received only once; reject changes after receipt. Correct with a documented return/adjustment.
- On receipt, update part stock, create stock movement, and post Dr Inventory / Cr Accounts Payable in one transaction.
- Supplier payments post Dr Accounts Payable / Cr Cash, Bank or Wallet.
- Customer receipts post Dr Cash, Bank or Wallet / Cr Accounts Receivable. Allocate against customer invoices/jobs without recognizing income again.
- Store customer_id or supplier_id on the relevant receivable/payable journal line.
- Unallocated amounts must remain visible as unapplied receipts/payments.
- Do not migrate old cashbook entries, supplier balances, stock quantities or customer dues until opening balances are reconciled.

## Important
The current accounting page does not yet implement these workflows. This SQL file alone does not create a working supplier or customer ledger UI. No production database or live app has been changed.
