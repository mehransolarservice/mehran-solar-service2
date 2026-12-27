-- Migration 003: customer invoices, supplier bills and party-linked payment allocations.
-- Apply only to a BACKUP / TEST COPY after migrations 001 and 002.
-- This file is not executed automatically and has NOT been applied to Hostinger.
-- The current PHP workspace may already have created these tables without party
-- dimensions. Use metadata checks so the migration also works when Migration 002
-- created the dimensions on a clean test database.
SET @ddl = (SELECT IF(COUNT(*)=0,
 'ALTER TABLE journal_lines ADD COLUMN customer_id INT NULL',
 'SELECT 1') FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='journal_lines' AND column_name='customer_id');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @ddl = (SELECT IF(COUNT(*)=0,
 'ALTER TABLE journal_lines ADD COLUMN supplier_id INT NULL',
 'SELECT 1') FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='journal_lines' AND column_name='supplier_id');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @ddl = (SELECT IF(COUNT(*)=0,
 'ALTER TABLE payments ADD COLUMN supplier_id INT NULL',
 'SELECT 1') FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='payments' AND column_name='supplier_id');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl = (SELECT IF(COUNT(*)=0,
 'ALTER TABLE journal_lines ADD INDEX idx_journal_line_customer (customer_id, account_id)',
 'SELECT 1') FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='journal_lines' AND index_name='idx_journal_line_customer');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @ddl = (SELECT IF(COUNT(*)=0,
 'ALTER TABLE journal_lines ADD INDEX idx_journal_line_supplier (supplier_id, account_id)',
 'SELECT 1') FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='journal_lines' AND index_name='idx_journal_line_supplier');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @ddl = (SELECT IF(COUNT(*)=0,
 'ALTER TABLE payments ADD INDEX idx_payments_supplier_date (supplier_id, paid_on)',
 'SELECT 1') FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='payments' AND index_name='idx_payments_supplier_date');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl = (SELECT IF(COUNT(*)=0,
 'ALTER TABLE journal_lines ADD CONSTRAINT fk_journal_line_customer FOREIGN KEY (customer_id) REFERENCES customers(id)',
 'SELECT 1') FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='journal_lines' AND constraint_name='fk_journal_line_customer');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @ddl = (SELECT IF(COUNT(*)=0,
 'ALTER TABLE journal_lines ADD CONSTRAINT fk_journal_line_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id)',
 'SELECT 1') FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='journal_lines' AND constraint_name='fk_journal_line_supplier');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @ddl = (SELECT IF(COUNT(*)=0,
 'ALTER TABLE payments ADD CONSTRAINT fk_payments_supplier_party FOREIGN KEY (supplier_id) REFERENCES suppliers(id)',
 'SELECT 1') FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='payments' AND constraint_name='fk_payments_supplier_party');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

INSERT IGNORE INTO chart_of_accounts(account_code,account_name,account_type,normal_balance) VALUES('1400','Supplier Advances','asset','debit');

