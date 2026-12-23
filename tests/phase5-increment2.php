<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
date_default_timezone_set('Asia/Dubai');
require_once __DIR__.'/../vendor/autoload.php';
require_once __DIR__.'/../app/Core/Database.php';
require_once __DIR__.'/../app/Authentication/Authorization.php';
require_once __DIR__.'/../app/Operations/ServiceVisits.php';

$config=require __DIR__.'/../config.php';
$fixture=in_array('--http-fixture',$argv,true);
if ($fixture && $config['database']!=='dt_workspace_phase5_i2_test') {
    throw new RuntimeException('HTTP fixtures require the disposable Phase 5 test database.');
}
$pdo=Database::connect($config);
$assert=static function(bool $condition,string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
    echo "PASS: $message\n";
};
$deny=static function(callable $operation,string $message) use ($assert): void {
    try { $operation(); }
    catch (DomainException $error) { $assert(str_contains($error->getMessage(),$message),$message); return; }
    throw new RuntimeException('Expected failure: '.$message);
};
$baseline=(int)$pdo->query('SELECT COUNT(*) FROM service_visits')->fetchColumn();
$pdo->beginTransaction();
try {
    $insert=$pdo->prepare("INSERT INTO auth_users(username,display_name,password_hash,role,active,session_version) VALUES(?,?,?,'staff',1,1)");
    $grant=$pdo->prepare("INSERT INTO user_roles(user_id,role_id,assigned_at) SELECT ?,id,NOW() FROM roles WHERE role_key='engineer'");
    $users=[];
    foreach (['Assigned Engineer','Other Engineer'] as $name) {
        $username='visit_test_'.bin2hex(random_bytes(6));
        $password=bin2hex(random_bytes(16));
        $insert->execute([$username,$name,password_hash($password,PASSWORD_DEFAULT)]);
        $id=(int)$pdo->lastInsertId();
        $grant->execute([$id]);
        $users[]=['id'=>$id,'display_name'=>$name,'username'=>$username,'password'=>$password];
    }
    [$assigned,$other]=$users;
    $organization=(int)$pdo->query('SELECT id FROM crm_organizations ORDER BY id LIMIT 1')->fetchColumn();
    $query=$pdo->prepare("INSERT INTO service_tickets(organization_id,title,description,site,contact,priority,status,assigned_to,created_by)
        VALUES(?, 'Connectivity inspection', 'Check the uplink', 'Building A, server room', '', 'Normal', 'In progress', ?, ?)");
    $query->execute([$organization,$assigned['id'],$assigned['id']]);
    $ticket=(int)$pdo->lastInsertId();
    if ($fixture) {
        $query->execute([$organization,$other['id'],$other['id']]);
        echo json_encode(['ticket'=>$ticket,'other_ticket'=>(int)$pdo->lastInsertId(),'assigned'=>$assigned,'other'=>$other],JSON_THROW_ON_ERROR);
        $pdo->commit();
        exit;
    }
    $data=['submission_key'=>bin2hex(random_bytes(16)),'started_at'=>date('Y-m-d\TH:i',strtotime('-90 minutes')),
        'ended_at'=>date('Y-m-d\TH:i',strtotime('-30 minutes')),'work_notes'=>'Replaced the uplink and confirmed connectivity.',
        'materials'=>'Cat6 patch cable, 2 units','acknowledgement_name'=>'Customer contact',
        'acknowledgement_reference'=>'Confirmed on-site after testing'];
    $photo=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jG0sAAAAASUVORK5CYII=',true);
    $deny(fn()=>ServiceVisits::record($pdo,$other,$ticket,$data,[]),'unavailable');
    $deny(fn()=>ServiceVisits::record($pdo,$assigned,$ticket,array_replace($data,['ended_at'=>$data['started_at']]),[]),'end after');
    $deny(fn()=>ServiceVisits::record($pdo,$assigned,$ticket,array_replace($data,['acknowledgement_reference'=>'']),[]),'both');
    $deny(fn()=>ServiceVisits::record($pdo,$assigned,$ticket,$data,['not an image']),'JPEG or PNG');
    $id=ServiceVisits::record($pdo,$assigned,$ticket,$data,[$photo]);
    $assert(ServiceVisits::record($pdo,$assigned,$ticket,$data,[$photo])===$id,'retry returns the original visit');
    $row=$pdo->query('SELECT * FROM service_visits WHERE id='.$id)->fetch();
    $assert(str_starts_with($row['pdf_blob'],'%PDF-') && hash('sha256',$row['pdf_blob'])===$row['pdf_sha256'],'issued report bytes are retained and verifiable');
    $proof=$pdo->query('SELECT * FROM service_visit_photos WHERE visit_id='.$id)->fetch();
    $assert($proof['mime_type']==='image/png' && $proof['image_blob']===$photo && hash('sha256',$photo)===$proof['sha256'],'photo and digest are retained');
    $assert((int)$pdo->query("SELECT COUNT(*) FROM service_ticket_events WHERE ticket_id=$ticket AND action_key='visit_recorded'")->fetchColumn()===1,'ticket timeline records one visit');
    $pdo->prepare("UPDATE service_tickets SET status='Resolved' WHERE id=?")->execute([$ticket]);
    $deny(fn()=>ServiceVisits::record($pdo,$assigned,$ticket,array_replace($data,['submission_key'=>bin2hex(random_bytes(16))]),[]),'in-progress');
} finally {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    Authorization::clearCache();
}
$assert((int)$pdo->query('SELECT COUNT(*) FROM service_visits')->fetchColumn()===$baseline,'test leaves no visits');
