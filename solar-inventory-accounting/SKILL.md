---
name: solar-inventory-accounting
description: Track spare-parts inventory, purchases, stock movements, job-linked part usage, sales, expenses, payments, and basic shop accounts for Mehran Solar Service. Use when checking stock, recording purchases or issues, reconciling cash, or preparing inventory and financial summaries.
---

# Solar Inventory and Shop Accounting

## Purpose
Support reliable inventory and accounting records for **Mehran Solar Service And Inverter Repairing Center**.

## Core rules
- Keep stock movements traceable and linked to a purchase, adjustment, sale, return, or repair job.
- Never invent opening balances, quantities, costs, selling prices, or payment amounts.
- Distinguish cash received from income earned and distinguish supplier payments from stock purchases.
- Record corrections as adjustments with a reason; do not silently overwrite historical transactions.
- Use Pakistani rupees (PKR / Rs) unless another currency is specified.

## Inventory item master
For each item, maintain:
- Item name and category.
- SKU/part number and compatible brands/models where known.
- Unit of measure.
- Opening quantity and opening cost.
- Reorder/low-stock threshold.
- Supplier details when available.
- Purchase cost and selling price, with effective dates if prices change.

## Stock movement types
Record each movement with date/time, item, quantity, reference, and responsible person:
- Purchase / stock received
- Issue to repair job
- Retail sale
- Customer return
- Supplier return
- Damaged / written off
- Stock adjustment

For a repair-job issue, include the job number. Reduce available stock only after confirming the issue. For returns, record the condition and whether the item is reusable.

## Costing and valuation
Use the costing method configured by the business (for example, weighted average or FIFO). Do not switch methods mid-report without explaining the effect. Calculate:
- Available quantity = opening + receipts + returns − issues − sales − write-offs, adjusted for approved corrections.
- Stock value using the configured costing method.
- Reorder quantity from the recorded minimum threshold and current stock.

If the costing method or historical costs are missing, state that an accurate valuation cannot be confirmed.

## Shop accounting
Record transactions with:
- Date
- Income/expense category
- Description
- Amount
- Payment method
- Related job, quotation, supplier, or invoice reference
- Person recording the transaction

Keep separate ledgers for:
- Customer receipts and outstanding balances
- Supplier payables and payments
- Shop expenses
- Repair revenue and parts sales
- Inventory asset/stock value

Do not count an advance twice when the final invoice is settled. Reconcile cash/bank/mobile-wallet balances against recorded transactions.

## Daily closing
At day end, summarize:
1. Opening cash/balance.
2. Cash and digital receipts.
3. Cash and digital payments.
4. Expenses.
5. Supplier payments.
6. Customer balances collected and outstanding.
7. Closing balance.
8. Any mismatch requiring investigation.

Show the arithmetic and flag unexplained differences; do not force the totals to balance.

## Reports
Prepare date-filtered reports for:
- Current stock and low-stock items.
- Purchases and supplier balances.
- Parts used by repair job.
- Sales and repair revenue.
- Expenses and cash flow.
- Customer receivables.
- Profit estimate, with parts cost and labour/revenue assumptions shown.

Label profit as provisional if overheads, owner withdrawals, unpaid invoices, or inventory costing data are incomplete.

## Controls
- Restrict stock adjustments and financial corrections to authorized roles where the system supports permissions.
- Preserve an audit trail for edits, reversals, and deleted/voided transactions.
- Back up records before bulk imports or structural changes.
