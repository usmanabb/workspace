<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
date_default_timezone_set('Asia/Dubai');
require_once __DIR__.'/../vendor/autoload.php';
require_once __DIR__.'/../app/Core/Database.php';
require_once __DIR__.'/../app/Authentication/Authorization.php';
require_once __DIR__.'/../app/Finance/Decimal.php';
require_once __DIR__.'/../app/Finance/FinancePolicyService.php';
require_once __DIR__.'/../app/Sales/DocumentNumberService.php';
require_once __DIR__.'/../app/Finance/CustomerInvoicePdfService.php';
require_once __DIR__.'/../app/Finance/CustomerReceiptPdfService.php';
require_once __DIR__.'/../app/Finance/CustomerReceiptService.php';
require_once __DIR__.'/../app/Finance/CustomerInvoiceService.php';
$config=require __DIR__.'/../config.php';$pdo=Database::connect($config);$fail=[];
$assert=static function(bool $ok,string $message)use(&$fail):void{echo($ok?'[PASS] ':'[FAIL] ').$message.PHP_EOL;if(!$ok)$fail[]=$message;};
$assert((int)$pdo->query("SELECT COUNT(*) FROM schema_migrations WHERE id='20261218_016_customer_receipts'")->fetchColumn()===1,'Increment 4 migration is recorded once');
foreach(['customer_receipts','customer_receipt_allocations','customer_receipt_allocation_releases','customer_receipt_events','customer_receipt_pdfs'] as $table){$q=$pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');$q->execute([$table]);$assert((int)$q->fetchColumn()===1,$table.' exists');}
$assert((int)$pdo->query('SELECT COUNT(*) FROM customer_receipts')->fetchColumn()===0,'migration fabricates no receipts');
$assert((int)$pdo->query("SELECT COUNT(*) FROM permissions WHERE permission_key LIKE 'finance.receipts.%'")->fetchColumn()===5,'receipt permissions are registered');
$assert((int)$pdo->query("SELECT COUNT(*) FROM role_permissions rp JOIN roles r ON r.id=rp.role_id JOIN permissions p ON p.id=rp.permission_id WHERE r.role_key='sales' AND p.permission_key='finance.receipts.view' AND rp.visibility_scope='team'")->fetchColumn()===1,'Sales receives team-scoped receipt visibility');
$assert((int)$pdo->query("SELECT COUNT(*) FROM role_permissions rp JOIN roles r ON r.id=rp.role_id JOIN permissions p ON p.id=rp.permission_id WHERE r.role_key='sales' AND p.permission_key IN ('finance.receipts.create','finance.receipts.post','finance.receipts.allocate','finance.receipts.reverse')")->fetchColumn()===0,'Sales cannot mutate receipts');
$pdo->beginTransaction();
try{
    $now=date('Y-m-d H:i:s');$roles=[];foreach($pdo->query('SELECT role_key,id FROM roles')->fetchAll() as $r)$roles[$r['role_key']]=(int)$r['id'];
    $ins=$pdo->prepare("INSERT INTO auth_users(username,display_name,password_hash,role,active,session_version) VALUES(?,?,?,'staff',1,1)");$users=[];
    foreach([['sales','Receipt Sales'],['accountant','Receipt Accountant One'],['accountant','Receipt Accountant Two']] as $x){$ins->execute(['i4_'.bin2hex(random_bytes(5)),$x[1],password_hash(bin2hex(random_bytes(12)),PASSWORD_DEFAULT)]);$uid=(int)$pdo->lastInsertId();$pdo->prepare('INSERT INTO user_roles(user_id,role_id,assigned_at) VALUES(?,?,?)')->execute([$uid,$roles[$x[0]],$now]);$users[]=$uid;}
    [$sales,$acct1,$acct2]=$users;
    $quote=$pdo->query("SELECT * FROM quotations WHERE total>0 ORDER BY id LIMIT 1")->fetch();$payload=json_decode($quote['payload'],true,512,JSON_THROW_ON_ERROR);$payload['customer']='Receipt Test Customer';$payload['trn']='100000000000003';$payload['items']=[['part'=>'RCT-ITEM','description'=>'Receipt test service','unit'=>'each','qty'=>5,'price'=>100,'cost'=>50]];$payload['discount']=0;$payload['vat']=5;$payload['currency']='AED';$payload['payment']='30 days';$snapshot=['source_quote_id'=>(int)$quote['id'],'source_quote_number'=>$quote['number'],'source_revision_no'=>(int)$quote['revision_no'],'approved_pdf_verification'=>'TEST','approved_pdf_sha256'=>str_repeat('0',64),'accepted_at'=>$now,'quotation'=>$payload];
    $orderNumber='TEST-RCT-SO-'.bin2hex(random_bytes(3));$pdo->prepare("INSERT INTO sales_orders(order_number,source_quote_id,source_revision_no,source_key,status,order_date,currency,total,snapshot_json,created_by,confirmed_by,confirmed_at,version,created_at,updated_at) VALUES(?,?,?,NULL,'Confirmed',?,'AED',525,?,?,?, ?,1,?,?)")->execute([$orderNumber,$quote['id'],$quote['revision_no'],date('Y-m-d'),json_encode($snapshot,JSON_THROW_ON_ERROR),$sales,$acct1,$now,$now,$now]);$order=(int)$pdo->lastInsertId();
    $makeInvoice=static function(string $type)use($pdo,$order,$sales,$acct1):int{$id=CustomerInvoiceService::create($pdo,$order,[1=>'2'],['invoice_type'=>$type,'supply_date'=>date('Y-m-d'),'due_date'=>date('Y-m-d',strtotime('+30 days'))],$sales);CustomerInvoiceService::transition($pdo,$id,'submit',$sales);CustomerInvoiceService::transition($pdo,$id,'issue',$acct1);return$id;};
    $invoice1=$makeInvoice('Progress');$invoice2=$makeInvoice('Final');
    $future=false;try{CustomerReceiptService::create($pdo,$invoice1,['payment_method'=>'Cheque','amount'=>'10','receipt_date'=>date('Y-m-d',strtotime('+1 day')),'external_reference'=>'FUTURE'],[], $acct1);}catch(InvalidArgumentException $e){$future=str_contains($e->getMessage(),'Future-dated');}$assert($future,'future-dated or uncleared cheque cannot become a receipt');
    $receipt=CustomerReceiptService::create($pdo,$invoice1,['payment_method'=>'Bank Transfer','amount'=>'300','receipt_date'=>date('Y-m-d'),'external_reference'=>'BANK-001','notes'=>'Test collection'],[$invoice1=>'100',$invoice2=>'50'],$acct1);
    $draft=$pdo->query('SELECT * FROM customer_receipts WHERE id='.$receipt)->fetch();$assert($draft['status']==='Draft'&&$draft['receipt_number']===null,'new receipt is an unnumbered Draft');
    CustomerReceiptService::post($pdo,$receipt,$acct1);$posted=$pdo->query('SELECT * FROM customer_receipts WHERE id='.$receipt)->fetch();$assert($posted['receipt_number']==='RCT-00001'&&$posted['status']==='Posted','posting assigns RCT-00001');
    $assert($pdo->query('SELECT status FROM customer_invoices WHERE id='.$invoice1)->fetchColumn()==='Part-paid','initial allocation makes first invoice Part-paid');
    $assert(CustomerReceiptService::unapplied($pdo,$receipt)==='150.00','unallocated receipt amount is customer credit');
    $pdf=$pdo->query('SELECT * FROM customer_receipt_pdfs WHERE receipt_id='.$receipt)->fetch();$assert($pdf&&str_starts_with($pdf['pdf_blob'],'%PDF-')&&hash('sha256',$pdf['pdf_blob'])===$pdf['sha256'],'posted receipt retains a verified PDF');
    CustomerReceiptService::allocate($pdo,$receipt,$invoice1,'110',$acct1);$assert($pdo->query('SELECT status FROM customer_invoices WHERE id='.$invoice1)->fetchColumn()==='Paid','later allocation can fully pay an invoice');$assert(CustomerReceiptService::unapplied($pdo,$receipt)==='40.00','later allocation reduces unapplied credit');
    $over=false;try{CustomerReceiptService::allocate($pdo,$receipt,$invoice2,'41',$acct1);}catch(RuntimeException $e){$over=str_contains($e->getMessage(),'unapplied');}$assert($over,'allocation cannot exceed unapplied receipt credit');
    CustomerReceiptService::reverse($pdo,$receipt,'Bank transfer returned',$acct2);$assert($pdo->query('SELECT status FROM customer_invoices WHERE id='.$invoice1)->fetchColumn()==='Issued','reversal recalculates first invoice to Issued');$assert($pdo->query('SELECT status FROM customer_invoices WHERE id='.$invoice2)->fetchColumn()==='Issued','reversal recalculates second invoice to Issued');$assert(CustomerReceiptService::unapplied($pdo,$receipt)==='0.00','reversed receipt carries no usable customer credit');
    $receipt2=CustomerReceiptService::create($pdo,$invoice2,['payment_method'=>'Cash','amount'=>'100','receipt_date'=>date('Y-m-d'),'external_reference'=>'CASH-001'],[$invoice2=>'100'],$acct1);CustomerReceiptService::post($pdo,$receipt2,$acct1);
    $credit=CustomerInvoiceService::createCreditNote($pdo,$invoice2,'Full correction after payment',$acct1);CustomerInvoiceService::creditTransition($pdo,$credit,'submit',$acct1);CustomerInvoiceService::creditTransition($pdo,$credit,'issue',$acct2);
    $assert((int)$pdo->query('SELECT COUNT(*) FROM customer_receipt_allocation_releases')->fetchColumn()===1,'full credit note releases active receipt allocation');$assert(CustomerReceiptService::unapplied($pdo,$receipt2)==='100.00','released allocation becomes unapplied customer credit');$assert($pdo->query('SELECT status FROM customer_invoices WHERE id='.$invoice2)->fetchColumn()==='Credited','credited invoice remains Credited after allocation release');
}finally{$pdo->rollBack();Authorization::clearCache();}
$assert((int)$pdo->query('SELECT COUNT(*) FROM customer_receipts')->fetchColumn()===0,'test transaction leaves no receipts');
$assert((int)$pdo->query("SELECT next_number FROM document_number_sequences WHERE sequence_key='customer_receipt'")->fetchColumn()===1,'rolled-back receipts do not consume their number');
if($fail){fwrite(STDERR,count($fail)." Phase 4 increment 4 test(s) failed.\n");exit(1);}echo"All Phase 4 increment 4 checks passed.\n";
