<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
date_default_timezone_set('Asia/Dubai');
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../app/Core/Database.php';
require_once __DIR__ . '/../app/Authentication/MfaService.php';

use RobThree\Auth\Providers\Qr\BaconQrCodeProvider;
use RobThree\Auth\TwoFactorAuth;

$config = require __DIR__ . '/../config.php';
$pdo = Database::connect($config);
$service = new MfaService($config);
$totp = new TwoFactorAuth(new BaconQrCodeProvider(format: 'svg'), 'DubaiTech Workspace');
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) $failures[] = $message;
};

$userId = 0;
try {
    $username = 'phase2_mfa_' . bin2hex(random_bytes(4));
    $pdo->prepare("INSERT INTO auth_users(username,display_name,password_hash,role,active,session_version) VALUES(?,?,?,'owner',1,1)")->execute([$username, 'Phase 2 MFA Test', password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT)]);
    $userId = (int) $pdo->lastInsertId();
    $enrollment = $service->createEnrollment($username);
    $assert(str_starts_with($enrollment['qr'], 'data:image/svg+xml;base64,'), 'MFA QR code is generated locally as an SVG data URI');
    $code = $totp->getCode($enrollment['secret']);
    $recovery = $service->enable($pdo, $userId, $enrollment['secret'], $code);
    $assert(count($recovery) === 10, 'MFA enrollment creates ten recovery codes');
    $stored = $pdo->query('SELECT secret_encrypted FROM auth_user_mfa WHERE user_id=' . $userId)->fetchColumn();
    $assert($stored !== $enrollment['secret'] && !str_contains((string) $stored, $enrollment['secret']), 'TOTP secret is encrypted at rest');
    $assert($service->verify($pdo, $userId, $code) === false, 'a TOTP time step cannot be replayed after enrollment');
    $assert($service->verify($pdo, $userId, $recovery[0]) === 'recovery', 'unused recovery code verifies');
    $assert($service->verify($pdo, $userId, $recovery[0]) === false, 'recovery code cannot be reused');
    $hash = $pdo->query('SELECT code_hash FROM auth_recovery_codes WHERE user_id=' . $userId . ' ORDER BY id LIMIT 1')->fetchColumn();
    $assert(!str_contains((string) $hash, str_replace('-', '', $recovery[0])), 'recovery codes are stored only as password hashes');
} finally {
    if ($userId) $pdo->prepare('DELETE FROM auth_users WHERE id=?')->execute([$userId]);
}

if ($failures) { fwrite(STDERR, count($failures) . " MFA test(s) failed.\n"); exit(1); }
echo "All Phase 2 MFA checks passed.\n";
