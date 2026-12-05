<?php
declare(strict_types=1);

/**
 * Skyzz Pedia - Member Auth, Session, PIN, Membership, Referral & Account Deletion Controller
 */
class AuthController
{
    public static function register(PDO $pdo): never
    {
        $app = AuthMiddleware::getApplication($pdo);
        $settings = $app['settings'];
        $body = Response::jsonBody();

        $fullName = trim((string)($body['full_name'] ?? ''));
        $email = filter_var(trim((string)($body['email'] ?? '')), FILTER_VALIDATE_EMAIL);
        $phone = preg_replace('/[^0-9]/', '', (string)($body['phone'] ?? ''));
        $password = (string)($body['password'] ?? '');
        $referralInput = strtoupper(trim((string)($body['referral_code'] ?? '')));
        $deviceUuid = trim((string)($body['device_uuid'] ?? 'android-device'));
        $fcmToken = trim((string)($body['fcm_token'] ?? ''));

        if ($fullName === '' || !$email || strlen($password) < 6) {
            Response::error('Nama lengkap, email valid, dan kata sandi minimal 6 karakter wajib diisi.', 'VALIDATION_ERROR', 422);
        }

        $exists = $pdo->prepare('SELECT id FROM members WHERE email = :e OR (:p <> "" AND phone = :p2) LIMIT 1');
        $exists->execute([':e' => $email, ':p' => $phone, ':p2' => $phone]);
        if ($exists->fetch()) {
            Response::error('Email atau nomor telepon sudah terdaftar.', 'DUPLICATE_ACCOUNT', 409);
        }

        $referredBy = null;
        if ($referralInput !== '') {
            $refStmt = $pdo->prepare('SELECT id FROM members WHERE referral_code = :rc LIMIT 1');
            $refStmt->execute([':rc' => $referralInput]);
            $refRow = $refStmt->fetch();
            if ($refRow) {
                $referredBy = (int)$refRow['id'];
            }
        } elseif (!empty($settings['require_referral'])) {
            Response::error('Kode referral wajib diisi untuk pendaftaran.', 'REFERRAL_REQUIRED', 422);
        }

        $bonusPoints = (int)($settings['register_bonus_points'] ?? 50);
        $status = !empty($settings['manual_member_moderation']) ? 'pending_moderation' : 'active';
        $myRefCode = Security::generateReferralCode($fullName);

        $ins = $pdo->prepare(
            'INSERT INTO members (full_name, email, phone, password_hash, referral_code, referred_by, membership_level_id, balance, points, status)
             VALUES (:fn, :em, :ph, :pw, :rc, :rb, 1, 0, :pts, :st)'
        );
        $ins->execute([
            ':fn' => $fullName,
            ':em' => $email,
            ':ph' => $phone !== '' ? $phone : null,
            ':pw' => Security::hashPassword($password),
            ':rc' => $myRefCode,
            ':rb' => $referredBy,
            ':pts' => $bonusPoints,
            ':st' => $status,
        ]);
        $memberId = (int)$pdo->lastInsertId();

        if ($status !== 'active') {
            Response::ok(['status' => $status], 'Pendaftaran berhasil. Menunggu verifikasi admin.', 201);
        }

        $tokens = self::issueSession($pdo, $memberId, $deviceUuid, $fcmToken);
        $member = self::fetchMemberProfile($pdo, $memberId);
        Response::ok(['tokens' => $tokens, 'member' => $member], 'Registrasi berhasil', 201);
    }

    public static function login(PDO $pdo): never
    {
        $body = Response::jsonBody();
        $identifier = trim((string)($body['identifier'] ?? $body['email'] ?? ''));
        $password = (string)($body['password'] ?? '');
        $deviceUuid = trim((string)($body['device_uuid'] ?? 'android-device'));
        $fcmToken = trim((string)($body['fcm_token'] ?? ''));

        if ($identifier === '' || $password === '') {
            Response::error('Email/No HP dan kata sandi wajib diisi.', 'VALIDATION_ERROR', 422);
        }

        $stmt = $pdo->prepare('SELECT * FROM members WHERE email = :id1 OR phone = :id2 LIMIT 1');
        $stmt->execute([':id1' => $identifier, ':id2' => preg_replace('/[^0-9]/', '', $identifier)]);
        $row = $stmt->fetch();

        if (!$row || !Security::verifyPassword($password, $row['password_hash'])) {
            Response::error('Email/No HP atau kata sandi salah.', 'INVALID_CREDENTIALS', 401);
        }
        if ($row['status'] !== 'active') {
            Response::error('Akun Anda saat ini berstatus: ' . $row['status'], 'ACCOUNT_INACTIVE', 403);
        }

        $tokens = self::issueSession($pdo, (int)$row['id'], $deviceUuid, $fcmToken);
        $member = self::fetchMemberProfile($pdo, (int)$row['id']);
        Response::ok(['tokens' => $tokens, 'member' => $member], 'Login berhasil');
    }

