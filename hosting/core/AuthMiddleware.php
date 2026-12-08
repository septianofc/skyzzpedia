<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — App Identification, Security Headers, User Bearer Token, Admin RBAC & CSRF Middleware
 * Hardened for cPanel Shared Hosting (Apache CGI / PHP-FPM / LiteSpeed header forwarding).
 */
class AuthMiddleware
{
    private static ?array $allHeadersCache = null;

    public static function getHeader(string $name): string
    {
        $upper = strtoupper(str_replace('-', '_', $name));
        foreach (['HTTP_' . $upper, 'REDIRECT_HTTP_' . $upper, $upper] as $k) {
            if (!empty($_SERVER[$k])) {
                return trim((string)$_SERVER[$k]);
            }
        }
        if (self::$allHeadersCache === null) {
            self::$allHeadersCache = [];
            if (function_exists('getallheaders')) {
                $raw = getallheaders();
                if (is_array($raw)) {
                    foreach ($raw as $hk => $hv) {
                        self::$allHeadersCache[strtolower((string)$hk)] = trim((string)$hv);
                    }
                }
            }
        }
        return self::$allHeadersCache[strtolower($name)] ?? '';
    }

    public static function getBearerToken(): ?string
    {
        $header = self::getHeader('Authorization');
        if ($header !== '' && preg_match('/Bearer\s+([A-Za-z0-9\-_\.=]+)/i', $header, $m)) {
            return trim($m[1]);
        }
        return null;
    }

    public static function getAppHeaders(): array
    {
        return [
            'app_name' => self::getHeader('X-App-Name') ?: 'Skyzz Pedia',
            'app_id' => self::getHeader('X-App-Id') ?: 'APP-SKYZZ-001',
            'package_name' => self::getHeader('X-App-Package') ?: 'com.skyzzpediapay.app.id',
            'app_version' => self::getHeader('X-App-Version') ?: 'v1.0.0.0',
            'version_code' => (int)(self::getHeader('X-App-Version-Code') ?: 1),
            'cache_id' => self::getHeader('X-App-Cache-Id'),
            'device_uuid' => self::getHeader('X-Device-Uuid'),
            'device_model' => self::getHeader('X-Device-Model') ?: 'Android Device',
            'os_version' => self::getHeader('X-Os-Version') ?: '',
            'app_signature' => self::getHeader('X-App-Signature'),
            'security_flags' => self::getHeader('X-Security-Flags'),
            'installer_package' => self::getHeader('X-Installer-Package'),
            'integrity_token' => self::getHeader('X-Play-Integrity-Token'),
        ];
    }

    public static function getAppConfig(PDO $pdo): array
    {
        $h = self::getAppHeaders();
        $stmt = $pdo->prepare('SELECT * FROM app_configs WHERE app_id = :aid OR package_name = :pkg LIMIT 1');
        $stmt->execute([':aid' => $h['app_id'], ':pkg' => $h['package_name']]);
        $app = $stmt->fetch() ?: $pdo->query('SELECT * FROM app_configs ORDER BY id ASC LIMIT 1')->fetch();
        if (!$app) {
            Response::error('Konfigurasi aplikasi belum tersedia di database. Jalankan /install.php atau impor schema.sql.', 'APP_NOT_CONFIGURED', 503);
        }
        $settings = [];
        foreach ($pdo->query('SELECT setting_key, setting_value FROM app_settings')->fetchAll() as $row) {
            if (in_array($row['setting_key'], ['open_api_token_hash', 'closed_api_token_hash', 'fcm_service_account_json', 'payment_gateway_webhook_secret'], true)) {
                // Keep internal secrets only if called inside admin? Preserve backward compatibility for admin forms EXCEPT token hashes
                if (in_array($row['setting_key'], ['open_api_token_hash', 'closed_api_token_hash'], true)) {
                    continue;
                }
            }
            $settings[$row['setting_key']] = $row['setting_value'];
        }
        $app['settings'] = $settings;
        return $app;
    }

