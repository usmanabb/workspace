<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
date_default_timezone_set('Asia/Dubai');
require_once __DIR__.'/../vendor/autoload.php';
require_once __DIR__.'/../app/Core/Database.php';
require_once __DIR__.'/../app/Core/Notifications.php';
require_once __DIR__.'/../app/Authentication/Authorization.php';
require_once __DIR__.'/../app/Authentication/MfaService.php';
require_once __DIR__.'/../app/Operations/EngineeringProjects.php';

$config=require __DIR__.'/../config.php';
$fixture=in_array('--http-fixture',$argv,true);
if ($fixture && $config['database']!=='dt_workspace_phase5_i3_test') {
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
$baseline=(int)$pdo->query('SELECT COUNT(*) FROM engineering_projects')->fetchColumn();
$pdo->beginTransaction();
try {
    $insert=$pdo->prepare("INSERT INTO auth_users(username,display_name,password_hash,role,active,session_version) VALUES(?,?,?,'staff',1,1)");
    $grant=$pdo->prepare('INSERT INTO user_roles(user_id,role_id,assigned_at) SELECT ?,id,NOW() FROM roles WHERE role_key=?');
    $users=[];
    foreach (['admin','engineer','engineer'] as $index=>$role) {
        $username='project_test_'.bin2hex(random_bytes(6));
        $password=bin2hex(random_bytes(16));
        $insert->execute([$username,$role.' '.($index+1),password_hash($password,PASSWORD_DEFAULT)]);
        $id=(int)$pdo->lastInsertId();
        $grant->execute([$id,$role]);
        $users[]=['id'=>$id,'username'=>$username,'password'=>$password];
    }
    [$admin,$assigned,$other]=$users;
    [$org,$otherOrg]=$pdo->query('SELECT id FROM crm_organizations ORDER BY id LIMIT 2')->fetchAll(PDO::FETCH_COLUMN);
    if ($fixture) {
        $pdo->commit();
        $mfa=new MfaService($config);
        $enrollment=$mfa->createEnrollment($admin['username']);
        $totp=new RobThree\Auth\TwoFactorAuth(new RobThree\Auth\Providers\Qr\BaconQrCodeProvider(format:'svg'),'DubaiTech Workspace');
        $admin['code']=$mfa->enable($pdo,$admin['id'],$enrollment['secret'],$totp->getCode($enrollment['secret']))[0];
        echo json_encode(['admin'=>$admin,'assigned'=>$assigned,'other'=>$other,'org'=>$org,'other_org'=>$otherOrg],JSON_THROW_ON_ERROR);
        exit;
    }
    $data=['organization_id'=>$org,'name'=>'Site network upgrade','assigned_to'=>$assigned['id']];
    $deny(fn()=>EngineeringProjects::createProject($pdo,$assigned,$data),'manager permission');
    $project=EngineeringProjects::createProject($pdo,$admin,$data);
    $assert(EngineeringProjects::project($pdo,$assigned,$project)!==null,'lead sees assigned project');
    $assert(EngineeringProjects::project($pdo,$other,$project)===null,'unassigned engineer has no project scope');
    $tag='SW-'.bin2hex(random_bytes(3));
    $assetData=['organization_id'=>$org,'asset_tag'=>$tag,'name'=>'Switch','category'=>'Network'];
    $asset=EngineeringProjects::createAsset($pdo,$admin,$assetData);
    try { EngineeringProjects::createAsset($pdo,$admin,$assetData); throw new RuntimeException('Duplicate asset accepted.'); }
    catch (PDOException $error) { $assert($error->getCode()==='23000','duplicate asset tag rejected for an organisation'); }
    $foreign=EngineeringProjects::createAsset($pdo,$admin,array_replace($assetData,['organization_id'=>$otherOrg]));
    $deny(fn()=>EngineeringProjects::manageProject($pdo,$admin,$project,'link_asset',['asset_id'=>$foreign]),'this organisation');
    EngineeringProjects::manageProject($pdo,$admin,$project,'link_asset',['asset_id'=>$asset]);
    $assets=static function(array $user) use($pdo): array {
        [$scope,$args]=EngineeringProjects::assetScope($pdo,$user);
        $query=$pdo->prepare('SELECT a.id FROM customer_assets a WHERE '.$scope.' ORDER BY a.id');
        $query->execute($args);
        return array_map('intval',$query->fetchAll(PDO::FETCH_COLUMN));
    };
    $assert($assets($assigned)===[$asset]&&$assets($other)===[],'asset visibility follows project scope');
    EngineeringProjects::manageProject($pdo,$admin,$project,'new_task',['title'=>'Install access switch','assigned_to'=>$other['id']]);
    $assert(EngineeringProjects::project($pdo,$other,$project)!==null && EngineeringProjects::tasks($pdo,$assigned,$project)===[],
        'assigned task grants project visibility and keeps the task private from another Engineer');
    $task=EngineeringProjects::tasks($pdo,$other,$project)[0];
    $act=static fn(array $actor,string $action,array $payload)=>EngineeringProjects::taskAction($pdo,$actor,$project,(int)$task['id'],$action,$payload);
    $deny(fn()=>$act($assigned,'start',['version'=>1]),'unavailable');
    $deny(fn()=>EngineeringProjects::manageProject($pdo,$admin,$project,'complete',[]),'remaining tasks');
    $act($other,'start',['version'=>1]);
    $deny(fn()=>$act($other,'finish',['version'=>1,'note'=>'Installed']),'Reload');
    $act($other,'finish',['version'=>2,'note'=>'Installed and verified']);
    EngineeringProjects::manageProject($pdo,$admin,$project,'complete',[]);
    $assert(EngineeringProjects::project($pdo,$assigned,$project)['status']==='Completed','project completes after work is done');
    EngineeringProjects::retireAsset($pdo,$admin,$asset);
    $assert($assets($other)===[$asset],'tracked assets remain visible after retirement for project history');
    EngineeringProjects::manageProject($pdo,$admin,$project,'reopen',[]);
    $deny(fn()=>EngineeringProjects::manageProject($pdo,$admin,$project,'link_asset',['asset_id'=>$asset]),'in-service asset');
    $assert((int)$pdo->query('SELECT COUNT(*) FROM engineering_task_events WHERE task_id='.(int)$task['id'])->fetchColumn()===3,'task assignment and work retain history');
} finally {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    Authorization::clearCache();
}
$assert((int)$pdo->query('SELECT COUNT(*) FROM engineering_projects')->fetchColumn()===$baseline,'test leaves no projects');
