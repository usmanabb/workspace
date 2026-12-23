<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
date_default_timezone_set('Asia/Dubai');
require_once __DIR__.'/../vendor/autoload.php';
foreach ([
    'Core/Database','Core/Notifications','Authentication/Authorization','Finance/Decimal',
    'Finance/FinancePolicyService','Finance/CustomerInvoiceService','Finance/CustomerInvoicePdfService',
    'Finance/ExpenseAdvanceService','Sales/DocumentNumberService','Operations/ServiceTickets',
    'Operations/ServiceVisits','Operations/ServiceAddenda','Operations/EngineeringProjects','Operations/AmcContracts',
] as $library) { require_once __DIR__.'/../app/'.$library.'.php'; }

$config=require __DIR__.'/../config.php';
if ($config['database']!=='dt_workspace_phase5_acceptance_test'
    || !in_array($config['host'],['127.0.0.1','localhost'],true)) {
    throw new RuntimeException('Phase 5 acceptance fixtures require the disposable local database.');
}
$pdo=Database::connect($config);
$pdo->beginTransaction();
try {
    $insert=$pdo->prepare("INSERT INTO auth_users(username,display_name,password_hash,role,active,session_version) VALUES(?,?,?,'staff',1,1)");
    $grant=$pdo->prepare('INSERT INTO user_roles(user_id,role_id,assigned_at) SELECT ?,id,NOW() FROM roles WHERE role_key=?');
    $users=[];
    foreach (['admin','engineer','engineer','accountant'] as $role) {
        $username='accept_'.bin2hex(random_bytes(6));
        $password=bin2hex(random_bytes(16));
        $insert->execute([$username,ucfirst($role),password_hash($password,PASSWORD_DEFAULT)]);
        $id=(int)$pdo->lastInsertId();
        $grant->execute([$id,$role]);
        $users[]=['id'=>$id,'username'=>$username,'password'=>$password,'display_name'=>ucfirst($role)];
    }
    [$admin,$engineer,$other,$finance]=$users;
    [$org,$outside]=$pdo->query('SELECT id FROM crm_organizations WHERE legacy_customer_id IS NOT NULL ORDER BY id LIMIT 2')->fetchAll(PDO::FETCH_COLUMN);
    $marker='PHASE5-CHECK-'.bin2hex(random_bytes(4));
    $pdo->prepare('UPDATE crm_organizations SET legal_name=?,account_manager_id=? WHERE id=?')->execute([$marker.' visible customer',$engineer['id'],$org]);
    $pdo->prepare('UPDATE crm_organizations SET legal_name=?,account_manager_id=? WHERE id=?')->execute([$marker.' separate customer',$other['id'],$outside]);
    $fixtures=[];
    $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jG0sAAAAASUVORK5CYII=',true);
    $today=date('Y-m-d');
    foreach ([[$org,$engineer,'Assigned'],[$outside,$other,'Other']] as [$organization,$worker,$label]) {
        $ticket=ServiceTickets::create($pdo,$admin,['organization_id'=>$organization,'title'=>$marker.' '.$label.' ticket','description'=>'Acceptance fixture']);
        ServiceTickets::transition($pdo,$admin,$ticket,1,'assign',['assigned_to'=>$worker['id']]);
        ServiceTickets::transition($pdo,$worker,$ticket,2,'start',[]);
        $visit=ServiceVisits::record($pdo,$worker,$ticket,['submission_key'=>bin2hex(random_bytes(16)),
            'started_at'=>date('Y-m-d\TH:i',strtotime('-55 minutes')),'ended_at'=>date('Y-m-d\TH:i',strtotime('-5 minutes')),
            'work_notes'=>'Acceptance visit'],[$png]);
        $addendum=ServiceAddenda::submit($pdo,$worker,$ticket,$visit,['submission_key'=>bin2hex(random_bytes(16)),'kind'=>'Correction',
            'correction_reason'=>'Acceptance fixture','explanation'=>'Work completed and verified'],"%PDF-1.4\n%%EOF");
        ServiceAddenda::decide($pdo,$admin,$ticket,$visit,$addendum,'issue','Verified acceptance fixture');
        $photo=(int)$pdo->query('SELECT id FROM service_visit_photos WHERE visit_id='.$visit)->fetchColumn();
        $project=EngineeringProjects::createProject($pdo,$admin,['organization_id'=>$organization,'name'=>$marker.' '.$label.' project','assigned_to'=>$worker['id']]);
        EngineeringProjects::manageProject($pdo,$admin,$project,'new_task',['title'=>$marker.' '.$label.' task','assigned_to'=>$worker['id']]);
        $asset=EngineeringProjects::createAsset($pdo,$admin,['organization_id'=>$organization,'asset_tag'=>$marker.'-'.$label,
            'name'=>$marker.' '.$label.' asset','category'=>'Network']);
        EngineeringProjects::manageProject($pdo,$admin,$project,'link_asset',['asset_id'=>$asset]);
        $amc=AmcContracts::save($pdo,$admin,0,0,['organization_id'=>$organization,'contract_reference'=>$marker.'-'.$label,
            'title'=>'AMC acceptance','starts_on'=>$today,'ends_on'=>date('Y-m-d',strtotime('+1 month')),
            'service_scope'=>'Operational coverage '.$label,'coverage_type'=>'Organisation']);
        AmcContracts::change($pdo,$admin,$amc,1,'confirm',[]);
        $tax=(int)$pdo->query('SELECT id FROM finance_tax_codes WHERE rate=0 ORDER BY id LIMIT 1')->fetchColumn();
        $expense=ExpenseAdvanceService::createExpense($pdo,['category'=>'Travel','supplier_name'=>'Fixture',
            'supplier_invoice_number'=>$marker.'-'.$label,'expense_date'=>$today,'purpose'=>$marker.' '.$label.' expense',
            'payment_source'=>'Employee-paid','currency'=>'AED','net_amount'=>'10','tax_code_id'=>$tax],
            ['name'=>'fixture.pdf','content'=>"%PDF-1.4\n%%EOF"],$worker['id']);
        $advance=ExpenseAdvanceService::createAdvance($pdo,['purpose'=>$marker.' '.$label.' advance','amount'=>'20',
            'currency'=>'AED','expected_completion_date'=>$today],$worker['id']);
        $fixtures[$label]=compact('ticket','visit','addendum','photo','project','asset','amc','expense','advance');
    }
    $q=$pdo->query('SELECT id,revision_no FROM quotations ORDER BY id LIMIT 1')->fetch();
    $quote=(int)$q['id'];
    $pdo->prepare('UPDATE quotations SET reference=? WHERE id=?')->execute([$marker.' commercial quotation',$quote]);
    $vendorQuote=(int)$pdo->query('SELECT id FROM vendor_quotes ORDER BY id LIMIT 1')->fetchColumn();
    $order=$pdo->prepare("INSERT INTO sales_orders(order_number,source_quote_id,source_revision_no,status,order_date,currency,total,
        snapshot_json,created_by,created_at,updated_at) VALUES(?,?,?,'Confirmed',?,'AED',100,?,?,NOW(),NOW())");
    $snapshot=['source_revision_no'=>(int)$q['revision_no'],'quotation'=>['customer'=>'Fixture client','discount'=>0,'vat'=>0,
        'items'=>[['description'=>$marker.' financial line','qty'=>1,'price'=>100]]]];
    $order->execute([$marker.'-SO',$quote,$q['revision_no'],$today,json_encode($snapshot,JSON_THROW_ON_ERROR),$admin['id']]);
    $orderId=(int)$pdo->lastInsertId();
    $invoice=CustomerInvoiceService::create($pdo,$orderId,[1=>'1'],['invoice_type'=>'Final','supply_date'=>$today,'due_date'=>$today],$finance['id']);
    CustomerInvoiceService::transition($pdo,$invoice,'submit',$finance['id']);
    CustomerInvoiceService::transition($pdo,$invoice,'issue',$admin['id']);
    $pdo->commit();
    echo json_encode(compact('engineer','fixtures','marker','org','outside','quote','vendorQuote','orderId','invoice'),JSON_THROW_ON_ERROR);
} finally {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
}
