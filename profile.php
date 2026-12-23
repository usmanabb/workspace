<?php
require 'lib.php';
$p = connection();
$u = auth_user();
$error = '';
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf();
    try {
        $q = $p->prepare('SELECT password_hash FROM auth_users WHERE id=?');
        $q->execute([$u['id']]);
        if (!password_verify($_POST['current'] ?? '', $q->fetchColumn())) throw new Exception('Current password is incorrect.');
        $password = auth_password($_POST['password'] ?? '');
        if ($password !== ($_POST['confirm'] ?? '')) throw new Exception('New passwords do not match.');
        $p->prepare('UPDATE auth_users SET password_hash=?,session_version=session_version+1 WHERE id=?')->execute([password_hash($password, PASSWORD_DEFAULT), $u['id']]);
        $u['session_version']++;
        auth_login($u, !empty($_SESSION['auth']['mfa']));
        $GLOBALS['dt_user'] = $u;
        activity($p, 'auth_user', (int) $u['id'], 'Password changed');
        $message = 'Password updated. Your other sessions have been signed out.';
    } catch (Throwable $e) {
        $error = $e instanceof PDOException ? 'Password could not be updated. Try again.' : $e->getMessage();
    }
}
$requiresMfa = auth_user_requires_mfa($p, (int) $u['id']);
$mfaEnabled = $requiresMfa && auth_mfa_enabled($p, (int) $u['id']);
head('My account');
?>
<div class="page-title"><div><p class="eyebrow">ACCOUNT</p><h1>My account</h1><p><?=h($u['display_name'])?> · <?=h($u['username'])?></p></div></div>
<div class="dt-profile-grid"><section class="card"><h2>Change password</h2><?php if($error):?><p class="alert"><?=h($error)?></p><?php endif ?><?php if($message):?><p class="success"><?=h($message)?></p><?php endif ?><form method="post"><input type="hidden" name="csrf" value="<?=h(token())?>"><label>Current password<input type="password" name="current" required maxlength="72" autocomplete="current-password"></label><label>New password<input type="password" name="password" required minlength="12" maxlength="72" autocomplete="new-password"></label><label>Confirm new password<input type="password" name="confirm" required minlength="12" maxlength="72" autocomplete="new-password"></label><button class="primary">Change password</button></form></section>
<?php if($requiresMfa):?><section class="card"><h2>Multi-factor authentication</h2><p><span class="badge"><?=$mfaEnabled?'Enabled':'Setup required'?></span></p><p>Administrator accounts must use an authenticator app and have one-time recovery codes.</p><a class="button primary" href="mfa-setup.php"><?=$mfaEnabled?'Manage MFA and recovery codes':'Set up MFA'?></a><?php if(auth_can('admin.users.manage')):?><a class="button" href="mfa-admin.php">Administrator MFA recovery</a><?php endif ?></section><?php endif ?></div>
<?php foot(); ?>
