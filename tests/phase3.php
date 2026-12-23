<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
date_default_timezone_set('Asia/Dubai');
require_once __DIR__ . '/../app/Core/Database.php';
require_once __DIR__ . '/../app/Authentication/Authorization.php';

$config=require __DIR__ . '/../config.php';$pdo=Database::connect($config);$failures=[];
$assert=static function(bool $condition,string $message)use(&$failures):void{echo ($condition?'[PASS] ':'[FAIL] ').$message.PHP_EOL;if(!$condition)$failures[]=$message;};

$assert((int)$pdo->query("SELECT COUNT(*) FROM schema_migrations WHERE id='20261217_004_phase3_crm_sales_foundation'")->fetchColumn()===1,'Phase 3 foundation migration is recorded once');
$customerCount=(int)$pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn();$organizationCount=(int)$pdo->query('SELECT COUNT(*) FROM crm_organizations WHERE legacy_customer_id IS NOT NULL')->fetchColumn();
$assert($organizationCount===$customerCount,'every legacy customer has exactly one normalized organisation');
$mismatches=(int)$pdo->query("SELECT COUNT(*) FROM customers c JOIN crm_organizations o ON o.legacy_customer_id=c.id WHERE NOT(o.legal_name<=>c.company AND o.industry<=>c.industry AND o.tax_registration_number<=>c.trn AND o.lifecycle_stage<=>c.stage AND o.requirement<=>c.requirement AND o.notes<=>c.notes AND o.created_by<=>c.created_by AND o.account_manager_id<=>c.assigned_to AND o.team_id<=>c.team_id AND o.version<=>c.version)")->fetchColumn();
$assert($mismatches===0,'normalized organisation projections exactly match legacy customer source fields');
$expectedContacts=(int)$pdo->query("SELECT COUNT(*) FROM customers WHERE TRIM(contact)<>'' OR TRIM(email)<>'' OR TRIM(phone)<>'' OR TRIM(whatsapp)<>''")->fetchColumn();$actualContacts=(int)$pdo->query("SELECT COUNT(*) FROM crm_contacts WHERE source_key='legacy-primary'")->fetchColumn();$assert($expectedContacts===$actualContacts,'primary contacts are created only when source contact data exists');
$expectedLocations=(int)$pdo->query("SELECT COUNT(*) FROM customers WHERE TRIM(address)<>'' OR TRIM(emirate)<>''")->fetchColumn();$actualLocations=(int)$pdo->query("SELECT COUNT(*) FROM crm_locations WHERE source_key='legacy-primary'")->fetchColumn();$assert($expectedLocations===$actualLocations,'primary locations are created only when source location data exists');
$assert((int)$pdo->query('SELECT COUNT(*) FROM sales_opportunities o LEFT JOIN crm_organizations g ON g.id=o.organization_id LEFT JOIN sales_opportunity_stages s ON s.id=o.stage_id WHERE g.id IS NULL OR s.id IS NULL')->fetchColumn()===0,'every opportunity has a valid organisation and stage');$assert((int)$pdo->query('SELECT COUNT(*) FROM crm_tasks k LEFT JOIN crm_organizations g ON g.id=k.organization_id LEFT JOIN sales_opportunities o ON o.id=k.opportunity_id WHERE (k.organization_id IS NOT NULL AND g.id IS NULL) OR (k.opportunity_id IS NOT NULL AND o.id IS NULL)')->fetchColumn()===0,'every task relationship resolves');
$assert((int)$pdo->query('SELECT COUNT(*) FROM sales_opportunity_stages')->fetchColumn()===6,'default configurable pipeline has six stages');$assert((int)$pdo->query('SELECT COUNT(*) FROM sales_opportunity_stages WHERE is_won=1') ->fetchColumn()===1,'pipeline has exactly one Won terminal');$assert((int)$pdo->query('SELECT COUNT(*) FROM sales_opportunity_stages WHERE is_lost=1')->fetchColumn()===1,'pipeline has exactly one Lost terminal');
$assert((int)$pdo->query("SELECT COUNT(*) FROM permissions WHERE permission_key IN ('crm.organizations.view','crm.tasks.view','sales.opportunities.view','admin.pipeline.manage')")->fetchColumn()===4,'Phase 3 permissions are registered');

