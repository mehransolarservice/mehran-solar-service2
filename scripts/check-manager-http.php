<?php
declare(strict_types=1);

$base = 'http://127.0.0.1:8088';
$cookie = sys_get_temp_dir() . '/mss-manager-http-owner.cookies';
$techCookie = sys_get_temp_dir() . '/mss-manager-http-tech.cookies';
$mode = $argv[1] ?? 'verify';

function requestPage(string $url, string $cookieFile, ?array $post = null): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_COOKIEJAR => $cookieFile,
        CURLOPT_COOKIEFILE => $cookieFile,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => ['Accept: text/html'],
    ]);
    if ($post !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $body = curl_exec($ch);
    if ($body === false) {
        $error = curl_error($ch);
        curl_close($ch);
        throw new RuntimeException('HTTP request failed: ' . $error);
    }
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $location = (string)curl_getinfo($ch, CURLINFO_REDIRECT_URL);
    curl_close($ch);
    return ['status' => $status, 'body' => (string)$body, 'location' => $location];
}
function expect(bool $ok, string $label): void {
    echo ($ok ? 'PASS' : 'FAIL') . ' - ' . $label . PHP_EOL;
    if (!$ok) throw new RuntimeException('HTTP acceptance check failed: ' . $label);
}
function csrf(string $html): string {
    if (!preg_match('/name="_csrf" value="([a-f0-9]{64})"/', $html, $m)) {
        throw new RuntimeException('CSRF token not found in rendered page.');
    }
    return $m[1];
}
function waitForServer(string $base): void {
    for ($i=0; $i<30; $i++) {
        $r = @file_get_contents($base . '/');
        if ($r !== false) return;
        usleep(250000);
    }
    throw new RuntimeException('PHP built-in server did not become ready.');
}

waitForServer($base);
if ($mode === 'setup') {
    @unlink($cookie);
    $page = requestPage($base . '/', $cookie);
    expect($page['status'] === 200 && str_contains($page['body'], 'First-time secure setup'), 'first-run setup page is reachable');
    $post = [
        '_csrf' => csrf($page['body']),
        'setup' => '1',
        'host' => getenv('MYSQL_HOST') ?: '127.0.0.1',
        'dbname' => getenv('MYSQL_DATABASE') ?: 'mss_http_test',
        'dbuser' => getenv('MYSQL_USER') ?: 'root',
        'dbpass' => getenv('MYSQL_PASSWORD') ?: 'root',
        'owner' => 'CI Test Owner',
        'email' => 'owner@example.test',
        'password' => 'CI-Test-Password-2026!',
    ];
    $done = requestPage($base . '/', $cookie, $post);
    expect(in_array($done['status'], [302,303], true), 'first-run setup creates the owner and redirects');
    $dash = requestPage($base . '/', $cookie);
    expect($dash['status'] === 200 && str_contains($dash['body'], 'Dashboard'), 'owner session opens the manager dashboard');
    echo "Setup phase complete; migrations can now be applied.\n";
    exit(0);
}

expect(is_file($cookie), 'owner session cookie from setup phase exists');
$owner = requestPage($base . '/', $cookie);
expect($owner['status'] === 200 && str_contains($owner['body'], 'Dashboard'), 'owner session remains authenticated after migrations');
$customerPage = requestPage($base . '/?tab=customers', $cookie);
expect($customerPage['status'] === 200 && str_contains($customerPage['body'], 'Add Customer'), 'owner customer form is reachable');
$token = csrf($customerPage['body']);
$bad = requestPage($base . '/', $cookie, ['add'=>'1','type'=>'customer','name'=>'CSRF Attack','phone'=>'000','address'=>'','notes'=>'']);
expect($bad['status'] === 403, 'POST without CSRF token is rejected');

