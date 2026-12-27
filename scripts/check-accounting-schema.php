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
$checks = [
    '001 creates suppliers before dependent migrations' => str_contains($m1, 'CREATE TABLE IF NOT EXISTS suppliers'),
    '001 creates stock movements' => str_contains($m1, 'CREATE TABLE IF NOT EXISTS stock_movements'),
    '002 creates customer and supplier journal dimensions' => str_contains($m2, 'customer_id INT NULL, supplier_id INT NULL'),
    '002 creates payment allocations' => str_contains($m2, 'CREATE TABLE IF NOT EXISTS payment_allocations'),
    '003 creates party dimensions safely for existing runtime tables' => str_contains($m3, 'ALTER TABLE journal_lines ADD COLUMN customer_id INT NULL') && str_contains($m3, 'ALTER TABLE journal_lines ADD COLUMN supplier_id INT NULL'),
    '003 links supplier to payments' => str_contains($m3, 'ALTER TABLE payments ADD COLUMN supplier_id INT NULL'),
    '003 creates customer invoices and line snapshots' => str_contains($m3, 'CREATE TABLE IF NOT EXISTS sales_invoices') && str_contains($m3, 'CREATE TABLE IF NOT EXISTS sales_invoice_items'),
    '003 creates supplier bills and line snapshots' => str_contains($m3, 'CREATE TABLE IF NOT EXISTS supplier_bills') && str_contains($m3, 'CREATE TABLE IF NOT EXISTS supplier_bill_items'),
    '003 links payment allocations to invoices and bills' => str_contains($m3, 'ADD COLUMN invoice_id BIGINT NULL') && str_contains($m3, 'ADD COLUMN supplier_bill_id BIGINT NULL'),
    '003 documents balanced transaction and allocation rules' => str_contains($m3, 'enforce idempotency and') && str_contains($m3, 'balanced journals'),
    '003 documents no automatic legacy conversion' => str_contains($m3, 'Do not rewrite legacy payments or opening balances.'),
];
$failed = false;
foreach ($checks as $label => $ok) {
    echo ($ok ? 'PASS' : 'FAIL') . ' - ' . $label . PHP_EOL;
    $failed = $failed || !$ok;
}
exit($failed ? 1 : 0);
