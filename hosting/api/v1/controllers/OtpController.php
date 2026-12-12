<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Email OTP Verification Controller (Gmail App Password SMTP, Zero Composer)
 */
class OtpController
{
    /** POST /api/v1/auth/otp/send */
    public static function sendOtp(PDO $pdo): never
    {
        Security::enforceRateLimit($pdo, 'otp_send', 12, true);
        Security::verifyAntiReplay($pdo, true);
        $b = Response::jsonBody();

        $email = strtolower(trim((string)($b['email'] ?? '')));
        $purpose = strtolower(trim((string)($b['purpose'] ?? 'login')));
        if (!in_array($purpose, ['login', 'register', 'reset', 'verify', 'appeal'], true)) {
            $purpose = 'login';
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Response::error('Alamat email tidak valid.', 'INVALID_EMAIL', 422);
        }

        // Prevent rapid spam to the same email within 60 seconds
        $recentStmt = $pdo->prepare(
            'SELECT created_at FROM email_otps
             WHERE email = :em AND purpose = :pur AND verified_at IS NULL AND created_at > DATE_SUB(NOW(), INTERVAL 45 SECOND)
             ORDER BY id DESC LIMIT 1'
        );
        $recentStmt->execute([':em' => $email, ':pur' => $purpose]);
        if ($recentStmt->fetch()) {
            Response::error('Kode OTP baru saja dikirim. Silakan tunggu 45 detik sebelum meminta ulang.', 'OTP_COOLDOWN', 429);
        }

        $userStmt = $pdo->prepare('SELECT id, full_name, status FROM users WHERE email = :em LIMIT 1');
        $userStmt->execute([':em' => $email]);
        $existingUser = $userStmt->fetch();

        if ($purpose === 'register' && $existingUser) {
            Response::error('Email tersebut sudah terdaftar. Silakan masuk ke akun Anda.', 'EMAIL_ALREADY_EXISTS', 409);
        }
        $ttlMinutes = max(3, min(30, (int)(AuthMiddleware::getSettingRaw($pdo, 'otp_expiry_minutes') ?: 10)));
        if (in_array($purpose, ['login', 'reset', 'appeal'], true) && !$existingUser) {
            Response::ok([
                'sent' => true,
                'email' => $email,
                'purpose' => $purpose,
                'expires_in_minutes' => $ttlMinutes,
            ], 'Jika email terdaftar, kode OTP 6-digit telah dikirim ke email ' . $email);
        }
        $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $otpHash = hash('sha256', $email . '|' . $purpose . '|' . $code . '|' . (string)(Database::config()['security']['token_secret'] ?? 'skyzz'));

        // Invalidate older unverified OTPs for same email+purpose
        $pdo->prepare('DELETE FROM email_otps WHERE email = :em AND purpose = :pur AND verified_at IS NULL')
            ->execute([':em' => $email, ':pur' => $purpose]);

        $pdo->prepare(
            'INSERT INTO email_otps (user_id, email, purpose, otp_hash, attempts, expires_at, ip_address)
             VALUES (:uid, :em, :pur, :hash, 0, DATE_ADD(NOW(), INTERVAL :ttl MINUTE), :ip)'
        )->execute([
            ':uid' => $existingUser ? (int)$existingUser['id'] : null,
            ':em' => $email,
            ':pur' => $purpose,
            ':hash' => $otpHash,
            ':ttl' => $ttlMinutes,
            ':ip' => Security::clientIp(),
        ]);

        $sent = MailService::sendOtp($pdo, $email, $code, $purpose, $ttlMinutes);
        if (empty($sent['ok'])) {
            Response::error((string)($sent['error'] ?? 'Gagal mengirim email kode OTP.'), 'SMTP_SEND_FAILED', 502);
        }

        Response::ok([
            'sent' => true,
            'email' => $email,
            'purpose' => $purpose,
            'expires_in_minutes' => $ttlMinutes,
        ], 'Kode OTP 6-digit berhasil dikirim ke email ' . $email);
    }

