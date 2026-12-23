<?php
require 'lib.php';
auth_require_permission('admin.roles.manage',null,'Administrator permission is required to manage roles.');
$p=connection();$message='';$error='';
try{
if($_SERVER['REQUEST_METHOD']==='POST'){
    csrf();$action=$_POST['action']??'';$p->beginTransaction();
    if($action==='create_role'){
        $name=trim((string)($_POST['name']??''));$key=strtolower(trim((string)($_POST['role_key']??'')));
        if(!$name||strlen($name)>100)throw new Exception('Enter a role name up to 100 characters.');
        if(!preg_match('/^[a-z][a-z0-9_]{2,49}$/',$key))throw new Exception('Role key must use 3–50 lowercase letters, numbers or underscores and begin with a letter.');
        $q=$p->prepare('INSERT INTO roles(role_key,name,description,system_role,active,created_at,updated_at) VALUES(?,?,?,0,1,?,?)');
        $now=date('Y-m-d H:i:s');$q->execute([$key,$name,trim((string)($_POST['description']??'')),$now,$now]);
        activity($p,'role',(int)$p->lastInsertId(),'Created',null,['role_key'=>$key,'name'=>$name]);$message='Role created. Configure its permissions below.';
    }elseif($action==='save_permissions'){
        $roleId=(int)($_POST['role_id']??0);$q=$p->prepare('SELECT * FROM roles WHERE id=? FOR UPDATE');$q->execute([$roleId]);$role=$q->fetch();
        if(!$role)throw new Exception('Role not found.');if($role['role_key']==='admin')throw new Exception('The Admin role always retains all permissions.');
        $before=[];$q=$p->prepare('SELECT permission_id,visibility_scope FROM role_permissions WHERE role_id=?');$q->execute([$roleId]);foreach($q->fetchAll() as $row)$before[(int)$row['permission_id']]=$row['visibility_scope'];
        $allowed=['none','own','assigned','team','all'];$requested=$_POST['scope']??[];$permissionIds=$p->query('SELECT id FROM permissions')->fetchAll(PDO::FETCH_COLUMN);$valid=array_fill_keys(array_map('intval',$permissionIds),true);
        $p->prepare('DELETE FROM role_permissions WHERE role_id=?')->execute([$roleId]);$insert=$p->prepare('INSERT INTO role_permissions(role_id,permission_id,visibility_scope) VALUES(?,?,?)');$after=[];
        foreach($requested as $permissionId=>$scope){$permissionId=(int)$permissionId;if(!isset($valid[$permissionId])||!in_array($scope,$allowed,true))throw new Exception('Invalid permission scope.');if($scope==='none')continue;$insert->execute([$roleId,$permissionId,$scope]);$after[$permissionId]=$scope;}
        $p->prepare('UPDATE auth_users u JOIN user_roles ur ON ur.user_id=u.id SET u.session_version=u.session_version+1 WHERE ur.role_id=?')->execute([$roleId]);
        activity($p,'role',$roleId,'Permissions updated',$before,$after);$message='Role permissions updated. Affected users must sign in again.';
    }elseif($action==='assign_roles'){
        require_once __DIR__.'/app/Authentication/UserRoleAssignments.php';
        $changed=UserRoleAssignments::save($p,(int)($_POST['user_id']??0),(int)auth_user()['id'],(array)($_POST['roles']??[]));
        $message=$changed?'User roles updated. The user must sign in again.':'No roles changed.';
    }else throw new Exception('Invalid role action.');
    $p->commit();Authorization::clearCache();header('Location: roles.php?message='.urlencode($message).(!empty($roleId)?'&role_id='.$roleId:''));exit;
}
}catch(Throwable $e){if($p->inTransaction())$p->rollBack();$error=$e instanceof PDOException?'Role change could not be saved. The key may already exist.':$e->getMessage();}
$message=$_GET['message']??$message;$roles=$p->query('SELECT * FROM roles ORDER BY system_role DESC,name')->fetchAll();$users=$p->query('SELECT id,display_name,username,active FROM auth_users ORDER BY active DESC,display_name')->fetchAll();$roleAssignments=[];foreach($p->query('SELECT ur.user_id,r.id,r.name FROM user_roles ur JOIN roles r ON r.id=ur.role_id ORDER BY r.name')->fetchAll() as $row)$roleAssignments[$row['user_id']][]=$row;
$selectedRoleId=(int)($_GET['role_id']??0);if(!$selectedRoleId){foreach($roles as $role)if($role['role_key']!=='admin'){$selectedRoleId=(int)$role['id'];break;}}$selectedRole=null;foreach($roles as $role)if((int)$role['id']===$selectedRoleId)$selectedRole=$role;
$grants=[];if($selectedRole){$q=$p->prepare('SELECT permission_id,visibility_scope FROM role_permissions WHERE role_id=?');$q->execute([$selectedRoleId]);foreach($q->fetchAll() as $row)$grants[$row['permission_id']]=$row['visibility_scope'];}$permissions=$p->query('SELECT * FROM permissions ORDER BY module_key,permission_key')->fetchAll();
head('Roles & permissions');
?>
<div class="page-title"><div><p class="eyebrow">ADMINISTRATION</p><h1>Roles & permissions</h1><p>Configure action permissions and record visibility scopes. Changes revoke affected sessions.</p></div></div>
<?php if($message):?><p class="success"><?=h($message)?></p><?php endif ?><?php if($error):?><p class="alert"><?=h($error)?></p><?php endif ?>
<section class="card"><div class="section-title"><h2>User role assignments</h2></div><div class="table-wrap"><table><thead><tr><th>User</th><th>Current roles</th><th>Assign roles</th></tr></thead><tbody><?php foreach($users as $user):?><tr id="user-<?=$user['id']?>"><td><b><?=h($user['display_name'])?></b><small><?=h($user['username'])?> · <?=$user['active']?'Active':'Disabled'?></small></td><td><div class="dt-user-roles"><?php foreach($roleAssignments[$user['id']]??[] as $assigned):?><span class="badge"><?=h($assigned['name'])?></span><?php endforeach ?></div></td><td><form method="post"><input type="hidden" name="csrf" value="<?=h(token())?>"><input type="hidden" name="action" value="assign_roles"><input type="hidden" name="user_id" value="<?=$user['id']?>"><div class="dt-user-roles"><?php $assignedIds=array_column($roleAssignments[$user['id']]??[],'id');foreach($roles as $role):?><label class="check"><input type="checkbox" name="roles[]" value="<?=$role['id']?>" <?=in_array($role['id'],$assignedIds)?'checked':''?>> <?=h($role['name'])?></label><?php endforeach ?></div><button>Save roles</button></form></td></tr><?php endforeach ?></tbody></table></div></section>
<section class="card"><div class="section-title"><h2>Permission matrix</h2><form method="get"><label>Role<select name="role_id" data-auto-submit><?php foreach($roles as $role):?><option value="<?=$role['id']?>" <?=$selectedRoleId==$role['id']?'selected':''?>><?=h($role['name'])?></option><?php endforeach ?></select></label></form></div><?php if($selectedRole):?><p><?=h($selectedRole['description'])?></p><?php if($selectedRole['role_key']==='admin'):?><p class="hint">Admin always has All scope for every registered permission to prevent administrative lockout.</p><?php else:?><form method="post"><input type="hidden" name="csrf" value="<?=h(token())?>"><input type="hidden" name="action" value="save_permissions"><input type="hidden" name="role_id" value="<?=$selectedRole['id']?>"><div class="table-wrap"><table class="dt-permission-table"><thead><tr><th>Permission</th><th>Module</th><th>Visibility scope</th></tr></thead><tbody><?php foreach($permissions as $permission):?><tr><td><b><?=h($permission['permission_key'])?></b><small><?=h($permission['description'])?></small><?php if($permission['is_sensitive']):?><span class="dt-permission-sensitive">Sensitive</span><?php endif ?></td><td><?=h(ucfirst($permission['module_key']))?></td><td><select class="dt-role-scope" name="scope[<?=$permission['id']?>]"><?php foreach(['none'=>'None','own'=>'Own','assigned'=>'Assigned','team'=>'Team','all'=>'All'] as $scope=>$label):?><option value="<?=$scope?>" <?=($grants[$permission['id']]??'none')===$scope?'selected':''?>><?=$label?></option><?php endforeach ?></select></td></tr><?php endforeach ?></tbody></table></div><button class="primary">Save permission scopes</button></form><?php endif;endif ?></section>
<section class="card narrow"><h2>Create a role</h2><form method="post"><input type="hidden" name="csrf" value="<?=h(token())?>"><input type="hidden" name="action" value="create_role"><label>Role name<input name="name" maxlength="100" required></label><label>Role key<input name="role_key" maxlength="50" pattern="[a-z][a-z0-9_]{2,49}" required placeholder="example_role"></label><label>Description<textarea name="description" rows="3" maxlength="500"></textarea></label><button class="primary">Create role</button></form></section>
<?php foot();?>
