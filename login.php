<?php
require 'lib.php';

$error = '';
try {
    $p = db();
    if (!auth_count($p)) { header('Location: install.php'); exit; }
} catch (Throwable $e) {
    header('Location: install.php');
    exit;
}
if (auth_current()) { header('Location: workspace.php'); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf();
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $keys = [
        hash('sha256', 'login-ip:' . $ip) => 30,
        hash('sha256', 'login-user:' . $ip . ':' . strtolower($username)) => 5,
    ];
    $now = time();
    try {
        $blocked = false;
        foreach ($keys as $key => $limit) {
            $q = $p->prepare('SELECT * FROM auth_attempts WHERE attempt_key=?');
            $q->execute([$key]);
            $attempt = $q->fetch();
            if ($attempt && $now - (int) $attempt['window_started'] < 900 && (int) $attempt['failures'] >= $limit) $blocked = true;
        }
        if ($blocked) {
            $error = 'Too many failed sign-ins. Try again after 15 minutes.';
            http_response_code(429);
        } else {
            $q = $p->prepare('SELECT * FROM auth_users WHERE username=?');
            $q->execute([substr($username, 0, 100)]);
            $u = $q->fetch();
            $hash = $u['password_hash'] ?? '$2y$10$92IXUNpkjO0rO5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi';
            $verified = strlen($password) <= 72 && password_verify($password, $hash);
            if ($u && $u['active'] && $verified) {
                if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
                    $p->prepare('UPDATE auth_users SET password_hash=? WHERE id=?')->execute([password_hash($password, PASSWORD_DEFAULT), $u['id']]);
                }
                $p->prepare('DELETE FROM auth_attempts WHERE attempt_key=?')->execute([hash('sha256', 'login-user:' . $ip . ':' . strtolower($username))]);
                if (auth_user_requires_mfa($p, (int) $u['id'])) {
                    if (auth_mfa_enabled($p, (int) $u['id'])) {
                        auth_begin_mfa($u);
                        header('Location: mfa-challenge.php');
                    } else {
                        auth_login($u, false);
                        $GLOBALS['dt_user'] = $u;
                        header('Location: mfa-setup.php?required=1');
                    }
                } else {
                    auth_login($u, true);
                    header('Location: workspace.php');
                }
                exit;
            }
            $q = $p->prepare('INSERT INTO auth_attempts(attempt_key,failures,window_started) VALUES(?,1,?) ON DUPLICATE KEY UPDATE failures=IF(window_started<?,1,failures+1),window_started=IF(window_started<?,?,window_started)');
            foreach ($keys as $key => $limit) $q->execute([$key, $now, $now - 900, $now - 900, $now]);
            $error = 'The username or password is incorrect.';
        }
    } catch (Throwable $e) {
        error_log($e->getMessage());
        $error = 'Sign-in is temporarily unavailable. Contact the administrator if the problem continues.';
    }
}

head('Sign in');
?>
<section class="card narrow auth-card"><p class="eyebrow">DT COMPANY WORKSPACE</p><h1>Sign in</h1><p>Access your authorised business workspace.</p>
<?php if(isset($_GET['setup'])):?><p class="success">Owner account created. Sign in with the credentials you chose.</p><?php endif ?>
<?php if(isset($_GET['reauth'])):?><p class="alert">Please sign in again to complete multi-factor authentication.</p><?php endif ?>
<?php if($error):?><p class="alert"><?=h($error)?></p><?php endif ?>
<form method="post"><input type="hidden" name="csrf" value="<?=h(token())?>"><label>Username<input name="username" value="<?=h($_POST['username']??'')?>" required maxlength="100" autocomplete="username"></label><label>Password<input name="password" type="password" required maxlength="72" autocomplete="current-password"></label><button class="primary">Continue</button></form><p class="hint">Forgot your password? Ask an administrator to reset it.</p></section>
<?php foot(); ?>
