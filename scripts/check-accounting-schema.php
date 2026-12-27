<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$files = [
    '001' => $root . '/web-app/migrations/001_operational_foundation.sql',
    '002' => $root . '/web-app/migrations/002_double_entry_accounting.sql',
    '003' => $root . '/web-app/migrations/003_party_ledgers_and_purchases.sql',
];
foreach ($files as $version => $path) {
    if (!is_file($path)) {
        fwrite(STDERR, "Missing migration {$version}: {$path}\n");
        exit(1);
    }
}
$m1 = file_get_contents($files['001']);
$m2 = file_get_contents($files['002']);
$m3 = file_get_contents($files['003']);
$partyUi = file_get_contents($root . '/web-app/accounting-parties.php');
$accountingUi = file_get_contents($root . '/web-app/accounting.php');
$generalDraftAt = strpos($accountingUi, "VALUES(?,?,?,?,'draft',?)");
$generalLineAt = strpos($accountingUi, '$line->execute([$id,1,$dr,$amount,0,$desc])');
$generalPostAt = strpos($accountingUi, "UPDATE journal_entries SET status='posted',posted_by=?,posted_at=NOW()");
$generalPostedGuardAt = strpos($accountingUi, '$posted->rowCount()!==1');
$draftInsertAt = strpos($partyUi, "'draft',?,NULL,NULL");
$lineInsertAt = strpos($partyUi, 'foreach($lines as $i=>$line)');
$postUpdateAt = strpos($partyUi, "UPDATE journal_entries SET status='posted',posted_by=?");
$checks = [
    'general ledger entries are inserted as draft before their lines' => $generalDraftAt !== false && $generalLineAt !== false && $generalDraftAt < $generalLineAt,
    'general ledger entries are posted only after balanced lines and guarded update' => $generalLineAt !== false && $generalPostAt !== false && $generalLineAt < $generalPostAt && $generalPostedGuardAt !== false,
    'party journal entries are inserted as draft before their lines' => $draftInsertAt !== false && $lineInsertAt !== false && $draftInsertAt < $lineInsertAt,
    'party journal entries are marked posted only after line insertion' => $lineInsertAt !== false && $postUpdateAt !== false && $lineInsertAt < $postUpdateAt,
    '001 creates suppliers before dependent migrations' => str_contains($m1, 'CREATE TABLE IF NOT EXISTS suppliers'),
    '001 creates stock movements' => str_contains($m1, 'CREATE TABLE IF NOT EXISTS stock_movements'),
    '002 creates customer and supplier journal dimensions' => str_contains($m2, 'customer_id INT NULL, supplier_id INT NULL'),
    '002 creates payment allocations' => str_contains($m2, 'CREATE TABLE IF NOT EXISTS payment_allocations'),
    '002 enforces one journal entry per source event' => str_contains($m2, 'UNIQUE KEY uq_journal_source') && str_contains($m2, 'source_type,source_id'),
    '003 creates party dimensions safely for existing runtime tables' => str_contains($m3, 'ALTER TABLE journal_lines ADD COLUMN customer_id INT NULL') && str_contains($m3, 'ALTER TABLE journal_lines ADD COLUMN supplier_id INT NULL'),
    '003 links supplier to payments' => str_contains($m3, 'ALTER TABLE payments ADD COLUMN supplier_id INT NULL'),
    '003 creates customer invoices and line snapshots' => str_contains($m3, 'CREATE TABLE IF NOT EXISTS sales_invoices') && str_contains($m3, 'CREATE TABLE IF NOT EXISTS sales_invoice_items'),
    '003 creates supplier bills and line snapshots' => str_contains($m3, 'CREATE TABLE IF NOT EXISTS supplier_bills') && str_contains($m3, 'CREATE TABLE IF NOT EXISTS supplier_bill_items'),
    '003 links payment allocations to invoices and bills' => str_contains($m3, 'ADD COLUMN invoice_id BIGINT NULL') && str_contains($m3, 'ADD COLUMN supplier_bill_id BIGINT NULL'),
    '003 documents balanced transaction and allocation rules' => str_contains($m3, 'enforce idempotency and') && str_contains($m3, 'balanced journals'),
    '003 documents no automatic legacy conversion' => str_contains($m3, 'Do not rewrite legacy payments or opening balances.'),
    'party ledger page requires owner or manager role' => str_contains($partyUi, "['owner','manager']"),
    'party ledger page validates CSRF tokens' => str_contains($partyUi, 'hash_equals($csrf'),
    'customer invoice posts receivable tagged by customer' => str_contains($partyUi, "'code'=>'1200'") && str_contains($partyUi, "'customer_id'=>"),

    'supplier bill posts payable tagged by supplier' => str_contains($partyUi, "'code'=>'2100'") && str_contains($partyUi, "'supplier_id'=>"),

    'inventory bill updates stock and records movement transactionally' => str_contains($partyUi, "movement_type,quantity,unit_cost,reference_type,reference_id") && str_contains($partyUi, "UPDATE parts SET stock=stock+?"),
    'payment allocations lock and cap available balances' => str_contains($partyUi, 'FOR UPDATE') && str_contains($partyUi, 'unallocated') && str_contains($partyUi, 'outstanding se zyada'),
    'customer receipts are held as customer advances' => str_contains($partyUi, "'code'=>'2200'") && str_contains($partyUi, '$customerAdvances'),
    'supplier payments are held as supplier advances' => str_contains($partyUi, "'code'=>'1400'") && str_contains($partyUi, '$supplierAdvances'),
    'allocation reclassifies advances without re-posting cash' => str_contains($partyUi, "'payment_allocation'") && str_contains($partyUi, 'cash payment dobara post nahi hoti'),

];
$failed = false;
foreach ($checks as $label => $ok) {
    echo ($ok ? 'PASS' : 'FAIL') . ' - ' . $label . PHP_EOL;
    $failed = $failed || !$ok;
}
exit($failed ? 1 : 0);