CREATE TABLE IF NOT EXISTS sales_invoices (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  invoice_no VARCHAR(40) NOT NULL UNIQUE,
  customer_id INT NOT NULL,
  job_id INT NULL,
  quotation_id INT NULL,
  invoice_date DATE NOT NULL,
  due_date DATE NULL,
  description VARCHAR(500) NOT NULL,
  subtotal DECIMAL(14,2) NOT NULL DEFAULT 0,
  total DECIMAL(14,2) NOT NULL DEFAULT 0,
  status ENUM('posted','void') NOT NULL DEFAULT 'posted',
  journal_entry_id BIGINT NULL,
  created_by INT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_invoice_customer_date (customer_id, invoice_date),
  INDEX idx_invoice_job (job_id),
  INDEX idx_invoice_quote (quotation_id),
  CONSTRAINT fk_invoice_customer FOREIGN KEY (customer_id) REFERENCES customers(id),
  CONSTRAINT fk_invoice_job FOREIGN KEY (job_id) REFERENCES jobs(id),
  CONSTRAINT fk_invoice_quote FOREIGN KEY (quotation_id) REFERENCES quotations(id),
  CONSTRAINT fk_invoice_journal FOREIGN KEY (journal_entry_id) REFERENCES journal_entries(id),
  CONSTRAINT fk_invoice_creator FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sales_invoice_items (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  invoice_id BIGINT NOT NULL,
  description VARCHAR(500) NOT NULL,
  quantity DECIMAL(14,3) NOT NULL DEFAULT 1,
  unit_price DECIMAL(14,2) NOT NULL DEFAULT 0,
  line_total DECIMAL(14,2) NOT NULL DEFAULT 0,
  income_account_code VARCHAR(20) NOT NULL DEFAULT '4000',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_invoice_items_invoice (invoice_id),
  CONSTRAINT fk_invoice_item_invoice FOREIGN KEY (invoice_id) REFERENCES sales_invoices(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS supplier_bills (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  bill_no VARCHAR(60) NOT NULL,
  supplier_id INT NOT NULL,
  bill_date DATE NOT NULL,
  due_date DATE NULL,
  description VARCHAR(500) NOT NULL,
  subtotal DECIMAL(14,2) NOT NULL DEFAULT 0,
  total DECIMAL(14,2) NOT NULL DEFAULT 0,
  status ENUM('posted','void') NOT NULL DEFAULT 'posted',
  journal_entry_id BIGINT NULL,
  created_by INT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_supplier_bill_no (supplier_id,bill_no),
  INDEX idx_supplier_bill_date (supplier_id,bill_date),
  CONSTRAINT fk_supplier_bill_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id),
  CONSTRAINT fk_supplier_bill_journal FOREIGN KEY (journal_entry_id) REFERENCES journal_entries(id),
  CONSTRAINT fk_supplier_bill_creator FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS supplier_bill_items (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  supplier_bill_id BIGINT NOT NULL,
  part_id INT NULL,
  description VARCHAR(500) NOT NULL,
  quantity DECIMAL(14,3) NOT NULL DEFAULT 1,
  unit_cost DECIMAL(14,2) NOT NULL DEFAULT 0,
  line_total DECIMAL(14,2) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_supplier_bill_items_bill (supplier_bill_id),
  CONSTRAINT fk_supplier_bill_item_bill FOREIGN KEY (supplier_bill_id) REFERENCES supplier_bills(id),
  CONSTRAINT fk_supplier_bill_item_part FOREIGN KEY (part_id) REFERENCES parts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE payment_allocations
  ADD COLUMN invoice_id BIGINT NULL,
  ADD COLUMN supplier_bill_id BIGINT NULL,
  ADD INDEX idx_payment_alloc_invoice (invoice_id),
  ADD INDEX idx_payment_alloc_supplier_bill (supplier_bill_id),
  ADD CONSTRAINT fk_payment_alloc_invoice FOREIGN KEY (invoice_id) REFERENCES sales_invoices(id),
  ADD CONSTRAINT fk_payment_alloc_supplier_bill FOREIGN KEY (supplier_bill_id) REFERENCES supplier_bills(id);

-- Application requirements:
-- 1. Post an invoice: Dr Accounts Receivable (1200, customer_id); Cr selected income
--    account(s). Store source_type='sales_invoice', source_id=invoice id.
-- 2. Post a supplier bill: Dr Inventory (1300) for stocked parts and/or expense;
--    Cr Accounts Payable (2100, supplier_id). Increase parts.stock and insert
--    stock_movements in the SAME transaction for inventory lines.
-- 3. Customer receipt: Dr cash/bank/wallet; Cr Customer Advances (2200, customer_id).
--    Supplier payment: Dr Supplier Advances (1400, supplier_id); Cr cash/bank/wallet.
-- 4. Allocation links the payment to an open invoice/bill and posts only the
--    reclassification: customer Dr 2200 / Cr 1200; supplier Dr 2100 / Cr 1400.
--    Never re-post the cash receipt/payment. Cap allocations at available balances.
-- 5. Do not post quotations as invoices automatically. Only issue an invoice
--    after the service/sale has actually been delivered and approved.
-- 6. Use one DB transaction for each business event; enforce idempotency and
--    balanced journals. Do not rewrite legacy payments or opening balances.
