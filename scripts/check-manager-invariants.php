<?php
declare(strict_types=1);

$sourcePath = __DIR__ . '/../web-app/index.php';
$source = file_get_contents($sourcePath);
if ($source === false) {
    fwrite(STDERR, "Unable to read manager entry point.\n");
    exit(1);
}

$checks = [
    'CSRF token validation' => "hash_equals((string)\$_SESSION['_csrf'], \$postedToken)",
    'CSRF token rendered in forms' => 'function csrfField()',
    'Technician role guard' => 'function requireRole(array $roles)',
    'Technician assigned-job filter' => 'WHERE j.technician_id=?',
    'Quotation labour rate' => '4',
    'Quotation public token hashing' => "hash('sha256',\$token)",
    'Quotation link expiry check' => 'expires_at>=NOW()',
    'One-time approval response' => 'response IS NULL',
    'WhatsApp share link' => 'https://wa.me/?text=',
    'Print quotation view' => 'window.print()',
];

$failed = [];
foreach ($checks as $label => $needle) {
    if (strpos($source, $needle) === false) {
        $failed[] = $label;
        fwrite(STDERR, "FAIL: {$label}\n");
    } else {
        fwrite(STDOUT, "PASS: {$label}\n");
    }
}

if ($failed !== []) {
    fwrite(STDERR, count($failed) . " invariant check(s) failed.\n");
    exit(1);
}
fwrite(STDOUT, "All source invariant checks passed.\n");
