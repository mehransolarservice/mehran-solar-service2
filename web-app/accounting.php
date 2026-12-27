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
function eh($v): string { return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8'); }
if (empty($_SESSION['accounting_csrf'])) $_SESSION['accounting_csrf']=bin2hex(random_bytes(32));
$csrf=$_SESSION['accounting_csrf'];
if ($_SERVER['REQUEST_METHOD']==='POST') {
 if (!hash_equals($csrf,(string)($_POST['_csrf']??''))) { http_response_code(403); exit('Security token invalid. Reload and retry.'); }
}
$ddl=[
"CREATE TABLE IF NOT EXISTS accounting_periods(id INT AUTO_INCREMENT PRIMARY KEY,period_name VARCHAR(80) NOT NULL,starts_on DATE NOT NULL,ends_on DATE NOT NULL,status ENUM('open','closed') NOT NULL DEFAULT 'open',created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,UNIQUE KEY uq_acc_period(starts_on,ends_on)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS chart_of_accounts(id INT AUTO_INCREMENT PRIMARY KEY,account_code VARCHAR(20) NOT NULL UNIQUE,account_name VARCHAR(140) NOT NULL,account_type ENUM('asset','liability','equity','income','expense') NOT NULL,normal_balance ENUM('debit','credit') NOT NULL,is_active TINYINT(1) NOT NULL DEFAULT 1,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS journal_entries(id BIGINT AUTO_INCREMENT PRIMARY KEY,entry_no VARCHAR(40) NOT NULL UNIQUE,entry_date DATE NOT NULL,period_id INT NOT NULL,description VARCHAR(500) NOT NULL,source_type VARCHAR(40) NULL,source_id BIGINT NULL,status ENUM('draft','posted') NOT NULL DEFAULT 'draft',created_by INT NULL,posted_by INT NULL,posted_at DATETIME NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,UNIQUE KEY uq_acc_source(source_type,source_id),INDEX idx_acc_date(entry_date,status),CONSTRAINT fk_acc_period FOREIGN KEY(period_id) REFERENCES accounting_periods(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS journal_lines(id BIGINT AUTO_INCREMENT PRIMARY KEY,journal_entry_id BIGINT NOT NULL,line_no SMALLINT UNSIGNED NOT NULL,account_id INT NOT NULL,debit DECIMAL(14,2) NOT NULL DEFAULT 0,credit DECIMAL(14,2) NOT NULL DEFAULT 0,description VARCHAR(300) NULL,UNIQUE KEY uq_acc_line(journal_entry_id,line_no),INDEX idx_acc_line_account(account_id),CONSTRAINT fk_acc_line_entry FOREIGN KEY(journal_entry_id) REFERENCES journal_entries(id),CONSTRAINT fk_acc_line_account FOREIGN KEY(account_id) REFERENCES chart_of_accounts(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
];
foreach($ddl as $q)$d->exec($q);
$seed=[
['1100','Cash on Hand','asset','debit'],['1110','Bank Account','asset','debit'],['1120','Digital Wallets','asset','debit'],
['1200','Accounts Receivable','asset','debit'],['1300','Inventory - Parts','asset','debit'],['1400','Supplier Advances','asset','debit'],
['2100','Accounts Payable','liability','credit'],['2200','Customer Advances','liability','credit'],
['3100','Owner Capital','equity','credit'],['3200','Owner Drawings','equity','debit'],
['4000','Service & Repair Income','income','credit'],['4100','Solar Installation Income','income','credit'],['4200','Parts Sales Income','income','credit'],
['5000','Cost of Parts Used','expense','debit'],['5100','Technician & Labour Expense','expense','debit'],
['5200','Rent & Utilities','expense','debit'],['5300','Travel & Home Visit Expense','expense','debit'],['5900','General Operating Expenses','expense','debit']
];
$ins=$d->prepare('INSERT IGNORE INTO chart_of_accounts(account_code,account_name,account_type,normal_balance) VALUES(?,?,?,?)');
foreach($seed as $a)$ins->execute($a);
function postEntry(PDO $d,string $date,string $desc,string $drCode,string $crCode,float $amount): void {
 if($amount<=0) throw new RuntimeException('Amount must be greater than zero.');
 $year=(int)date('Y',strtotime($date));$from=sprintf('%04d-01-01',$year);$to=sprintf('%04d-12-31',$year);
 $p=$d->prepare('SELECT id,status FROM accounting_periods WHERE starts_on=? AND ends_on=?');$p->execute([$from,$to]);$period=$p->fetch();
 if(!$period){$d->prepare("INSERT INTO accounting_periods(period_name,starts_on,ends_on,status) VALUES(?,?,?,'open')")->execute([(string)$year,$from,$to]);$period=['id'=>$d->lastInsertId(),'status'=>'open'];}
 if($period['status']!=='open') throw new RuntimeException('Accounting period is closed.');
 $a=$d->prepare('SELECT id FROM chart_of_accounts WHERE account_code=? AND is_active=1');
 $a->execute([$drCode]);$dr=(int)$a->fetchColumn();$a->execute([$crCode]);$cr=(int)$a->fetchColumn();
 if(!$dr||!$cr||$dr===$cr)throw new RuntimeException('Select two different active accounts.');
 $amount=round($amount,2);
 $no='MSS-JE-'.date('YmdHis').'-'.random_int(100,999);
 $d->prepare("INSERT INTO journal_entries(entry_no,entry_date,period_id,description,status,created_by) VALUES(?,?,?,?,'draft',?)")
   ->execute([$no,$date,(int)$period['id'],$desc,(int)$_SESSION['uid']]);
 $id=(int)$d->lastInsertId();
 $line=$d->prepare('INSERT INTO journal_lines(journal_entry_id,line_no,account_id,debit,credit,description) VALUES(?,?,?,?,?,?)');
 $line->execute([$id,1,$dr,$amount,0,$desc]);$line->execute([$id,2,$cr,0,$amount,$desc]);
 $check=$d->prepare('SELECT SUM(debit) dr,SUM(credit) cr FROM journal_lines WHERE journal_entry_id=?');$check->execute([$id]);$t=$check->fetch();
 if(round((float)$t['dr'],2)!==round((float)$t['cr'],2))throw new RuntimeException('Journal does not balance.');
 $posted=$d->prepare("UPDATE journal_entries SET status='posted',posted_by=?,posted_at=NOW() WHERE id=? AND status='draft'");
 $posted->execute([(int)$_SESSION['uid'],$id]);
 if($posted->rowCount()!==1)throw new RuntimeException('Journal entry could not be posted.');
}
$msg='';
if(isset($_POST['post_manual'])){
 try{$d->beginTransaction();postEntry($d,(string)$_POST['entry_date'],trim((string)$_POST['description']),(string)$_POST['debit_account'],(string)$_POST['credit_account'],(float)$_POST['amount']);$d->commit();$msg='Balanced journal entry successfully posted.';}
 catch(Throwable $e){if($d->inTransaction())$d->rollBack();$msg='Entry error: '.$e->getMessage();}
}
if(isset($_POST['record_cash'])){
 try{$d->beginTransaction();$kind=(string)$_POST['kind'];$method=(string)$_POST['method'];$amount=(float)$_POST['amount'];$date=(string)$_POST['entry_date'];$memo=trim((string)$_POST['description']);
 if(!in_array($kind,['income','expense'],true)||$amount<=0||$memo==='')throw new RuntimeException('Enter a valid type, description and amount.');
 $d->prepare('INSERT INTO payments(kind,amount,method,memo,paid_on) VALUES(?,?,?,?,?)')->execute([$kind,$amount,$method,$memo,$date]);
 $cash=in_array(strtolower($method),['bank'],true)?'1110':(in_array(strtolower($method),['jazzcash','easypaisa'],true)?'1120':'1100');
 $dr=$kind==='income'?$cash:'5900';$cr=$kind==='income'?'4000':$cash;
 postEntry($d,$date,$memo,$dr,$cr,$amount);$d->commit();$msg='Cashbook transaction and balanced journal entry posted.';
 }catch(Throwable $e){if($d->inTransaction())$d->rollBack();$msg='Transaction error: '.$e->getMessage();}
}
$accounts=$d->query('SELECT * FROM chart_of_accounts WHERE is_active=1 ORDER BY account_code')->fetchAll();
$trial=$d->query("SELECT a.account_code,a.account_name,a.account_type,COALESCE(SUM(CASE WHEN e.status='posted' THEN l.debit ELSE 0 END),0) debit,COALESCE(SUM(CASE WHEN e.status='posted' THEN l.credit ELSE 0 END),0) credit FROM chart_of_accounts a LEFT JOIN journal_lines l ON l.account_id=a.id LEFT JOIN journal_entries e ON e.id=l.journal_entry_id GROUP BY a.id ORDER BY a.account_code")->fetchAll();
$entries=$d->query("SELECT e.entry_no,e.entry_date,e.description,SUM(l.debit) debit,SUM(l.credit) credit FROM journal_entries e JOIN journal_lines l ON l.journal_entry_id=e.id WHERE e.status='posted' GROUP BY e.id ORDER BY e.id DESC LIMIT 50")->fetchAll();
$sum=['asset'=>0.0,'liability'=>0.0,'equity'=>0.0,'income'=>0.0,'expense'=>0.0];$drTotal=0.0;$crTotal=0.0;
foreach($trial as $a){$dr=(float)$a['debit'];$cr=(float)$a['credit'];$drTotal+=$dr;$crTotal+=$cr;$bal=$dr-$cr;$sum[$a['account_type']]+=in_array($a['account_type'],['asset','expense'],true)?$bal:-$bal;}
?><!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Mehran Manager · Accounting</title>
<style>
:root{--navy:#10213b;--panel:#fff;--bg:#f1f5fa;--gold:#e6a52e;--ink:#172b45;--muted:#64748b;--line:#dce4ee}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:15px system-ui,Arial}.top{background:var(--navy);color:white;padding:16px 20px;display:flex;justify-content:space-between;gap:12px;align-items:center}.top a{color:#ffdb94;text-decoration:none}.wrap{max-width:1400px;margin:auto;padding:20px}.cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px}.card,.box{background:white;border:1px solid var(--line);border-radius:14px;padding:16px;margin-bottom:14px}.num{font-size:23px;font-weight:800;color:#b87908;margin-top:6px}.muted{color:var(--muted)}h1{margin:0 0 16px;font-size:25px}h2{font-size:18px;margin:0 0 12px}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:10px}input,select{width:100%;padding:12px;border:1px solid #cbd5e1;border-radius:9px;margin:4px 0;background:white;color:#172b45}button{padding:12px 16px;border:0;border-radius:9px;background:var(--gold);font-weight:800;color:#172b45;cursor:pointer}table{border-collapse:collapse;width:100%;min-width:650px}th,td{text-align:left;padding:10px;border-bottom:1px solid var(--line)}th{background:#f7f9fc}.scroll{overflow:auto}.msg{padding:12px;background:#fff3d7;border:1px solid #f1d18b;border-radius:10px;margin-bottom:14px}.tag{display:inline-block;background:#e9f2ff;padding:5px 8px;border-radius:7px;font-size:12px}@media(max-width:600px){.wrap{padding:12px}.top{padding:13px;font-size:13px}h1{font-size:22px}}
</style></head><body><header class="top"><strong>MEHRAN SOLAR SERVICE · ACCOUNTING</strong><span><a href="accounting-parties.php">Customer / Supplier Balances</a> &nbsp; · &nbsp; <a href="index.php?tab=accounts">Back to Manager</a></span></header><main class="wrap"><h1>General Ledger & Financial Reports</h1><?php if($msg):?><div class="msg"><?=eh($msg)?></div><?php endif;?>
<div class="cards"><div class="card">Income<div class="num">Rs <?=number_format($sum['income'],2)?></div></div><div class="card">Expenses<div class="num">Rs <?=number_format($sum['expense'],2)?></div></div><div class="card">Net Profit<div class="num">Rs <?=number_format($sum['income']-$sum['expense'],2)?></div></div><div class="card">Assets<div class="num">Rs <?=number_format($sum['asset'],2)?></div></div><div class="card">Liabilities<div class="num">Rs <?=number_format($sum['liability'],2)?></div></div></div>
<div class="box"><h2>Record Cash / Bank Receipt or Expense</h2><p class="muted">Customer invoice ki receipt ya supplier payment ko yahan dobara enter na karein. Unhein Customer / Supplier Balances page par record karein, warna ledger double-count ho sakta hai.</p><form method="post"><input type="hidden" name="_csrf" value="<?=eh($csrf)?>"><div class="grid"><select name="kind"><option value="income">Income / Receipt</option><option value="expense">Expense</option></select><input name="amount" type="number" min="0.01" step="0.01" placeholder="Amount PKR" required><select name="method"><option>Cash</option><option>Bank</option><option>JazzCash</option><option>EasyPaisa</option></select><input name="entry_date" type="date" value="<?=date('Y-m-d')?>" required><input name="description" placeholder="Description / reference" required></div><button name="record_cash" value="1">Save and Post</button></form></div>
<div class="box"><h2>Manual Journal Entry</h2><p class="muted">One debit and one credit for the same amount. Posted entries are not editable from this screen.</p><form method="post"><input type="hidden" name="_csrf" value="<?=eh($csrf)?>"><div class="grid"><input name="entry_date" type="date" value="<?=date('Y-m-d')?>" required><input name="description" placeholder="Journal description" required><select name="debit_account"><?php foreach($accounts as $a):?><option value="<?=eh($a['account_code'])?>"><?=eh($a['account_code'].' · '.$a['account_name'])?></option><?php endforeach;?></select><select name="credit_account"><?php foreach($accounts as $a):?><option value="<?=eh($a['account_code'])?>"><?=eh($a['account_code'].' · '.$a['account_name'])?></option><?php endforeach;?></select><input name="amount" type="number" min="0.01" step="0.01" placeholder="Amount PKR" required></div><button name="post_manual" value="1">Post Balanced Journal</button></form></div>
<div class="box scroll"><h2>Trial Balance</h2><table><tr><th>Code</th><th>Account</th><th>Class</th><th>Debit</th><th>Credit</th><th>Net Balance</th></tr><?php foreach($trial as $a):$bal=(float)$a['debit']-(float)$a['credit'];?><tr><td><?=eh($a['account_code'])?></td><td><?=eh($a['account_name'])?></td><td><?=eh(ucfirst($a['account_type']))?></td><td>Rs <?=number_format((float)$a['debit'],2)?></td><td>Rs <?=number_format((float)$a['credit'],2)?></td><td><?=($bal>=0?'Dr ':'Cr ').'Rs '.number_format(abs($bal),2)?></td></tr><?php endforeach;?><tr><th colspan="3">Total</th><th>Rs <?=number_format($drTotal,2)?></th><th>Rs <?=number_format($crTotal,2)?></th><th><?=abs($drTotal-$crTotal)<0.01?'Balanced':'Difference'?></th></tr></table></div>
<div class="box scroll"><h2>Profit &amp; Loss</h2><table><tr><th>Account</th><th>Category</th><th>Amount</th></tr><?php foreach($trial as $a):if(!in_array($a['account_type'],['income','expense'],true))continue;$v=$a['account_type']==='income'?(float)$a['credit']-(float)$a['debit']:(float)$a['debit']-(float)$a['credit'];?><tr><td><?=eh($a['account_name'])?></td><td><?=eh(ucfirst($a['account_type']))?></td><td>Rs <?=number_format($v,2)?></td></tr><?php endforeach;?><tr><th colspan="2">Net Profit / (Loss)</th><th>Rs <?=number_format($sum['income']-$sum['expense'],2)?></th></tr></table></div>
<div class="box scroll"><h2>Balance Sheet Summary</h2><table><tr><th>Account</th><th>Class</th><th>Balance</th></tr><?php foreach($trial as $a):if(!in_array($a['account_type'],['asset','liability','equity'],true))continue;$v=(float)$a['debit']-(float)$a['credit'];$v=$a['account_type']==='asset'?$v:-$v;?><tr><td><?=eh($a['account_name'])?></td><td><?=eh(ucfirst($a['account_type']))?></td><td>Rs <?=number_format($v,2)?></td></tr><?php endforeach;?><tr><th colspan="2">Current Period Profit / (Loss)</th><th>Rs <?=number_format($sum['income']-$sum['expense'],2)?></th></tr><tr><th colspan="2">Assets</th><th>Rs <?=number_format($sum['asset'],2)?></th></tr><tr><th colspan="2">Liabilities + Equity + Current Profit</th><th>Rs <?=number_format($sum['liability']+$sum['equity']+$sum['income']-$sum['expense'],2)?></th></tr></table></div>
<div class="box scroll"><h2>Recent Posted Entries</h2><table><tr><th>Entry No.</th><th>Date</th><th>Description</th><th>Debit</th><th>Credit</th></tr><?php foreach($entries as $e):?><tr><td><?=eh($e['entry_no'])?></td><td><?=eh($e['entry_date'])?></td><td><?=eh($e['description'])?></td><td>Rs <?=number_format((float)$e['debit'],2)?></td><td>Rs <?=number_format((float)$e['credit'],2)?></td></tr><?php endforeach;?></table></div>
<p class="muted">Important: figures include only entries posted through this accounting module. Existing cashbook, old expenses, opening stock, customer dues and supplier balances have not been migrated or reconciled. Do not treat these reports as complete financial statements until opening balances are entered and reconciled.</p></main></body></html>