<?php
declare(strict_types=1);
session_start();
date_default_timezone_set('Asia/Karachi');
if (empty($_SESSION['uid']) || !in_array($_SESSION['role'] ?? '', ['owner','manager'], true)) {
    http_response_code(403); exit('Owner or manager access required.');
}
$cfgFile=__DIR__.'/storage/config.php';
if (!is_file($cfgFile)) { http_response_code(503); exit('Main app setup is required first.'); }
$c=require $cfgFile;
$d=new PDO("mysql:host=".$c['host'].";dbname=".$c['name'].";charset=utf8mb4",$c['user'],$c['pass'],[
 PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC
]);
function pe($v): string { return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8'); }
if (empty($_SESSION['party_csrf'])) $_SESSION['party_csrf']=bin2hex(random_bytes(32));
$csrf=$_SESSION['party_csrf'];
if($_SERVER['REQUEST_METHOD']==='POST' && !hash_equals($csrf,(string)($_POST['_csrf']??''))){http_response_code(403);exit('Security token invalid. Reload and retry.');}
$required=[
 'suppliers'=>'SELECT id FROM suppliers LIMIT 0',
 'stock_movements'=>'SELECT id FROM stock_movements LIMIT 0',
 'journal_lines_party'=>'SELECT customer_id,supplier_id FROM journal_lines LIMIT 0',
 'payments_supplier'=>'SELECT supplier_id FROM payments LIMIT 0',
 'sales_invoices'=>'SELECT id FROM sales_invoices LIMIT 0',
 'supplier_bills'=>'SELECT id FROM supplier_bills LIMIT 0',
 'payment_allocations'=>'SELECT invoice_id,supplier_bill_id FROM payment_allocations LIMIT 0'
];
$missing=[];
foreach($required as $name=>$sql){try{$d->query($sql);}catch(Throwable $e){$missing[]=$name;}}
if($missing){http_response_code(503);?><!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Party ledgers · Mehran Manager</title></head><body style="font:16px system-ui;background:#f1f5fa;color:#172b45;padding:24px"><main style="max-width:720px;margin:auto;background:white;padding:24px;border-radius:16px"><h2>Customer & Supplier Ledgers</h2><p>Is module ko chalane se pehle Migration 001, 002 aur 003 test database par apply karna zaroori hai.</p><p>Missing schema checks: <?=pe(implode(', ',$missing))?></p><p>Production database par migration abhi apply nahi ki gayi. Pehle backup aur separate test copy par compatibility check karein.</p><a href="accounting.php">Back to Accounting</a></main></body></html><?php exit;}
function periodFor(PDO $d,string $date): int {
 $ts=strtotime($date);if($ts===false)throw new RuntimeException('Invalid transaction date.');
 $year=(int)date('Y',$ts);$from=sprintf('%04d-01-01',$year);$to=sprintf('%04d-12-31',$year);
 $q=$d->prepare('SELECT id,status FROM accounting_periods WHERE starts_on=? AND ends_on=? FOR UPDATE');$q->execute([$from,$to]);$p=$q->fetch();
 if(!$p){$d->prepare("INSERT INTO accounting_periods(period_name,starts_on,ends_on,status) VALUES(?,?,?,'open')")->execute([(string)$year,$from,$to]);return (int)$d->lastInsertId();}
 if($p['status']!=='open')throw new RuntimeException('Accounting period is closed.');
 return (int)$p['id'];
}
function accountId(PDO $d,string $code): int {
 $q=$d->prepare('SELECT id FROM chart_of_accounts WHERE account_code=? AND is_active=1');$q->execute([$code]);$id=(int)$q->fetchColumn();
 if(!$id)throw new RuntimeException('Required active account missing: '.$code);return $id;
}
function postPartyEntry(PDO $d,string $date,string $desc,string $source,int $sourceId,array $lines): int {
 if(count($lines)<2)throw new RuntimeException('Journal requires at least two lines.');
 $period=periodFor($d,$date);$debits=0.0;$credits=0.0;
 foreach($lines as $line){$dr=round((float)$line['debit'],2);$cr=round((float)$line['credit'],2);
  if(($dr>0 && $cr>0)||($dr<=0 && $cr<=0))throw new RuntimeException('Each journal line must have exactly one positive side.');
  accountId($d,(string)$line['code']);$debits+=$dr;$credits+=$cr;
 }
 if(abs($debits-$credits)>0.009)throw new RuntimeException('Journal is not balanced.');
 $entryNo='MSS-JE-'.date('YmdHis').'-'.random_int(1000,9999);
 $d->prepare("INSERT INTO journal_entries(entry_no,entry_date,period_id,description,source_type,source_id,status,created_by,posted_by,posted_at) VALUES(?,?,?,?,?,?,'draft',?,NULL,NULL)")
   ->execute([$entryNo,$date,$period,$desc,$source,$sourceId,(int)$_SESSION['uid']]);
 $entryId=(int)$d->lastInsertId();
 $ins=$d->prepare('INSERT INTO journal_lines(journal_entry_id,line_no,account_id,debit,credit,description,customer_id,supplier_id) VALUES(?,?,?,?,?,?,?,?)');
 foreach($lines as $i=>$line){$ins->execute([$entryId,$i+1,accountId($d,(string)$line['code']),round((float)$line['debit'],2),round((float)$line['credit'],2),$desc,$line['customer_id']??null,$line['supplier_id']??null]);}
 $d->prepare("UPDATE journal_entries SET status='posted',posted_by=?,posted_at=NOW() WHERE id=? AND status='draft'")->execute([(int)$_SESSION['uid'],$entryId]);
 if($d->query("SELECT status FROM journal_entries WHERE id=".(int)$entryId)->fetchColumn()!=='posted')throw new RuntimeException('Journal entry could not be posted.');
 return $entryId;
}
function cashCode(string $method): string {
 return match(strtolower(trim($method))){'bank'=>'1110','jazzcash','easypaisa','digital wallet'=>'1120',default=>'1100'};
}
$msg='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 try{
  $d->beginTransaction();
  if(isset($_POST['supplier_add'])){
   $name=trim((string)$_POST['supplier_name']);if($name==='')throw new RuntimeException('Supplier name required.');
   $d->prepare('INSERT INTO suppliers(name,phone,email,address,notes) VALUES(?,?,?,?,?)')->execute([$name,trim((string)$_POST['phone']),trim((string)$_POST['email']),trim((string)$_POST['address']),trim((string)$_POST['notes'])]);
   $msg='Supplier record saved.';
  }elseif(isset($_POST['invoice_add'])){
   $customer=(int)$_POST['customer_id'];$amount=round((float)$_POST['amount'],2);$date=(string)$_POST['invoice_date'];$desc=trim((string)$_POST['description']);$incomeCode=(string)$_POST['income_account'];
   if($amount<=0||$desc==='')throw new RuntimeException('Invoice description aur amount durust enter karein.');
   $q=$d->prepare('SELECT id FROM customers WHERE id=?');$q->execute([$customer]);if(!$q->fetch())throw new RuntimeException('Customer not found.');
   if(!in_array($incomeCode,['4000','4100','4200'],true))throw new RuntimeException('Invalid income account.');
   $no='MSS-INV-'.date('ymd').'-'.random_int(1000,9999);
   $d->prepare("INSERT INTO sales_invoices(invoice_no,customer_id,invoice_date,due_date,description,subtotal,total,status,created_by) VALUES(?,?,?,?,?,?,?,'posted',?)")
     ->execute([$no,$customer,$date,$_POST['due_date']?:null,$desc,$amount,$amount,(int)$_SESSION['uid']]);
   $id=(int)$d->lastInsertId();
   $d->prepare('INSERT INTO sales_invoice_items(invoice_id,description,quantity,unit_price,line_total,income_account_code) VALUES(?,?,?,?,?,?)')->execute([$id,$desc,1,$amount,$amount,$incomeCode]);
   $je=postPartyEntry($d,$date,'Customer invoice '.$no,'sales_invoice',$id,[
    ['code'=>'1200','debit'=>$amount,'credit'=>0,'customer_id'=>$customer],
    ['code'=>$incomeCode,'debit'=>0,'credit'=>$amount]
   ]);
   $d->prepare('UPDATE sales_invoices SET journal_entry_id=? WHERE id=?')->execute([$je,$id]);$msg='Customer invoice '.$no.' posted to Accounts Receivable.';
  }elseif(isset($_POST['supplier_bill_add'])){
   $supplier=(int)$_POST['supplier_id'];$billNo=trim((string)$_POST['bill_no']);$date=(string)$_POST['bill_date'];$desc=trim((string)$_POST['description']);$amount=round((float)$_POST['amount'],2);$part=(int)($_POST['part_id']??0);$qty=(float)($_POST['quantity']??1);
   if($supplier<=0||$billNo===''||$desc===''||$amount<=0)throw new RuntimeException('Supplier bill ki tamam required details enter karein.');
   $q=$d->prepare('SELECT id FROM suppliers WHERE id=? AND is_active=1');$q->execute([$supplier]);if(!$q->fetch())throw new RuntimeException('Active supplier select karein.');
   $partRow=null;
   if($part>0){if($qty<=0)throw new RuntimeException('Quantity must be greater than zero.');$q=$d->prepare('SELECT id,name FROM parts WHERE id=? FOR UPDATE');$q->execute([$part]);$partRow=$q->fetch();if(!$partRow)throw new RuntimeException('Inventory part not found.');$debitCode='1300';}
   else{$qty=1;$debitCode='5900';}
   $d->prepare("INSERT INTO supplier_bills(bill_no,supplier_id,bill_date,due_date,description,subtotal,total,status,created_by) VALUES(?,?,?,?,?,?,?,'posted',?)")
    ->execute([$billNo,$supplier,$date,$_POST['due_date']?:null,$desc,$amount,$amount,(int)$_SESSION['uid']]);
   $id=(int)$d->lastInsertId();
   $unitCost=$part>0?round($amount/$qty,2):$amount;
   $d->prepare('INSERT INTO supplier_bill_items(supplier_bill_id,part_id,description,quantity,unit_cost,line_total) VALUES(?,?,?,?,?,?)')->execute([$id,$part?:null,$desc,$qty,$unitCost,$amount]);
   $je=postPartyEntry($d,$date,'Supplier bill '.$billNo,'supplier_bill',$id,[
    ['code'=>$debitCode,'debit'=>$amount,'credit'=>0],
    ['code'=>'2100','debit'=>0,'credit'=>$amount,'supplier_id'=>$supplier]
   ]);
   $d->prepare('UPDATE supplier_bills SET journal_entry_id=? WHERE id=?')->execute([$je,$id]);
   if($partRow){$d->prepare('UPDATE parts SET stock=stock+?,cost=? WHERE id=?')->execute([$qty,$unitCost,$part]);$d->prepare("INSERT INTO stock_movements(part_id,movement_type,quantity,unit_cost,reference_type,reference_id,note,created_by) VALUES(?,'purchase',?,?,?,?,?,?)")->execute([$part,$qty,$unitCost,'supplier_bill',$id,$billNo.' · '.$desc,(int)$_SESSION['uid']]);}
   $msg='Supplier bill '.$billNo.' posted; inventory updated only for the selected part.';
  }elseif(isset($_POST['party_payment'])){
   $partyType=(string)$_POST['party_type'];$partyRaw=(string)$_POST['party_id'];$expectedPrefix=$partyType==='customer'?'c:':'s:';if(!str_starts_with($partyRaw,$expectedPrefix))throw new RuntimeException('Selected party type aur party name match nahi karte.');$partyId=(int)substr($partyRaw,2);$amount=round((float)$_POST['amount'],2);$date=(string)$_POST['paid_on'];$method=(string)$_POST['method'];$memo=trim((string)$_POST['memo']);$cash=cashCode($method);
   if(!in_array($partyType,['customer','supplier'],true)||$partyId<=0||$amount<=0||$memo==='')throw new RuntimeException('Payment details durust enter karein.');
   if($partyType==='customer'){$q=$d->prepare('SELECT id FROM customers WHERE id=?');$q->execute([$partyId]);if(!$q->fetch())throw new RuntimeException('Customer not found.');
    $d->prepare("INSERT INTO payments(customer_id,kind,amount,method,memo,paid_on) VALUES(?,'income',?,?,?,?)")->execute([$partyId,$amount,$method,$memo,$date]);$pid=(int)$d->lastInsertId();
    $je=postPartyEntry($d,$date,'Customer receipt '.$pid,'party_payment',$pid,[['code'=>$cash,'debit'=>$amount,'credit'=>0],['code'=>'2200','debit'=>0,'credit'=>$amount,'customer_id'=>$partyId]]);
   }else{$q=$d->prepare('SELECT id FROM suppliers WHERE id=?');$q->execute([$partyId]);if(!$q->fetch())throw new RuntimeException('Supplier not found.');
    $d->prepare("INSERT INTO payments(supplier_id,kind,amount,method,memo,paid_on) VALUES(?,'expense',?,?,?,?)")->execute([$partyId,$amount,$method,$memo,$date]);$pid=(int)$d->lastInsertId();
    $je=postPartyEntry($d,$date,'Supplier payment '.$pid,'party_payment',$pid,[['code'=>'1400','debit'=>$amount,'credit'=>0,'supplier_id'=>$partyId],['code'=>$cash,'debit'=>0,'credit'=>$amount]]);
   }
   $msg='Party payment saved and posted. Ab is payment ko relevant invoice/bill ke against allocate karein.';
  }elseif(isset($_POST['allocate_payment'])){
   $payment=(int)$_POST['payment_id'];$targetType=(string)$_POST['target_type'];$target=(int)$_POST['target_id'];$amount=round((float)$_POST['allocation_amount'],2);
   if($amount<=0||!in_array($targetType,['invoice','supplier_bill'],true))throw new RuntimeException('Allocation details invalid.');
   $q=$d->prepare('SELECT * FROM payments WHERE id=? FOR UPDATE');$q->execute([$payment]);$pay=$q->fetch();if(!$pay)throw new RuntimeException('Payment not found.');
   $sum=$d->prepare('SELECT COALESCE(SUM(allocated_amount),0) FROM payment_allocations WHERE payment_id=?');$sum->execute([$payment]);$unallocated=(float)$pay['amount']-(float)$sum->fetchColumn();
   if($amount>$unallocated+0.009)throw new RuntimeException('Allocation payment ke unallocated balance se zyada hai.');
   if($targetType==='invoice'){
    if($pay['kind']!=='income'||empty($pay['customer_id']))throw new RuntimeException('Customer receipt hi invoice ke against allocate ho sakti hai.');
    $q=$d->prepare("SELECT * FROM sales_invoices WHERE id=? AND customer_id=? AND status='posted' FOR UPDATE");$q->execute([$target,(int)$pay['customer_id']]);$targetRow=$q->fetch();if(!$targetRow)throw new RuntimeException('Invoice is not for this customer.');
    $q=$d->prepare('SELECT COALESCE(SUM(pa.allocated_amount),0) FROM payment_allocations pa JOIN payments p ON p.id=pa.payment_id WHERE pa.invoice_id=?');$q->execute([$target]);$outstanding=(float)$targetRow['total']-(float)$q->fetchColumn();if($amount>$outstanding+0.009)throw new RuntimeException('Allocation invoice outstanding se zyada hai.');
    $d->prepare('INSERT INTO payment_allocations(payment_id,invoice_id,allocated_amount,note,created_by) VALUES(?,?,?,?,?)')->execute([$payment,$target,$amount,'Customer receipt allocation',(int)$_SESSION['uid']]);$allocationId=(int)$d->lastInsertId();postPartyEntry($d,(string)$pay['paid_on'],'Apply customer advance to invoice','payment_allocation',$allocationId,[['code'=>'2200','debit'=>$amount,'credit'=>0,'customer_id'=>(int)$pay['customer_id']],['code'=>'1200','debit'=>0,'credit'=>$amount,'customer_id'=>(int)$pay['customer_id']]]);
   }else{
    if($pay['kind']!=='expense'||empty($pay['supplier_id']))throw new RuntimeException('Supplier payment hi supplier bill ke against allocate ho sakti hai.');
    $q=$d->prepare("SELECT * FROM supplier_bills WHERE id=? AND supplier_id=? AND status='posted' FOR UPDATE");$q->execute([$target,(int)$pay['supplier_id']]);$targetRow=$q->fetch();if(!$targetRow)throw new RuntimeException('Bill is not for this supplier.');
    $q=$d->prepare('SELECT COALESCE(SUM(pa.allocated_amount),0) FROM payment_allocations pa JOIN payments p ON p.id=pa.payment_id WHERE pa.supplier_bill_id=?');$q->execute([$target]);$outstanding=(float)$targetRow['total']-(float)$q->fetchColumn();if($amount>$outstanding+0.009)throw new RuntimeException('Allocation bill outstanding se zyada hai.');
    $d->prepare('INSERT INTO payment_allocations(payment_id,supplier_bill_id,allocated_amount,note,created_by) VALUES(?,?,?,?,?)')->execute([$payment,$target,$amount,'Supplier payment allocation',(int)$_SESSION['uid']]);$allocationId=(int)$d->lastInsertId();postPartyEntry($d,(string)$pay['paid_on'],'Apply supplier advance to bill','payment_allocation',$allocationId,[['code'=>'2100','debit'=>$amount,'credit'=>0,'supplier_id'=>(int)$pay['supplier_id']],['code'=>'1400','debit'=>0,'credit'=>$amount,'supplier_id'=>(int)$pay['supplier_id']]]);
   }
   $msg='Payment allocation saved and advance balance transferred to the selected invoice / bill.';
  }else{throw new RuntimeException('Unknown action.');}
  $d->commit();$_SESSION['party_csrf']=bin2hex(random_bytes(32));$csrf=$_SESSION['party_csrf'];
 }catch(Throwable $e){if($d->inTransaction())$d->rollBack();$msg='Action error: '.$e->getMessage();}
}
$customers=$d->query('SELECT id,name,phone FROM customers ORDER BY name')->fetchAll();
$suppliers=$d->query('SELECT id,name,phone FROM suppliers WHERE is_active=1 ORDER BY name')->fetchAll();
$parts=$d->query('SELECT id,name,stock FROM parts ORDER BY name')->fetchAll();
$invoices=$d->query("SELECT i.*,c.name customer, i.total-COALESCE((SELECT SUM(pa.allocated_amount) FROM payment_allocations pa WHERE pa.invoice_id=i.id),0) outstanding FROM sales_invoices i JOIN customers c ON c.id=i.customer_id WHERE i.status='posted' ORDER BY i.id DESC LIMIT 100")->fetchAll();
$bills=$d->query("SELECT b.*,s.name supplier,b.total-COALESCE((SELECT SUM(pa.allocated_amount) FROM payment_allocations pa WHERE pa.supplier_bill_id=b.id),0) outstanding FROM supplier_bills b JOIN suppliers s ON s.id=b.supplier_id WHERE b.status='posted' ORDER BY b.id DESC LIMIT 100")->fetchAll();
$payments=$d->query("SELECT p.*,c.name customer,s.name supplier,p.amount-COALESCE((SELECT SUM(pa.allocated_amount) FROM payment_allocations pa WHERE pa.payment_id=p.id),0) unallocated FROM payments p LEFT JOIN customers c ON c.id=p.customer_id LEFT JOIN suppliers s ON s.id=p.supplier_id WHERE p.customer_id IS NOT NULL OR p.supplier_id IS NOT NULL ORDER BY p.id DESC LIMIT 100")->fetchAll();
$customerBalances=$d->query("SELECT c.id,c.name,c.phone,COALESCE(SUM(CASE WHEN jl.account_id=".(int)accountId($d,'1200')." THEN jl.debit-jl.credit ELSE 0 END),0) balance FROM customers c LEFT JOIN journal_lines jl ON jl.customer_id=c.id GROUP BY c.id ORDER BY balance DESC,c.name")->fetchAll();
$supplierBalances=$d->query("SELECT s.id,s.name,s.phone,COALESCE(SUM(CASE WHEN jl.account_id=".(int)accountId($d,'2100')." THEN jl.credit-jl.debit ELSE 0 END),0) balance FROM suppliers s LEFT JOIN journal_lines jl ON jl.supplier_id=s.id GROUP BY s.id ORDER BY balance DESC,s.name")->fetchAll();
$customerAdvances=$d->query("SELECT c.id,c.name,c.phone,COALESCE(SUM(CASE WHEN jl.account_id=".(int)accountId($d,'2200')." THEN jl.credit-jl.debit ELSE 0 END),0) balance FROM customers c LEFT JOIN journal_lines jl ON jl.customer_id=c.id GROUP BY c.id ORDER BY balance DESC,c.name")->fetchAll();
$supplierAdvances=$d->query("SELECT s.id,s.name,s.phone,COALESCE(SUM(CASE WHEN jl.account_id=".(int)accountId($d,'1400')." THEN jl.debit-jl.credit ELSE 0 END),0) balance FROM suppliers s LEFT JOIN journal_lines jl ON jl.supplier_id=s.id GROUP BY s.id ORDER BY balance DESC,s.name")->fetchAll();
?><!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Party Ledgers · Mehran Manager</title><style>
:root{--navy:#10213b;--gold:#e6a52e;--ink:#172b45;--muted:#64748b;--line:#dce4ee}*{box-sizing:border-box}body{margin:0;background:#f1f5fa;color:var(--ink);font:15px system-ui,Arial}.top{background:var(--navy);color:white;padding:15px 20px;display:flex;justify-content:space-between;gap:10px}.top a{color:#ffdb94;text-decoration:none}.wrap{max-width:1450px;margin:auto;padding:18px}.box{background:#fff;border:1px solid var(--line);border-radius:14px;padding:16px;margin-bottom:14px}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px}input,select{width:100%;padding:11px;border:1px solid #cbd5e1;border-radius:9px;margin:4px 0;background:#fff;color:#172b45}button{padding:11px 15px;border:0;border-radius:9px;background:var(--gold);font-weight:800;color:#172b45}.msg{padding:12px;background:#fff3d7;border:1px solid #f1d18b;border-radius:10px;margin-bottom:14px}.scroll{overflow:auto}table{border-collapse:collapse;width:100%;min-width:650px}th,td{text-align:left;padding:9px;border-bottom:1px solid var(--line)}th{background:#f7f9fc}.muted{color:var(--muted)}h1{font-size:24px;margin:0 0 15px}h2{font-size:18px;margin:0 0 12px}@media(max-width:600px){.wrap{padding:11px}.top{padding:12px;font-size:13px}.box{padding:12px}h1{font-size:21px}.grid{grid-template-columns:1fr}}
</style></head><body><header class="top"><strong>MEHRAN SOLAR SERVICE · PARTY LEDGERS</strong><a href="accounting.php">Back to Accounting</a></header><main class="wrap"><h1>Customer & Supplier Balances</h1><?php if($msg):?><div class="msg"><?=pe($msg)?></div><?php endif;?>
<div class="box"><h2>Add Supplier</h2><form method="post"><input type="hidden" name="_csrf" value="<?=pe($csrf)?>"><div class="grid"><input name="supplier_name" placeholder="Supplier / shop name" required><input name="phone" placeholder="Phone / WhatsApp"><input name="email" type="email" placeholder="Email"><input name="address" placeholder="Address"><input name="notes" placeholder="Notes"></div><button name="supplier_add" value="1">Save Supplier</button></form></div>
<div class="box"><h2>Issue Customer Invoice</h2><p class="muted">Quotation invoice nahi hoti. Service ya sale deliver hone ke baad hi invoice issue karein.</p><form method="post"><input type="hidden" name="_csrf" value="<?=pe($csrf)?>"><div class="grid"><select name="customer_id" required><option value="">Select customer</option><?php foreach($customers as $x):?><option value="<?=$x['id']?>"><?=pe($x['name'].' · '.$x['phone'])?></option><?php endforeach;?></select><input name="invoice_date" type="date" value="<?=date('Y-m-d')?>" required><input name="due_date" type="date"><input name="description" placeholder="Repair / installation / product details" required><input name="amount" type="number" min=".01" step=".01" placeholder="Invoice total PKR" required><select name="income_account"><option value="4000">Service & Repair Income</option><option value="4100">Solar Installation Income</option><option value="4200">Parts Sales Income</option></select></div><button name="invoice_add" value="1">Create & Post Invoice</button></form></div>
<div class="box"><h2>Record Supplier Bill / Purchase</h2><p class="muted">Part select karne par stock increase aur purchase movement isi transaction mein save hoga. Part select na karein to amount operating expense mein post hoga.</p><form method="post"><input type="hidden" name="_csrf" value="<?=pe($csrf)?>"><div class="grid"><select name="supplier_id" required><option value="">Select supplier</option><?php foreach($suppliers as $x):?><option value="<?=$x['id']?>"><?=pe($x['name'])?></option><?php endforeach;?></select><input name="bill_no" placeholder="Supplier bill / invoice number" required><input name="bill_date" type="date" value="<?=date('Y-m-d')?>" required><input name="due_date" type="date"><input name="description" placeholder="Purchase details" required><input name="amount" type="number" min=".01" step=".01" placeholder="Total amount PKR" required><select name="part_id"><option value="0">No stock item (expense)</option><?php foreach($parts as $x):?><option value="<?=$x['id']?>"><?=pe($x['name'].' · Stock '.$x['stock'])?></option><?php endforeach;?></select><input name="quantity" type="number" min=".001" step=".001" value="1" placeholder="Quantity (for selected part)"></div><button name="supplier_bill_add" value="1">Post Supplier Bill</button></form></div>
<div class="box"><h2>Record Customer Receipt / Supplier Payment</h2><form method="post"><input type="hidden" name="_csrf" value="<?=pe($csrf)?>"><div class="grid"><select name="party_type" required><option value="customer">Customer receipt</option><option value="supplier">Supplier payment</option></select><select name="party_id" required><option value="">Select party</option><optgroup label="Customers"><?php foreach($customers as $x):?><option value="c:<?=$x['id']?>"><?=pe($x['name'])?></option><?php endforeach;?></optgroup><optgroup label="Suppliers"><?php foreach($suppliers as $x):?><option value="s:<?=$x['id']?>"><?=pe($x['name'])?></option><?php endforeach;?></optgroup></select><input name="amount" type="number" min=".01" step=".01" placeholder="Amount PKR" required><select name="method"><option>Cash</option><option>Bank</option><option>JazzCash</option><option>EasyPaisa</option></select><input name="paid_on" type="date" value="<?=date('Y-m-d')?>" required><input name="memo" placeholder="Payment reference / note" required></div><button name="party_payment" value="1">Save & Post Payment</button></form></div>
<div class="box"><h2>Allocate an Existing Payment</h2><p class="muted">Allocation payment ko invoice/bill se link karti hai aur pehle se posted advance ko receivable/payable mein transfer karti hai; cash payment dobara post nahi hoti.</p><form method="post"><input type="hidden" name="_csrf" value="<?=pe($csrf)?>"><div class="grid"><select name="payment_id" required><option value="">Select payment</option><?php foreach($payments as $p):if((float)$p['unallocated']<=0)continue;?><option value="<?=$p['id']?>">#<?=$p['id']?> · <?=pe($p['customer']?:$p['supplier'])?> · Rs <?=number_format((float)$p['unallocated'],2)?> available</option><?php endforeach;?></select><select name="target_type" required><option value="invoice">Customer invoice</option><option value="supplier_bill">Supplier bill</option></select><select name="target_id" required><option value="">Select invoice / bill</option><optgroup label="Customer invoices"><?php foreach($invoices as $i):if((float)$i['outstanding']<=0)continue;?><option value="<?=$i['id']?>"><?=pe($i['invoice_no'].' · '.$i['customer'].' · Due Rs '.number_format((float)$i['outstanding'],2))?></option><?php endforeach;?></optgroup><optgroup label="Supplier bills"><?php foreach($bills as $b):if((float)$b['outstanding']<=0)continue;?><option value="<?=$b['id']?>"><?=pe($b['bill_no'].' · '.$b['supplier'].' · Due Rs '.number_format((float)$b['outstanding'],2))?></option><?php endforeach;?></optgroup></select><input name="allocation_amount" type="number" min=".01" step=".01" placeholder="Allocation amount PKR" required></div><button name="allocate_payment" value="1">Allocate Payment</button></form></div>
<div class="box scroll"><h2>Customer Receivable Balances</h2><table><tr><th>Customer</th><th>Phone</th><th>Outstanding (PKR)</th></tr><?php foreach($customerBalances as $x):?><tr><td><?=pe($x['name'])?></td><td><?=pe($x['phone'])?></td><td><?=number_format((float)$x['balance'],2)?></td></tr><?php endforeach;?></table></div>
<div class="box scroll"><h2>Customer Advance Balances</h2><table><tr><th>Customer</th><th>Phone</th><th>Unapplied Advance (PKR)</th></tr><?php foreach($customerAdvances as $x):?><tr><td><?=pe($x['name'])?></td><td><?=pe($x['phone'])?></td><td><?=number_format((float)$x['balance'],2)?></td></tr><?php endforeach;?></table></div>
<div class="box scroll"><h2>Supplier Payable Balances</h2><table><tr><th>Supplier</th><th>Phone</th><th>Payable (PKR)</th></tr><?php foreach($supplierBalances as $x):?><tr><td><?=pe($x['name'])?></td><td><?=pe($x['phone'])?></td><td><?=number_format((float)$x['balance'],2)?></td></tr><?php endforeach;?></table></div>
<div class="box scroll"><h2>Supplier Advance Balances</h2><table><tr><th>Supplier</th><th>Phone</th><th>Unapplied Advance (PKR)</th></tr><?php foreach($supplierAdvances as $x):?><tr><td><?=pe($x['name'])?></td><td><?=pe($x['phone'])?></td><td><?=number_format((float)$x['balance'],2)?></td></tr><?php endforeach;?></table></div>
<div class="box scroll"><h2>Unallocated Receipts / Supplier Payments</h2><table><tr><th>Payment</th><th>Party</th><th>Type</th><th>Unallocated (PKR)</th></tr><?php foreach($payments as $p):if((float)$p['unallocated']<=0)continue;?><tr><td>#<?=$p['id']?></td><td><?=pe($p['customer']?:$p['supplier'])?></td><td><?=pe(ucfirst($p['kind']))?></td><td><?=number_format((float)$p['unallocated'],2)?></td></tr><?php endforeach;?></table></div>
<div class="box scroll"><h2>Open Customer Invoices</h2><table><tr><th>Invoice</th><th>Customer</th><th>Date</th><th>Total</th><th>Outstanding</th></tr><?php foreach($invoices as $x):?><tr><td><?=pe($x['invoice_no'])?></td><td><?=pe($x['customer'])?></td><td><?=pe($x['invoice_date'])?></td><td><?=number_format((float)$x['total'],2)?></td><td><?=number_format((float)$x['outstanding'],2)?></td></tr><?php endforeach;?></table></div>
<div class="box scroll"><h2>Open Supplier Bills</h2><table><tr><th>Bill</th><th>Supplier</th><th>Date</th><th>Total</th><th>Outstanding</th></tr><?php foreach($bills as $x):?><tr><td><?=pe($x['bill_no'])?></td><td><?=pe($x['supplier'])?></td><td><?=pe($x['bill_date'])?></td><td><?=number_format((float)$x['total'],2)?></td><td><?=number_format((float)$x['outstanding'],2)?></td></tr><?php endforeach;?></table></div>
<p class="muted">Historical balances and old cashbook entries are not included. Opening balances and legacy transactions must be reconciled before these figures are treated as complete business balances.</p></main></body></html>
