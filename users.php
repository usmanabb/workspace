<?php require 'lib.php';auth_owner();$p=connection();$message='';$error='';$activeRoles=$p->query('SELECT id,role_key,name FROM roles WHERE active=1 ORDER BY name')->fetchAll();if($_SERVER['REQUEST_METHOD']==='POST'){csrf();try{$action=$_POST['action']??'';if($action==='create'){$username=auth_username($_POST['username']??'');$name=trim($_POST['display_name']??'');if(!$name||strlen($name)>200)throw new Exception('Enter a display name.');$password=auth_password($_POST['password']??'');$rolesById=array_column($activeRoles,null,'id');
$roleIds=array_values(array_unique(array_map('intval',(array)($_POST['roles']??[]))));
if(!$roleIds || array_diff($roleIds,array_keys($rolesById)))throw new DomainException('Select at least one valid role.');
if(!auth_can('admin.roles.manage'))throw new DomainException('Role management permission is required to assign access.');
$p->beginTransaction();
$q=$p->prepare("INSERT INTO auth_users(username,display_name,password_hash,role) VALUES(?,?,?,'staff')");
$q->execute([$username,$name,password_hash($password,PASSWORD_DEFAULT)]);
$newUserId=(int)$p->lastInsertId();
$assign=$p->prepare("INSERT INTO user_roles(user_id,role_id,assigned_by,assigned_at) VALUES(?,?,?,NOW())");
foreach($roleIds as $roleId)$assign->execute([$newUserId,$roleId,auth_user()['id']]);
activity($p,'user_role',$newUserId,'Roles assigned at creation',null,array_map(fn($id)=>$rolesById[$id]['role_key'],$roleIds));
$p->commit();
header('Location: users.php?created=1',true,303);exit;
}elseif($action==='edit' && dt_module_dashboard_preview()){
    auth_require_permission('admin.roles.manage');
    require_once __DIR__.'/app/Authentication/UserRoleAssignments.php';
    $id=(int)($_POST['user_id']??0);
    $name=trim((string)($_POST['display_name']??''));
    if($name==='' || mb_strlen($name)>200) throw new DomainException('Enter a display name up to 200 characters.');
    $username=auth_username((string)($_POST['username']??''));
    $version=filter_var($_POST['session_version']??null,FILTER_VALIDATE_INT);
    if($version===false) throw new DomainException('Reopen the account and try again.');
    $p->beginTransaction();
    $changed=UserRoleAssignments::save($p,$id,(int)auth_user()['id'],(array)($_POST['roles']??[]),
        ['display_name'=>$name,'username'=>$username,'version'=>$version]);
    $p->commit();
    Authorization::clearCache();
    header('Location: users.php?id='.$id.'&saved='.($changed?'1':'0'),true,303);exit;
}elseif(in_array($action,['reset','disable','enable'],true)){$id=(int)($_POST['user_id']??0);
$p->beginTransaction();
$adminId=(int)$p->query("SELECT id FROM roles WHERE role_key='admin' FOR UPDATE")->fetchColumn();
$q=$p->prepare('SELECT * FROM auth_users WHERE id=? FOR UPDATE');$q->execute([$id]);$u=$q->fetch();if(!$u||$u['role']==='owner')throw new Exception('Use My account to change the Owner/MD password. The owner account cannot be disabled here.');$checkAdmin=$p->prepare('SELECT 1 FROM user_roles WHERE role_id=? AND user_id=?');
$checkAdmin->execute([$adminId,$id]);
if($checkAdmin->fetchColumn()){
    if(!auth_can('admin.roles.manage'))throw new DomainException('Admin role management is required for this account.');
    if($action==='disable'){
        $activeAdmin=$p->prepare('SELECT COUNT(*) FROM user_roles ur JOIN auth_users u ON u.id=ur.user_id WHERE ur.role_id=? AND u.active=1 AND u.id<>?');
        $activeAdmin->execute([$adminId,$id]);
        if(!(int)$activeAdmin->fetchColumn())throw new DomainException('At least one active Admin must remain.');
    }
}
if($action==='reset'){$password=auth_password($_POST['password']??'');$p->prepare('UPDATE auth_users SET password_hash=?,session_version=session_version+1 WHERE id=?')->execute([password_hash($password,PASSWORD_DEFAULT),$id]);$message='Password changed. Existing sessions for this user are signed out.';}else{$p->prepare('UPDATE auth_users SET active=?,session_version=session_version+1 WHERE id=?')->execute([$action==='enable'?1:0,$id]);$message='Account updated.';}$p->commit();}else throw new Exception('Invalid action.');}catch(Throwable $e){if($p->inTransaction())$p->rollBack();$error=$e instanceof PDOException?'This username may already exist. Choose a unique username.':$e->getMessage();}}$assignedRoles=[];
foreach($p->query('SELECT ur.user_id,r.id,r.name,r.role_key FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE r.active=1 ORDER BY r.name') as $grant){
    $assignedRoles[$grant['user_id']][]=$grant;
}
if(isset($_GET['created'])) $message='Account created with the selected roles.';
if(isset($_GET['saved']) && dt_module_dashboard_preview()) $message=$_GET['saved']==='1'?'Account saved. Role or sign-in changes require the user to sign in again.':'No account details changed.';
$selectedId = filter_var($_GET['id'] ?? 0, FILTER_VALIDATE_INT);
$selected = null;
if ($selectedId) {
    $query = $p->prepare('SELECT id,username,display_name,role,active,session_version FROM auth_users WHERE id=?');
    $query->execute([$selectedId]);
    $selected = $query->fetch();
    if (!$selected) {
        http_response_code(404);
        exit('Account not found.');
    }
}
head($selected ? $selected['display_name'] : 'Manage users');
?>
<?php if($message): ?><p class="success" role="status"><?=h($message)?></p><?php endif ?>
<?php if($error): ?><p class="alert" role="alert"><?=h($error)?></p><?php endif ?>
<?php if($selected): ?>
<div class="page-title"><div><h1><?=h($selected['display_name'])?></h1><p><?=h($selected['username'])?></p></div>
    <span class="badge"><?=$selected['active']?'Active':'Disabled'?></span></div>
