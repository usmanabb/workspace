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

$config=require __DIR__.'/../config.php';
$fixture=in_array('--http-fixture',$argv,true);
if ($fixture && $config['database']!=='dt_workspace_phase5_i5_test') { throw new RuntimeException('Disposable database required.'); }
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
$baseline=(int)$pdo->query('SELECT COUNT(*) FROM amc_contracts')->fetchColumn();
$pdo->beginTransaction();
try {
    $users=[];
    $insert=$pdo->prepare("INSERT INTO auth_users(username,display_name,password_hash,role,active,session_version) VALUES(?,?,?,'staff',1,1)");
    $grant=$pdo->prepare('INSERT INTO user_roles(user_id,role_id,assigned_at) SELECT ?,id,NOW() FROM roles WHERE role_key=?');
    foreach (['admin','engineer','engineer'] as $role) {
        $username='amc_test_'.bin2hex(random_bytes(6));
        $password=bin2hex(random_bytes(16));
        $insert->execute([$username,ucfirst($role),password_hash($password,PASSWORD_DEFAULT)]);
        $id=(int)$pdo->lastInsertId();
        $grant->execute([$id,$role]);
        $users[]=['id'=>$id,'username'=>$username,'password'=>$password];
    }
    [$admin,$engineer,$other]=$users;
    [$org,$otherOrg]=$pdo->query('SELECT id FROM crm_organizations ORDER BY id LIMIT 2')->fetchAll(PDO::FETCH_COLUMN);
    $tag='AMC-'.bin2hex(random_bytes(6));
    $assetData=['organization_id'=>$org,'asset_tag'=>$tag,'name'=>'Network switch','category'=>'Network'];
    $asset=EngineeringProjects::createAsset($pdo,$admin,$assetData);
    $foreign=EngineeringProjects::createAsset($pdo,$admin,array_replace($assetData,['organization_id'=>$otherOrg]));
    $project=EngineeringProjects::createProject($pdo,$admin,['name'=>'AMC fixture','organization_id'=>$org,'assigned_to'=>$engineer['id']]);
    EngineeringProjects::manageProject($pdo,$admin,$project,'link_asset',['asset_id'=>$asset]);
    $query=$pdo->prepare("INSERT INTO service_tickets(organization_id,title,description,site,contact,priority,status,assigned_to,created_by)
        VALUES(?,'AMC scope test','Check coverage','','','Normal','Assigned',?,?)");
    $query->execute([$org,$engineer['id'],$admin['id']]);
    $ticket=(int)$pdo->lastInsertId();
    if ($fixture) {
        $pdo->commit();
        $mfa=new MfaService($config);
        $enrollment=$mfa->createEnrollment($admin['username']);
        $totp=new RobThree\Auth\TwoFactorAuth(new RobThree\Auth\Providers\Qr\BaconQrCodeProvider(format:'svg'),'DubaiTech Workspace');
        $admin['code']=$mfa->enable($pdo,$admin['id'],$enrollment['secret'],$totp->getCode($enrollment['secret']))[0];
        echo json_encode(['admin'=>$admin,'engineer'=>$engineer,'other'=>$other,'org'=>$org,'asset'=>$asset,'ticket'=>$ticket],JSON_THROW_ON_ERROR);
        exit;
    }
    $today=date('Y-m-d');
    $data=['organization_id'=>$org,'contract_reference'=>$tag,'title'=>'Annual maintenance','starts_on'=>$today,'ends_on'=>$today,
        'service_scope'=>'Preventive inspection','coverage_type'=>'Assets','assets'=>[$asset],'included_visits'=>'2'];
    $deny(fn()=>AmcContracts::save($pdo,$engineer,0,0,$data),'administrator access');
    $deny(fn()=>AmcContracts::save($pdo,$admin,0,0,array_replace($data,['assets'=>[$foreign]])),'same organisation');
    $id=AmcContracts::save($pdo,$admin,0,0,$data);
    $assert(AmcContracts::assetCoverage($pdo,$engineer,$asset)===[],'draft coverage is hidden');
    AmcContracts::change($pdo,$admin,$id,1,'confirm',[]);
    $assert(count(AmcContracts::assetCoverage($pdo,$engineer,$asset))===1,'assigned Engineer sees asset on both inclusive term boundaries');
    $assert(AmcContracts::assetCoverage($pdo,$other,$asset)===[],'out-of-scope Engineer sees no asset coverage');
    $assert(AmcContracts::ticketCoverage($pdo,$engineer,$ticket)===[],'asset-only coverage is not inferred for a ticket without an asset');
    $deny(fn()=>AmcContracts::save($pdo,$admin,$id,0,$data+['version'=>2]),'current draft');
    $deny(fn()=>AmcContracts::save($pdo,$admin,0,$id,$data),'start after');
    $renewal=array_replace($data,['starts_on'=>date('Y-m-d',strtotime('+1 day')),'ends_on'=>date('Y-m-d',strtotime('+1 year'))]);
    $renew=AmcContracts::save($pdo,$admin,0,$id,$renewal);
    try {
        AmcContracts::save($pdo,$admin,0,$id,array_replace($renewal,['contract_reference'=>$tag.'-2']));
        throw new RuntimeException('Duplicate successor accepted.');
    } catch (PDOException $error) { $assert($error->getCode()==='23000','only one non-cancelled successor per term'); }
    $deny(fn()=>AmcContracts::change($pdo,$admin,$id,2,'cancel',['reason'=>'Fixture']),'linked renewal');
    AmcContracts::change($pdo,$admin,$renew,1,'cancel',['reason'=>'Replace renewal draft']);
    $replacement=AmcContracts::save($pdo,$admin,0,$id,$renewal);
    AmcContracts::change($pdo,$admin,$replacement,1,'confirm',[]);
    $assert(count(AmcContracts::assetCoverage($pdo,$engineer,$asset))===1,'scheduled renewal does not change today’s coverage');
    $wide=AmcContracts::save($pdo,$admin,0,0,array_replace($data,['contract_reference'=>$tag.'-ORG','coverage_type'=>'Organisation','assets'=>[]]));
    AmcContracts::change($pdo,$admin,$wide,1,'confirm',[]);
    $assert(count(AmcContracts::ticketCoverage($pdo,$engineer,$ticket))===1&&AmcContracts::ticketCoverage($pdo,$other,$ticket)===[],'organisation coverage shares only through an assigned ticket');
    AmcContracts::change($pdo,$admin,$wide,2,'cancel',['reason'=>'Withdraw confirmed term']);
    $assert(AmcContracts::ticketCoverage($pdo,$engineer,$ticket)===[],'cancellation removes current coverage');
} finally {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    Authorization::clearCache();
}
$assert((int)$pdo->query('SELECT COUNT(*) FROM amc_contracts')->fetchColumn()===$baseline,'test leaves no AMC records');
