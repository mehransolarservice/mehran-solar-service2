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
    '003 declares 001 and 002 prerequisites' => str_contains($m3, 'migrations 001_operational_foundation.sql and 002_double_entry_accounting.sql'),
    '003 links supplier to payments' => str_contains($m3, 'ADD COLUMN supplier_id INT NULL'),
    '003 adds supplier purchase headers' => str_contains($m3, 'CREATE TABLE IF NOT EXISTS supplier_purchases'),
    '003 snapshots purchase line quantities and costs' => str_contains($m3, 'CREATE TABLE IF NOT EXISTS supplier_purchase_items') && str_contains($m3, 'unit_cost DECIMAL(14,2)'),
    '003 links received purchase items to unique stock movements' => str_contains($m3, 'ADD UNIQUE KEY uq_stock_purchase_item (purchase_item_id)'),
    '003 documents allocation cap and transaction rules' => str_contains($m3, 'allocation totals <= payment amount'),
    '003 documents no automatic legacy conversion' => str_contains($m3, 'Never auto-convert historical payments'),
];
$failed = false;
foreach ($checks as $label => $ok) {
    echo ($ok ? 'PASS' : 'FAIL') . ' - ' . $label . PHP_EOL;
    $failed = $failed || !$ok;
}
exit($failed ? 1 : 0);
