<?php
require 'lib.php';

$pending = $_SESSION['mfa_pending'] ?? null;
if (!$pending || time() - (int) ($pending['started'] ?? 0) > 600) {
    unset($_SESSION['mfa_pending']);
    header('Location: login.php?reauth=1');
    exit;
}
$p = connection();
$q = $p->prepare('SELECT * FROM auth_users WHERE id=? AND active=1 AND session_version=?');
$q->execute([(int) $pending['id'], (int) $pending['version']]);
$u = $q->fetch();
if (!$u || !auth_user_requires_mfa($p, (int) $u['id']) || !auth_mfa_enabled($p, (int) $u['id'])) {
    unset($_SESSION['mfa_pending']);
    header('Location: login.php?reauth=1');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf();
    $key = hash('sha256', 'mfa-user:' . $u['id']);
    $now = time();
    $q = $p->prepare('SELECT * FROM auth_attempts WHERE attempt_key=?');
    $q->execute([$key]);
    $attempt = $q->fetch();
    if ($attempt && $now - (int) $attempt['window_started'] < 900 && (int) $attempt['failures'] >= 8) {
        $error = 'Too many incorrect codes. Sign in again after 15 minutes.';
        http_response_code(429);
    } else {
        try {
            $method = auth_mfa_service()->verify($p, (int) $u['id'], (string) ($_POST['code'] ?? ''));
            if ($method) {
                $p->prepare('DELETE FROM auth_attempts WHERE attempt_key=?')->execute([$key]);
                auth_login($u, true);
                $GLOBALS['dt_user'] = $u;
                activity($p, 'user_mfa', (int) $u['id'], $method === 'recovery' ? 'Signed in with recovery code' : 'MFA verified');
                header('Location: workspace.php');
                exit;
            }
            $q = $p->prepare('INSERT INTO auth_attempts(attempt_key,failures,window_started) VALUES(?,1,?) ON DUPLICATE KEY UPDATE failures=IF(window_started<?,1,failures+1),window_started=IF(window_started<?,?,window_started)');
            $q->execute([$key, $now, $now - 900, $now - 900, $now]);
            $error = 'That authenticator or recovery code is not valid.';
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $error = 'Multi-factor verification is temporarily unavailable.';
        }
    }
}

head('Verify sign-in');
?>
<section class="card narrow auth-card"><p class="eyebrow">SECURITY CHECK</p><h1>Verify your sign-in</h1><p>Enter the six-digit code from your authenticator app. You can also use one unused recovery code.</p><?php if($error):?><p class="alert"><?=h($error)?></p><?php endif ?><form method="post"><input type="hidden" name="csrf" value="<?=h(token())?>"><label>Authenticator or recovery code<input name="code" required maxlength="20" autocomplete="one-time-code" autofocus></label><button class="primary">Verify and continue</button></form><form method="post" action="logout.php"><input type="hidden" name="csrf" value="<?=h(token())?>"><button type="submit">Cancel sign-in</button></form></section>
<?php foot(); ?>