    /** POST /api/v1/auth/otp/verify */
    public static function verifyOtp(PDO $pdo): never
    {
        Security::enforceRateLimit($pdo, 'otp_verify', 20, true);
        $b = Response::jsonBody();

        $email = strtolower(trim((string)($b['email'] ?? '')));
        $purpose = strtolower(trim((string)($b['purpose'] ?? 'login')));
        $code = preg_replace('/[^0-9]/', '', (string)($b['otp_code'] ?? $b['code'] ?? ''));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($code) !== 6) {
            Response::error('Email atau kode OTP 6-digit tidak valid.', 'INVALID_OTP_INPUT', 422);
        }

        $check = self::validateCode($pdo, $email, $purpose, $code, false);
        if (!$check['ok']) {
            Response::error((string)$check['message'], (string)$check['code'], (int)$check['status']);
        }

        Response::ok([
            'verified' => true,
            'email' => $email,
            'purpose' => $purpose,
        ], 'Kode OTP valid');
    }

    /**
     * Validates a 6-digit OTP; if $consume === true, marks verified_at = NOW() and updates user email_verified.
     */
    public static function validateCode(PDO $pdo, string $email, string $purpose, string $code, bool $consume = true): array
    {
        $cleanEmail = strtolower(trim($email));
        $cleanPurpose = in_array($purpose, ['login', 'register', 'reset', 'verify', 'appeal'], true) ? $purpose : 'login';
        $cleanCode = preg_replace('/[^0-9]/', '', $code);
        if ($cleanEmail === '' || strlen($cleanCode) !== 6) {
            return ['ok' => false, 'code' => 'OTP_REQUIRED', 'status' => 422, 'message' => 'Kode OTP 6-digit wajib diisi.'];
        }

        $ownsTx = !$pdo->inTransaction();
        if ($ownsTx) {
            $pdo->beginTransaction();
        }
        try {
            $stmt = $pdo->prepare(
                'SELECT * FROM email_otps
                 WHERE email = :em AND purpose = :pur AND verified_at IS NULL AND expires_at >= NOW()
                 ORDER BY id DESC LIMIT 1 FOR UPDATE'
            );
            $stmt->execute([':em' => $cleanEmail, ':pur' => $cleanPurpose]);
            $row = $stmt->fetch();
            if (!$row) {
                if ($ownsTx && $pdo->inTransaction()) {
                    $pdo->commit();
                }
                return ['ok' => false, 'code' => 'OTP_EXPIRED', 'status' => 400, 'message' => 'Kode OTP tidak ditemukan atau sudah kedaluwarsa.'];
            }

            if ((int)$row['attempts'] >= 5) {
                if ($ownsTx && $pdo->inTransaction()) {
                    $pdo->commit();
                }
                return ['ok' => false, 'code' => 'OTP_MAX_ATTEMPTS', 'status' => 429, 'message' => 'Terlalu banyak percobaan OTP salah. Silakan minta kode baru.'];
            }

            $expectedHash = hash('sha256', $cleanEmail . '|' . $cleanPurpose . '|' . $cleanCode . '|' . (string)(Database::config()['security']['token_secret'] ?? 'skyzz'));
            if (!hash_equals((string)$row['otp_hash'], $expectedHash)) {
                $pdo->prepare('UPDATE email_otps SET attempts = attempts + 1 WHERE id = :id')->execute([':id' => (int)$row['id']]);
                if ($ownsTx && $pdo->inTransaction()) {
                    $pdo->commit();
                }
                return ['ok' => false, 'code' => 'OTP_INVALID', 'status' => 422, 'message' => 'Kode OTP tidak sesuai.'];
            }

            if ($consume) {
                $pdo->prepare('UPDATE email_otps SET verified_at = NOW() WHERE id = :id')->execute([':id' => (int)$row['id']]);
                try {
                    $pdo->prepare('UPDATE users SET email_verified = 1 WHERE email = :em')->execute([':em' => $cleanEmail]);
                } catch (Throwable) {
                }
            }
            if ($ownsTx && $pdo->inTransaction()) {
                $pdo->commit();
            }
            return ['ok' => true, 'otp_id' => (int)$row['id']];
        } catch (Throwable $e) {
            if ($ownsTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
