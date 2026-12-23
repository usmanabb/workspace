<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
date_default_timezone_set('Asia/Dubai');
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../app/Core/Database.php';
require_once __DIR__ . '/../app/Authentication/MfaService.php';
use RobThree\Auth\Providers\Qr\BaconQrCodeProvider;
use RobThree\Auth\TwoFactorAuth;

$config=require __DIR__ . '/../config.php';
if(!str_ends_with($config['database'],'_test'))throw new RuntimeException('Test preparation requires an _test database.');
$p=Database::connect($config);$suffix=bin2hex(random_bytes(4));$now=date('Y-m-d H:i:s');
$passwords=['admin'=>'Phase2Admin2026','sales'=>'Phase2Sales2026','engineer'=>'Phase2Engineer2026'];$ids=[];
$insert=$p->prepare("INSERT INTO auth_users(username,display_name,password_hash,role,active,session_version) VALUES(?,?,?,? ,1,1)");
foreach(['admin'=>'owner','sales'=>'staff','engineer'=>'staff'] as $role=>$legacy){$username="phase2_{$role}_{$suffix}";$insert->execute([$username,'Phase 2 '.ucfirst($role),password_hash($passwords[$role],PASSWORD_DEFAULT),$legacy]);$ids[$role]=(int)$p->lastInsertId();$ids[$role.'_username']=$username;$roleId=(int)$p->query("SELECT id FROM roles WHERE role_key=".$p->quote($role))->fetchColumn();$p->prepare('INSERT INTO user_roles(user_id,role_id,assigned_at) VALUES(?,?,?)')->execute([$ids[$role],$roleId,$now]);}
$service=new MfaService($config);$enrollment=$service->createEnrollment($ids['admin_username']);$totp=new TwoFactorAuth(new BaconQrCodeProvider(format:'svg'),'DubaiTech Workspace');$setupCode=$totp->getCode($enrollment['secret']);$service->enable($p,$ids['admin'],$enrollment['secret'],$setupCode);$p->prepare('UPDATE auth_user_mfa SET last_used_step=NULL WHERE user_id=?')->execute([$ids['admin']]);$ids['admin_code']=$totp->getCode($enrollment['secret']);
$teamName='Phase 2 Sales '.$suffix;$p->prepare('INSERT INTO teams(name,active,created_at,updated_at) VALUES(?,1,?,?)')->execute([$teamName,$now,$now]);$teamId=(int)$p->lastInsertId();$p->prepare('INSERT INTO team_members(team_id,user_id,added_at) VALUES(?,?,?)')->execute([$teamId,$ids['sales'],$now]);
$quotes=$p->query('SELECT id FROM quotations ORDER BY id LIMIT 2')->fetchAll(PDO::FETCH_COLUMN);if(count($quotes)<2)throw new RuntimeException('Two quotations are required.');$p->prepare('UPDATE quotations SET team_id=?,assigned_to=NULL WHERE id=?')->execute([$teamId,$quotes[0]]);$p->prepare('UPDATE quotations SET team_id=NULL,assigned_to=NULL WHERE id=?')->execute([$quotes[1]]);
$customers=$p->query('SELECT id FROM customers ORDER BY id LIMIT 2')->fetchAll(PDO::FETCH_COLUMN);if(count($customers)<2)throw new RuntimeException('Two customers are required.');$p->prepare('UPDATE customers SET assigned_to=?,team_id=NULL WHERE id=?')->execute([$ids['engineer'],$customers[0]]);$p->prepare('UPDATE customers SET assigned_to=NULL,team_id=NULL WHERE id=?')->execute([$customers[1]]);
$activity=(int)$p->query('SELECT id FROM call_reports ORDER BY id LIMIT 1')->fetchColumn();$p->prepare('UPDATE call_reports SET assigned_to=?,team_id=NULL WHERE id=?')->execute([$ids['engineer'],$activity]);
echo json_encode(['admin_username'=>$ids['admin_username'],'admin_password'=>$passwords['admin'],'admin_code'=>$ids['admin_code'],'sales_username'=>$ids['sales_username'],'sales_password'=>$passwords['sales'],'engineer_username'=>$ids['engineer_username'],'engineer_password'=>$passwords['engineer'],'team_quote_id'=>(int)$quotes[0],'unassigned_quote_id'=>(int)$quotes[1],'assigned_customer_id'=>(int)$customers[0],'unassigned_customer_id'=>(int)$customers[1],'assigned_activity_id'=>$activity,'quotation_id'=>(int)$quotes[0]],JSON_THROW_ON_ERROR);