<?php if(dt_module_dashboard_preview() && auth_can('admin.roles.manage')):
    $selectedRoles=array_map('intval',array_column($assignedRoles[$selectedId]??[],'id')); ?>
<section class="card"><h2>Edit account</h2>
    <form method="post">
        <input type="hidden" name="csrf" value="<?=h(token())?>">
        <input type="hidden" name="action" value="edit">
        <input type="hidden" name="user_id" value="<?=$selectedId?>">
        <input type="hidden" name="session_version" value="<?=$selected['session_version']?>">
        <div class="grid">
            <label>Display name<input name="display_name" value="<?=h($selected['display_name'])?>" required maxlength="200"></label>
            <label>Sign-in email or username<input name="username" value="<?=h($selected['username'])?>" required minlength="3" maxlength="100"></label>
        </div>
        <fieldset class="mb-3"><legend>Assigned roles</legend><div class="dt-user-roles">
            <?php foreach($activeRoles as $role): ?>
            <label class="check"><input type="checkbox" name="roles[]" value="<?=$role['id']?>" <?=in_array((int)$role['id'],$selectedRoles,true)?'checked':''?>> <?=h($role['name'])?></label>
            <?php endforeach ?>
        </div></fieldset>
        <button class="primary">Save account</button>
    </form>
