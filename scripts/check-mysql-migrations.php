<?php
declare(strict_types=1);

$host = getenv('MYSQL_HOST') ?: '127.0.0.1';
$user = getenv('MYSQL_USER') ?: 'root';
$pass = getenv('MYSQL_PASSWORD') ?: 'root';
$databases = ['mss_migration_fresh', 'mss_migration_legacy'];

function fail(string $message): never {
    fwrite(STDERR, "FAIL - {$message}\n");
    exit(1);
}
function expect(bool $ok, string $message): void {
    if (!$ok) fail($message);
    echo "PASS - {$message}\n";
}
function connectDb(string $host, string $db, string $user, string $pass): PDO {
    return new PDO("mysql:host={$host};dbname={$db};charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
}
function hasColumn(PDO $db, string $table, string $column): bool {
    $q=$db->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?');
    $q->execute([$table,$column]); return (int)$q->fetchColumn()===1;
}
function hasUniqueSourceIndex(PDO $db): bool {
    $q=$db->query("SELECT index_name FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='journal_entries' AND non_unique=0 GROUP BY index_name HAVING GROUP_CONCAT(column_name ORDER BY seq_in_index SEPARATOR ',')='source_type,source_id'");
    return (bool)$q->fetchColumn();
}
function hasTable(PDO $db, string $table): bool {
    $q=$db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');
    $q->execute([$table]); return (int)$q->fetchColumn()===1;
}

foreach ($databases as $database) {
    $db=connectDb($host,$database,$user,$pass);
    echo "\nDATABASE {$database}\n";
    $tables=['suppliers','stock_movements','job_status_history','audit_log','quotation_items',
        'app_migrations','accounting_periods','chart_of_accounts','journal_entries','journal_lines',
        'payment_allocations','accounting_settings','sales_invoices','sales_invoice_items',
        'supplier_bills','supplier_bill_items'];
    foreach($tables as $table) expect(hasTable($db,$table), "{$database}: table {$table} exists");
    foreach([
        ['journal_lines','customer_id'],['journal_lines','supplier_id'],
        ['payments','supplier_id'],['payment_allocations','invoice_id'],
        ['payment_allocations','supplier_bill_id'],['chart_of_accounts','parent_id'],
        ['chart_of_accounts','is_control'],['chart_of_accounts','is_system'],
        ['accounting_periods','closed_at'],['accounting_periods','closed_by'],
        ['journal_entries','reverses_entry_id']
    ] as [$table,$column]) expect(hasColumn($db,$table,$column), "{$database}: {$table}.{$column} exists");

    expect(hasUniqueSourceIndex($db), "{$database}: journal source type/id has a unique idempotency key");
    $triggerCount=(int)$db->query("SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema=DATABASE() AND trigger_name LIKE 'trg_journal_%'")->fetchColumn();
    expect($triggerCount===5, "{$database}: all five posted-journal immutability triggers exist");

    $db->exec("INSERT INTO users(name,email,role) VALUES('CI Owner','ci-owner@invalid.test','owner')");
    $uid=(int)$db->lastInsertId();
    $db->exec("INSERT INTO customers(name,phone) VALUES('CI Customer','03000000000')");
    $cid=(int)$db->lastInsertId();
    $db->exec("INSERT INTO jobs(customer_id) VALUES({$cid})");
    $jid=(int)$db->lastInsertId();
    $db->exec("INSERT INTO quotations(customer_id,job_id) VALUES({$cid},{$jid})");
    $qid=(int)$db->lastInsertId();
    $db->exec("INSERT INTO parts(name,stock,cost) VALUES('CI Test Part',0,0)");
    $part=(int)$db->lastInsertId();
    $db->exec("INSERT INTO suppliers(name) VALUES('CI Supplier')");
    $sid=(int)$db->lastInsertId();

    $db->exec("INSERT INTO accounting_periods(period_name,starts_on,ends_on,status) VALUES('CI Period','2026-01-01','2026-12-31','open')");
    $period=(int)$db->lastInsertId();
    $db->exec("INSERT INTO payments(customer_id,kind,amount,method,memo,paid_on) VALUES({$cid},'income',100,'Cash','CI receipt','2026-12-27')");
    $payment=(int)$db->lastInsertId();
    $account=(int)$db->query("SELECT id FROM chart_of_accounts WHERE account_code='1200'")->fetchColumn();
    $entryNo='CI-'.str_replace('_','-',$database);
    $q=$db->prepare("INSERT INTO journal_entries(entry_no,entry_date,period_id,description,source_type,source_id,status,created_by) VALUES(?,?,?,'CI draft','ci_test',77,'draft',?)");
    $q->execute([$entryNo,'2026-12-27',$period,$uid]);
    $entry=(int)$db->lastInsertId();
    $line=$db->prepare('INSERT INTO journal_lines(journal_entry_id,line_no,account_id,description,customer_id,supplier_id,debit,credit) VALUES(?,1,?,?,?,?,100,0)');
    $line->execute([$entry,$account,'CI party dimensions',$cid,$sid]);
    expect((int)$db->query("SELECT COUNT(*) FROM journal_lines WHERE journal_entry_id={$entry} AND customer_id={$cid} AND supplier_id={$sid}")->fetchColumn()===1, "{$database}: party dimensions accept valid customer and supplier references");

    $db->exec("INSERT INTO stock_movements(part_id,movement_type,quantity,unit_cost,reference_type,reference_id,created_by) VALUES({$part},'purchase',2,50,'ci_test',1,{$uid})");
    $db->exec("INSERT INTO sales_invoices(invoice_no,customer_id,job_id,quotation_id,invoice_date,description,total,created_by) VALUES('CI-INV-{$database}',{$cid},{$jid},{$qid},'2026-12-27','CI invoice',100,{$uid})");
    $invoice=(int)$db->lastInsertId();
    $db->exec("INSERT INTO sales_invoice_items(invoice_id,description,quantity,unit_price,line_total) VALUES({$invoice},'CI service',1,100,100)");
    $db->exec("INSERT INTO supplier_bills(bill_no,supplier_id,bill_date,description,total,created_by) VALUES('CI-BILL-{$database}',{$sid},'2026-12-27','CI part purchase',100,{$uid})");
    $bill=(int)$db->lastInsertId();
    $db->exec("INSERT INTO supplier_bill_items(supplier_bill_id,part_id,description,quantity,unit_cost,line_total) VALUES({$bill},{$part},'CI part',2,50,100)");
    $db->exec("INSERT INTO payment_allocations(payment_id,invoice_id,supplier_bill_id,allocated_amount,created_by) VALUES({$payment},{$invoice},{$bill},50,{$uid})");
    expect((int)$db->query("SELECT COUNT(*) FROM payment_allocations WHERE invoice_id={$invoice} AND supplier_bill_id={$bill}")->fetchColumn()===1, "{$database}: invoice and supplier bill payment allocations accept valid references");

    $duplicateSourceBlocked=false;
    try {
        $q=$db->prepare("INSERT INTO journal_entries(entry_no,entry_date,period_id,description,source_type,source_id,status,created_by) VALUES(?,?,?,'duplicate source','ci_test',77,'draft',?)");
        $q->execute(['CI-DUP-'.str_replace('_','-',$database),'2026-12-27',$period,$uid]);
    } catch(PDOException $e) { $duplicateSourceBlocked=true; }
    expect($duplicateSourceBlocked, "{$database}: duplicate source event cannot post a second journal entry");

    $db->exec("UPDATE journal_entries SET status='posted',posted_by={$uid},posted_at=NOW() WHERE id={$entry}");
    $blockedUpdate=false;
    try { $db->exec("UPDATE journal_entries SET description='tampered' WHERE id={$entry}"); }
    catch(PDOException $e) { $blockedUpdate=true; }
    expect($blockedUpdate, "{$database}: posted journal entry updates are blocked");
    $blockedLine=false;
    try { $db->exec("INSERT INTO journal_lines(journal_entry_id,line_no,account_id,debit,credit) VALUES({$entry},2,{$account},0,100)"); }
    catch(PDOException $e) { $blockedLine=true; }
    expect($blockedLine, "{$database}: adding lines to posted journal entries is blocked");
}
echo "\nAll disposable MySQL migration integration checks passed.\n";
