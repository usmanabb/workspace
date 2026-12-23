<?php

declare(strict_types=1);

use RobThree\Auth\Providers\Qr\BaconQrCodeProvider;
use RobThree\Auth\TwoFactorAuth;

final class MfaService
{
    private string $encryptionKey;
    private TwoFactorAuth $totp;

    public function __construct(array $config)
    {
        $hex = (string) ($config['app_key'] ?? '');
        if (!preg_match('/^[a-f0-9]{64}$/i', $hex)) {
            throw new RuntimeException('DT_APP_KEY must contain exactly 64 hexadecimal characters before MFA can be used.');
        }
        $key = hex2bin($hex);
        if ($key === false) throw new RuntimeException('DT_APP_KEY is invalid.');
        $this->encryptionKey = $key;
        $this->totp = new TwoFactorAuth(new BaconQrCodeProvider(format: 'svg'), 'DubaiTech Workspace');
    }

    public function createEnrollment(string $label): array
    {
        $secret = $this->totp->createSecret();
        return [
            'secret' => $secret,
            'qr' => $this->totp->getQRCodeImageAsDataUri($label, $secret, 240),
            'uri' => $this->totp->getQRText($label, $secret),
        ];
    }

    public function qrCode(string $label, string $secret): string
    {
        return $this->totp->getQRCodeImageAsDataUri($label, $secret, 240);
    }

    public function isEnabled(PDO $pdo, int $userId): bool
    {
        $q = $pdo->prepare('SELECT enabled FROM auth_user_mfa WHERE user_id=?');
        $q->execute([$userId]);
        return (int) $q->fetchColumn() === 1;
    }

    public function enable(PDO $pdo, int $userId, string $secret, string $code): array
    {
        $step = 0;
        if (!$this->validTotpFormat($code) || !$this->totp->verifyCode($secret, $code, 1, null, $step)) {
            throw new InvalidArgumentException('Enter the current six-digit code from your authenticator app.');
        }
        $now = date('Y-m-d H:i:s');
        $codes = $this->createRecoveryCodes();
        $pdo->beginTransaction();
        try {
            $q = $pdo->prepare(
                'INSERT INTO auth_user_mfa(user_id,secret_encrypted,enabled,confirmed_at,last_used_step,updated_at) VALUES(?,?,1,?,?,?) ' .
                'ON DUPLICATE KEY UPDATE secret_encrypted=VALUES(secret_encrypted),enabled=1,confirmed_at=VALUES(confirmed_at),last_used_step=VALUES(last_used_step),updated_at=VALUES(updated_at)'
            );
            $q->execute([$userId, $this->encrypt($secret), $now, $step, $now]);
            $pdo->prepare('DELETE FROM auth_recovery_codes WHERE user_id=?')->execute([$userId]);
            $insert = $pdo->prepare('INSERT INTO auth_recovery_codes(user_id,code_hash,created_at) VALUES(?,?,?)');
            foreach ($codes as $codeValue) $insert->execute([$userId, password_hash($this->normaliseRecoveryCode($codeValue), PASSWORD_DEFAULT), $now]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
        return $codes;
    }

    public function verify(PDO $pdo, int $userId, string $code): string|false
    {
        $q = $pdo->prepare('SELECT * FROM auth_user_mfa WHERE user_id=? AND enabled=1');
        $q->execute([$userId]);
        $mfa = $q->fetch();
        if (!$mfa) return false;
        $code = trim($code);
        if ($this->validTotpFormat($code)) {
            $step = 0;
            if ($this->totp->verifyCode($this->decrypt($mfa['secret_encrypted']), $code, 1, null, $step)) {
                $update = $pdo->prepare('UPDATE auth_user_mfa SET last_used_step=?,updated_at=? WHERE user_id=? AND (last_used_step IS NULL OR last_used_step<?)');
                $update->execute([$step, date('Y-m-d H:i:s'), $userId, $step]);
                if ($update->rowCount() === 1) return 'totp';
            }
        }
        $normalised = $this->normaliseRecoveryCode($code);
        if (strlen($normalised) !== 12) return false;
        $q = $pdo->prepare('SELECT id,code_hash FROM auth_recovery_codes WHERE user_id=? AND used_at IS NULL ORDER BY id');
        $q->execute([$userId]);
        foreach ($q->fetchAll() as $row) {
            if (!password_verify($normalised, $row['code_hash'])) continue;
            $use = $pdo->prepare('UPDATE auth_recovery_codes SET used_at=? WHERE id=? AND used_at IS NULL');
            $use->execute([date('Y-m-d H:i:s'), $row['id']]);
            if ($use->rowCount() === 1) return 'recovery';
        }
        return false;
    }

    public function regenerateRecoveryCodes(PDO $pdo, int $userId, string $code): array
    {
        if (!$this->verify($pdo, $userId, $code)) throw new InvalidArgumentException('Enter a valid authenticator or recovery code.');
        $codes = $this->createRecoveryCodes();
        $now = date('Y-m-d H:i:s');
        $pdo->beginTransaction();
        try {
            $pdo->prepare('DELETE FROM auth_recovery_codes WHERE user_id=?')->execute([$userId]);
            $insert = $pdo->prepare('INSERT INTO auth_recovery_codes(user_id,code_hash,created_at) VALUES(?,?,?)');
            foreach ($codes as $value) $insert->execute([$userId, password_hash($this->normaliseRecoveryCode($value), PASSWORD_DEFAULT), $now]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
        return $codes;
    }

    public function remainingRecoveryCodes(PDO $pdo, int $userId): int
    {
        $q = $pdo->prepare('SELECT COUNT(*) FROM auth_recovery_codes WHERE user_id=? AND used_at IS NULL');
        $q->execute([$userId]);
        return (int) $q->fetchColumn();
    }

    public function reset(PDO $pdo, int $userId): void
    {
        $pdo->prepare('DELETE FROM auth_recovery_codes WHERE user_id=?')->execute([$userId]);
        $pdo->prepare('DELETE FROM auth_user_mfa WHERE user_id=?')->execute([$userId]);
    }

    private function createRecoveryCodes(): array
    {
        $codes = [];
        for ($i = 0; $i < 10; $i++) {
            $raw = strtoupper(bin2hex(random_bytes(6)));
            $codes[] = substr($raw, 0, 4) . '-' . substr($raw, 4, 4) . '-' . substr($raw, 8, 4);
        }
        return $codes;
    }

    private function validTotpFormat(string $code): bool
    {
        return preg_match('/^\d{6}$/D', trim($code)) === 1;
    }

    private function normaliseRecoveryCode(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
    }

    private function encrypt(string $plaintext): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt($plaintext, 'aes-256-gcm', $this->encryptionKey, OPENSSL_RAW_DATA, $iv, $tag);
        if ($ciphertext === false) throw new RuntimeException('MFA secret encryption failed.');
        return base64_encode($iv . $tag . $ciphertext);
    }

    private function decrypt(string $encoded): string
    {
        $data = base64_decode($encoded, true);
        if ($data === false || strlen($data) < 29) throw new RuntimeException('Stored MFA secret is invalid.');
        $plaintext = openssl_decrypt(substr($data, 28), 'aes-256-gcm', $this->encryptionKey, OPENSSL_RAW_DATA, substr($data, 0, 12), substr($data, 12, 16));
        if ($plaintext === false) throw new RuntimeException('Stored MFA secret could not be decrypted.');
        return $plaintext;
    }
}