$addCustomer = requestPage($base . '/', $cookie, [
    '_csrf'=>$token,'add'=>'1','type'=>'customer','name'=>'HTTP Test Customer',
    'phone'=>'03000000000','address'=>'Hyderabad','notes'=>'CI acceptance test'
]);
expect($addCustomer['status'] === 200 && str_contains($addCustomer['body'], 'Record save ho gaya.'), 'owner can create a customer');
$pdo = new PDO(
    'mysql:host=' . (getenv('MYSQL_HOST') ?: '127.0.0.1') . ';dbname=' . (getenv('MYSQL_DATABASE') ?: 'mss_http_test') . ';charset=utf8mb4',
    getenv('MYSQL_USER') ?: 'root',
    getenv('MYSQL_PASSWORD') ?: 'root',
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]
);
$customerId = (int)$pdo->query("SELECT id FROM customers WHERE phone='03000000000' ORDER BY id DESC LIMIT 1")->fetchColumn();
expect($customerId > 0, 'customer record persisted in MySQL');
$teamPage = requestPage($base . '/?tab=team', $cookie);
expect($teamPage['status'] === 200 && str_contains($teamPage['body'], 'Team'), 'owner team workspace is reachable');

$team = requestPage($base . '/', $cookie, [
    '_csrf'=>csrf($teamPage['body']),'team_add'=>'1','staff_name'=>'CI Technician',
    'staff_email'=>'tech@example.test','staff_password'=>'CI-Tech-Password-2026!'
]);
expect($team['status'] === 200 && str_contains($team['body'], 'Technician account create ho gaya.'), 'owner can create a technician account');
$techId = (int)$pdo->query("SELECT id FROM users WHERE email='tech@example.test' AND role='technician'")->fetchColumn();
expect($techId > 0, 'technician account persisted with technician role');
$jobsPage = requestPage($base . '/?tab=jobs', $cookie);
expect($jobsPage['status'] === 200 && str_contains($jobsPage['body'], 'New Job Card'), 'owner repair job form is reachable');

$job = requestPage($base . '/', $cookie, [
    '_csrf'=>csrf($jobsPage['body']),'add'=>'1','type'=>'job','customer_id'=>(string)$customerId,
    'equipment'=>'Solar inverter','brand'=>'Inverex','model'=>'CI Model','fault'=>'Not starting',
    'diagnosis'=>'Pending inspection','technician_id'=>(string)$techId,'status'=>'Received','estimate'=>'0'
]);
expect($job['status'] === 200 && str_contains($job['body'], 'Record save ho gaya.'), 'owner can create and assign a repair job');
$jobId = (int)$pdo->query("SELECT id FROM jobs WHERE customer_id={$customerId} AND technician_id={$techId} ORDER BY id DESC LIMIT 1")->fetchColumn();
expect($jobId > 0, 'repair job is stored with the assigned technician');

@unlink($techCookie);
$loginPage = requestPage($base . '/?login', $techCookie);
expect($loginPage['status'] === 200 && str_contains($loginPage['body'], 'Login'), 'technician login page is reachable');
$login = requestPage($base . '/', $techCookie, [
    '_csrf'=>csrf($loginPage['body']),'login'=>'1','email'=>'tech@example.test',
    'password'=>'CI-Tech-Password-2026!'
]);
expect(in_array($login['status'],[302,303],true), 'technician credentials authenticate');
$techDash = requestPage($base . '/?tab=jobs', $techCookie);
expect($techDash['status'] === 200 && str_contains($techDash['body'], 'Repair Job Cards'), 'technician session opens the assigned-jobs workspace');
$assignedCount = (int)$pdo->query("SELECT COUNT(*) FROM jobs WHERE technician_id={$techId}")->fetchColumn();
$jobSerial = (string)$pdo->query("SELECT serial_no FROM jobs WHERE id={$jobId}")->fetchColumn();
echo 'TECH_DIAG_ASSIGNED_COUNT=' . $assignedCount . ' TECH_DIAG_SERIAL=' . $jobSerial . ' PAGE_HAS_SERIAL=' . (str_contains($techDash['body'], $jobSerial) ? 'yes' : 'no') . PHP_EOL;
if (!str_contains($techDash['body'], $jobSerial)) { $pos = strpos($techDash['body'], 'Repair Job Cards'); echo 'TECH_PAGE_SECTION=' . substr(preg_replace('/\\s+/', ' ', strip_tags(substr($techDash['body'], $pos ?: 0))), 0, 1200) . PHP_EOL; }
expect(str_contains($techDash['body'], $jobSerial), 'technician dashboard displays assigned repair job');
$forbidden = requestPage($base . '/accounting.php', $techCookie);
expect($forbidden['status'] === 403, 'technician is denied access to accounting workspace');
$techCsrf = csrf($techDash['body']);
$progress = requestPage($base . '/', $techCookie, [
    '_csrf'=>$techCsrf,'status_update'=>'1','job_id'=>(string)$jobId,'status'=>'Inspection'
]);
expect($progress['status'] === 200 && str_contains($progress['body'], 'Job status update ho gaya.'), 'technician can update an assigned job to an allowed status');
$wrongJob = requestPage($base . '/', $techCookie, [
    '_csrf'=>$techCsrf,'status_update'=>'1','job_id'=>(string)($jobId+99999),'status'=>'Ready'
]);
expect($wrongJob['status'] === 404, 'technician cannot update a job that is not assigned or does not exist');

