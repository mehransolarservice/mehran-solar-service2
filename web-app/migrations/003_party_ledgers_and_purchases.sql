-- Mehran Solar Service Manager: customer/supplier sub-ledgers and purchasing
-- Prerequisites: migrations 001_operational_foundation.sql and 002_double_entry_accounting.sql
-- Apply only to a BACKUP / TEST database first. This file is NOT auto-executed.
-- App posting contract: one DB transaction per purchase/payment/allocation; lock source
-- rows; enforce allocation totals <= payment amount and purchase amount; post balanced
-- journal entries; create exactly one stock movement per received purchase item.
ALTER TABLE payments
  ADD COLUMN supplier_id INT NULL AFTER customer_id,
  ADD COLUMN journal_entry_id BIGINT NULL,
  ADD INDEX idx_payments_supplier (supplier_id),
  ADD UNIQUE KEY uq_payment_journal_entry (journal_entry_id),
  ADD CONSTRAINT fk_payments_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id),
  ADD CONSTRAINT fk_payments_journal_entry FOREIGN KEY (journal_entry_id) REFERENCES journal_entries(id);

ALTER TABLE payment_allocations
  ADD COLUMN allocation_type ENUM('customer_receipt','supplier_payment') NOT NULL DEFAULT 'customer_receipt',
  ADD COLUMN customer_id INT NULL,
  ADD COLUMN supplier_id INT NULL,
  ADD COLUMN purchase_id BIGINT NULL,
  ADD INDEX idx_payment_alloc_customer (customer_id),
  ADD INDEX idx_payment_alloc_supplier (supplier_id),
  ADD INDEX idx_payment_alloc_purchase (purchase_id),
  ADD CONSTRAINT fk_payment_alloc_customer FOREIGN KEY (customer_id) REFERENCES customers(id),
  ADD CONSTRAINT fk_payment_alloc_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id);

CREATE TABLE IF NOT EXISTS supplier_purchases (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  purchase_no VARCHAR(40) NOT NULL UNIQUE,
  supplier_id INT NOT NULL,
  supplier_invoice_no VARCHAR(100) NULL,
  purchase_date DATE NOT NULL,
  notes VARCHAR(500) NULL,
  subtotal DECIMAL(14,2) NOT NULL DEFAULT 0,
  status ENUM('draft','received','void') NOT NULL DEFAULT 'draft',
  journal_entry_id BIGINT NULL,
  created_by INT NULL,
  received_by INT NULL,
  received_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_supplier_invoice (supplier_id,supplier_invoice_no),
  UNIQUE KEY uq_purchase_journal (journal_entry_id),
  INDEX idx_purchase_supplier_date (supplier_id,purchase_date),
  INDEX idx_purchase_status (status,purchase_date),
  CONSTRAINT fk_purchase_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id),
  CONSTRAINT fk_purchase_journal FOREIGN KEY (journal_entry_id) REFERENCES journal_entries(id),
  CONSTRAINT fk_purchase_creator FOREIGN KEY (created_by) REFERENCES users(id),
  CONSTRAINT fk_purchase_receiver FOREIGN KEY (received_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS supplier_purchase_items (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  purchase_id BIGINT NOT NULL,
  part_id INT NOT NULL,
  quantity DECIMAL(14,3) NOT NULL,
  unit_cost DECIMAL(14,2) NOT NULL,
  line_total DECIMAL(14,2) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_purchase_items_purchase (purchase_id),
  INDEX idx_purchase_items_part (part_id),
  CONSTRAINT fk_purchase_item_header FOREIGN KEY (purchase_id) REFERENCES supplier_purchases(id),
  CONSTRAINT fk_purchase_item_part FOREIGN KEY (part_id) REFERENCES parts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE stock_movements
  ADD COLUMN purchase_item_id BIGINT NULL,
  ADD UNIQUE KEY uq_stock_purchase_item (purchase_item_id),
  ADD CONSTRAINT fk_stock_purchase_item FOREIGN KEY (purchase_item_id) REFERENCES supplier_purchase_items(id);

-- Customer and supplier balances are sub-ledger totals, not duplicate cashbook sums:
-- customer balance = posted A/R debits less credits by customer_id;
-- supplier balance = posted A/P credits less debits by supplier_id.
-- Allocations link receipts/payments to specific jobs, quotations or supplier invoices.
-- Unallocated receipts/payments remain unapplied credits and must be shown separately.
-- Purchases received: Dr Inventory (1300), Cr Accounts Payable (2100), supplier_id on
-- the payable line; stock and stock_movements update in the same transaction.
-- Supplier payment: Dr Accounts Payable (2100), Cr Cash/Bank/Wallet, supplier_id on
-- the payable line; customer receipt: Dr Cash/Bank/Wallet, Cr Accounts Receivable
-- (1200), customer_id on the receivable line. Do not recognize revenue twice.
-- Never auto-convert historical payments or stock balances without reconciliation.
