<?php
require 'lib.php';
auth_require_permission('admin.users.manage');
$p = connection();
$error = '';
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf();
    try {
        $targetId = (int) ($_POST['user_id'] ?? 0);
        if ($targetId === (int) auth_user()['id']) throw new Exception('Use your own MFA page to manage recovery codes.');
        $q = $p->prepare('SELECT id,display_name,password_hash FROM auth_users WHERE id=? AND active=1');
        $q->execute([auth_user()['id']]);
        $actor = $q->fetch();
        if (!$actor || !password_verify((string) ($_POST['current_password'] ?? ''), $actor['password_hash'])) throw new Exception('Your current password is incorrect.');
        $q = $p->prepare("SELECT u.id,u.display_name FROM auth_users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id WHERE u.id=? AND r.role_key='admin'");
        $q->execute([$targetId]);
        $target = $q->fetch();
        if (!$target) throw new Exception('Select an active administrator.');
        $p->beginTransaction();
        auth_mfa_service()->reset($p, $targetId);
        $p->prepare('UPDATE auth_users SET session_version=session_version+1 WHERE id=?')->execute([$targetId]);
        Notifications::create($p, $targetId, 'security.mfa_reset', 'Your MFA enrollment was reset', 'An administrator reset your MFA. You must enroll again at next sign-in.', 'mfa-setup.php');
        activity($p, 'user_mfa', $targetId, 'MFA reset by administrator', null, ['actor_id'=>auth_user()['id']]);
        $p->commit();
        $message = 'MFA was reset. The user was signed out and must enroll again.';
    } catch (Throwable $e) {
        if ($p->inTransaction()) $p->rollBack();
        $error = $e instanceof PDOException ? 'MFA could not be reset.' : $e->getMessage();
    }
}
$admins = $p->query("SELECT DISTINCT u.id,u.display_name,u.username,(m.enabled=1) AS mfa_enabled FROM auth_users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id AND r.role_key='admin' LEFT JOIN auth_user_mfa m ON m.user_id=u.id WHERE u.active=1 ORDER BY u.display_name")->fetchAll();
head('Administrator MFA recovery');
?>
<div class="page-title"><div><p class="eyebrow">ADMINISTRATION</p><h1>Administrator MFA recovery</h1><p>Reset another administrator only after verifying their identity. They must enroll again at next sign-in.</p></div></div><?php if($message):?><p class="success"><?=h($message)?></p><?php endif ?><?php if($error):?><p class="alert"><?=h($error)?></p><?php endif ?><section class="card narrow"><form method="post" data-confirm="Reset MFA for this administrator and revoke their sessions?"><input type="hidden" name="csrf" value="<?=h(token())?>"><label>Administrator<select name="user_id" required><option value="">Select administrator</option><?php foreach($admins as $admin):if($admin['id']==auth_user()['id'])continue;?><option value="<?=$admin['id']?>"><?=h($admin['display_name'])?> · <?=h($admin['username'])?> · <?=$admin['mfa_enabled']?'MFA enabled':'Setup required'?></option><?php endforeach ?></select></label><label>Your current password<input type="password" name="current_password" required maxlength="72" autocomplete="current-password"></label><button class="primary">Reset MFA and revoke sessions</button></form><p class="hint">If no second administrator is available, use the documented database recovery procedure from the local console and audit the action immediately.</p></section>
<?php foot(); ?>