    public static function refresh(PDO $pdo): never
    {
        $body = Response::jsonBody();
        $refreshToken = trim((string)($body['refresh_token'] ?? ''));
        if ($refreshToken === '') {
            Response::error('Refresh token wajib dikirim.', 'REFRESH_TOKEN_REQUIRED', 400);
        }

        $hash = Security::hashToken($refreshToken);
        $stmt = $pdo->prepare(
            'SELECT * FROM member_sessions WHERE refresh_token_hash = :h AND revoked = 0 AND refresh_expires_at > NOW() LIMIT 1'
        );
        $stmt->execute([':h' => $hash]);
        $session = $stmt->fetch();
        if (!$session) {
            Response::error('Refresh token tidak valid atau kedaluwarsa.', 'INVALID_REFRESH_TOKEN', 401);
        }

        // Rotate session token
        $pdo->prepare('UPDATE member_sessions SET revoked = 1 WHERE id = :id')->execute([':id' => $session['id']]);
        $tokens = self::issueSession($pdo, (int)$session['member_id'], (string)$session['device_uuid'], '');
        $member = self::fetchMemberProfile($pdo, (int)$session['member_id']);
        Response::ok(['tokens' => $tokens, 'member' => $member], 'Token berhasil diperbarui');
    }

    public static function logout(PDO $pdo): never
    {
        $member = AuthMiddleware::requireMember($pdo);
        $pdo->prepare('UPDATE member_sessions SET revoked = 1 WHERE id = :sid')->execute([':sid' => $member['session_id']]);
        Response::ok(['logged_out' => true], 'Logout berhasil');
    }

    public static function me(PDO $pdo): never
    {
        $member = AuthMiddleware::requireMember($pdo);
        $profile = self::fetchMemberProfile($pdo, (int)$member['id']);
        Response::ok($profile, 'Profil member berhasil dimuat');
    }

    public static function setPin(PDO $pdo): never
    {
        $member = AuthMiddleware::requireMember($pdo);
        $body = Response::jsonBody();
        $pinType = ($body['pin_type'] ?? 'app') === 'trx' ? 'trx_pin_hash' : 'app_pin_hash';
        $pin = trim((string)($body['pin'] ?? ''));
        if (!preg_match('/^\d{6}$/', $pin)) {
            Response::error('PIN harus terdiri dari 6 digit angka.', 'INVALID_PIN_FORMAT', 422);
        }
        $pdo->prepare("UPDATE members SET {$pinType} = :h WHERE id = :id")
            ->execute([':h' => Security::hashPassword($pin), ':id' => $member['id']]);
        Response::ok(['pin_type' => $body['pin_type'] ?? 'app', 'configured' => true], 'PIN berhasil disimpan');
    }

