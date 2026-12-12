<?php
declare(strict_types=1);

/**
 * Skyzz Pedia - Authentication, Session Rotation, Google Login, Profile, PIN & Membership Controller
 */
class AuthController
{
    /** POST /api/v1/auth/register */
    public static function register(PDO $pdo): never
    {
        Security::enforceRateLimit($pdo, 'auth_register', 20, true);
        Security::verifyAntiReplay($pdo, true);
        $b = Response::jsonBody();
        $app = AuthMiddleware::getAppConfig($pdo);
        $settings = $app['settings'] ?? [];
        if (($settings['registration_enabled'] ?? '1') !== '1') {
            Response::error('Registrasi akun baru sedang ditutup sementara oleh admin', 'REGISTRATION_DISABLED', 403);
        }
        $headers = AuthMiddleware::getAppHeaders();
        AuthMiddleware::assertDeviceNotBlocked($pdo, (string)($headers['device_uuid'] ?? ''));
        $risk = Security::evaluateDeviceRisk($pdo, $app, $headers, null, 'register');

        $piConfigured = (int)($settings['play_integrity_project_number'] ?? 0) > 0 && ($settings['has_play_integrity_sa'] ?? '0') === '1';
        if (($settings['strict_register_play_integrity'] ?? '0') === '1' && $piConfigured && ($risk['integrity_verdict'] ?? '') !== 'passed') {
            Security::logSecurityEvent($pdo, null, AuthMiddleware::getHeader('X-Device-Uuid'), 'register_strict_integrity_rejected', 'block', [
                'integrity_verdict' => $risk['integrity_verdict'] ?? 'unknown',
            ]);
            Response::error(
                'Pendaftaran memerlukan verifikasi Google Play Integrity yang valid dari aplikasi resmi.',
                'STRICT_INTEGRITY_REQUIRED',
                403
            );
        }

        self::enforceAuthCaptchas($pdo, $b, $settings, 'register');

        $res = self::executeRegister($pdo, $b, $app);
        if (empty($res['ok'])) {
            Response::error($res['message'], $res['code'], (int)($res['http_status'] ?? 400), $res['details'] ?? null);
        }
        Response::ok($res['data'], $res['message'], (int)($res['http_status'] ?? 201));
    }

    /**
     * Core registration logic shared by /api/v1/auth/register and single-file /turnstile-gate.php.
     */
    public static function executeRegister(PDO $pdo, array $b, array $app): array
    {
        $settings = $app['settings'] ?? [];
        if (($settings['registration_enabled'] ?? '1') !== '1') {
            return ['ok' => false, 'http_status' => 403, 'code' => 'REGISTRATION_DISABLED', 'message' => 'Registrasi akun baru sedang ditutup sementara oleh admin'];
        }

        $fullName = trim((string)($b['full_name'] ?? ''));
        $email = strtolower(trim((string)($b['email'] ?? '')));
        $phone = preg_replace('/[^0-9]/', '', (string)($b['phone'] ?? ''));
        $password = (string)($b['password'] ?? '');
        $referralInput = strtoupper(trim((string)($b['referral_code'] ?? '')));

        if (mb_strlen($fullName) < 3) {
            return ['ok' => false, 'http_status' => 422, 'code' => 'INVALID_NAME', 'message' => 'Nama lengkap minimal 3 karakter'];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'http_status' => 422, 'code' => 'INVALID_EMAIL', 'message' => 'Format alamat email tidak valid'];
        }
        if (strlen($password) < 8) {
            return ['ok' => false, 'http_status' => 422, 'code' => 'WEAK_PASSWORD', 'message' => 'Password minimal 8 karakter'];
        }
        if ($phone !== '' && strlen($phone) < 9) {
            return ['ok' => false, 'http_status' => 422, 'code' => 'INVALID_PHONE', 'message' => 'Nomor telepon tidak valid'];
        }

        $dup = $pdo->prepare('SELECT id FROM users WHERE email = :e OR (:p <> "" AND phone = :p2) LIMIT 1');
        $dup->execute([':e' => $email, ':p' => $phone, ':p2' => $phone]);
        if ($dup->fetch()) {
            return ['ok' => false, 'http_status' => 409, 'code' => 'USER_EXISTS', 'message' => 'Email atau nomor telepon sudah terdaftar'];
        }

        $emailVerified = 0;
        if (($settings['otp_register_enabled'] ?? '0') === '1') {
            $otpCode = trim((string)($b['otp_code'] ?? ''));
            $otpCheck = OtpController::validateCode($pdo, $email, 'register', $otpCode, true);
            if (empty($otpCheck['ok'])) {
                return [
                    'ok' => false,
                    'http_status' => (int)($otpCheck['status'] ?? 422),
                    'code' => (string)($otpCheck['code'] ?? 'OTP_REQUIRED'),
                    'message' => (string)($otpCheck['message'] ?? 'Kode OTP email wajib diisi.'),
                    'details' => ['otp_required' => true, 'email' => $email, 'purpose' => 'register'],
                ];
            }
            $emailVerified = 1;
        }

        $referrerId = null;
        if ($referralInput !== '') {
            $rStmt = $pdo->prepare('SELECT id FROM users WHERE referral_code = :rc AND status = "active" LIMIT 1');
            $rStmt->execute([':rc' => $referralInput]);
            $referrerId = $rStmt->fetchColumn() ?: null;
        }

