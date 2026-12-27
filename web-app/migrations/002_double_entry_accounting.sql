-- Mehran Solar Service Manager: double-entry accounting foundation
-- MySQL / InnoDB. Additive only. Review and test on a database COPY first.
-- This migration is NOT run by the application or deployment.
-- Application must post entries transactionally and verify total debits = credits.
CREATE TABLE IF NOT EXISTS accounting_periods (
 id INT AUTO_INCREMENT PRIMARY KEY, period_name VARCHAR(80) NOT NULL,
 starts_on DATE NOT NULL, ends_on DATE NOT NULL,
 status ENUM('open','closed') NOT NULL DEFAULT 'open',
 closed_at DATETIME NULL, closed_by INT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_accounting_period_dates (starts_on,ends_on),
 INDEX idx_accounting_period_status (status,starts_on),
 CONSTRAINT fk_accounting_period_closer FOREIGN KEY (closed_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS chart_of_accounts (
 id INT AUTO_INCREMENT PRIMARY KEY, account_code VARCHAR(20) NOT NULL,
 account_name VARCHAR(140) NOT NULL,
 account_type ENUM('asset','liability','equity','income','expense') NOT NULL,
 normal_balance ENUM('debit','credit') NOT NULL, parent_id INT NULL,
 is_control TINYINT(1) NOT NULL DEFAULT 0, is_system TINYINT(1) NOT NULL DEFAULT 0,
 is_active TINYINT(1) NOT NULL DEFAULT 1,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_chart_account_code (account_code), INDEX idx_chart_parent (parent_id),
 INDEX idx_chart_type_active (account_type,is_active),
 CONSTRAINT fk_chart_parent FOREIGN KEY (parent_id) REFERENCES chart_of_accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Bring forward the lightweight accounting tables already created by accounting.php.
-- These metadata guards make the migration safe for both fresh and existing schemas.
SET @ddl = (SELECT IF(COUNT(*)=0,
 'ALTER TABLE accounting_periods ADD COLUMN closed_at DATETIME NULL',
 'SELECT 1') FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='accounting_periods' AND column_name='closed_at');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @ddl = (SELECT IF(COUNT(*)=0,
 'ALTER TABLE accounting_periods ADD COLUMN closed_by INT NULL',
 'SELECT 1') FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='accounting_periods' AND column_name='closed_by');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @ddl = (SELECT IF(COUNT(*)=0,
 'ALTER TABLE accounting_periods ADD CONSTRAINT fk_accounting_period_closer FOREIGN KEY (closed_by) REFERENCES users(id)',
 'SELECT 1') FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='accounting_periods' AND constraint_name='fk_accounting_period_closer');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ddl = (SELECT IF(COUNT(*)=0,
 'ALTER TABLE chart_of_accounts ADD COLUMN parent_id INT NULL',
 'SELECT 1') FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='chart_of_accounts' AND column_name='parent_id');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @ddl = (SELECT IF(COUNT(*)=0,
 'ALTER TABLE chart_of_accounts ADD COLUMN is_control TINYINT(1) NOT NULL DEFAULT 0',
 'SELECT 1') FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='chart_of_accounts' AND column_name='is_control');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @ddl = (SELECT IF(COUNT(*)=0,
 'ALTER TABLE chart_of_accounts ADD COLUMN is_system TINYINT(1) NOT NULL DEFAULT 0',
 'SELECT 1') FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='chart_of_accounts' AND column_name='is_system');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @ddl = (SELECT IF(COUNT(*)=0,
 'ALTER TABLE chart_of_accounts ADD INDEX idx_chart_parent (parent_id)',
 'SELECT 1') FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='chart_of_accounts' AND index_name='idx_chart_parent');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @ddl = (SELECT IF(COUNT(*)=0,
 'ALTER TABLE chart_of_accounts ADD CONSTRAINT fk_chart_parent FOREIGN KEY (parent_id) REFERENCES chart_of_accounts(id)',
 'SELECT 1') FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='chart_of_accounts' AND constraint_name='fk_chart_parent');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS journal_entries (
 id BIGINT AUTO_INCREMENT PRIMARY KEY, entry_no VARCHAR(40) NOT NULL,
 entry_date DATE NOT NULL, period_id INT NOT NULL, description VARCHAR(500) NOT NULL,
 source_type VARCHAR(40) NULL, source_id BIGINT NULL,
 status ENUM('draft','posted') NOT NULL DEFAULT 'draft',
 created_by INT NULL, posted_by INT NULL, posted_at DATETIME NULL,
 reverses_entry_id BIGINT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_journal_entry_no (entry_no), UNIQUE KEY uq_journal_reversal (reverses_entry_id),
 INDEX idx_journal_date_status (entry_date,status), UNIQUE KEY uq_journal_source (source_type,source_id),
 INDEX idx_journal_period (period_id,status),
 CONSTRAINT fk_journal_period FOREIGN KEY (period_id) REFERENCES accounting_periods(id),
 CONSTRAINT fk_journal_creator FOREIGN KEY (created_by) REFERENCES users(id),
 CONSTRAINT fk_journal_poster FOREIGN KEY (posted_by) REFERENCES users(id),
 CONSTRAINT fk_journal_reversal FOREIGN KEY (reverses_entry_id) REFERENCES journal_entries(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET @ddl = (SELECT IF(COUNT(*)=0,
 'ALTER TABLE journal_entries ADD COLUMN reverses_entry_id BIGINT NULL',
 'SELECT 1') FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='journal_entries' AND column_name='reverses_entry_id');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;
-- A source event can create at most one journal entry. Preserve the unique
-- composite key already present in the existing PHP runtime schema.
SET @ddl = (SELECT IF(COUNT(*)=0,
 'ALTER TABLE journal_entries ADD UNIQUE KEY uq_journal_source (source_type,source_id)',
 'SELECT 1') FROM (
   SELECT index_name FROM information_schema.statistics
   WHERE table_schema=DATABASE() AND table_name='journal_entries' AND non_unique=0
   GROUP BY index_name
   HAVING GROUP_CONCAT(column_name ORDER BY seq_in_index SEPARATOR ',')='source_type,source_id'
 ) AS source_indexes);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @ddl = (SELECT IF(COUNT(*)=0,
 'ALTER TABLE journal_entries ADD UNIQUE KEY uq_journal_reversal (reverses_entry_id)',
 'SELECT 1') FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='journal_entries' AND index_name='uq_journal_reversal');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @ddl = (SELECT IF(COUNT(*)=0,
 'ALTER TABLE journal_entries ADD CONSTRAINT fk_journal_reversal FOREIGN KEY (reverses_entry_id) REFERENCES journal_entries(id)',
 'SELECT 1') FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='journal_entries' AND constraint_name='fk_journal_reversal');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS journal_lines (
 id BIGINT AUTO_INCREMENT PRIMARY KEY, journal_entry_id BIGINT NOT NULL,
 line_no SMALLINT UNSIGNED NOT NULL, account_id INT NOT NULL,
 description VARCHAR(300) NULL, customer_id INT NULL, supplier_id INT NULL,
 debit DECIMAL(14,2) NOT NULL DEFAULT 0, credit DECIMAL(14,2) NOT NULL DEFAULT 0,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_journal_line_number (journal_entry_id,line_no),
 INDEX idx_journal_line_account (account_id,journal_entry_id),
 INDEX idx_journal_line_customer (customer_id,account_id),
 INDEX idx_journal_line_supplier (supplier_id,account_id),
 CONSTRAINT fk_journal_line_entry FOREIGN KEY (journal_entry_id) REFERENCES journal_entries(id),
 CONSTRAINT fk_journal_line_account FOREIGN KEY (account_id) REFERENCES chart_of_accounts(id),
 CONSTRAINT fk_journal_line_customer FOREIGN KEY (customer_id) REFERENCES customers(id),
 CONSTRAINT fk_journal_line_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS payment_allocations (
 id BIGINT AUTO_INCREMENT PRIMARY KEY, payment_id INT NOT NULL, job_id INT NULL,
 quotation_id INT NULL, allocated_amount DECIMAL(14,2) NOT NULL,
 note VARCHAR(300) NULL, created_by INT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_payment_allocation_payment (payment_id), INDEX idx_payment_allocation_job (job_id),
 INDEX idx_payment_allocation_quote (quotation_id),
 CONSTRAINT fk_payment_allocation_payment FOREIGN KEY (payment_id) REFERENCES payments(id),
 CONSTRAINT fk_payment_allocation_job FOREIGN KEY (job_id) REFERENCES jobs(id),
 CONSTRAINT fk_payment_allocation_quote FOREIGN KEY (quotation_id) REFERENCES quotations(id),
 CONSTRAINT fk_payment_allocation_creator FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS accounting_settings (
 setting_key VARCHAR(80) PRIMARY KEY, setting_value VARCHAR(255) NOT NULL,
 updated_by INT NULL,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_accounting_setting_user FOREIGN KEY (updated_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO chart_of_accounts
(account_code,account_name,account_type,normal_balance,is_control,is_system) VALUES
('1000','Assets','asset','debit',0,1),('1100','Cash on Hand','asset','debit',0,1),
('1110','Bank Account','asset','debit',0,1),('1200','Accounts Receivable - Customers','asset','debit',1,1),
('1300','Inventory - Parts','asset','debit',0,1),('2000','Liabilities','liability','credit',0,1),
('2100','Accounts Payable - Suppliers','liability','credit',1,1),
('2200','Customer Advances','liability','credit',0,1),('3000','Owner Equity','equity','credit',0,1),
('3100','Owner Capital','equity','credit',0,1),('3200','Owner Drawings','equity','debit',0,1),
('4000','Service & Repair Income','income','credit',0,1),
('4100','Solar Installation Income','income','credit',0,1),
('4200','Parts Sales Income','income','credit',0,1),('5000','Cost of Parts Used','expense','debit',0,1),
('5100','Technician & Labour Expense','expense','debit',0,1),
('5200','Rent & Utilities','expense','debit',0,1),
('5300','Travel & Home Visit Expense','expense','debit',0,1),
('5900','General Operating Expenses','expense','debit',0,1);
DELIMITER $$
CREATE TRIGGER trg_journal_entry_no_update_posted BEFORE UPDATE ON journal_entries FOR EACH ROW
BEGIN
 IF OLD.status='posted' THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Posted journal entries are immutable; create a reversal.';
 END IF;
END$$
CREATE TRIGGER trg_journal_entry_no_delete_posted BEFORE DELETE ON journal_entries FOR EACH ROW
BEGIN
 IF OLD.status='posted' THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Posted journal entries cannot be deleted.';
 END IF;
END$$
CREATE TRIGGER trg_journal_line_no_insert_posted BEFORE INSERT ON journal_lines FOR EACH ROW
BEGIN
 IF EXISTS(SELECT 1 FROM journal_entries WHERE id=NEW.journal_entry_id AND status='posted') THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Cannot add lines to a posted journal entry.';
 END IF;
END$$
CREATE TRIGGER trg_journal_line_no_update_posted BEFORE UPDATE ON journal_lines FOR EACH ROW
BEGIN
 IF EXISTS(SELECT 1 FROM journal_entries WHERE id=OLD.journal_entry_id AND status='posted') THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Posted journal lines are immutable.';
 END IF;
END$$
CREATE TRIGGER trg_journal_line_no_delete_posted BEFORE DELETE ON journal_lines FOR EACH ROW
BEGIN
 IF EXISTS(SELECT 1 FROM journal_entries WHERE id=OLD.journal_entry_id AND status='posted') THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Posted journal lines cannot be deleted.';
 END IF;
END$$
DELIMITER ;
-- Before posting: transactionally lock draft entry and period; require open period
-- and entry date inside period; require >=2 lines; each line has exactly one
-- positive debit/credit side; require SUM(debit)=SUM(credit); require active
-- accounts; then set posted_by/posted_at/status. Reject duplicate source posting.
-- Posted entries are corrected only by a separate reversing entry.
-- Never auto-convert legacy transactions before reconciliation.