$acct = requestPage($base . '/accounting.php', $cookie);
expect($acct['status'] === 200 && str_contains($acct['body'], 'Trial Balance'), 'owner can open accounting workspace after migrations');
$cash = requestPage($base . '/accounting.php', $cookie, [
    '_csrf'=>csrf($acct['body']),'record_cash'=>'1','kind'=>'income','amount'=>'1250',
    'method'=>'Cash','entry_date'=>date('Y-m-d'),'description'=>'HTTP test receipt'
]);
expect($cash['status'] === 200 && str_contains($cash['body'], 'Cashbook transaction and balanced journal entry posted.'), 'cash receipt posts through the protected accounting journal');
$posted = (int)$pdo->query("SELECT COUNT(*) FROM journal_entries e JOIN journal_lines l ON l.journal_entry_id=e.id WHERE e.status='posted' AND e.description='HTTP test receipt'")->fetchColumn();
expect($posted === 2, 'cash receipt has a posted journal entry with two balanced lines');
$payment = (int)$pdo->query("SELECT COUNT(*) FROM payments WHERE memo='HTTP test receipt' AND amount=1250")->fetchColumn();
expect($payment === 1, 'cash receipt is recorded once in the payments table');


$parties = requestPage($base . '/accounting-parties.php', $cookie);
expect($parties['status'] === 200 && str_contains($parties['body'], 'Customer & Supplier Balances'), 'owner can open customer and supplier ledgers');

$supplier = requestPage($base . '/accounting-parties.php', $cookie, [
    '_csrf'=>csrf($parties['body']),'supplier_add'=>'1','supplier_name'=>'HTTP Test Supplier',
    'phone'=>'03000000001','email'=>'supplier@example.test','address'=>'Hyderabad','notes'=>'CI acceptance test'
]);
expect($supplier['status'] === 200 && str_contains($supplier['body'], 'Supplier record saved.'), 'owner can create a supplier');
$supplierId = (int)$pdo->query("SELECT id FROM suppliers WHERE name='HTTP Test Supplier' ORDER BY id DESC LIMIT 1")->fetchColumn();
expect($supplierId > 0, 'supplier record persisted in MySQL');

$invoiceDate = date('Y-m-d');
$invoice = requestPage($base . '/accounting-parties.php', $cookie, [
    '_csrf'=>csrf($supplier['body']),'invoice_add'=>'1','customer_id'=>(string)$customerId,
    'invoice_date'=>$invoiceDate,'due_date'=>'','description'=>'HTTP test customer invoice',
    'amount'=>'3500','income_account'=>'4000'
]);
expect($invoice['status'] === 200 && str_contains($invoice['body'], 'posted to Accounts Receivable'), 'owner can create and post a customer invoice');
$invoiceId = (int)$pdo->query("SELECT id FROM sales_invoices WHERE customer_id={$customerId} AND description='HTTP test customer invoice' ORDER BY id DESC LIMIT 1")->fetchColumn();
expect($invoiceId > 0, 'customer invoice persisted in MySQL');