        $status = ($settings['registration_moderation'] ?? '0') === '1' ? 'pending_moderation' : 'active';
        $refCode = Security::generateReferralCode($fullName);

        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'INSERT INTO users (full_name, email, phone, password_hash, referral_code, referred_by, membership_id, email_verified, status)
                 VALUES (:n, :e, :p, :pw, :rc, :rb, 1, :ev, :st)'
            )->execute([
                ':n' => $fullName,
                ':e' => $email,
                ':p' => $phone !== '' ? $phone : null,
                ':pw' => Security::hashPassword($password),
                ':rc' => $refCode,
                ':rb' => $referrerId,
                ':ev' => $emailVerified,
                ':st' => $status,
            ]);
            $userId = (int)$pdo->lastInsertId();
            WalletService::ensureWallet($pdo, $userId);

            if ($referrerId) {
                $bonusPoints = (int)($settings['referral_bonus_points'] ?? 25);
                $pdo->prepare('INSERT INTO referrals (referrer_user_id, referred_user_id, bonus_points, status) VALUES (:r1, :r2, :bp, "credited")')
                    ->execute([':r1' => (int)$referrerId, ':r2' => $userId, ':bp' => $bonusPoints]);
                WalletService::addPoints($pdo, (int)$referrerId, $bonusPoints, 'Bonus Referral ' . $fullName, 'REF-' . $userId);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            Security::logError($pdo, 'auth_register', $e->getMessage());
            return ['ok' => false, 'http_status' => 500, 'code' => 'REGISTER_FAILED', 'message' => 'Gagal mendaftarkan akun'];
        }

        if ($status === 'pending_moderation') {
            return [
                'ok' => true,
                'http_status' => 201,
                'message' => 'Pendaftaran berhasil dan menunggu persetujuan admin',
                'data' => ['pending_moderation' => true],
            ];
        }

        $session = self::issueSession($pdo, $userId, $b);
        return [
            'ok' => true,
            'http_status' => 201,
            'message' => 'Registrasi akun Skyzz Pedia berhasil',
            'data' => $session,
        ];
    }

    /** POST /api/v1/auth/login */
    public static function login(PDO $pdo): never
    {
        $app = AuthMiddleware::getAppConfig($pdo);
        $maxLogin = max(5, (int)($app['settings']['max_login_attempts'] ?? 10));
        Security::enforceRateLimit($pdo, 'auth_login', $maxLogin, true);
        Security::verifyAntiReplay($pdo, true);
        $headers = AuthMiddleware::getAppHeaders();
        AuthMiddleware::assertDeviceNotBlocked($pdo, (string)($headers['device_uuid'] ?? ''));
        Security::evaluateDeviceRisk($pdo, $app, $headers, null, 'login');

        $b = Response::jsonBody();
        $settings = $app['settings'] ?? [];
        self::enforceAuthCaptchas($pdo, $b, $settings, 'login');

        $res = self::executeLogin($pdo, $b, $app);
        if (empty($res['ok'])) {
            Response::error($res['message'], $res['code'], (int)($res['http_status'] ?? 401), $res['details'] ?? null);
        }
        Response::ok($res['data'], $res['message'], (int)($res['http_status'] ?? 200));
    }

    /**
     * Core login logic shared by /api/v1/auth/login and single-file /turnstile-gate.php.
     */
    public static function executeLogin(PDO $pdo, array $b, array $app): array
    {
        $identity = strtolower(trim((string)($b['identifier'] ?? $b['email'] ?? $b['identity'] ?? '')));
        $password = (string)($b['password'] ?? '');

        if ($identity === '' || $password === '') {
            return ['ok' => false, 'http_status' => 422, 'code' => 'MISSING_CREDENTIALS', 'message' => 'Email/HP dan password wajib diisi'];
        }

        $phoneClean = preg_replace('/[^0-9]/', '', $identity);
        $stmt = $pdo->prepare('SELECT * FROM users WHERE email = :e OR (:p <> "" AND phone = :p2) LIMIT 1');
        $stmt->execute([':e' => $identity, ':p' => $phoneClean, ':p2' => $phoneClean]);
        $user = $stmt->fetch();

        $dummyHash = '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
        $hashToCheck = $user ? (string)$user['password_hash'] : $dummyHash;
        $pwValid = Security::verifyPassword($password, $hashToCheck);
        if (!$user || !$pwValid) {
            return ['ok' => false, 'http_status' => 401, 'code' => 'INVALID_CREDENTIALS', 'message' => 'Email/nomor HP atau password salah'];
        }
        if ($user['status'] === 'pending_moderation') {
            return ['ok' => false, 'http_status' => 403, 'code' => 'ACCOUNT_PENDING', 'message' => 'Akun Anda masih menunggu moderasi admin'];
        }
        if ($user['status'] === 'deleted') {
            return ['ok' => false, 'http_status' => 403, 'code' => 'ACCOUNT_DELETED', 'message' => 'Akun ini telah dihapus permanen dan tidak dapat digunakan kembali'];
        }
        if ($user['status'] === 'suspended') {
            return [
                'ok' => false,
                'http_status' => 403,
                'code' => 'ACCOUNT_SUSPENDED',
                'message' => 'Akun Anda sedang dinonaktifkan oleh administrator',
                'details' => [
                    'account_status' => [
                        'status' => 'suspended',
                        'email' => $user['email'],
                        'reason' => $user['suspension_reason'] ?: 'Pelanggaran ketentuan layanan Skyzz Pedia',
                        'suspension_type' => $user['suspension_type'] ?: 'temporary',
                        'suspended_at' => $user['suspended_at'] ?: $user['updated_at'],
                        'can_appeal' => ($user['suspension_type'] ?: 'temporary') !== 'permanent',
                        'support_whatsapp' => $app['admin_whatsapp'] ?? '',
                        'support_email' => $app['admin_email'] ?? '',
                    ],
                ],
            ];
        }

        $settings = $app['settings'] ?? [];
        if (($settings['otp_login_enabled'] ?? '0') === '1') {
            $otpCode = trim((string)($b['otp_code'] ?? ''));
            $otpCheck = OtpController::validateCode($pdo, (string)$user['email'], 'login', $otpCode, true);
            if (empty($otpCheck['ok'])) {
                return [
                    'ok' => false,
                    'http_status' => (int)($otpCheck['status'] ?? 422),
                    'code' => (string)($otpCheck['code'] ?? 'OTP_REQUIRED'),
                    'message' => (string)($otpCheck['message'] ?? 'Verifikasi Email OTP wajib diselesaikan untuk masuk.'),
                    'details' => ['otp_required' => true, 'email' => (string)$user['email'], 'purpose' => 'login'],
                ];
            }
        }

        $session = self::issueSession($pdo, (int)$user['id'], $b);
        return [
            'ok' => true,
            'http_status' => 200,
            'message' => 'Login berhasil',
            'data' => $session,
        ];
    }

    /**
     * Enforces Cloudflare Turnstile Gate URL single-use ticket (logging VPS direct-auth spam attempts)
     * plus optional Google reCAPTCHA v3 verification on login/register endpoints.
     */
    private static function enforceAuthCaptchas(PDO $pdo, array $b, array $settings, string $purpose): void
    {
        $turnstileActive = ($settings['turnstile_enabled'] ?? '0') === '1'
            && trim((string)($settings['turnstile_site_key'] ?? '')) !== ''
            && ($settings['has_turnstile_secret'] ?? '0') === '1';
        $strictGate = ($settings['turnstile_gate_strict'] ?? '1') === '1';

        if ($turnstileActive) {
            $gateTicket = trim((string)($b['gate_ticket'] ?? AuthMiddleware::getHeader('X-Gate-Ticket')));
            if ($gateTicket !== '' && class_exists('CaptchaChallengeStore')) {
                $check = CaptchaChallengeStore::consumeGateTicket($pdo, $gateTicket, $purpose, Security::clientIp());
                if (empty($check['ok'])) {
                    Security::logSecurityEvent($pdo, null, AuthMiddleware::getHeader('X-Device-Uuid'), 'spam_invalid_gate_ticket', 'block', [
                        'purpose' => $purpose,
                        'reason' => $check['reason'] ?? '',
                        'user_agent' => mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 160),
                    ]);
                    Response::error($check['reason'] ?: 'Tiket Verifikasi Keamanan tidak valid.', 'TURNSTILE_TICKET_INVALID', 403);
                }
            } elseif ($strictGate && class_exists('CaptchaChallengeStore')) {
                Security::logSecurityEvent($pdo, null, AuthMiddleware::getHeader('X-Device-Uuid'), 'spam_direct_auth_blocked', 'block', [
                    'purpose' => $purpose,
                    'endpoint' => '/api/v1/auth/' . $purpose,
                    'user_agent' => mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 160),
                ]);
                Response::error(
                    'Akses ditolak: ' . ($purpose === 'register' ? 'pendaftaran' : 'login') . ' wajib melalui Gerbang Verifikasi Keamanan resmi.',
                    'TURNSTILE_GATE_REQUIRED',
                    403
                );
            } else {
                $cfToken = trim((string)($b['cf_turnstile_response'] ?? $b['turnstile_token'] ?? AuthMiddleware::getHeader('X-Turnstile-Token')));
                $cfCheck = Security::verifyCloudflareTurnstile($pdo, $cfToken);
                if (empty($cfCheck['ok'])) {
                    Response::error($cfCheck['reason'] ?: 'Verifikasi keamanan wajib diselesaikan.', 'TURNSTILE_FAILED', 422);
                }
            }
        }

        $recaptchaActive = ($settings['recaptcha_v3_enabled'] ?? '0') === '1'
            && trim((string)($settings['recaptcha_v3_site_key'] ?? '')) !== ''
            && ($settings['has_recaptcha_v3_secret'] ?? '0') === '1';
        if ($recaptchaActive) {
            $passToken = AuthMiddleware::getHeader('X-Recaptcha-Pass');
            if ($passToken !== '' && class_exists('CaptchaChallengeStore') && CaptchaChallengeStore::verifyRecaptchaPass($passToken, Security::clientIp())) {
                return;
            }
            $rcToken = trim((string)($b['recaptcha_v3_token'] ?? $b['g_recaptcha_response'] ?? AuthMiddleware::getHeader('X-Recaptcha-Token')));
            $minScoreRaw = trim((string)($settings['recaptcha_v3_min_score'] ?? '0.5'));
            $minScore = is_numeric($minScoreRaw) ? max(0.1, min(0.9, (float)$minScoreRaw)) : 0.5;
            $rcCheck = Security::verifyRecaptchaV3($pdo, $rcToken, $purpose, $minScore);
            if (empty($rcCheck['ok'])) {
                Response::error($rcCheck['reason'] ?: 'Verifikasi reCAPTCHA v3 gagal.', 'RECAPTCHA_FAILED', 422);
            }
        }
    }

    /** POST /api/v1/auth/google — Verifies Google ID Token via Google tokeninfo endpoint */
    public static function googleLogin(PDO $pdo): never
    {
        Security::enforceRateLimit($pdo, 'auth_google', 25, true);
        Security::verifyAntiReplay($pdo, true);
        $app = AuthMiddleware::getAppConfig($pdo);
        if (($app['settings']['google_login_enabled'] ?? '1') !== '1') {
            Response::error('Login dengan Google sedang dinonaktifkan oleh admin', 'GOOGLE_LOGIN_DISABLED', 403);
        }
        $headers = AuthMiddleware::getAppHeaders();
        AuthMiddleware::assertDeviceNotBlocked($pdo, (string)($headers['device_uuid'] ?? ''));
        Security::evaluateDeviceRisk($pdo, $app, $headers, null, 'login');

        $b = Response::jsonBody();
        $idToken = trim((string)($b['id_token'] ?? ''));
        if ($idToken === '') {
            Response::error('Google ID Token wajib dikirim', 'MISSING_GOOGLE_TOKEN', 422);
        }

        $ch = curl_init('https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($idToken));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $info = is_string($resp) ? json_decode($resp, true) : null;
        if ($code !== 200 || !is_array($info) || empty($info['sub']) || empty($info['email'])) {
            Response::error('Token Google tidak valid atau kedaluwarsa', 'INVALID_GOOGLE_TOKEN', 401);
        }

        $expectedClientId = trim((string)($app['settings']['google_web_client_id'] ?? ''));
        if ($expectedClientId !== '' && ($info['aud'] ?? '') !== $expectedClientId) {
            Response::error('Audience token Google tidak sesuai konfigurasi server', 'GOOGLE_AUD_MISMATCH', 401);
        }
        $emailVerifiedFlag = $info['email_verified'] ?? false;
        if ($emailVerifiedFlag !== true && $emailVerifiedFlag !== 'true' && $emailVerifiedFlag !== '1' && $emailVerifiedFlag !== 1) {
            Response::error('Email akun Google belum terverifikasi', 'GOOGLE_EMAIL_NOT_VERIFIED', 401);
        }

        $sub = (string)$info['sub'];
        $email = strtolower((string)$info['email']);
        $name = trim((string)($info['name'] ?? explode('@', $email)[0]));
        $picture = trim((string)($info['picture'] ?? ''));

        $stmt = $pdo->prepare('SELECT * FROM users WHERE google_sub = :sub OR email = :e LIMIT 1');
        $stmt->execute([':sub' => $sub, ':e' => $email]);
        $user = $stmt->fetch();

        if ($user) {
            if (!empty($user['google_sub']) && !hash_equals((string)$user['google_sub'], $sub)) {
                Response::error('Akun email ini sudah tertaut ke akun Google lain', 'GOOGLE_SUB_MISMATCH', 403);
            }
            if ($user['status'] === 'pending_moderation') {
                Response::error('Akun Anda masih menunggu moderasi admin', 'ACCOUNT_PENDING', 403);
            }
            if ($user['status'] === 'deleted') {
                Response::error('Akun ini telah dihapus permanen dan tidak dapat digunakan kembali', 'ACCOUNT_DELETED', 403);
            }
            if ($user['status'] === 'suspended') {
                Response::error('Akun Anda sedang dinonaktifkan oleh administrator', 'ACCOUNT_SUSPENDED', 403, [
                    'account_status' => [
                        'status' => 'suspended',
                        'email' => $user['email'],
                        'reason' => $user['suspension_reason'] ?: 'Pelanggaran ketentuan layanan Skyzz Pedia',
                        'suspension_type' => $user['suspension_type'] ?: 'temporary',
                        'suspended_at' => $user['suspended_at'] ?: $user['updated_at'],
                        'can_appeal' => ($user['suspension_type'] ?: 'temporary') !== 'permanent',
                        'support_whatsapp' => $app['admin_whatsapp'] ?? '',
                        'support_email' => $app['admin_email'] ?? '',
                    ],
                ]);
            }
            $needsUnverifiedLinkReset = empty($user['google_sub']) && (int)($user['email_verified'] ?? 0) === 0;
            if ($needsUnverifiedLinkReset) {
                $pdo->prepare('UPDATE users SET google_sub = :sub, photo_url = COALESCE(NULLIF(photo_url, ""), :pic), email_verified = 1, password_hash = :pw WHERE id = :id')
                    ->execute([':sub' => $sub, ':pic' => $picture ?: null, ':pw' => Security::hashPassword(Security::generateToken(24)), ':id' => $user['id']]);
                $pdo->prepare('UPDATE user_sessions SET revoked = 1 WHERE user_id = :id')
                    ->execute([':id' => $user['id']]);
            } else {
                $pdo->prepare('UPDATE users SET google_sub = COALESCE(NULLIF(google_sub, ""), :sub), photo_url = COALESCE(NULLIF(photo_url, ""), :pic), email_verified = 1 WHERE id = :id')
                    ->execute([':sub' => $sub, ':pic' => $picture ?: null, ':id' => $user['id']]);
            }
            $userId = (int)$user['id'];
        } else {
            if (($app['settings']['registration_enabled'] ?? '1') !== '1') {
                Response::error('Registrasi akun baru sedang ditutup sementara oleh admin', 'REGISTRATION_DISABLED', 403);
            }
            $pdo->beginTransaction();
            try {
                $pdo->prepare(
                    'INSERT INTO users (full_name, email, password_hash, photo_url, referral_code, google_sub, membership_id, email_verified, status)
                     VALUES (:n, :e, :pw, :pic, :rc, :sub, 1, 1, "active")'
                )->execute([
                    ':n' => $name,
                    ':e' => $email,
                    ':pw' => Security::hashPassword(Security::generateToken(24)),
                    ':pic' => $picture ?: null,
                    ':rc' => Security::generateReferralCode($name),
                    ':sub' => $sub,
                ]);
                $userId = (int)$pdo->lastInsertId();
                WalletService::ensureWallet($pdo, $userId);
                $pdo->commit();
            } catch (Throwable $e) {
                $pdo->rollBack();
                Response::error('Gagal membuat akun Google', 'GOOGLE_REGISTER_FAILED', 500);
            }
        }

        $session = self::issueSession($pdo, $userId, $b);
        Response::ok($session, 'Login Google berhasil');
    }

    /** POST /api/v1/auth/refresh — Rotates access & refresh tokens with strict device binding & reuse detection */
    public static function refresh(PDO $pdo): never
    {
        Security::enforceRateLimit($pdo, 'auth_refresh', 30, true);
        Security::verifyAntiReplay($pdo, false);
        $app = AuthMiddleware::getAppConfig($pdo);
        $h = AuthMiddleware::getAppHeaders();

        $b = Response::jsonBody();
        $refreshToken = trim((string)($b['refresh_token'] ?? ''));
        if ($refreshToken === '') {
            Response::error('Refresh token wajib diisi', 'REFRESH_REQUIRED', 400);
        }

        $hash = Security::hashToken($refreshToken);
        $stmt = $pdo->prepare(
            'SELECT s.*, u.status AS user_status, COALESCE(ud.is_blocked, 0) AS device_blocked
             FROM user_sessions s
             INNER JOIN users u ON u.id = s.user_id
             LEFT JOIN user_devices ud ON ud.user_id = s.user_id AND ud.device_uuid = s.device_uuid
             WHERE s.refresh_token_hash = :h LIMIT 1'
        );
        $stmt->execute([':h' => $hash]);
        $sess = $stmt->fetch();
        if (!$sess) {
            Response::error('Refresh token tidak valid atau kedaluwarsa', 'REFRESH_INVALID', 401);
        }
        if ((int)($sess['revoked'] ?? 0) === 1) {
            $pdo->prepare('UPDATE user_sessions SET revoked = 1 WHERE user_id = :uid')->execute([':uid' => (int)$sess['user_id']]);
            Security::logSecurityEvent($pdo, (int)$sess['user_id'], (string)($h['device_uuid'] ?? ''), 'refresh_token_reuse_detected', 'block_login', [
                'session_id' => (int)$sess['id'],
            ]);
            Response::error('Sesi dicabut karena terdeteksi penggunaan ulang refresh token. Silakan masuk kembali.', 'REFRESH_TOKEN_REUSE_DETECTED', 401);
        }
        if (strtotime((string)$sess['refresh_expires_at']) <= time()) {
            Response::error('Refresh token telah kedaluwarsa. Silakan masuk kembali.', 'REFRESH_EXPIRED', 401);
        }
        if (($sess['user_status'] ?? '') !== 'active') {
            $pdo->prepare('UPDATE user_sessions SET revoked = 1 WHERE user_id = :uid')->execute([':uid' => (int)$sess['user_id']]);
            Response::error('Akun tidak aktif.', 'ACCOUNT_INACTIVE', 403);
        }

        if ((int)($sess['device_blocked'] ?? 0) === 1) {
            $pdo->prepare('UPDATE user_sessions SET revoked = 1 WHERE id = :id')->execute([':id' => $sess['id']]);
            Response::error('Perangkat telah diblokir oleh administrator.', 'DEVICE_BLOCKED', 403);
        }

        $enforceBinding = ($app['settings']['enforce_device_session_binding'] ?? '1') !== '0';
        $claimedDev = trim((string)($h['device_uuid'] ?? ''));
        $boundDev = trim((string)($sess['device_uuid'] ?? ''));
        if ($enforceBinding && $boundDev !== '' && ($claimedDev === '' || !hash_equals($boundDev, $claimedDev))) {
            Security::logSecurityEvent($pdo, (int)$sess['user_id'], $claimedDev, 'refresh_device_mismatch', 'block_login', [
                'session_id' => (int)$sess['id'],
            ]);
            Response::error('Refresh token ditolak: perangkat tidak cocok dengan sesi asli.', 'SESSION_DEVICE_MISMATCH', 401);
        }

        Security::evaluateDeviceRisk($pdo, $app, $h, (int)$sess['user_id'], 'login', (int)$sess['id']);

        $rev = $pdo->prepare('UPDATE user_sessions SET revoked = 1 WHERE id = :id AND revoked = 0');
        $rev->execute([':id' => $sess['id']]);
        if ($rev->rowCount() !== 1) {
            $pdo->prepare('UPDATE user_sessions SET revoked = 1 WHERE user_id = :uid')->execute([':uid' => (int)$sess['user_id']]);
            Response::error('Refresh token sudah digunakan.', 'REFRESH_TOKEN_REUSE_DETECTED', 401);
        }

        $newSession = self::issueSession($pdo, (int)$sess['user_id'], ['device_uuid' => $sess['device_uuid']]);
        Response::ok($newSession, 'Sesi diperbarui');
    }

    /** POST /api/v1/auth/logout */
    public static function logout(PDO $pdo): never
    {
        $user = AuthMiddleware::optionalUser($pdo);
        $b = Response::jsonBody();
        if ($user) {
            if (!empty($b['all_devices'])) {
                $pdo->prepare('UPDATE user_sessions SET revoked = 1 WHERE user_id = :uid')->execute([':uid' => $user['id']]);
            } else {
                $pdo->prepare('UPDATE user_sessions SET revoked = 1 WHERE id = :sid')->execute([':sid' => $user['session_id']]);
            }
        }
        Response::ok(['logged_out' => true], 'Berhasil keluar dari akun');
    }

    /** GET /api/v1/auth/me */
    public static function me(PDO $pdo): never
    {
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'profile', (int)$user['session_id']);
        $devStmt = $pdo->prepare('SELECT device_uuid, device_name, app_version, last_ip, last_seen_at FROM user_devices WHERE user_id = :uid ORDER BY last_seen_at DESC LIMIT 10');
        $devStmt->execute([':uid' => $user['id']]);
        $curDev = (string)($user['device_uuid'] ?? '');
        $devices = array_map(static function (array $d) use ($curDev): array {
            $du = (string)($d['device_uuid'] ?? '');
            $len = strlen($du);
            $masked = $len > 10 ? (substr($du, 0, 6) . '••••' . substr($du, -4)) : $du;
            return [
                'device_id_masked' => $masked,
                'is_current' => $curDev !== '' && hash_equals($curDev, $du),
                'device_name' => $d['device_name'],
                'app_version' => $d['app_version'],
                'last_ip' => $d['last_ip'],
                'last_seen_at' => $d['last_seen_at'],
            ];
        }, $devStmt->fetchAll());
        Response::ok([
            'user' => AppController::formatUserSummary($user),
            'devices' => $devices,
        ]);
    }

    /** POST /api/v1/auth/profile */
    public static function updateProfile(PDO $pdo): never
    {
        Security::verifyAntiReplay($pdo, true);
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'profile', (int)$user['session_id']);
        $b = Response::jsonBody();

        $fullName = trim((string)($b['full_name'] ?? $user['full_name']));
        $phone = preg_replace('/[^0-9]/', '', (string)($b['phone'] ?? ($user['phone'] ?? '')));
        $biometric = isset($b['biometric_enabled']) ? (int)(bool)$b['biometric_enabled'] : (int)$user['biometric_enabled'];

        if (mb_strlen($fullName) < 3) {
            Response::error('Nama minimal 3 karakter', 'INVALID_NAME', 422);
        }
        if ($phone !== '') {
            $dup = $pdo->prepare('SELECT id FROM users WHERE phone = :p AND id <> :uid LIMIT 1');
            $dup->execute([':p' => $phone, ':uid' => $user['id']]);
            if ($dup->fetch()) {
                Response::error('Nomor HP sudah digunakan akun lain', 'PHONE_USED', 409);
            }
        }

        $pdo->prepare('UPDATE users SET full_name = :n, phone = :p, biometric_enabled = :bio WHERE id = :id')
            ->execute([':n' => $fullName, ':p' => $phone !== '' ? $phone : null, ':bio' => $biometric, ':id' => $user['id']]);

        // Optional password update
        if (!empty($b['new_password'])) {
            $curr = (string)($b['current_password'] ?? '');
            $uPw = $pdo->prepare('SELECT password_hash FROM users WHERE id = :id');
            $uPw->execute([':id' => $user['id']]);
            if (!Security::verifyPassword($curr, (string)$uPw->fetchColumn())) {
                Response::error('Password saat ini salah', 'INVALID_CURRENT_PASSWORD', 403);
            }
            if (strlen((string)$b['new_password']) < 8) {
                Response::error('Password baru minimal 8 karakter', 'WEAK_PASSWORD', 422);
            }
            $pdo->prepare('UPDATE users SET password_hash = :pw WHERE id = :id')
                ->execute([':pw' => Security::hashPassword((string)$b['new_password']), ':id' => $user['id']]);
        }

        $fresh = self::loadFullUser($pdo, (int)$user['id']);
        Response::ok(['user' => AppController::formatUserSummary($fresh)], 'Profil berhasil diperbarui');
    }

    /** POST /api/v1/auth/profile/photo (Multipart upload from Android Photo Picker) */
    public static function uploadProfilePhoto(PDO $pdo): never
    {
        Security::verifyAntiReplay($pdo, true);
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'profile', (int)$user['session_id']);
        if (empty($_FILES['photo'])) {
            Response::error('Berkas foto profil wajib dikirim', 'MISSING_PHOTO', 400);
        }
        $path = Security::saveUploadedImage($_FILES['photo'], 'avatars');
        $pdo->prepare('UPDATE users SET photo_url = :p WHERE id = :id')->execute([':p' => $path, ':id' => $user['id']]);
        Response::ok(['photo_url' => $path], 'Foto profil diperbarui');
    }

    /** POST /api/v1/auth/pin */
    public static function setPin(PDO $pdo): never
    {
        Security::enforceRateLimit($pdo, 'set_pin', 15, true);
        Security::verifyAntiReplay($pdo, true);
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'pin', (int)$user['session_id']);
        $b = Response::jsonBody();
        $pinType = ($b['type'] ?? 'app') === 'trx' ? 'trx_pin_hash' : 'app_pin_hash';
        $pin = trim((string)($b['pin'] ?? ''));

        $credStmt = $pdo->prepare('SELECT password_hash, app_pin_hash, trx_pin_hash FROM users WHERE id = :id LIMIT 1');
        $credStmt->execute([':id' => $user['id']]);
        $cred = $credStmt->fetch() ?: [];
        $existingHash = (string)($cred[$pinType] ?? '');

        if ($existingHash !== '') {
            $currPin = trim((string)($b['current_pin'] ?? ''));
            $currPassword = (string)($b['current_password'] ?? '');
            $otpCode = trim((string)($b['otp_code'] ?? ''));

            $reauthOk = ($currPin !== '' && (
                Security::verifyPassword($currPin, $existingHash)
                || (!empty($cred['app_pin_hash']) && Security::verifyPassword($currPin, (string)$cred['app_pin_hash']))
            )) || ($currPassword !== '' && Security::verifyPassword($currPassword, (string)($cred['password_hash'] ?? '')));

            if (!$reauthOk && $otpCode !== '') {
                $otpCheck = OtpController::validateCode($pdo, (string)$user['email'], 'pin_change', $otpCode, true);
                $reauthOk = !empty($otpCheck['ok']);
            }
            if (!$reauthOk) {
                Response::error('Masukkan PIN lama atau password akun Anda untuk mengubah/menghapus PIN.', 'REAUTH_REQUIRED', 403);
            }
        }

        if ($pin === '') {
            $pdo->prepare("UPDATE users SET {$pinType} = NULL WHERE id = :id")->execute([':id' => $user['id']]);
            Response::ok(['pin_cleared' => true], 'PIN dinonaktifkan');
        }
        if (!preg_match('/^\d{6}$/', $pin)) {
            Response::error('PIN wajib berupa 6 digit angka', 'INVALID_PIN_FORMAT', 422);
        }

        $pdo->prepare("UPDATE users SET {$pinType} = :h WHERE id = :id")
            ->execute([':h' => Security::hashPassword($pin), ':id' => $user['id']]);
        Response::ok(['pin_set' => true, 'type' => $b['type'] ?? 'app'], 'PIN keamanan tersimpan');
    }

    /** POST /api/v1/auth/verify-pin */
    public static function verifyPin(PDO $pdo): never
    {
        Security::enforceRateLimit($pdo, 'verify_pin', 20, true);
        Security::verifyAntiReplay($pdo, true);
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'pin', (int)$user['session_id']);
        $b = Response::jsonBody();
        $col = ($b['type'] ?? 'app') === 'trx' ? 'trx_pin_hash' : 'app_pin_hash';
        $pin = trim((string)($b['pin'] ?? ''));

        $stmt = $pdo->prepare("SELECT {$col} FROM users WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $user['id']]);
        $hash = $stmt->fetchColumn();
        if (!$hash || !Security::verifyPassword($pin, (string)$hash)) {
            Response::error('PIN salah', 'INVALID_PIN', 403);
        }
        Response::ok(['verified' => true], 'PIN valid');
    }

    /** POST /api/v1/auth/appeal — Submit account reactivation appeal for suspended accounts */
    public static function submitAppeal(PDO $pdo): never
    {
        Security::enforceRateLimit($pdo, 'auth_appeal', 5, true);
        Security::verifyAntiReplay($pdo, true);
        $h = AuthMiddleware::getAppHeaders();
        $b = Response::jsonBody();
        $email = strtolower(trim((string)($b['email'] ?? '')));
        $message = trim((string)($b['message'] ?? ''));
        $password = (string)($b['password'] ?? '');
        $otpCode = trim((string)($b['otp_code'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($message) < 10) {
            Response::error('Masukkan email akun dan penjelasan banding minimal 10 karakter', 'INVALID_APPEAL', 422);
        }
        $stmt = $pdo->prepare('SELECT id, status, suspension_type, password_hash FROM users WHERE email = :e LIMIT 1');
        $stmt->execute([':e' => $email]);
        $u = $stmt->fetch();
        if (!$u || $u['status'] !== 'suspended') {
            Response::error('Akun tidak ditemukan atau tidak dalam status dinonaktifkan', 'APPEAL_NOT_ELIGIBLE', 404);
        }
        if (($u['suspension_type'] ?? 'temporary') === 'permanent') {
            Response::error('Akun yang dinonaktifkan secara permanen tidak dapat mengajukan banding. Hubungi pemilik aplikasi atau CS.', 'PERMANENT_SUSPENSION_NO_APPEAL', 403);
        }

        // Verify ownership via password, OTP email, or registered device binding
        $ownerVerified = false;
        if ($password !== '' && Security::verifyPassword($password, (string)($u['password_hash'] ?? ''))) {
            $ownerVerified = true;
        }
        if (!$ownerVerified && $otpCode !== '') {
            $otpRes = OtpController::validateCode($pdo, $email, 'appeal', $otpCode, true);
            $ownerVerified = !empty($otpRes['ok']);
        }
        $devUuid = trim((string)($h['device_uuid'] ?? ''));
        if (!$ownerVerified && $devUuid !== '') {
            $devChk = $pdo->prepare('SELECT id FROM user_devices WHERE user_id = :uid AND device_uuid = :du AND is_blocked = 0 LIMIT 1');
            $devChk->execute([':uid' => $u['id'], ':du' => mb_substr($devUuid, 0, 100)]);
            if ($devChk->fetchColumn()) {
                $ownerVerified = true;
            }
        }
        if (!$ownerVerified) {
            Response::error('Verifikasi kepemilikan akun diperlukan (masukkan kata sandi akun, kode OTP email, atau ajukan dari perangkat terdaftar Anda).', 'APPEAL_OWNERSHIP_REQUIRED', 403);
        }

        $dup = $pdo->prepare('SELECT COUNT(*) FROM account_appeals WHERE user_id = :uid AND status = "pending"');
        $dup->execute([':uid' => $u['id']]);
        if ((int)$dup->fetchColumn() > 0) {
            Response::error('Permintaan banding Anda masih menunggu peninjauan admin.', 'APPEAL_ALREADY_PENDING', 409);
        }
        $pdo->prepare('INSERT INTO account_appeals (user_id, email, message, status) VALUES (:uid, :e, :m, "pending")')
            ->execute([':uid' => $u['id'], ':e' => $email, ':m' => mb_substr($message, 0, 1500)]);
        Response::ok(['submitted' => true], 'Permintaan banding Anda telah dikirim dan akan ditinjau oleh admin.', 201);
    }

    /** POST /api/v1/auth/device-appeal — Submit appeal for a blocked device */
    public static function submitDeviceAppeal(PDO $pdo): never
    {
        Security::enforceRateLimit($pdo, 'device_appeal', 5, true);
        $h = AuthMiddleware::getAppHeaders();
        $b = Response::jsonBody();
        $headerDev = trim((string)($h['device_uuid'] ?? ''));
        $bodyDev = trim((string)($b['device_uuid'] ?? ''));
        if ($headerDev !== '' && $bodyDev !== '' && !hash_equals($headerDev, $bodyDev)) {
            Response::error('Identitas perangkat tidak cocok.', 'DEVICE_MISMATCH', 403);
        }
        $deviceUuid = $headerDev !== '' ? $headerDev : $bodyDev;
        $email = strtolower(trim((string)($b['email'] ?? '')));
        $reason = trim((string)($b['reason'] ?? $b['message'] ?? ''));

        if ($deviceUuid === '') {
            Response::error('Identitas perangkat (device_uuid) tidak ditemukan.', 'MISSING_DEVICE_UUID', 400);
        }
        if (mb_strlen($reason) < 10) {
            Response::error('Tuliskan alasan banding perangkat minimal 10 karakter.', 'INVALID_DEVICE_APPEAL', 422);
        }

        $dup = $pdo->prepare('SELECT COUNT(*) FROM device_appeals WHERE device_uuid = :du AND status = "pending"');
        $dup->execute([':du' => mb_substr($deviceUuid, 0, 100)]);
        if ((int)$dup->fetchColumn() > 0) {
            Response::error('Banding perangkat ini masih menunggu peninjauan admin.', 'APPEAL_ALREADY_PENDING', 409);
        }

        $userId = null;
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $uStmt = $pdo->prepare('SELECT id FROM users WHERE email = :e LIMIT 1');
            $uStmt->execute([':e' => $email]);
            $foundId = $uStmt->fetchColumn();
            if ($foundId) {
                $userId = (int)$foundId;
            }
        }
        if ($userId === null) {
            $dStmt = $pdo->prepare('SELECT user_id FROM user_devices WHERE device_uuid = :du AND is_blocked = 1 ORDER BY id DESC LIMIT 1');
            $dStmt->execute([':du' => mb_substr($deviceUuid, 0, 100)]);
            $foundUid = $dStmt->fetchColumn();
            if ($foundUid) {
                $userId = (int)$foundUid;
            }
        }

        $pdo->prepare(
            'INSERT INTO device_appeals (user_id, device_uuid, email, reason, status)
             VALUES (:uid, :du, :em, :rs, "pending")'
        )->execute([
            ':uid' => $userId,
            ':du' => mb_substr($deviceUuid, 0, 100),
            ':em' => $email,
            ':rs' => mb_substr($reason, 0, 1500),
        ]);

        Response::ok(['submitted' => true, 'device_uuid' => $deviceUuid], 'Banding blokir perangkat Anda telah dikirim dan akan ditinjau oleh admin.', 201);
    }

    /**
     * POST /api/v1/auth/account-deletion — Automatic Immediate Account Deletion (Section D)
     * Verifies password or PIN, revokes all sessions immediately, removes PII/devices/FCM/photo,
     * preserves legally required financial records in anonymized form, and logs deletion audit.
     */
    public static function requestAccountDeletion(PDO $pdo): never
    {
        Security::enforceRateLimit($pdo, 'auth_delete', 5, true);
        Security::verifyAntiReplay($pdo, true);
        $app = AuthMiddleware::getAppConfig($pdo);
        $user = AuthMiddleware::requireUser($pdo);
        Security::evaluateDeviceRisk($pdo, $app, AuthMiddleware::getAppHeaders(), (int)$user['id'], 'account_deletion', (int)$user['session_id']);
        $b = Response::jsonBody();
        $reason = trim((string)($b['reason'] ?? 'Penghapusan akun otomatis oleh pengguna'));
        $password = (string)($b['password'] ?? '');
        $pin = trim((string)($b['pin'] ?? ''));

        $credStmt = $pdo->prepare('SELECT password_hash, app_pin_hash, photo_url FROM users WHERE id = :id LIMIT 1');
        $credStmt->execute([':id' => $user['id']]);
        $cred = $credStmt->fetch();
        if (!$cred) {
            Response::error('Akun sudah tidak tersedia', 'USER_NOT_FOUND', 404);
        }

        $verified = false;
        if ($password !== '' && Security::verifyPassword($password, (string)$cred['password_hash'])) {
            $verified = true;
        } elseif ($pin !== '' && !empty($cred['app_pin_hash']) && Security::verifyPassword($pin, (string)$cred['app_pin_hash'])) {
            $verified = true;
        }
        if (!$verified) {
            Response::error('Konfirmasi password atau PIN aplikasi Anda untuk menghapus akun secara permanen', 'REAUTH_REQUIRED', 403);
        }

        $uid = (int)$user['id'];
        $emailHash = hash('sha256', strtolower((string)$user['email']));

        // Delete local uploaded avatar safely if present
        if (!empty($cred['photo_url']) && str_starts_with((string)$cred['photo_url'], '/uploads/avatars/')) {
            $baseUpload = realpath(Database::config()['security']['upload_dir'] ?? '');
            $filePath = $baseUpload ? realpath($baseUpload . '/avatars/' . basename((string)$cred['photo_url'])) : false;
            if ($baseUpload && $filePath && str_starts_with($filePath, $baseUpload . DIRECTORY_SEPARATOR) && is_file($filePath)) {
                @unlink($filePath);
            }
        }

        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE user_sessions SET revoked = 1 WHERE user_id = :uid')->execute([':uid' => $uid]);
            $pdo->prepare('DELETE FROM user_devices WHERE user_id = :uid')->execute([':uid' => $uid]);
            $pdo->prepare('DELETE FROM firebase_devices WHERE user_id = :uid')->execute([':uid' => $uid]);

            $anonEmail = 'deleted_' . $uid . '_' . bin2hex(random_bytes(4)) . '@deleted.local';
            $pdo->prepare(
                'UPDATE users SET full_name = "Pengguna Dihapus", email = :em, phone = NULL,
                                  password_hash = "!DELETED!", app_pin_hash = NULL, trx_pin_hash = NULL,
                                  photo_url = NULL, google_sub = NULL, biometric_enabled = 0,
                                  status = "deleted", suspension_reason = NULL
                 WHERE id = :uid'
            )->execute([':em' => $anonEmail, ':uid' => $uid]);

            $pdo->prepare(
                'INSERT INTO account_deletion_logs (original_user_id, email_hash, reason, source, ip_address)
                 VALUES (:uid, :eh, :r, "app_auto", :ip)'
            )->execute([':uid' => $uid, ':eh' => $emailHash, ':r' => mb_substr($reason, 0, 500), ':ip' => Security::clientIp()]);

            $pdo->prepare(
                'INSERT INTO account_deletion_requests (user_id, email, reason, status, processed_at)
                 VALUES (:uid, :e, :r, "completed", NOW())'
            )->execute([':uid' => $uid, ':e' => $emailHash, ':r' => mb_substr($reason, 0, 500)]);

            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            Security::logError($pdo, 'account_deletion', $e->getMessage(), ['user_id' => $uid]);
            Response::error('Gagal memproses penghapusan akun otomatis', 'DELETE_FAILED', 500);
        }

        Response::ok([
            'deleted' => true,
            'logged_out' => true,
        ], 'Akun Anda telah dihapus permanen secara otomatis dan seluruh sesi telah dicabut.');
    }

    /** GET /api/v1/membership */
    public static function membershipInfo(PDO $pdo): never
    {
        $user = AuthMiddleware::requireUser($pdo);
        $tiers = $pdo->query('SELECT * FROM memberships WHERE enabled = 1 ORDER BY min_transactions ASC, id ASC')->fetchAll();
        $trxStats = $pdo->prepare('SELECT COUNT(*) AS cnt, COALESCE(SUM(total_amount),0) AS spend FROM transactions WHERE user_id = :uid AND status = "success"');
        $trxStats->execute([':uid' => $user['id']]);
        $st = $trxStats->fetch();

        Response::ok([
            'current_tier' => [
                'id' => (int)$user['membership_id'],
                'name' => $user['membership_name'],
                'badge_color' => $user['membership_color'],
                'discount_percent' => (float)$user['discount_percent'],
                'cashback_percent' => (float)$user['cashback_percent'],
            ],
            'stats' => ['success_transactions' => (int)$st['cnt'], 'total_spend' => (int)$st['spend']],
            'tiers' => $tiers,
        ]);
    }

    /** GET /api/v1/referral */
    public static function referralInfo(PDO $pdo): never
    {
        $user = AuthMiddleware::requireUser($pdo);
        $stmt = $pdo->prepare(
            'SELECT r.id, r.bonus_points, r.bonus_balance, r.status, r.created_at, u.full_name AS referred_name
             FROM referrals r INNER JOIN users u ON u.id = r.referred_user_id
             WHERE r.referrer_user_id = :uid ORDER BY r.id DESC LIMIT 50'
        );
        $stmt->execute([':uid' => $user['id']]);
        $rows = $stmt->fetchAll();

        Response::ok([
            'referral_code' => $user['referral_code'],
            'total_invited' => count($rows),
            'total_bonus_points' => array_sum(array_map(static fn($r) => (int)$r['bonus_points'], $rows)),
            'referrals' => $rows,
        ]);
    }

    private static function issueSession(PDO $pdo, int $userId, array $body): array
    {
        $h = AuthMiddleware::getAppHeaders();
        $headerDev = trim((string)($h['device_uuid'] ?? ''));
        $bodyDev = trim((string)($body['device_uuid'] ?? ''));
        if ($headerDev !== '' && $bodyDev !== '' && !hash_equals($headerDev, $bodyDev)) {
            Response::error('Identitas perangkat sesi tidak cocok.', 'DEVICE_MISMATCH', 403);
        }
        $deviceUuid = $headerDev !== '' ? $headerDev : ($bodyDev !== '' ? $bodyDev : ('DEV-' . bin2hex(random_bytes(6))));
        AuthMiddleware::assertDeviceNotBlocked($pdo, $deviceUuid);
        $deviceName = trim((string)($body['device_name'] ?? 'Android Device'));

        $accessToken = Security::generateToken(36);
        $refreshToken = Security::generateToken(48);
        $cfg = Database::config()['security'];
        $accessTtl = (int)($cfg['access_ttl_seconds'] ?? 86400);
        $refreshTtl = (int)($cfg['refresh_ttl_seconds'] ?? 2592000);

        $pdo->prepare(
            'INSERT INTO user_sessions (user_id, device_uuid, access_token_hash, refresh_token_hash, access_expires_at, refresh_expires_at)
             VALUES (:uid, :dev, :ah, :rh, DATE_ADD(NOW(), INTERVAL :attl SECOND), DATE_ADD(NOW(), INTERVAL :rttl SECOND))'
        )->execute([
            ':uid' => $userId,
            ':dev' => mb_substr($deviceUuid, 0, 100),
            ':ah' => Security::hashToken($accessToken),
            ':rh' => Security::hashToken($refreshToken),
            ':attl' => $accessTtl,
            ':rttl' => $refreshTtl,
        ]);

        $pdo->prepare(
            'INSERT INTO user_devices (user_id, device_uuid, device_name, app_version, last_ip)
             VALUES (:uid, :dev, :dname, :ver, :ip)
             ON DUPLICATE KEY UPDATE device_name = VALUES(device_name), app_version = VALUES(app_version), last_ip = VALUES(last_ip)'
        )->execute([
            ':uid' => $userId,
            ':dev' => mb_substr($deviceUuid, 0, 100),
            ':dname' => mb_substr($deviceName, 0, 120),
            ':ver' => $h['app_version'],
            ':ip' => Security::clientIp(),
        ]);

        $user = self::loadFullUser($pdo, $userId);
        return [
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
            'expires_in' => $accessTtl,
            'user' => AppController::formatUserSummary($user),
        ];
    }

    private static function loadFullUser(PDO $pdo, int $userId): array
    {
        $stmt = $pdo->prepare(
            'SELECT u.id, u.full_name, u.email, u.phone, u.photo_url, u.referral_code,
                    u.membership_id, u.membership_expires_at, u.email_verified, u.biometric_enabled, u.status,
                    (u.app_pin_hash IS NOT NULL) AS has_app_pin,
                    (u.trx_pin_hash IS NOT NULL) AS has_trx_pin,
                    COALESCE(w.balance, 0) AS balance, COALESCE(w.pending_balance, 0) AS pending_balance,
                    COALESCE(w.points, 0) AS points,
                    m.name AS membership_name, m.badge_color AS membership_color,
                    m.discount_percent, m.cashback_percent
             FROM users u
             LEFT JOIN wallets w ON w.user_id = u.id
             INNER JOIN memberships m ON m.id = u.membership_id
             WHERE u.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $userId]);
        return $stmt->fetch();
    }
}