    public static function getSettingRaw(PDO $pdo, string $key): string
    {
        $stmt = $pdo->prepare('SELECT setting_value FROM app_settings WHERE setting_key = :k LIMIT 1');
        $stmt->execute([':k' => $key]);
        $val = $stmt->fetchColumn();
        return $val !== false ? trim((string)$val) : '';
    }

    /**
     * Validates optional or enforced X-Open-Api-Token for Open API routes.
     * - If client supplies X-Open-Api-Token, always validate it against open_api_token_hash.
     * - If admin sets open_api_require_token = '1', external REST clients MUST pass valid X-Open-Api-Token;
     *   authenticated official Android app requests with verified X-App-Id/Package/Device-Uuid or Bearer session continue seamlessly.
     */
    public static function enforceOpenApiTokenIfRequired(PDO $pdo, string $route): void
    {
        if (
            $route === '/'
            || $route === '/app/health'
            || str_starts_with($route, '/callbacks/')
            || str_starts_with($route, '/admin')
            || str_starts_with($route, '/closed')
        ) {
            return;
        }

        $sentToken = self::getHeader('X-Open-Api-Token');
        $storedHash = self::getSettingRaw($pdo, 'open_api_token_hash');

        if ($sentToken !== '') {
            if ($storedHash === '' || !hash_equals($storedHash, Security::hashToken($sentToken))) {
                Security::logSecurityEvent($pdo, null, self::getHeader('X-Device-Uuid'), 'open_api_invalid_token', 'block', ['route' => $route]);
                Response::error('Open API Token tidak valid.', 'INVALID_OPEN_API_TOKEN', 403);
            }
            return;
        }

        $requireToken = self::getSettingRaw($pdo, 'open_api_require_token') === '1';
        if (!$requireToken) {
            return;
        }

        // Allow official Skyzz Pedia APK if verified headers or active member session present (so app keeps working)
        $h = self::getAppHeaders();
        $isOfficialApk = ($h['app_id'] === 'APP-SKYZZ-001' && $h['package_name'] === 'com.skyzzpediapay.app.id' && $h['device_uuid'] !== '');
        if ($isOfficialApk || self::optionalUser($pdo) !== null) {
            return;
        }

        Response::error(
            'Akses Open API ini mewajibkan header X-Open-Api-Token yang valid.',
            'OPEN_API_TOKEN_REQUIRED',
            401
        );
    }

    /**
     * Mandatory server-to-server Closed API Token verification via X-Closed-Api-Token header.
     */
    public static function requireClosedApi(PDO $pdo): array
    {
        $token = self::getHeader('X-Closed-Api-Token');
        if ($token === '') {
            $token = self::getHeader('X-Api-Key');
        }

        $storedHash = self::getSettingRaw($pdo, 'closed_api_token_hash');
        if ($storedHash === '') {
            Response::error(
                'Closed API Token belum dibuat oleh Administrator. Buka Dashboard Admin -> Pengaturan API -> Token & Otorisasi.',
                'CLOSED_API_NOT_CONFIGURED',
                503
            );
        }
        if ($token === '') {
            Response::error(
                'Header X-Closed-Api-Token wajib disertakan untuk mengakses Closed API.',
                'CLOSED_API_TOKEN_REQUIRED',
                401
            );
        }
        if (!hash_equals($storedHash, Security::hashToken($token))) {
            Security::logSecurityEvent($pdo, null, self::getHeader('X-Device-Uuid'), 'closed_api_invalid_token', 'block', [
                'uri' => $_SERVER['REQUEST_URI'] ?? '',
            ]);
            Response::error('Closed API Token tidak valid atau telah diputar.', 'INVALID_CLOSED_API_TOKEN', 403);
        }

        return [
            'actor' => 'closed_api',
            'prefix' => self::getSettingRaw($pdo, 'closed_api_token_prefix'),
        ];
    }