$bill = requestPage($base . '/accounting-parties.php', $cookie, [
    '_csrf'=>csrf($invoice['body']),'supplier_bill_add'=>'1','supplier_id'=>(string)$supplierId,
    'bill_no'=>'CI-SUP-001','bill_date'=>$invoiceDate,'due_date'=>'',
    'description'=>'HTTP test supplier purchase','amount'=>'1800','part_id'=>'0','quantity'=>'1'
]);
expect($bill['status'] === 200 && str_contains($bill['body'], 'Supplier bill CI-SUP-001 posted'), 'owner can post a supplier bill');
$billId = (int)$pdo->query("SELECT id FROM supplier_bills WHERE supplier_id={$supplierId} AND bill_no='CI-SUP-001'")->fetchColumn();
expect($billId > 0, 'supplier bill persisted in MySQL');

$receipt = requestPage($base . '/accounting-parties.php', $cookie, [
    '_csrf'=>csrf($bill['body']),'party_payment'=>'1','party_type'=>'customer',
    'party_id'=>'c:'.$customerId,'amount'=>'1000','method'=>'Cash',
    'paid_on'=>$invoiceDate,'memo'=>'HTTP test customer receipt'
]);
expect($receipt['status'] === 200 && str_contains($receipt['body'], 'Party payment saved and posted.'), 'customer receipt is posted to the party ledger');
$receiptId = (int)$pdo->query("SELECT id FROM payments WHERE customer_id={$customerId} AND memo='HTTP test customer receipt' ORDER BY id DESC LIMIT 1")->fetchColumn();
expect($receiptId > 0, 'customer receipt persisted in MySQL');

$customerAllocation = requestPage($base . '/accounting-parties.php', $cookie, [
    '_csrf'=>csrf($receipt['body']),'allocate_payment'=>'1','payment_id'=>(string)$receiptId,
    'target_type'=>'invoice','target_id'=>(string)$invoiceId,'allocation_amount'=>'1000'
]);
expect($customerAllocation['status'] === 200 && str_contains($customerAllocation['body'], 'Payment allocation saved'), 'customer receipt can be allocated to its invoice');
$customerAllocated = (int)$pdo->query("SELECT COUNT(*) FROM payment_allocations WHERE payment_id={$receiptId} AND invoice_id={$invoiceId} AND allocated_amount=1000")->fetchColumn();
expect($customerAllocated === 1, 'customer invoice allocation persisted');

$customerOverpay = requestPage($base . '/accounting-parties.php', $cookie, [
    '_csrf'=>csrf($customerAllocation['body']),'party_payment'=>'1','party_type'=>'customer',
    'party_id'=>'c:'.$customerId,'amount'=>'3000','method'=>'Cash',
    'paid_on'=>$invoiceDate,'memo'=>'HTTP test customer overpay guard'
]);
expect($customerOverpay['status'] === 200 && str_contains($customerOverpay['body'], 'Party payment saved and posted.'), 'customer overpayment test receipt is recorded');
$customerOverpayId = (int)$pdo->query("SELECT id FROM payments WHERE customer_id={$customerId} AND memo='HTTP test customer overpay guard' ORDER BY id DESC LIMIT 1")->fetchColumn();
$customerOverpayAttempt = requestPage($base . '/accounting-parties.php', $cookie, [
    '_csrf'=>csrf($customerOverpay['body']),'allocate_payment'=>'1','payment_id'=>(string)$customerOverpayId,
    'target_type'=>'invoice','target_id'=>(string)$invoiceId,'allocation_amount'=>'3000'
]);
expect(str_contains($customerOverpayAttempt['body'], 'Allocation invoice outstanding se zyada hai.'), 'customer allocation cannot exceed invoice outstanding');
$customerOverpayRows = (int)$pdo->query("SELECT COUNT(*) FROM payment_allocations WHERE payment_id={$customerOverpayId}")->fetchColumn();
expect($customerOverpayRows === 0, 'rejected customer over-allocation leaves no allocation row');