</section>
<?php endif ?>
<section class="card"><h2>Access &amp; teams</h2>
    <div class="dt-user-roles"><?php foreach($assignedRoles[$selectedId]??[] as $role): ?><span class="badge"><?=h($role['name'])?></span><?php endforeach ?></div>
    <div class="actions mt-3">
        <?php if(auth_can('admin.roles.manage')): ?><a class="button" href="roles.php<?=dt_module_dashboard_preview()?'':'#user-'.$selectedId?>"><?=dt_module_dashboard_preview()?'Manage roles &amp; permissions':'Edit assigned roles'?></a><?php endif ?>
        <?php if(auth_can('admin.teams.manage')): ?><a class="button" href="teams.php">Manage teams</a><?php endif ?>
    </div>
</section>
<section class="card"><h2>Security</h2>
    <?php if($selected['role']==='staff' && (auth_can('admin.roles.manage') || !in_array('admin',array_column($assignedRoles[$selectedId]??[],'role_key'),true))): ?>
        <form method="post" class="inline-form">
            <input type="hidden" name="csrf" value="<?=h(token())?>">
            <input type="hidden" name="action" value="reset">
            <input type="hidden" name="user_id" value="<?=$selectedId?>">
            <label>New password<input name="password" type="password" required minlength="12" maxlength="72" autocomplete="new-password"></label>
            <button>Reset password</button>
        </form>
        <form method="post" class="mt-3">
            <input type="hidden" name="csrf" value="<?=h(token())?>">
            <input type="hidden" name="action" value="<?=$selected['active']?'disable':'enable'?>">
            <input type="hidden" name="user_id" value="<?=$selectedId?>">
            <button><?=$selected['active']?'Disable account':'Enable account'?></button>
        </form>
    <?php elseif((int)auth_user()['id']===$selectedId): ?>
        <a class="button" href="profile.php">My account security</a>
    <?php endif ?>
    <?php if(in_array('admin',array_column($assignedRoles[$selectedId]??[],'role_key'),true)): ?>
        <a class="button mt-3" href="mfa-admin.php">Administrator MFA recovery</a>
    <?php endif ?>
</section>
<?php else:
    $rows=$p->query('SELECT id,username,display_name,role,active FROM auth_users ORDER BY role,display_name')->fetchAll();
?>
<div class="page-title"><h1>Manage users</h1>
    <?php if(auth_can('admin.roles.manage')): ?><a class="button" href="roles.php">Manage roles &amp; permissions</a><?php endif ?>
</div>
<section class="card"><h2>Accounts</h2><div class="table-wrap"><table>
    <thead><tr><th>User</th><th>Roles</th><th>Status</th></tr></thead>
    <tbody><?php foreach($rows as $user): ?><tr>
        <td><a href="?id=<?=$user['id']?>"><strong><?=h($user['display_name'])?></strong></a><small><?=h($user['username'])?></small></td>
        <td><?=h(implode(', ',array_column($assignedRoles[$user['id']]??[],'name')) ?: 'No active role')?></td>
        <td><?=$user['active']?'Active':'Disabled'?></td>
    </tr><?php endforeach ?></tbody>
</table></div></section>
<?php if(auth_can('admin.roles.manage')): ?>
<section class="card"><h2>Create a staff account</h2>
    <form method="post">
        <input type="hidden" name="csrf" value="<?=h(token())?>">
        <input type="hidden" name="action" value="create">
        <div class="grid">
            <label>Display name<input name="display_name" required maxlength="200"></label>
            <label>Username<input name="username" required minlength="3" maxlength="100" autocomplete="off"></label>
            <label>Initial password<input name="password" type="password" required minlength="12" maxlength="72" autocomplete="new-password"></label>
        </div>
        <fieldset class="mb-3"><legend>Roles</legend><div class="dt-user-roles">
            <?php foreach($activeRoles as $role): ?><label class="check"><input type="checkbox" name="roles[]" value="<?=$role['id']?>"> <?=h($role['name'])?></label><?php endforeach ?>
        </div></fieldset>
        <button class="primary">Create user</button>
    </form>
</section>
<?php endif; endif; foot(); ?>