    public static function verifyPin(PDO $pdo): never
    {
        $member = AuthMiddleware::requireMember($pdo);
        $body = Response::jsonBody();
        $pinType = ($body['pin_type'] ?? 'app') === 'trx' ? 'trx_pin_hash' : 'app_pin_hash';
        $pin = trim((string)($body['pin'] ?? ''));

        $stmt = $pdo->prepare("SELECT {$pinType} AS h FROM members WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $member['id']]);
        $row = $stmt->fetch();

        if (!$row || !Security::verifyPassword($pin, $row['h'])) {
            Response::error('PIN tidak sesuai.', 'INVALID_PIN', 401);
        }
        Response::ok(['verified' => true], 'PIN terverifikasi');
    }

    public static function requestAccountDeletion(PDO $pdo): never
    {
        $member = AuthMiddleware::requireMember($pdo);
        $body = Response::jsonBody();
        $reason = trim((string)($body['reason'] ?? 'Permintaan hapus akun dari aplikasi Android'));

        $pdo->prepare('INSERT INTO account_deletion_requests (member_id, email, reason) VALUES (:mid, :em, :rs)')
            ->execute([':mid' => $member['id'], ':em' => $member['email'], ':rs' => mb_substr($reason, 0, 500)]);

        Response::ok(['status' => 'pending'], 'Permintaan penghapusan akun berhasil diajukan dan akan diproses sesuai kebijakan privasi.');
    }

    public static function getMembershipAndReferral(PDO $pdo): never
    {
        $member = AuthMiddleware::requireMember($pdo);
        $levels = $pdo->query('SELECT * FROM membership_levels WHERE enabled = 1 ORDER BY min_spend ASC')->fetchAll();
        $refCountStmt = $pdo->prepare('SELECT COUNT(*) AS cnt FROM members WHERE referred_by = :mid');
        $refCountStmt->execute([':mid' => $member['id']]);
        $refCount = (int)$refCountStmt->fetchColumn();

        Response::ok([
            'current_level_id' => (int)$member['membership_level_id'],
            'current_level_name' => $member['membership_name'],
            'points' => (int)$member['points'],
            'referral_code' => $member['referral_code'],
            'total_referrals' => $refCount,
            'levels' => $levels,
        ], 'Data membership dan referral berhasil dimuat');
    }

    private static function issueSession(PDO $pdo, int $memberId, string $deviceUuid, string $fcmToken): array
    {
        $cfg = Database::config()['security'];
        $accessToken = Security::generateToken(36);
        $refreshToken = Security::generateToken(48);
        $accessTtl = (int)($cfg['access_token_ttl'] ?? 3600);
        $refreshTtl = (int)($cfg['refresh_token_ttl'] ?? 2592000);

        $pdo->prepare(
            'INSERT INTO member_sessions (member_id, device_uuid, access_token_hash, refresh_token_hash, access_expires_at, refresh_expires_at)
             VALUES (:mid, :du, :ah, :rh, DATE_ADD(NOW(), INTERVAL :at SECOND), DATE_ADD(NOW(), INTERVAL :rt SECOND))'
        )->execute([
            ':mid' => $memberId,
            ':du' => substr($deviceUuid ?: 'android', 0, 100),
            ':ah' => Security::hashToken($accessToken),
            ':rh' => Security::hashToken($refreshToken),
            ':at' => $accessTtl,
            ':rt' => $refreshTtl,
        ]);

        $headers = AuthMiddleware::getAppHeaders();
        $pdo->prepare(
            'INSERT INTO member_devices (member_id, device_uuid, app_version, fcm_token, last_ip)
             VALUES (:mid, :du, :av, :fcm, :ip)
             ON DUPLICATE KEY UPDATE app_version = VALUES(app_version), fcm_token = IF(VALUES(fcm_token) <> "", VALUES(fcm_token), fcm_token), last_ip = VALUES(last_ip)'
        )->execute([
            ':mid' => $memberId,
            ':du' => substr($deviceUuid ?: 'android', 0, 100),
            ':av' => $headers['app_version'],
            ':fcm' => $fcmToken !== '' ? $fcmToken : null,
            ':ip' => Security::clientIp(),
        ]);

        return [
            'token_type' => 'Bearer',
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
            'expires_in' => $accessTtl,
        ];
    }

    public static function fetchMemberProfile(PDO $pdo, int $memberId): array
    {
        $stmt = $pdo->prepare(
            'SELECT m.id, m.full_name, m.email, m.phone, m.photo_url, m.referral_code,
                    m.balance, m.pending_balance, m.points, m.status, m.biometric_enabled,
                    (m.app_pin_hash IS NOT NULL) AS has_app_pin,
                    (m.trx_pin_hash IS NOT NULL) AS has_trx_pin,
                    m.membership_level_id, ml.name AS membership_name, ml.badge_color AS membership_color,
                    ml.discount_percent, ml.cashback_percent, m.created_at
             FROM members m
             INNER JOIN membership_levels ml ON ml.id = m.membership_level_id
             WHERE m.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $memberId]);
        $row = $stmt->fetch() ?: [];
        if (!empty($row)) {
            $row['id'] = (int)$row['id'];
            $row['balance'] = (int)$row['balance'];
            $row['pending_balance'] = (int)$row['pending_balance'];
            $row['points'] = (int)$row['points'];
            $row['has_app_pin'] = (bool)$row['has_app_pin'];
            $row['has_trx_pin'] = (bool)$row['has_trx_pin'];
            $row['biometric_enabled'] = (bool)$row['biometric_enabled'];
        }
        return $row;
    }
}