$supplierPaymentPage = requestPage($base . '/accounting-parties.php', $cookie);
expect($supplierPaymentPage['status'] === 200, 'party ledger page reloads before supplier payment');
$supplierPayment = requestPage($base . '/accounting-parties.php', $cookie, [
    '_csrf'=>csrf($supplierPaymentPage['body']),'party_payment'=>'1','party_type'=>'supplier',
    'party_id'=>'s:'.$supplierId,'amount'=>'500','method'=>'Cash',
    'paid_on'=>$invoiceDate,'memo'=>'HTTP test supplier payment'
]);
if (!($supplierPayment['status'] === 200 && str_contains($supplierPayment['body'], 'Party payment saved and posted.'))) { fwrite(STDERR, "SUPPLIER_PAYMENT_HTTP_STATUS=".$supplierPayment['status']."\nSUPPLIER_PAYMENT_RESPONSE=\n".substr(strip_tags($supplierPayment['body']),0,1800)."\n"); }
expect($supplierPayment['status'] === 200 && str_contains($supplierPayment['body'], 'Party payment saved and posted.'), 'supplier payment is posted to the party ledger');
$supplierPaymentId = (int)$pdo->query("SELECT id FROM payments WHERE supplier_id={$supplierId} AND memo='HTTP test supplier payment' ORDER BY id DESC LIMIT 1")->fetchColumn();
expect($supplierPaymentId > 0, 'supplier payment persisted in MySQL');

$supplierAllocation = requestPage($base . '/accounting-parties.php', $cookie, [
    '_csrf'=>csrf($supplierPayment['body']),'allocate_payment'=>'1','payment_id'=>(string)$supplierPaymentId,
    'target_type'=>'supplier_bill','target_id'=>(string)$billId,'allocation_amount'=>'500'
]);
expect($supplierAllocation['status'] === 200 && str_contains($supplierAllocation['body'], 'Payment allocation saved'), 'supplier payment can be allocated to its bill');
$supplierAllocated = (int)$pdo->query("SELECT COUNT(*) FROM payment_allocations WHERE payment_id={$supplierPaymentId} AND supplier_bill_id={$billId} AND allocated_amount=500")->fetchColumn();
expect($supplierAllocated === 1, 'supplier bill allocation persisted');

$supplierOverpay = requestPage($base . '/accounting-parties.php', $cookie, [
    '_csrf'=>csrf($supplierAllocation['body']),'party_payment'=>'1','party_type'=>'supplier',
    'party_id'=>'s:'.$supplierId,'amount'=>'2000','method'=>'Cash',
    'paid_on'=>$invoiceDate,'memo'=>'HTTP test supplier overpay guard'
]);
expect($supplierOverpay['status'] === 200 && str_contains($supplierOverpay['body'], 'Party payment saved and posted.'), 'supplier overpayment test payment is recorded');
$supplierOverpayId = (int)$pdo->query("SELECT id FROM payments WHERE supplier_id={$supplierId} AND memo='HTTP test supplier overpay guard' ORDER BY id DESC LIMIT 1")->fetchColumn();
$supplierOverpayAttempt = requestPage($base . '/accounting-parties.php', $cookie, [
    '_csrf'=>csrf($supplierOverpay['body']),'allocate_payment'=>'1','payment_id'=>(string)$supplierOverpayId,
    'target_type'=>'supplier_bill','target_id'=>(string)$billId,'allocation_amount'=>'2000'
]);
expect(str_contains($supplierOverpayAttempt['body'], 'Allocation bill outstanding se zyada hai.'), 'supplier allocation cannot exceed bill outstanding');
$supplierOverpayRows = (int)$pdo->query("SELECT COUNT(*) FROM payment_allocations WHERE payment_id={$supplierOverpayId}")->fetchColumn();
expect($supplierOverpayRows === 0, 'rejected supplier over-allocation leaves no allocation row');

$allocationEntries = (int)$pdo->query("SELECT COUNT(*) FROM journal_entries WHERE status='posted' AND source_type='payment_allocation'")->fetchColumn();
expect($allocationEntries === 2, 'customer and supplier allocations each post a balanced journal event');

echo "\nAll manager HTTP acceptance checks passed.\n";