$roleIds=[];foreach($pdo->query('SELECT role_key,id FROM roles')->fetchAll() as $row)$roleIds[$row['role_key']]=(int)$row['id'];
$pdo->beginTransaction();
try{
    $now=date('Y-m-d H:i:s');$insert=$pdo->prepare("INSERT INTO auth_users(username,display_name,password_hash,role,active,session_version) VALUES(?,?,?,'staff',1,1)");$users=[];
    foreach(['sales','engineer'] as $role){$insert->execute(['phase3_'.$role.'_'.bin2hex(random_bytes(4)),'Phase 3 '.ucfirst($role),password_hash(bin2hex(random_bytes(16)),PASSWORD_DEFAULT)]);$users[$role]=(int)$pdo->lastInsertId();$pdo->prepare('INSERT INTO user_roles(user_id,role_id,assigned_at) VALUES(?,?,?)')->execute([$users[$role],$roleIds[$role],$now]);}
    $pdo->prepare('INSERT INTO teams(name,active,created_at,updated_at) VALUES(?,1,?,?)')->execute(['Phase 3 Team '.bin2hex(random_bytes(3)),$now,$now]);$teamId=(int)$pdo->lastInsertId();$pdo->prepare('INSERT INTO team_members(team_id,user_id,added_at) VALUES(?,?,?)')->execute([$teamId,$users['sales'],$now]);
    Authorization::clearCache();$sales=['id'=>$users['sales']];$engineer=['id'=>$users['engineer']];
    $assert(Authorization::scope($pdo,$users['sales'],'sales.opportunities.view')==='team','Sales opportunity access is team scoped');$assert(Authorization::scope($pdo,$users['engineer'],'crm.organizations.view')==='assigned','Engineer organisation access is assignment scoped');$assert(Authorization::scope($pdo,$users['engineer'],'sales.opportunities.view')==='none','Engineer cannot access opportunities');
    $assert(Authorization::allows($pdo,$engineer,'crm.organizations.view',['account_manager_id'=>$users['engineer']]),'Engineer can view an organisation assigned as account manager');$assert(!Authorization::allows($pdo,$engineer,'crm.organizations.view',['account_manager_id'=>$users['sales']]),'Engineer cannot view an unassigned organisation');
    $pdo->prepare("INSERT INTO crm_organizations(legal_name,industry,tax_registration_number,lifecycle_stage,requirement,notes,created_by,account_manager_id,team_id,version,created_at,updated_at) VALUES('Phase 3 Test','','','Prospect','','',?,?,?,1,?,?)")->execute([$users['sales'],$users['engineer'],$teamId,$now,$now]);$orgId=(int)$pdo->lastInsertId();
    $stageId=(int)$pdo->query("SELECT id FROM sales_opportunity_stages WHERE stage_key='discovery'")->fetchColumn();$pdo->prepare("INSERT INTO sales_opportunities(organization_id,title,stage_id,currency,description,created_by,assigned_to,team_id,version,created_at,updated_at) VALUES(?,'Phase 3 Test Opportunity',?,'AED','',?,?,?,1,?,?)")->execute([$orgId,$stageId,$users['sales'],$users['sales'],$teamId,$now,$now]);$opportunityId=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO crm_tasks(organization_id,opportunity_id,title,description,priority,status,created_by,assigned_to,team_id,version,created_at,updated_at) VALUES(?,?,'Phase 3 Test Task','','Normal','Open',?,?,?,1,?,?)")->execute([$orgId,$opportunityId,$users['sales'],$users['engineer'],$teamId,$now,$now]);$taskId=(int)$pdo->lastInsertId();
    $assert(Authorization::allows($pdo,$sales,'sales.opportunities.view',['created_by'=>$users['sales'],'assigned_to'=>$users['sales'],'team_id'=>$teamId]),'Sales can view a team opportunity');$assert(Authorization::allows($pdo,$engineer,'crm.tasks.update',['assigned_to'=>$users['engineer']]),'Engineer can update an assigned task');$assert($orgId>0&&$opportunityId>0&&$taskId>0,'organisation, opportunity and task relationships accept valid data');
}finally{$pdo->rollBack();Authorization::clearCache();}

if($failures){fwrite(STDERR,count($failures)." Phase 3 test(s) failed.\n");exit(1);}echo "All Phase 3 foundation checks passed.\n";
