<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
date_default_timezone_set('Asia/Dubai');
require_once __DIR__.'/../vendor/autoload.php';
require_once __DIR__.'/../app/Core/Database.php';
require_once __DIR__.'/../app/Authentication/Authorization.php';
require_once __DIR__.'/../app/Authentication/MfaService.php';
require_once __DIR__.'/../app/Operations/EngineeringProjects.php';
require_once __DIR__.'/../app/Operations/AmcContracts.php';
require_once __DIR__.'/../app/Operations/AmcVisitUsage.php';

$config=require __DIR__.'/../config.php';
$fixture=in_array('--http-fixture',$argv,true);
if ($fixture && $config['database']!=='dt_workspace_phase5_i6_test') { throw new RuntimeException('Disposable database required.'); }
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
$baseline=(int)$pdo->query('SELECT COUNT(*) FROM amc_visit_usage')->fetchColumn();
$pdo->beginTransaction();
try {
    $insert=$pdo->prepare("INSERT INTO auth_users(username,display_name,password_hash,role,active,session_version) VALUES(?,?,?,'staff',1,1)");
    $grant=$pdo->prepare('INSERT INTO user_roles(user_id,role_id,assigned_at) SELECT ?,id,NOW() FROM roles WHERE role_key=?');
    $users=[];
    foreach (['admin','engineer'] as $role) {
        $username='amc_usage_'.bin2hex(random_bytes(6));
        $password=bin2hex(random_bytes(16));
        $insert->execute([$username,ucfirst($role),password_hash($password,PASSWORD_DEFAULT)]);
        $id=(int)$pdo->lastInsertId();
        $grant->execute([$id,$role]);
        $users[]=['id'=>$id,'username'=>$username,'password'=>$password];
    }
    [$admin,$engineer]=$users;
    [$org,$otherOrg]=$pdo->query('SELECT id FROM crm_organizations ORDER BY id LIMIT 2')->fetchAll(PDO::FETCH_COLUMN);
    $reference='USAGE-'.bin2hex(random_bytes(5));
    $asset=EngineeringProjects::createAsset($pdo,$admin,['organization_id'=>$org,'asset_tag'=>$reference,'name'=>'Covered switch','category'=>'Network']);
    $today=date('Y-m-d');
    $yesterday=date('Y-m-d',strtotime('-1 day'));
    $data=['organization_id'=>$org,'contract_reference'=>$reference,'title'=>'Maintenance allowance',
        'starts_on'=>$yesterday,'ends_on'=>$today,'coverage_type'=>'Assets','assets'=>[$asset],
        'service_scope'=>'Covered switch inspection','included_visits'=>'1'];
    $term=AmcContracts::save($pdo,$admin,0,0,$data);
    AmcContracts::change($pdo,$admin,$term,1,'confirm',[]);
    $wide=AmcContracts::save($pdo,$admin,0,0,array_replace($data,['contract_reference'=>$reference.'-B','coverage_type'=>'Organisation']));
    AmcContracts::change($pdo,$admin,$wide,1,'confirm',[]);
    $insert=$pdo->prepare("INSERT INTO service_tickets(organization_id,title,description,site,contact,priority,status,assigned_to,created_by)
        VALUES(?,'AMC usage fixture','Inspection','','','Normal','In progress',?,?)");
    $insert->execute([$org,$engineer['id'],$admin['id']]);
    $ticket=(int)$pdo->lastInsertId();
    $insert->execute([$otherOrg,$engineer['id'],$admin['id']]);
    $otherTicket=(int)$pdo->lastInsertId();
    $insert=$pdo->prepare('INSERT INTO service_visits(ticket_id,submission_key,recorded_by,recorded_at,started_at,ended_at,work_notes,materials,
        acknowledgement_name,acknowledgement_reference,pdf_blob,pdf_sha256) VALUES(?,?,?,NOW(),?,?,? ,\'\',\'\',\'\',?,?)');
    $createVisit=static function(int $link,string $date,string $hour,bool $completed=true) use ($insert,$engineer,$pdo): int {
        $pdf=$completed?"%PDF-1.4\n%%EOF":null;
        $insert->execute([$link,bin2hex(random_bytes(16)),$engineer['id'],$date.' '.$hour.':00:00',$date.' '.$hour.':30:00',
            'Covered equipment inspected',$pdf,$completed?hash('sha256',$pdf):'']);
        return (int)$pdo->lastInsertId();
    };
    $visit=$createVisit($ticket,$yesterday,'09');
    $second=$createVisit($ticket,$yesterday,'10');
    $foreign=$createVisit($otherTicket,$yesterday,'09');
    $outside=$createVisit($ticket,date('Y-m-d',strtotime('-2 days')),'09');
    $draft=$createVisit($ticket,$yesterday,'11',false);
    if ($fixture) {
        $pdo->commit();
        $mfa=new MfaService($config);
        $enrol=$mfa->createEnrollment($admin['username']);
        $totp=new RobThree\Auth\TwoFactorAuth(new RobThree\Auth\Providers\Qr\BaconQrCodeProvider(format:'svg'),'DubaiTech Workspace');
        $admin['code']=$mfa->enable($pdo,$admin['id'],$enrol['secret'],$totp->getCode($enrol['secret']))[0];
        echo json_encode(['admin'=>$admin,'engineer'=>$engineer,'term'=>$term,'visit'=>$visit,'second'=>$second,'asset'=>$asset],JSON_THROW_ON_ERROR);
        exit;
    }
    $note='Confirmed inspection of asset';
    $deny(fn()=>AmcVisitUsage::record($pdo,$engineer,$term,$visit,$asset,$note),'administrator access');
    $deny(fn()=>AmcVisitUsage::record($pdo,$admin,$term,$foreign,$asset,$note),'this organisation');
    $deny(fn()=>AmcVisitUsage::record($pdo,$admin,$term,$outside,$asset,$note),'term dates');
    $deny(fn()=>AmcVisitUsage::record($pdo,$admin,$term,$draft,$asset,$note),'completed visit');
    $deny(fn()=>AmcVisitUsage::record($pdo,$admin,$term,$visit,null,$note),'covered asset');
    $usage=AmcVisitUsage::record($pdo,$admin,$term,$visit,$asset,$note);
    $assert(AmcVisitUsage::record($pdo,$admin,$term,$visit,$asset,$note)===$usage,'repeated submission consumes one slot');
    $deny(fn()=>AmcVisitUsage::record($pdo,$admin,$term,$second,$asset,$note),'no remaining');
    $deny(fn()=>AmcVisitUsage::record($pdo,$admin,$wide,$visit,null,$note),'already recorded');
    $deny(fn()=>AmcVisitUsage::reverse($pdo,$admin,$wide,$usage,'wrong term'),'this term');
    AmcVisitUsage::reverse($pdo,$admin,$term,$usage,'Incorrect contract allocation');
    $row=$pdo->query('SELECT active_slot,reversal_reason FROM amc_visit_usage WHERE id='.$usage)->fetch();
    $assert($row['active_slot']===null && $row['reversal_reason']==='Incorrect contract allocation','reversal preserves audit history');
    AmcVisitUsage::record($pdo,$admin,$wide,$visit,null,$note);
    AmcVisitUsage::record($pdo,$admin,$term,$second,$asset,$note);
    $assert((int)$pdo->query('SELECT COUNT(*) FROM amc_visit_usage WHERE active_slot=1 AND contract_id IN ('.$term.','.$wide.')')->fetchColumn()===2,
        'the reversed visit can move and the restored slot can be reused');
} finally {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    Authorization::clearCache();
}
$assert((int)$pdo->query('SELECT COUNT(*) FROM amc_visit_usage')->fetchColumn()===$baseline,'test leaves no usage');
