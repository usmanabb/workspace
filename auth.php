<?php
require_once __DIR__.'/app/Authentication/Authorization.php';
require_once __DIR__.'/app/Authentication/MfaService.php';
function auth_schema_ready($p){try{$p->query('SELECT id FROM auth_users LIMIT 1');foreach(['quotations','vendor_quotes','call_reports'] as $table)$p->query('SELECT created_by FROM '.$table.' LIMIT 1');return advanced_ready($p)&&Authorization::schemaReady($p);}catch(Throwable $e){return false;}}
function auth_upgrade($p){foreach(['quotations','vendor_quotes','call_reports'] as $table){$q=$p->query("SHOW COLUMNS FROM `".$table."` LIKE 'created_by'");if(!$q->fetch())$p->exec('ALTER TABLE `'.$table.'` ADD COLUMN created_by INT UNSIGNED NULL');}}
function auth_count($p){try{return (int)$p->query('SELECT COUNT(*) FROM auth_users')->fetchColumn();}catch(Throwable $e){return 0;}}
function auth_owner_assign_legacy($p){$owner=$p->query("SELECT id FROM auth_users WHERE role='owner' ORDER BY id LIMIT 1")->fetchColumn();if($owner){foreach(['quotations','vendor_quotes','call_reports'] as $table){$q=$p->prepare('UPDATE '.$table.' SET created_by=? WHERE created_by IS NULL');$q->execute([$owner]);}}}
function auth_current(){if(empty($_SESSION['auth']))return null;$a=$_SESSION['auth'];if(time()-($a['last']??0)>1800||time()-($a['started']??0)>43200){unset($_SESSION['auth']);return null;}try{$q=db()->prepare('SELECT id,username,display_name,role,active,session_version FROM auth_users WHERE id=?');$q->execute([$a['id']]);$u=$q->fetch();if(!$u||!$u['active']||$u['session_version']!=$a['version']){unset($_SESSION['auth']);return null;}$_SESSION['auth']['last']=time();return $u;}catch(Throwable $e){return null;}}
function auth_login($u,$mfaVerified=true){session_regenerate_id(true);$_SESSION['auth']=['id'=>$u['id'],'version'=>$u['session_version'],'started'=>time(),'last'=>time(),'mfa'=>(bool)$mfaVerified];unset($_SESSION['mfa_pending']);$_SESSION['csrf']=bin2hex(random_bytes(32));}
function auth_begin_mfa($u){session_regenerate_id(true);unset($_SESSION['auth']);$_SESSION['mfa_pending']=['id'=>(int)$u['id'],'version'=>(int)$u['session_version'],'started'=>time(),'failures'=>0];$_SESSION['csrf']=bin2hex(random_bytes(32));}
function auth_mfa_service(){global $dtConfig;return new MfaService($dtConfig);}
function auth_user_requires_mfa($p,$userId){$q=$p->prepare("SELECT COUNT(*) FROM user_roles ur JOIN roles r ON r.id=ur.role_id AND r.active=1 WHERE ur.user_id=? AND r.role_key='admin'");$q->execute([$userId]);return (int)$q->fetchColumn()>0;}
function auth_mfa_enabled($p,$userId){try{return auth_mfa_service()->isEnabled($p,(int)$userId);}catch(Throwable $e){error_log($e->getMessage());return false;}}
function auth_user(){return $GLOBALS['dt_user']??auth_current();}
function auth_require(){if(!$u=auth_current()){header('Location: login.php');exit;}$GLOBALS['dt_user']=$u;return $u;}
function auth_can($permission,$record=null){$u=auth_user();if(!$u)return false;try{return Authorization::allows(db(),$u,$permission,$record);}catch(Throwable $e){error_log($e->getMessage());return false;}}
function auth_permission_scope($permission){$u=auth_user();if(!$u)return 'none';try{return Authorization::scope(db(),(int)$u['id'],$permission);}catch(Throwable $e){return 'none';}}
function auth_scope($permission,$ownerColumn='created_by',$assignedColumn=null,$teamColumn=null){
    $u=auth_user();if(!$u)return ['0=1',[]];
    $recordScoped=str_starts_with($permission,'crm.customers.')||str_starts_with($permission,'crm.activities.')||str_starts_with($permission,'crm.organizations.')||str_starts_with($permission,'crm.contacts.')||str_starts_with($permission,'crm.locations.')||str_starts_with($permission,'crm.tasks.')||str_starts_with($permission,'sales.quotations.')||str_starts_with($permission,'sales.opportunities.')||in_array($permission,['sales.costs.view','sales.profit.view','reports.calls.export'],true);
    if($recordScoped&&$assignedColumn===null){$dot=strrpos($ownerColumn,'.');$prefix=$dot===false?'':substr($ownerColumn,0,$dot+1);$assignedColumn=$prefix.'assigned_to';$teamColumn=$prefix.'team_id';}
    return Authorization::sqlScope(db(),$u,$permission,$ownerColumn,$assignedColumn,$teamColumn);
}
function auth_roles(){if(!$u=auth_user())return [];try{return Authorization::roles(db(),(int)$u['id']);}catch(Throwable $e){return [];}}
function auth_is_owner(){if(!$u=auth_user())return false;try{$p=db();if(Authorization::schemaReady($p))return Authorization::allows($p,$u,'admin.users.manage');}catch(Throwable $e){}return ($u['role']??'')==='owner';}
function auth_is_admin(){return auth_can('admin.roles.manage');}
function auth_denied($message='You do not have permission to perform this action.'){http_response_code(403);head('Access denied');echo '<section class="card narrow"><h1>Access denied</h1><p>'.h($message).'</p><a class="button" href="workspace.php">Back to dashboard</a></section>';foot();exit;}
function auth_require_permission($permission,$record=null,$message='You do not have permission to perform this action.'){auth_require();if(!auth_can($permission,$record))auth_denied($message);return auth_user();}
function auth_owner(){auth_require_permission('admin.users.manage',null,'Administrator access is required.');}
function auth_record_update_permission($row){
    if(array_key_exists('call_date',$row)&&array_key_exists('outcome',$row))return 'crm.activities.update';
    if(array_key_exists('vendor_id',$row)&&array_key_exists('number',$row))return 'procurement.supplier_quotes.update';
    return 'sales.quotations.update';
}
function auth_can_edit($row){return auth_can(auth_record_update_permission($row),$row);}
function auth_edit($row,$kind='quotation'){if(!auth_can_edit($row))auth_denied('This '.h($kind).' is view only for your current role and scope.');}
function auth_creator($p,$id){if(!$id)return 'Owner/MD (legacy)';$q=$p->prepare('SELECT display_name FROM auth_users WHERE id=?');$q->execute([$id]);return $q->fetchColumn()?:'Former user';}
function auth_password($v){if(strlen($v)<12||strlen($v)>72)throw new Exception('Use a password between 12 and 72 bytes.');return $v;}
function auth_username($v){$v=trim($v);if(!preg_match('/^[A-Za-z0-9_.@-]{3,100}$/',$v))throw new Exception('Username must have 3–100 letters, numbers, dots, underscores, @ or hyphens.');return $v;}
function auth_db_record($p,$table,$id){
    if(!in_array($table,['vendors','vendor_quotes'],true)||$id<1){http_response_code(404);exit('Record not found.');}
    $q=$p->prepare('SELECT * FROM '.$table.' WHERE id=?');$q->execute([$id]);$row=$q->fetch();
    if(!$row){http_response_code(404);exit('Record not found.');}return $row;
}
function auth_sanitize_quote_cost_input($record=null){
    if(auth_can('sales.costs.view',$record))return;
    $old=$record?json_decode($record['payload'],true):[];
    $_POST['internal_expenses']=(string)($old['internal_expenses']??0);
    $items=json_decode((string)($_POST['items_json']??''),true);
    if(!is_array($items))return;
    $oldItems=$old['items']??[];
    foreach($items as $index=>&$item){
        if(array_key_exists('cost',$oldItems[$index]??[]))$item['cost']=$oldItems[$index]['cost'];
        else unset($item['cost']);
    }
    unset($item);
    $_POST['items_json']=json_encode($items,JSON_THROW_ON_ERROR);
}
function auth_route_guard($script,$p){
    $getId=(int)($_GET['id']??0);
    if(in_array($script,['view.php','revisions.php'],true)){
        auth_require_permission('sales.quotations.view',loadquote($p,$getId));
    }elseif($script==='profit.php'){
        auth_require_permission('sales.profit.view',loadquote($p,$getId));
    }elseif($script==='edit.php'){
        if($getId)auth_require_permission('sales.quotations.update',loadquote($p,$getId));
        elseif(!empty($_GET['duplicate'])){
            auth_require_permission('sales.quotations.view',loadquote($p,(int)$_GET['duplicate']));
            auth_require_permission('sales.quotations.create');
        }else auth_require_permission('sales.quotations.create');
    }elseif($script==='save.php'){
        $id=(int)($_POST['id']??0);
        $record=$id?loadquote($p,$id):null;
        auth_require_permission($id?'sales.quotations.update':'sales.quotations.create',$record);
        auth_sanitize_quote_cost_input($record);
    }elseif($script==='vendor-edit.php'){
        auth_require_permission($getId?'procurement.vendors.update':'procurement.vendors.create',$getId?auth_db_record($p,'vendors',$getId):null);
    }elseif(in_array($script,['vendor-quote-edit.php','vendor-quote-save.php'],true)){
        $id=(int)(($script==='vendor-quote-save.php'?($_POST['id']??0):($_GET['id']??0)));
        auth_require_permission($id?'procurement.supplier_quotes.update':'procurement.supplier_quotes.create',$id?auth_db_record($p,'vendor_quotes',$id):null);
    }elseif($script==='vendor-quote-view.php'){
        auth_require_permission('procurement.supplier_quotes.view',auth_db_record($p,'vendor_quotes',$getId));
    }elseif($script==='vendor-payment.php'){
        $id=(int)($_POST['quote_id']??0);
        auth_require_permission('procurement.vendor_payments.record',auth_db_record($p,'vendor_quotes',$id));
    }
}
function auth_guard(){
    $script=basename($_SERVER['SCRIPT_NAME']??'');
    if(in_array($script,['login.php','install.php','mfa-challenge.php','logout.php'],true))return;
    try{$p=db();}catch(Throwable $e){header('Location: install.php');exit;}
    if(!auth_schema_ready($p)||!auth_count($p)){header('Location: install.php');exit;}
    $user=auth_require();
    if(auth_user_requires_mfa($p,(int)$user['id'])){
        $enabled=auth_mfa_enabled($p,(int)$user['id']);
        if($enabled&&empty($_SESSION['auth']['mfa'])){unset($_SESSION['auth']);header('Location: login.php?reauth=1');exit;}
        if(!$enabled&&!in_array($script,['mfa-setup.php','logout.php'],true)){header('Location: mfa-setup.php?required=1');exit;}
    }
    auth_route_guard($script,$p);
}
