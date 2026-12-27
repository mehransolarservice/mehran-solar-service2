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
    'Server-side role guard' => 'function requireRole(array $roles)',
    'Technician assigned-job filter' => 'WHERE j.technician_id=?',
    'Technician can update only assigned jobs' => 'You can update only jobs assigned to you.',
    'Labour is calculated at Rs 4 per watt' => 'round($watts*4,2)',
    'Quotation public token is hashed' => "hash('sha256',\$token)",
    'Quotation link has seven-day expiry' => 'INTERVAL 7 DAY',
    'Approval link only accepts unused response' => 'l.response IS NULL',
    'Approval link checks expiry' => 'l.expires_at>=NOW()',
    'Approval link requires pending quotation' => "q.status=\\'Pending\\'",
    'WhatsApp share link exists' => 'https://wa.me/?text=',
    'Quotation print view exists' => 'window.print()',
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
