<?php
require 'lib.php';

$p = connection();
$u = auth_user();
if (!auth_user_requires_mfa($p, (int) $u['id'])) auth_denied('Multi-factor enrollment is currently required only for administrators.');
$service = auth_mfa_service();
$enabled = $service->isEnabled($p, (int) $u['id']);
$error = '';
$message = '';

if (!$enabled && (empty($_SESSION['mfa_enrollment']['secret']) || time() - (int) ($_SESSION['mfa_enrollment']['started'] ?? 0) > 900)) {
    $enrollment = $service->createEnrollment($u['username']);
    $_SESSION['mfa_enrollment'] = ['secret' => $enrollment['secret'], 'started' => time()];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf();
    try {
        $action = (string) ($_POST['action'] ?? 'enable');
        if ($action === 'enable') {
            if ($enabled) throw new Exception('Multi-factor authentication is already enabled.');
            $secret = (string) ($_SESSION['mfa_enrollment']['secret'] ?? '');
            if ($secret === '') throw new Exception('Enrollment expired. Reload the page and try again.');
            $codes = $service->enable($p, (int) $u['id'], $secret, trim((string) ($_POST['code'] ?? '')));
            unset($_SESSION['mfa_enrollment']);
            auth_login($u, true);
            $GLOBALS['dt_user'] = $u;
            $_SESSION['new_recovery_codes'] = $codes;
            activity($p, 'user_mfa', (int) $u['id'], 'Administrator MFA enabled');
            header('Location: mfa-setup.php?enabled=1');
            exit;
        }
        if ($action === 'regenerate') {
            if (!$enabled) throw new Exception('Enable MFA first.');
            $codes = $service->regenerateRecoveryCodes($p, (int) $u['id'], trim((string) ($_POST['code'] ?? '')));
            $_SESSION['new_recovery_codes'] = $codes;
            activity($p, 'user_mfa', (int) $u['id'], 'Recovery codes regenerated');
            header('Location: mfa-setup.php?recovery=1');
            exit;
        }
        throw new Exception('Invalid MFA action.');
    } catch (Throwable $e) {
        $error = $e instanceof PDOException ? 'The MFA setting could not be saved.' : $e->getMessage();
    }
}

$enabled = $service->isEnabled($p, (int) $u['id']);
$recoveryCodes = $_SESSION['new_recovery_codes'] ?? [];
unset($_SESSION['new_recovery_codes']);
if (!$enabled) {
    $secret = (string) $_SESSION['mfa_enrollment']['secret'];
    $qr = $service->qrCode($u['username'], $secret);
}
head('Multi-factor authentication');
?>
<div class="page-title"><div><p class="eyebrow">ACCOUNT SECURITY</p><h1>Multi-factor authentication</h1><p>Administrators must verify sign-in with an authenticator app.</p></div></div>
<?php if($error):?><p class="alert"><?=h($error)?></p><?php endif ?>
<?php if($recoveryCodes):?><section class="card narrow dt-recovery-codes"><h2>Save your recovery codes now</h2><p class="alert">These codes are shown once. Store them offline in a secure password manager. Each code works once.</p><div class="dt-code-grid"><?php foreach($recoveryCodes as $code):?><code><?=h($code)?></code><?php endforeach ?></div><a class="button primary" href="workspace.php">I have saved these codes</a></section>
<?php elseif(!$enabled):?><section class="card narrow"><h2>Set up your authenticator</h2><ol><li>Open your authenticator app and scan this QR code.</li><li>If scanning is unavailable, enter the manual secret.</li><li>Enter the current six-digit code to confirm setup.</li></ol><div class="dt-mfa-qr"><img src="<?=h($qr)?>" width="240" height="240" alt="Authenticator setup QR code"></div><label>Manual secret<code class="dt-mfa-secret"><?=h($secret)?></code></label><form method="post"><input type="hidden" name="csrf" value="<?=h(token())?>"><input type="hidden" name="action" value="enable"><label>Six-digit authenticator code<input name="code" required pattern="[0-9]{6}" maxlength="6" inputmode="numeric" autocomplete="one-time-code"></label><button class="primary">Enable MFA</button></form></section>
<?php else:?><section class="card narrow"><h2>MFA is enabled</h2><p class="success">Your administrator account requires an authenticator or recovery code at sign-in.</p><p>Unused recovery codes: <strong><?=$service->remainingRecoveryCodes($p,(int)$u['id'])?></strong></p><h3>Replace recovery codes</h3><p>Replacing codes invalidates every previous unused recovery code.</p><form method="post"><input type="hidden" name="csrf" value="<?=h(token())?>"><input type="hidden" name="action" value="regenerate"><label>Current authenticator or recovery code<input name="code" required maxlength="20" autocomplete="one-time-code"></label><button class="primary">Generate new recovery codes</button></form></section><?php endif ?>
<?php foot(); ?>