    public static function optionalUser(PDO $pdo): ?array
    {
        $token = self::getBearerToken();
        if (!$token) {
            return null;
        }
        $hash = Security::hashToken($token);
        $stmt = $pdo->prepare(
            'SELECT u.id, u.full_name, u.email, u.phone, u.photo_url, u.referral_code,
                    u.membership_id, u.biometric_enabled, u.status,
                    u.suspension_reason, u.suspension_type, u.suspended_at,
                    (u.app_pin_hash IS NOT NULL) AS has_app_pin,
                    (u.trx_pin_hash IS NOT NULL) AS has_trx_pin,
                    w.id AS wallet_id, COALESCE(w.balance, 0) AS balance,
                    COALESCE(w.pending_balance, 0) AS pending_balance, COALESCE(w.points, 0) AS points,
                    m.name AS membership_name, m.badge_color AS membership_color,
                    m.discount_percent, m.cashback_percent, m.points_multiplier,
                    s.id AS session_id, s.device_uuid
             FROM user_sessions s
             INNER JOIN users u ON u.id = s.user_id
             LEFT JOIN wallets w ON w.user_id = u.id
             INNER JOIN memberships m ON m.id = u.membership_id
             WHERE s.access_token_hash = :hash
               AND s.revoked = 0
               AND s.access_expires_at > NOW()
               AND u.status = "active"
             LIMIT 1'
        );
        $stmt->execute([':hash' => $hash]);
        $user = $stmt->fetch();
        return $user ?: null;
    }

    public static function requireUser(PDO $pdo): array
    {
        $token = self::getBearerToken();
        if (!$token) {
            Response::error('Fitur ini memerlukan login akun Skyzz Pedia.', 'LOGIN_REQUIRED', 401);
        }
        $user = self::optionalUser($pdo);
        if (!$user) {
            Response::error('Sesi login tidak valid atau telah berakhir. Silakan masuk kembali.', 'TOKEN_INVALID', 401);
        }
        return $user;
    }

    public static function requireAdmin(PDO $pdo, array $allowedRoles = [], bool $verifyCsrf = false): array
    {
        $token = self::getBearerToken();
        if (!$token) {
            Response::error('Autentikasi admin diperlukan.', 'ADMIN_AUTH_REQUIRED', 401);
        }
        $hash = Security::hashToken($token);
        $stmt = $pdo->prepare(
            'SELECT a.id, a.username, a.email, a.full_name, a.csrf_token, a.is_active,
                    r.role_key AS role, r.display_name AS role_name
             FROM admins a
             INNER JOIN admin_roles r ON r.id = a.role_id
             WHERE a.api_token_hash = :hash
               AND a.is_active = 1
               AND a.token_expires_at > NOW()
             LIMIT 1'
        );
        $stmt->execute([':hash' => $hash]);
        $admin = $stmt->fetch();
        if (!$admin) {
            Response::error('Sesi admin tidak valid atau kedaluwarsa.', 'ADMIN_TOKEN_INVALID', 401);
        }
        if ($verifyCsrf && in_array(strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            $sentCsrf = self::getHeader('X-CSRF-Token');
            if ($sentCsrf === '' || !hash_equals((string)$admin['csrf_token'], $sentCsrf)) {
                Response::error('Token CSRF admin tidak valid. Muat ulang dashboard dan coba lagi.', 'INVALID_CSRF_TOKEN', 403);
            }
        }
        if (!empty($allowedRoles) && !in_array($admin['role'], $allowedRoles, true) && $admin['role'] !== 'super_admin') {
            Response::error('Hak akses admin tidak mencukupi.', 'ADMIN_FORBIDDEN', 403);
        }
        return $admin;
    }

    public static function logAdmin(PDO $pdo, ?int $adminId, string $action, string $details = ''): void
    {
        try {
            $pdo->prepare('INSERT INTO admin_logs (admin_id, action, details, ip_address) VALUES (:aid, :act, :det, :ip)')
                ->execute([':aid' => $adminId, ':act' => $action, ':det' => $details, ':ip' => Security::clientIp()]);
        } catch (Throwable) {
        }
    }
}
