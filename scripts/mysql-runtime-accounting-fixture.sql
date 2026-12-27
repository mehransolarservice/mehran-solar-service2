-- Simulate the lightweight accounting schema created by web-app/accounting.php.
CREATE TABLE accounting_periods (
 id INT AUTO_INCREMENT PRIMARY KEY,
 period_name VARCHAR(80) NOT NULL,
 starts_on DATE NOT NULL,
 ends_on DATE NOT NULL,
 status ENUM('open','closed') NOT NULL DEFAULT 'open',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_acc_period(starts_on,ends_on)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE chart_of_accounts (
 id INT AUTO_INCREMENT PRIMARY KEY,
 account_code VARCHAR(20) NOT NULL UNIQUE,
 account_name VARCHAR(140) NOT NULL,
 account_type ENUM('asset','liability','equity','income','expense') NOT NULL,
 normal_balance ENUM('debit','credit') NOT NULL,
 is_active TINYINT(1) NOT NULL DEFAULT 1,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE journal_entries (
 id BIGINT AUTO_INCREMENT PRIMARY KEY,
 entry_no VARCHAR(40) NOT NULL UNIQUE,
 entry_date DATE NOT NULL,
 period_id INT NOT NULL,
 description VARCHAR(500) NOT NULL,
 source_type VARCHAR(40) NULL,
 source_id BIGINT NULL,
 status ENUM('draft','posted') NOT NULL DEFAULT 'draft',
 created_by INT NULL,
 posted_by INT NULL,
 posted_at DATETIME NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_acc_source(source_type,source_id),
 INDEX idx_acc_date(entry_date,status),
 CONSTRAINT fk_acc_period FOREIGN KEY(period_id) REFERENCES accounting_periods(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE journal_lines (
 id BIGINT AUTO_INCREMENT PRIMARY KEY,
 journal_entry_id BIGINT NOT NULL,
 line_no SMALLINT UNSIGNED NOT NULL,
 account_id INT NOT NULL,
 debit DECIMAL(14,2) NOT NULL DEFAULT 0,
 credit DECIMAL(14,2) NOT NULL DEFAULT 0,
 description VARCHAR(300) NULL,
 UNIQUE KEY uq_acc_line(journal_entry_id,line_no),
 INDEX idx_acc_line_account(account_id),
 CONSTRAINT fk_acc_line_entry FOREIGN KEY(journal_entry_id) REFERENCES journal_entries(id),
 CONSTRAINT fk_acc_line_account FOREIGN KEY(account_id) REFERENCES chart_of_accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
