<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
date_default_timezone_set('Asia/Dubai');
require_once __DIR__.'/../app/Core/Database.php';
require_once __DIR__.'/../app/Authentication/Authorization.php';
require_once __DIR__.'/../app/Finance/Decimal.php';
require_once __DIR__.'/../app/Operations/EngineeringLabourCosts.php';

$config=require __DIR__.'/../config.php';
$fixture=in_array('--http-fixture',$argv,true);
if ($fixture && $config['database']!=='dt_workspace_phase5_i4_test') {
    throw new RuntimeException('HTTP fixtures require the isolated labour-costing database.');
}
$pdo=Database::connect($config);
$assert=static function(bool $condition,string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
    echo "PASS: $message\n";
};
$deny=static function(callable $operation,string $message) use ($assert): void {
    try { $operation(); }
    catch (DomainException $error) { $assert(str_contains($error->getMessage(),$message),$message); return; }
    throw new RuntimeException('Expected refusal: '.$message);
};
$baseline=(int)$pdo->query('SELECT COUNT(*) FROM engineering_visit_costs')->fetchColumn();
$pdo->beginTransaction();
try {
    $insert=$pdo->prepare("INSERT INTO auth_users(username,display_name,password_hash,role,active,session_version) VALUES(?,?,?,'staff',1,1)");
    $grant=$pdo->prepare('INSERT INTO user_roles(user_id,role_id,assigned_at) SELECT ?,id,NOW() FROM roles WHERE role_key=?');
    $users=[];
    foreach (['accountant','engineer','sales'] as $role) {
        $username='labour_test_'.bin2hex(random_bytes(6));
        $password=bin2hex(random_bytes(16));
        $insert->execute([$username,ucfirst($role),password_hash($password,PASSWORD_DEFAULT)]);
        $id=(int)$pdo->lastInsertId();
        $grant->execute([$id,$role]);
        $users[]=['id'=>$id,'username'=>$username,'password'=>$password];
    }
    [$accountant,$engineer,$sales]=$users;
    $org=(int)$pdo->query('SELECT id FROM crm_organizations ORDER BY id LIMIT 1')->fetchColumn();
    $query=$pdo->prepare("INSERT INTO service_tickets(organization_id,title,description,site,contact,priority,status,assigned_to,created_by)
        VALUES(?,'Labour costing fixture','Check the link','','','Normal','In progress',?,?)");
    $query->execute([$org,$engineer['id'],$engineer['id']]);
    $ticket=(int)$pdo->lastInsertId();
    $query=$pdo->prepare("INSERT INTO service_visits(ticket_id,submission_key,recorded_by,recorded_at,started_at,ended_at,work_notes,materials,
        acknowledgement_name,acknowledgement_reference) VALUES(?,?,?,NOW(),?,?,'Checked link','','','')");
    $start='2026-12-01 09:00:00';
    $query->execute([$ticket,bin2hex(random_bytes(16)),$engineer['id'],$start,'2026-12-01 09:37:00']);
    $visit=(int)$pdo->lastInsertId();
    $query->execute([$ticket,bin2hex(random_bytes(16)),$engineer['id'],'2026-12-01 09:15:00','2026-12-01 10:00:00']);
    $overlap=(int)$pdo->lastInsertId();
    if ($fixture) {
        $pdo->commit();
        echo json_encode(['accountant'=>$accountant,'engineer'=>$engineer,'sales'=>$sales,'visit'=>$visit,'ticket'=>$ticket],JSON_THROW_ON_ERROR);
        exit;
    }
    $deny(fn()=>EngineeringLabourCosts::record($pdo,$engineer,$visit),'permission');
    $deny(fn()=>EngineeringLabourCosts::record($pdo,$accountant,$visit),'No hourly rate');
    $rateData=['engineer_id'=>$engineer['id'],'effective_date'=>'2026-12-01','hourly_aed'=>'81.23','reason'=>'Fixture rate'];
    $deny(fn()=>EngineeringLabourCosts::addRate($pdo,$sales,$rateData),'permission');
    $deny(fn()=>EngineeringLabourCosts::addRate($pdo,$accountant,array_replace($rateData,['hourly_aed'=>'81.231'])),'two decimal places');
    $rate=EngineeringLabourCosts::addRate($pdo,$accountant,$rateData);
    EngineeringLabourCosts::addRate($pdo,$accountant,array_replace($rateData,['effective_date'=>'2026-12-02','hourly_aed'=>'999']));
    $entry=EngineeringLabourCosts::record($pdo,$accountant,$visit,$rate);
    $read=static fn(int $id)=>$pdo->query('SELECT * FROM engineering_visit_costs WHERE id='.$id)->fetch();
    $assert($read($entry)['cost_aed']==='50.09' && $read($entry)['minutes']==37 && $read($entry)['rate_id']==$rate,'37 minutes at AED 81.23 rounds to AED 50.09');
    $assert(EngineeringLabourCosts::record($pdo,$accountant,$visit)===$entry,'retry returns the active snapshot');
    $deny(fn()=>EngineeringLabourCosts::record($pdo,$accountant,$overlap),'overlaps visit');
    $replacement=EngineeringLabourCosts::addRate($pdo,$accountant,array_replace($rateData,['hourly_aed'=>'60','reason'=>'Rate correction']));
    $assert($read($entry)['hourly_aed']==='81.23','rate changes preserve existing snapshots');
    $deny(fn()=>EngineeringLabourCosts::reverse($pdo,$accountant,$entry,''),'reason');
    EngineeringLabourCosts::reverse($pdo,$accountant,$entry,'Finance correction');
    $deny(fn()=>EngineeringLabourCosts::record($pdo,$accountant,$visit,$rate),'applicable rate changed');
    $corrected=EngineeringLabourCosts::record($pdo,$accountant,$visit,$replacement);
    $assert($corrected!==$entry && $read($entry)['active_slot']===null && $read($entry)['reversal_reason']==='Finance correction'
        && $read($corrected)['cost_aed']==='37.00','reversal preserves the old entry and permits corrected costing');
    $assert(Authorization::scope($pdo,$engineer['id'],'finance.labour.view')==='none','Engineers have no labour-cost visibility');
} finally {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    Authorization::clearCache();
}
$assert((int)$pdo->query('SELECT COUNT(*) FROM engineering_visit_costs')->fetchColumn()===$baseline,'test leaves no cost entries');
