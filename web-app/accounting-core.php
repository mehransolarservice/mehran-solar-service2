<?php
declare(strict_types=1);

function ensureAccountingSchema(PDO $db): void
{
    $ddl = [
        "CREATE TABLE IF NOT EXISTS accounting_periods(id INT AUTO_INCREMENT PRIMARY KEY,period_name VARCHAR(80) NOT NULL,starts_on DATE NOT NULL,ends_on DATE NOT NULL,status ENUM('open','closed') NOT NULL DEFAULT 'open',created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,UNIQUE KEY uq_acc_period(starts_on,ends_on)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS chart_of_accounts(id INT AUTO_INCREMENT PRIMARY KEY,account_code VARCHAR(20) NOT NULL UNIQUE,account_name VARCHAR(140) NOT NULL,account_type ENUM('asset','liability','equity','income','expense') NOT NULL,normal_balance ENUM('debit','credit') NOT NULL,is_active TINYINT(1) NOT NULL DEFAULT 1,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS journal_entries(id BIGINT AUTO_INCREMENT PRIMARY KEY,entry_no VARCHAR(40) NOT NULL UNIQUE,entry_date DATE NOT NULL,period_id INT NOT NULL,description VARCHAR(500) NOT NULL,source_type VARCHAR(40) NULL,source_id BIGINT NULL,status ENUM('draft','posted') NOT NULL DEFAULT 'draft',created_by INT NULL,posted_by INT NULL,posted_at DATETIME NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,UNIQUE KEY uq_acc_source(source_type,source_id),INDEX idx_acc_date(entry_date,status),CONSTRAINT fk_acc_period FOREIGN KEY(period_id) REFERENCES accounting_periods(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS journal_lines(id BIGINT AUTO_INCREMENT PRIMARY KEY,journal_entry_id BIGINT NOT NULL,line_no SMALLINT UNSIGNED NOT NULL,account_id INT NOT NULL,debit DECIMAL(14,2) NOT NULL DEFAULT 0,credit DECIMAL(14,2) NOT NULL DEFAULT 0,description VARCHAR(300) NULL,UNIQUE KEY uq_acc_line(journal_entry_id,line_no),INDEX idx_acc_line_account(account_id),CONSTRAINT fk_acc_line_entry FOREIGN KEY(journal_entry_id) REFERENCES journal_entries(id),CONSTRAINT fk_acc_line_account FOREIGN KEY(account_id) REFERENCES chart_of_accounts(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];
    foreach ($ddl as $sql) {
        $db->exec($sql);
    }

    $accounts = [
        ['1100', 'Cash on Hand', 'asset', 'debit'],
        ['1110', 'Bank Account', 'asset', 'debit'],
        ['1120', 'Digital Wallets', 'asset', 'debit'],
        ['1200', 'Accounts Receivable', 'asset', 'debit'],
        ['1300', 'Inventory - Parts', 'asset', 'debit'],
        ['1400', 'Supplier Advances', 'asset', 'debit'],
        ['2100', 'Accounts Payable', 'liability', 'credit'],
        ['2200', 'Customer Advances', 'liability', 'credit'],
        ['3100', 'Owner Capital', 'equity', 'credit'],
        ['3200', 'Owner Drawings', 'equity', 'debit'],
        ['4000', 'Service & Repair Income', 'income', 'credit'],
        ['4100', 'Solar Installation Income', 'income', 'credit'],
        ['4200', 'Parts Sales Income', 'income', 'credit'],
        ['5000', 'Cost of Parts Used', 'expense', 'debit'],
        ['5100', 'Technician & Labour Expense', 'expense', 'debit'],
        ['5200', 'Rent & Utilities', 'expense', 'debit'],
        ['5300', 'Travel & Home Visit Expense', 'expense', 'debit'],
        ['5900', 'General Operating Expenses', 'expense', 'debit'],
    ];
    $insert = $db->prepare('INSERT IGNORE INTO chart_of_accounts(account_code,account_name,account_type,normal_balance) VALUES(?,?,?,?)');
    foreach ($accounts as $account) {
        $insert->execute($account);
    }
}

function postAccountingEntry(
    PDO $db,
    string $date,
    string $description,
    string $debitCode,
    string $creditCode,
    float $amount,
    int $userId,
    ?string $sourceType = null,
    ?int $sourceId = null
): void {
    if (!$db->inTransaction()) {
        throw new LogicException('Accounting entries must be posted inside a transaction.');
    }
    $dateValue = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (!$dateValue || $dateValue->format('Y-m-d') !== $date) {
        throw new RuntimeException('Enter a valid transaction date.');
    }
    $description = trim($description);
    if ($description === '' || strlen($description) > 300) {
        throw new RuntimeException('Description is required and must be 300 characters or fewer.');
    }
    $amount = round($amount, 2);
    if (!is_finite($amount) || $amount <= 0) {
        throw new RuntimeException('Amount must be greater than zero.');
    }
    if (($sourceType === null) !== ($sourceId === null) || ($sourceType !== null && ($sourceType === '' || strlen($sourceType) > 40 || $sourceId <= 0))) {
        throw new RuntimeException('Accounting source reference is invalid.');
    }
    if ($debitCode === $creditCode) {
        throw new RuntimeException('Select two different active accounts.');
    }

    $year = (int)$dateValue->format('Y');
    $startsOn = sprintf('%04d-01-01', $year);
    $endsOn = sprintf('%04d-12-31', $year);
    $periodQuery = $db->prepare('SELECT id,status FROM accounting_periods WHERE starts_on=? AND ends_on=? FOR UPDATE');
    $periodQuery->execute([$startsOn, $endsOn]);
    $period = $periodQuery->fetch();
    if (!$period) {
        $db->prepare("INSERT INTO accounting_periods(period_name,starts_on,ends_on,status) VALUES(?,?,?,'open')")
            ->execute([(string)$year, $startsOn, $endsOn]);
        $periodId = (int)$db->lastInsertId();
    } else {
        if ($period['status'] !== 'open') {
            throw new RuntimeException('Accounting period is closed.');
        }
        $periodId = (int)$period['id'];
    }

    $accountQuery = $db->prepare('SELECT id FROM chart_of_accounts WHERE account_code=? AND is_active=1');
    $accountQuery->execute([$debitCode]);
    $debitAccountId = (int)$accountQuery->fetchColumn();
    $accountQuery->execute([$creditCode]);
    $creditAccountId = (int)$accountQuery->fetchColumn();
    if (!$debitAccountId || !$creditAccountId) {
        throw new RuntimeException('A required active ledger account is missing.');
    }

    $entryNo = 'MSS-JE-' . date('YmdHis') . '-' . random_int(1000, 9999);
    $db->prepare("INSERT INTO journal_entries(entry_no,entry_date,period_id,description,source_type,source_id,status,created_by) VALUES(?,?,?,?,?,?,'draft',?)")
        ->execute([$entryNo, $date, $periodId, $description, $sourceType, $sourceId, $userId]);
    $entryId = (int)$db->lastInsertId();
    $line = $db->prepare('INSERT INTO journal_lines(journal_entry_id,line_no,account_id,debit,credit,description) VALUES(?,?,?,?,?,?)');
    $line->execute([$entryId, 1, $debitAccountId, $amount, 0, $description]);
    $line->execute([$entryId, 2, $creditAccountId, 0, $amount, $description]);

    $check = $db->prepare('SELECT SUM(debit) debit_total,SUM(credit) credit_total FROM journal_lines WHERE journal_entry_id=?');
    $check->execute([$entryId]);
    $totals = $check->fetch();
    if (round((float)$totals['debit_total'], 2) !== round((float)$totals['credit_total'], 2)) {
        throw new RuntimeException('Journal entry is not balanced.');
    }

    $posted = $db->prepare("UPDATE journal_entries SET status='posted',posted_by=?,posted_at=NOW() WHERE id=? AND status='draft'");
    $posted->execute([$userId, $entryId]);
    if ($posted->rowCount() !== 1) {
        throw new RuntimeException('Journal entry could not be posted.');
    }
}

function cashAccountCode(string $method): string
{
    return match (strtolower(trim($method))) {
        'cash' => '1100',
        'bank' => '1110',
        'jazzcash', 'easypaisa' => '1120',
        default => throw new RuntimeException('Select a valid payment method.'),
    };
}

function expenseAccountCode(string $category): string
{
    return match (strtolower(trim($category))) {
        'rent', 'utilities', 'rent & utilities', 'rent and utilities' => '5200',
        'technician', 'labour', 'labor', 'technician & labour', 'technician & labor' => '5100',
        'travel', 'home visit', 'travel & home visit' => '5300',
        default => '5900',
    };
}
