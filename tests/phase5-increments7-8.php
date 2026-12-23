<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
date_default_timezone_set('Asia/Dubai');
require_once __DIR__.'/../vendor/autoload.php';
require_once __DIR__.'/../app/Core/Database.php';
require_once __DIR__.'/../app/Authentication/Authorization.php';
require_once __DIR__.'/../app/Authentication/MfaService.php';
require_once __DIR__.'/../app/Finance/Decimal.php';
require_once __DIR__.'/../app/Finance/FinancePolicyService.php';
require_once __DIR__.'/../app/Finance/CustomerInvoiceService.php';
require_once __DIR__.'/../app/Finance/CustomerInvoicePdfService.php';
require_once __DIR__.'/../app/Sales/DocumentNumberService.php';
require_once __DIR__.'/../app/Operations/AmcContracts.php';
require_once __DIR__.'/../app/Operations/AmcVisitUsage.php';
require_once __DIR__.'/../app/Operations/AmcBilling.php';

$config=require __DIR__.'/../config.php';
$fixture=in_array('--http-fixture',$argv,true);
if ($fixture && $config['database']!=='dt_workspace_phase5_billing_test') {
    throw new RuntimeException('Disposable billing database required.');
}
$pdo=Database::connect($config);
$assert=static function(bool $value,string $message): void {
    if (!$value) { throw new RuntimeException($message); }
    echo "PASS: $message\n";
};
$deny=static function(callable $operation,string $expected) use($assert): void {
    try { $operation(); }
    catch (RuntimeException|DomainException $exception) { $assert(str_contains($exception->getMessage(),$expected),$expected); return; }
    throw new RuntimeException('Expected refusal: '.$expected);
};
if (!$fixture) {
    $assert(AmcBilling::periods('2028-01-31','2028-04-04',1)===[
        ['2028-01-31','2028-02-28'],['2028-02-29','2028-03-30'],['2028-03-31','2028-04-04']
    ],'monthly recurrence retains original anchor and clips the final period');
    $assert(AmcBilling::periods('2028-02-29','2029-02-28',12)===[
        ['2028-02-29','2029-02-27'],['2029-02-28','2029-02-28']
    ],'annual recurrence clips leap-day anchor');
}
$baseline=(int)$pdo->query('SELECT COUNT(*) FROM amc_billing_items')->fetchColumn();
$pdo->beginTransaction();
try {
    $insert=$pdo->prepare("INSERT INTO auth_users(username,display_name,password_hash,role,active,session_version) VALUES(?,?,?,'staff',1,1)");
    $grant=$pdo->prepare('INSERT INTO user_roles(user_id,role_id,assigned_at) SELECT ?,id,NOW() FROM roles WHERE role_key=?');
    $users=[];
    foreach (['admin','accountant','accountant','engineer'] as $role) {
        $username='billing_test_'.bin2hex(random_bytes(6));
        $password=bin2hex(random_bytes(16));
        $insert->execute([$username,ucfirst($role),password_hash($password,PASSWORD_DEFAULT)]);
        $id=(int)$pdo->lastInsertId();
        $grant->execute([$id,$role]);
        $users[]=['id'=>$id,'username'=>$username,'password'=>$password];
    }
    [$admin,$finance,$reviewer,$engineer]=$users;
    [$org,$foreignOrg]=$pdo->query('SELECT id,legacy_customer_id,legal_name FROM crm_organizations WHERE legacy_customer_id IS NOT NULL ORDER BY id LIMIT 2')->fetchAll();
    $today=date('Y-m-d');
    $ref='AMC-BILL-'.bin2hex(random_bytes(5));
    $data=['organization_id'=>$org['id'],'contract_reference'=>$ref,'title'=>'Billing fixture','starts_on'=>date('Y-m-d',strtotime('-7 days')),
        'ends_on'=>date('Y-m-d',strtotime('+3 months')),'coverage_type'=>'Organisation','service_scope'=>'AMC maintenance','included_visits'=>'1'];
    $term=AmcContracts::save($pdo,$admin,0,0,$data);
    AmcContracts::change($pdo,$admin,$term,1,'confirm',[]);
    $q=$pdo->prepare("INSERT INTO service_tickets(organization_id,title,description,site,contact,priority,status,assigned_to,created_by)
        VALUES(?,'AMC test visit','Check asset','','','Normal','In progress',?,?)");
    $q->execute([$org['id'],$engineer['id'],$admin['id']]);
    $ticket=(int)$pdo->lastInsertId();
    $q=$pdo->prepare("INSERT INTO service_visits(ticket_id,submission_key,recorded_by,recorded_at,started_at,ended_at,work_notes,materials,
        acknowledgement_name,acknowledgement_reference,pdf_blob,pdf_sha256) VALUES(?,?,?,NOW(),?,?, 'Service completed','','','',?,?)");
    $visits=[];
    $pdf="%PDF-1.4\n%%EOF";
    $yesterday=date('Y-m-d',strtotime('-1 day'));
    foreach (['09','10'] as $hour) {
        $q->execute([$ticket,bin2hex(random_bytes(16)),$engineer['id'],$yesterday.' '.$hour.':00:00',$yesterday.' '.$hour.':40:00',$pdf,hash('sha256',$pdf)]);
        $visits[]=(int)$pdo->lastInsertId();
    }
    [$visit,$otherVisit]=$visits;
    $quote=$pdo->query('SELECT id,revision_no FROM quotations ORDER BY id LIMIT 1')->fetch();
    $q=$pdo->prepare("INSERT INTO sales_orders(order_number,source_quote_id,source_revision_no,status,order_date,currency,total,snapshot_json,
        created_by,created_at,updated_at) VALUES(?,?,?,'Confirmed',?,'AED',210,?,?,NOW(),NOW())");
    $orders=[];
    foreach ([$org,$foreignOrg] as $customer) {
        $snapshot=['source_revision_no'=>(int)$quote['revision_no'],'quotation'=>[
            'customer_id'=>(int)$customer['legacy_customer_id'],'customer'=>$customer['legal_name'],'discount'=>0,'vat'=>5,
            'items'=>[['description'=>'AMC period service','qty'=>1,'price'=>100],['description'=>'Authorized overage service','qty'=>1,'price'=>100]]
        ]];
        $q->execute([$ref.'-SO-'.$customer['id'],$quote['id'],$quote['revision_no'],$today,json_encode($snapshot,JSON_THROW_ON_ERROR),$admin['id']]);
        $orders[]=(int)$pdo->lastInsertId();
    }
    [$order,$wrongOrder]=$orders;
    if ($fixture) {
        $pdo->commit();
        $mfa=new MfaService($config);
        $enrollment=$mfa->createEnrollment($admin['username']);
        $totp=new RobThree\Auth\TwoFactorAuth(new RobThree\Auth\Providers\Qr\BaconQrCodeProvider(format:'svg'),'DubaiTech Workspace');
        $admin['code']=$mfa->enable($pdo,$admin['id'],$enrollment['secret'],$totp->getCode($enrollment['secret']))[0];
        echo json_encode(compact('admin','finance','reviewer','engineer','term','order','visit','today'),JSON_THROW_ON_ERROR);
        exit;
    }
    $deny(fn()=>AmcBilling::schedule($pdo,$finance,$term,1),'different role');
    AmcBilling::schedule($pdo,$admin,$term,1);
    $deny(fn()=>AmcBilling::schedule($pdo,$admin,$term,1),'already exists');
    [$period,$later]=$pdo->query("SELECT id FROM amc_billing_items WHERE contract_id=$term ORDER BY period_no LIMIT 2")->fetchAll(PDO::FETCH_COLUMN);
    $bill=['order_id'=>$order,'line_no'=>1,'approval_reference'=>'Approved line and tax review','supply_date'=>$today,'due_date'=>$today];
    $deny(fn()=>AmcBilling::draft($pdo,$admin,$term,(int)$period,$bill),'different role');
    $deny(fn()=>AmcBilling::draft($pdo,$finance,$term,(int)$later,$bill),'not due');
    $deny(fn()=>AmcBilling::draft($pdo,$finance,$term,(int)$period,array_replace($bill,['order_id'=>$wrongOrder])),'same customer');
    $invoice=AmcBilling::draft($pdo,$finance,$term,(int)$period,$bill);
    $assert(AmcBilling::draft($pdo,$finance,$term,(int)$period,$bill)===$invoice,'retry preserves the original draft');
    $assert($pdo->query('SELECT total_amount FROM customer_invoices WHERE id='.$invoice)->fetchColumn()==='105.00','approved line drives the existing invoice calculation');
    CustomerInvoiceService::transition($pdo,$invoice,'submit',$finance['id']);
    $deny(fn()=>CustomerInvoiceService::transition($pdo,$invoice,'issue',$finance['id']),'cannot issue');
    CustomerInvoiceService::transition($pdo,$invoice,'issue',$reviewer['id']);
    $assert($pdo->query('SELECT status FROM customer_invoices WHERE id='.$invoice)->fetchColumn()==='Issued','a separate reviewer issues the linked invoice');
    $overage=['visit_id'=>$visit,'basis'=>'Allowance exhausted','evidence'=>'Reported service visit','authorization'=>'Customer authorization reference'];
    $deny(fn()=>AmcBilling::queueOverage($pdo,$admin,$term,$overage),'exhausted allowance');
    $usage=AmcVisitUsage::record($pdo,$admin,$term,$visit,null,'Included visit');
    $deny(fn()=>AmcBilling::queueOverage($pdo,$admin,$term,$overage),'Reverse included usage');
    $item=AmcBilling::queueOverage($pdo,$admin,$term,array_replace($overage,['visit_id'=>$otherVisit]));
    $deny(fn()=>AmcVisitUsage::record($pdo,$admin,$term,$otherVisit,null,'Included visit'),'release the active overage');
    $deny(fn()=>AmcBilling::draft($pdo,$finance,$term,$item,$bill),'already assigned');
    AmcVisitUsage::reverse($pdo,$admin,$term,$usage,'Allowance correction');
    $overageBill=array_replace($bill,['line_no'=>2]);
    $deny(fn()=>AmcBilling::draft($pdo,$finance,$term,$item,$overageBill),'exhausted allowance');
    AmcVisitUsage::record($pdo,$admin,$term,$visit,null,'Included again after review');
    $inc=AmcBilling::draft($pdo,$finance,$term,$item,$overageBill);
    $deny(fn()=>AmcBilling::releaseOverage($pdo,$finance,$term,$item,'Change classification'),'abandon or credit');
    AmcContracts::change($pdo,$admin,$term,2,'cancel',['reason'=>'Customer cancellation']);
    $deny(fn()=>AmcBilling::draft($pdo,$finance,$term,(int)$period,$bill),'confirmed AMC term');
    $deny(fn()=>CustomerInvoiceService::transition($pdo,$inc,'submit',$finance['id']),'cancelled');
    CustomerInvoiceService::transition($pdo,$inc,'abandon',$finance['id'],'Term cancellation review');
    AmcBilling::releaseOverage($pdo,$finance,$term,$item,'Released for correction');
    $assert((int)$pdo->query('SELECT COUNT(*) FROM amc_overage_visits WHERE item_id='.$item.' AND active_slot IS NULL')->fetchColumn()===1,'release preserves the original overage history');
    $assert($pdo->query('SELECT status FROM customer_invoices WHERE id='.$invoice)->fetchColumn()==='Issued','term cancellation preserves the issued invoice');
} finally {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    Authorization::clearCache();
}
$assert((int)$pdo->query('SELECT COUNT(*) FROM amc_billing_items')->fetchColumn()===$baseline,'test leaves no AMC billing items');
