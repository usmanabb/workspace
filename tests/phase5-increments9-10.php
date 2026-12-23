<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
date_default_timezone_set('Asia/Dubai');
require_once __DIR__.'/../vendor/autoload.php';
require_once __DIR__.'/../app/Core/Database.php';
require_once __DIR__.'/../app/Core/Notifications.php';
require_once __DIR__.'/../app/Authentication/Authorization.php';
require_once __DIR__.'/../app/Authentication/MfaService.php';
require_once __DIR__.'/../app/Operations/AmcContracts.php';
require_once __DIR__.'/../app/Operations/ServiceTickets.php';
require_once __DIR__.'/../app/Operations/ServiceVisits.php';
require_once __DIR__.'/../app/Operations/ServiceAddenda.php';

$config=require __DIR__.'/../config.php';
$fixture=in_array('--http-fixture',$argv,true);
if ($fixture && $config['database']!=='dt_workspace_phase5_sla_test') { throw new RuntimeException('Disposable SLA database required.'); }
$pdo=Database::connect($config);
$assert=static function(bool $condition,string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
    echo "PASS: $message\n";
};
$deny=static function(callable $operation,string $message) use($assert): void {
    try { $operation(); }
    catch (DomainException $error) { $assert(str_contains($error->getMessage(),$message),$message); return; }
    throw new RuntimeException('Expected refusal: '.$message);
};
if (!$fixture) {
    $calendar=['days'=>[1,2,3,4,5],'opens'=>'09:00','closes'=>'18:00','holidays'=>['2026-12-21']];
    $assert(ServiceSla::add('2026-12-18 17:30:00',3600,$calendar)==='2026-12-22 09:30:00','calendar skips weekend and configured holiday');
    $assert(ServiceSla::between('2026-12-18 17:30:00','2026-12-22 09:30:00',$calendar)===3600,'business-time interval matches target arithmetic');
}
$baseline=(int)$pdo->query('SELECT COUNT(*) FROM service_visit_addenda')->fetchColumn();
$pdo->beginTransaction();
try {
    $insert=$pdo->prepare("INSERT INTO auth_users(username,display_name,password_hash,role,active,session_version) VALUES(?,?,?,'staff',1,1)");
    $grant=$pdo->prepare('INSERT INTO user_roles(user_id,role_id,assigned_at) SELECT ?,id,NOW() FROM roles WHERE role_key=?');
    $users=[];
    foreach (['admin','engineer','engineer'] as $index=>$role) {
        $username='sla_test_'.bin2hex(random_bytes(6));
        $password=bin2hex(random_bytes(16));
        $name=ucfirst($role).' '.($index+1);
        $insert->execute([$username,$name,password_hash($password,PASSWORD_DEFAULT)]);
        $id=(int)$pdo->lastInsertId();
        $grant->execute([$id,$role]);
        $users[]=['id'=>$id,'username'=>$username,'password'=>$password,'display_name'=>$name];
    }
    [$admin,$engineer,$other]=$users;
    $org=(int)$pdo->query('SELECT id FROM crm_organizations ORDER BY id LIMIT 1')->fetchColumn();
    $ref='SLA-'.bin2hex(random_bytes(6));
    $term=AmcContracts::save($pdo,$admin,0,0,['organization_id'=>$org,'contract_reference'=>$ref,'title'=>'Maintenance fixture',
        'starts_on'=>date('Y-m-d',strtotime('-3 days')),'ends_on'=>date('Y-m-d',strtotime('+1 month')),
        'coverage_type'=>'Organisation','service_scope'=>'Technical support']);
    AmcContracts::change($pdo,$admin,$term,1,'confirm',[]);
    $ticket=ServiceTickets::create($pdo,$admin,['organization_id'=>$org,'title'=>'SLA fixture','description'=>'Check connectivity']);
    ServiceTickets::transition($pdo,$admin,$ticket,1,'assign',['assigned_to'=>$engineer['id']]);
    ServiceTickets::transition($pdo,$engineer,$ticket,2,'start',[]);
    $visit=ServiceVisits::record($pdo,$engineer,$ticket,['submission_key'=>bin2hex(random_bytes(16)),
        'started_at'=>date('Y-m-d\TH:i',strtotime('-2 hours')),'ended_at'=>date('Y-m-d\TH:i',strtotime('-1 hour')),
        'work_notes'=>'Restored connectivity'],[]);
    $read=static fn()=> $pdo->query('SELECT * FROM service_tickets WHERE id='.$ticket)->fetch();
    $plan=['days'=>[1,2,3,4,5],'opens'=>'09:00','closes'=>'18:00','holidays'=>'',
        'dispatch'=>[$admin['id']],'response'=>array_fill_keys(ServiceTickets::PRIORITIES,60),
        'resolution'=>array_fill_keys(ServiceTickets::PRIORITIES,480)];
    if ($fixture) {
        $pdo->commit();
        $mfa=new MfaService($config);
        $enrol=$mfa->createEnrollment($admin['username']);
        $totp=new RobThree\Auth\TwoFactorAuth(new RobThree\Auth\Providers\Qr\BaconQrCodeProvider(format:'svg'),'DubaiTech Workspace');
        $admin['code']=$mfa->enable($pdo,$admin['id'],$enrol['secret'],$totp->getCode($enrol['secret']))[0];
        echo json_encode(compact('admin','engineer','other','term','ticket','visit'),JSON_THROW_ON_ERROR);
        exit;
    }
    $deny(fn()=>ServiceSla::configure($pdo,$engineer,$term,$plan),'administrator');
    $policy=ServiceSla::configure($pdo,$admin,$term,$plan);
    ServiceSla::control($pdo,$admin,$ticket,(int)$read()['version'],'apply',['policy_id'=>$policy]);
    $assert(ServiceSla::state($pdo,$ticket)['policy_id']===$policy && $read()['resolution_due_at']>$read()['response_due_at'],'application snapshots original due dates');
    ServiceSla::configure($pdo,$admin,$term,array_replace($plan,['opens'=>'08:00']));
    $assert(ServiceSla::state($pdo,$ticket)['policy']['opens']==='09:00','later policy changes leave applied policy intact');
    $control=static fn(string $action,array $data)=>ServiceSla::control($pdo,$admin,$ticket,(int)$read()['version'],$action,$data);
    $control('pause',['note'=>'Waiting for customer access']);
    $paused=ServiceSla::state($pdo,$ticket);
    $assert($paused['paused_at']!==null && $paused['remaining_seconds']>0,'pause retains remaining resolution time');
    $control('resume',['note'=>'Customer supplied access']);
    $assert(ServiceSla::state($pdo,$ticket)['paused_at']===null,'resolution resumes');
    $transition=static fn(array $actor,string $action,array $data)=>ServiceTickets::transition($pdo,$actor,$ticket,(int)$read()['version'],$action,$data);
    $transition($engineer,'resolve',['note'=>'Restored']);
    $remaining=ServiceSla::state($pdo,$ticket)['remaining_seconds'];
    $transition($admin,'reopen',['note'=>'Issue recurred']);
    $assert($remaining>0 && $read()['resolved_at']===null && ServiceSla::state($pdo,$ticket)['remaining_seconds']===null,'reopen resumes the remaining clock');
    $future=date('Y-m-d H:i:s',strtotime($read()['resolution_due_at'].' +1 minute'));
    $assert(ServiceSla::escalate($pdo,$ticket,$future)===1 && ServiceSla::escalate($pdo,$ticket,$future)===0,'missed target is processed exactly once');
    $query=$pdo->prepare("SELECT recipients_json FROM service_sla_alerts WHERE ticket_id=? AND target='resolution'");
    $query->execute([$ticket]);
    $assert(count(json_decode($query->fetchColumn(),true))===2,'escalation reaches dispatch and the assigned Engineer');
    $transition($engineer,'start',[]);
    $transition($engineer,'resolve',['note'=>'Restored again']);
    $transition($admin,'close',[]);
    $original=$pdo->query('SELECT pdf_sha256,pdf_blob FROM service_visits WHERE id='.$visit)->fetch();
    $data=['submission_key'=>bin2hex(random_bytes(16)),'kind'=>'Acknowledgement','representative'=>'Customer representative',
        'acknowledged_on'=>date('Y-m-d'),'reference'=>'Customer email after closure'];
    $deny(fn()=>ServiceAddenda::submit($pdo,$other,$ticket,$visit,$data,null),'unavailable');
    $deny(fn()=>ServiceAddenda::submit($pdo,$engineer,$ticket,$visit,array_replace($data,['reference'=>'']),null),'evidence reference');
    $addendum=ServiceAddenda::submit($pdo,$engineer,$ticket,$visit,$data,null);
    $assert(ServiceAddenda::submit($pdo,$engineer,$ticket,$visit,$data,null)===$addendum,'retry preserves the submitted addendum');
    $deny(fn()=>ServiceAddenda::decide($pdo,$engineer,$ticket,$visit,$addendum,'issue','Review'),'administrator');
    ServiceAddenda::decide($pdo,$admin,$ticket,$visit,$addendum,'issue','Verified the customer email');
    $row=$pdo->query('SELECT status,pdf_sha256,pdf_blob FROM service_visit_addenda WHERE id='.$addendum)->fetch();
    $assert($row['status']==='Issued' && str_starts_with($row['pdf_blob'],'%PDF-') && hash('sha256',$row['pdf_blob'])===$row['pdf_sha256'],'review retains the issued PDF and its checksum');
    $fix=['submission_key'=>bin2hex(random_bytes(16)),'kind'=>'Correction','supersedes_id'=>$addendum,
        'correction_reason'=>'Correct representative details','explanation'=>'Customer representative was the shift supervisor'];
    $correction=ServiceAddenda::submit($pdo,$admin,$ticket,$visit,$fix,null);
    ServiceAddenda::decide($pdo,$admin,$ticket,$visit,$correction,'issue','Verified correction');
    $deny(fn()=>ServiceAddenda::submit($pdo,$engineer,$ticket,$visit,array_replace($fix,['submission_key'=>bin2hex(random_bytes(16))]),null),'already has an issued correction');
    $assert($pdo->query('SELECT pdf_sha256,pdf_blob FROM service_visits WHERE id='.$visit)->fetch()===$original,'original report remains byte-for-byte intact');
} finally {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    Authorization::clearCache();
}
$assert((int)$pdo->query('SELECT COUNT(*) FROM service_visit_addenda')->fetchColumn()===$baseline,'test leaves no addenda');
