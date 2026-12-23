<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
date_default_timezone_set('Asia/Dubai');
require_once __DIR__.'/../app/Core/Database.php';
require_once __DIR__.'/../app/Finance/Decimal.php';
require_once __DIR__.'/../app/Finance/FinancePolicyService.php';
require_once __DIR__.'/../app/Finance/ExpenseAdvanceService.php';
require_once __DIR__.'/../app/Finance/ProfitRecognitionService.php';

$pdo=Database::connect(require __DIR__.'/../config.php');
$assert=static function(bool $condition,string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
    echo "PASS: $message\n";
};
$deny=static function(callable $operation,string $expected) use ($assert): void {
    try { $operation(); }
    catch (DomainException $error) { $assert(str_contains($error->getMessage(),$expected),$expected); return; }
    throw new RuntimeException('Expected refusal: '.$expected);
};
$baseline=(int)$pdo->query('SELECT COUNT(*) FROM profit_recognitions')->fetchColumn();
$assert((int)$pdo->query("SELECT COUNT(*) FROM schema_migrations WHERE id='20261220_020_profit_recognition'")->fetchColumn()===1,'recognition migration recorded');
$assert((int)$pdo->query("SELECT COUNT(*) FROM role_permissions rp JOIN roles r ON r.id=rp.role_id JOIN permissions p ON p.id=rp.permission_id WHERE p.permission_key LIKE 'finance.recognition.%' AND r.role_key NOT IN ('admin','accountant')")->fetchColumn()===0,'recognition grants are limited to Finance reviewers');

$pdo->beginTransaction();
try {
    $suffix=bin2hex(random_bytes(5));
    $insert=$pdo->prepare("INSERT INTO auth_users(username,display_name,password_hash,role,active,session_version) VALUES(?,?,?,'staff',1,1)");
    $actors=[];
    foreach (['preparer','reviewer'] as $role) {
        $insert->execute(['profit_'.$role.$suffix,$role,password_hash(bin2hex(random_bytes(16)),PASSWORD_DEFAULT)]);
        $actors[]=(int)$pdo->lastInsertId();
    }
    [$preparer,$reviewer]=$actors;
    $quote=$pdo->query('SELECT id,revision_no FROM quotations ORDER BY id LIMIT 1')->fetch();
    $today=date('Y-m-d');
    $insert=$pdo->prepare("INSERT INTO sales_orders(order_number,source_quote_id,source_revision_no,status,order_date,currency,total,snapshot_json,created_by,created_at,updated_at)
        VALUES(?,?,?,'Completed',?,'AED',1050,'{}',?,NOW(),NOW())");
    $insert->execute(['TEST-SO-'.$suffix,$quote['id'],$quote['revision_no'],$today,$preparer]);
    $order=(int)$pdo->lastInsertId();
    $insert=$pdo->prepare("INSERT INTO customer_invoices(invoice_number,draft_reference,order_id,order_revision_no,invoice_type,status,supply_date,issue_date,due_date,currency,
        exchange_rate_to_aed,net_amount,tax_amount,total_amount,net_aed,tax_aed,total_aed,snapshot_json,created_by,created_at,updated_at)
        VALUES(?,?,?,1,'Final','Issued',?,?,?,'AED',1,1000,50,1050,1000,50,1050,'{}',?,NOW(),NOW())");
    $insert->execute(['TEST-INV-'.$suffix,'TEST-DRAFT-'.$suffix,$order,$today,$today,$today,$preparer]);
    $invoice=(int)$pdo->lastInsertId();
    $vat=(int)$pdo->query("SELECT id FROM finance_tax_codes WHERE code='VAT5'")->fetchColumn();
    $pdf=['name'=>'evidence.pdf','content'=>"%PDF-1.4\n%%EOF"];
    $expense=ExpenseAdvanceService::createExpense($pdo,[
        'category'=>'Materials','supplier_name'=>'Fixture supplier','supplier_invoice_number'=>$suffix,
        'supplier_trn'=>'100000000000003','expense_date'=>$today,'purpose'=>'Fixture direct cost',
        'currency'=>'AED','payment_source'=>'Company-paid','tax_code_id'=>$vat,'net_amount'=>'400',
    ],$pdf,$preparer);
    $pdo->prepare("UPDATE finance_expenses SET status='Posted',expense_number=? WHERE id=?")->execute(['TEST-EXP-'.$suffix,$expense]);
    $data=['recognized_date'=>$today,'reference'=>'Delivery acceptance','rationale'=>'Confirmed point-in-time transfer. Cost belongs to this invoice.'];
    $prepare=static fn()=>ProfitRecognitionService::prepare($pdo,$invoice,['expense:'.$expense],$data,$pdf,$preparer);
    $deny($prepare,'VAT review');
    $pdo->prepare("UPDATE finance_expenses SET input_vat_treatment='Blocked' WHERE id=?")->execute([$expense]);
    $id=$prepare();
    $query=$pdo->prepare('SELECT * FROM profit_recognitions WHERE id=?');
    $query->execute([$id]);
    $record=$query->fetch();
    $assert($record['revenue_aed']==='1000.00' && $record['direct_cost_aed']==='420.00','revenue excludes VAT and direct cost includes blocked VAT');
    $assert(hash('sha256',$record['evidence_pdf'])===$record['evidence_sha256'],'transfer evidence hash matches');
    $assert(ProfitRecognitionService::issues($pdo,$record)===[],'amounts reconcile to invoice and costs');
    $transition=static fn($action,$actor,$note='')=>ProfitRecognitionService::transition($pdo,$id,$action,$note,$actor);
    $deny(fn()=>$transition('approve',$preparer),'different reviewer');
    $transition('approve',$reviewer);
    try { $prepare(); throw new RuntimeException('duplicate recognition accepted'); }
    catch (PDOException $error) { $assert($error->getCode()==='23000','duplicate invoice blocked'); }
    $pdo->prepare("UPDATE customer_invoices SET status='Credited' WHERE id=?")->execute([$invoice]);
    $assert(ProfitRecognitionService::issues($pdo,$record)!==[],'credited invoice appears as a reconciliation exception');
    $transition('request_reversal',$preparer,'Invoice credited');
    $deny(fn()=>$transition('approve_reversal',$preparer,'Reversal review'),'different reviewer');
    $transition('approve_reversal',$reviewer,'Verified source credit');
    $query->execute([$id]);
    $row=$query->fetch();
    $assert($row['status']==='Reversed' && $row['active_slot']===null,'reversal retains snapshot and releases invoice');
    $assert(ProfitRecognitionService::sources($pdo,$id)[0]['active_slot']===null,'reversal releases direct cost and preserves its evidence link');
} finally {
    $pdo->rollBack();
}
$assert((int)$pdo->query('SELECT COUNT(*) FROM profit_recognitions')->fetchColumn()===$baseline,'test leaves no recognition entries');
